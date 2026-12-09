<?php
declare(strict_types=1);

/**
 * controllers/PurchaseController.php
 * -----------------------------------------------------------------------------
 * Controller for Purchase Invoices: list, multi-item invoice builder (with
 * unit conversion & batch/expiry), and invoice detail view.
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/auth_guard.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../helpers/input.php';
require_once __DIR__ . '/../models/Purchase.php';
require_once __DIR__ . '/../models/Supplier.php';
require_once __DIR__ . '/../models/Product.php';

class PurchaseController
{
    public function handleRequest(): void
    {
        require_login();
        $action = input_string($_GET, 'action', 40) ?? 'index';

        switch ($action) {
            case 'search_products':
                $this->searchProducts();
                break;
            case 'search_suppliers':
                $this->searchSuppliers();
                break;
            case 'create':
                $this->create();
                break;
            case 'view':
                $this->view();
                break;
            case 'index':
            default:
                $this->index();
                break;
        }
    }

    private function render404(): void
    {
        http_response_code(404);
        $activePage = '404';
        $pageTitle  = t('page_not_found');
        require __DIR__ . '/../views/404.php';
        exit;
    }

    private function &getDraft(int $userId): array
    {
        if (!isset($_SESSION['purchase_draft']) || !is_array($_SESSION['purchase_draft'])) {
            $_SESSION['purchase_draft'] = [];
        }
        if (!isset($_SESSION['purchase_draft'][$userId]) || !is_array($_SESSION['purchase_draft'][$userId])) {
            $_SESSION['purchase_draft'][$userId] = [
                'items' => [],
            ];
        }
        return $_SESSION['purchase_draft'][$userId];
    }

    private function jsonResponse(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function searchProducts(): void
    {
        $userId = current_user_id();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $q      = trim((string)($_GET['q'] ?? ''));
        $pdo    = Database::getConnection();

        if ($q !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
            $stmt = $pdo->prepare(
                "SELECT prod_id, name, base_unit, stock, cost_price
                 FROM products
                 WHERE user_id = :uid AND name LIKE :q
                 ORDER BY name ASC
                 LIMIT 12"
            );
            $stmt->execute([':uid' => $userId, ':q' => '%' . $escaped . '%']);
        } else {
            $stmt = $pdo->prepare(
                "SELECT prod_id, name, base_unit, stock, cost_price
                 FROM products
                 WHERE user_id = :uid
                 ORDER BY name ASC
                 LIMIT 12"
            );
            $stmt->execute([':uid' => $userId]);
        }

        $this->jsonResponse(['items' => $stmt->fetchAll()]);
    }

    public function searchSuppliers(): void
    {
        $userId = current_user_id();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $q      = trim((string)($_GET['q'] ?? ''));
        $pdo    = Database::getConnection();

        if ($q !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
            $stmt = $pdo->prepare(
                "SELECT supplier_id, name, phone
                 FROM suppliers
                 WHERE user_id = :uid AND (name LIKE :q1 OR phone LIKE :q2)
                 ORDER BY name ASC
                 LIMIT 12"
            );
            $like = '%' . $escaped . '%';
            $stmt->execute([':uid' => $userId, ':q1' => $like, ':q2' => $like]);
        } else {
            $stmt = $pdo->prepare(
                "SELECT supplier_id, name, phone
                 FROM suppliers
                 WHERE user_id = :uid
                 ORDER BY name ASC
                 LIMIT 12"
            );
            $stmt->execute([':uid' => $userId]);
        }

        $this->jsonResponse(['items' => $stmt->fetchAll()]);
    }

    public function index(): void
    {
        $userId = current_user_id();
        release_session_lock_for_get();
        $page   = max(1, input_int($_GET, 'p', 1) ?? 1);
        $filters = [
            'q'              => input_string($_GET, 'q', 100) ?? '',
            'payment_status' => input_string($_GET, 'payment_status', 20) ?? '',
        ];

        $result     = Purchase::paginate($userId, $filters, $page, 20);
        $activePage = 'purchases';
        $pageTitle  = t('pur_title');
        require __DIR__ . '/../views/purchases/index.php';
    }

    public function create(): void
    {
        $userId = current_user_id();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $draft = &$this->getDraft($userId);
            if (!csrf_verify($_POST['csrf_token'] ?? null)) {
                flash_set('danger', t('error_csrf'));
                header('Location: index.php?page=purchases&action=create');
                exit;
            }

            $formAction = input_string($_POST, 'form_action', 40) ?? 'add_item';

            if ($formAction === 'add_item') {
                $productType       = input_string($_POST, 'product_type', 20) ?? '';
                $prodId            = input_int($_POST, 'prod_id', 1) ?? 0;
                $productSearchName = trim((string)(input_string($_POST, 'product_search_name', 150, true) ?? ''));
                $newProdName       = trim((string)(input_string($_POST, 'new_product_name', 150, true) ?? ''));
                $inputQty          = input_decimal($_POST, 'input_qty', 0.01, 9999999999.99) ?? 0.0;
                $inputUnit         = input_string($_POST, 'input_unit', 30) ?? 'piece';
                $convFactorRaw     = input_string($_POST, 'conversion_factor', 30);
                $convFactor        = ($convFactorRaw === '')
                    ? 1.0
                    : input_decimal($_POST, 'conversion_factor', 0.0001, 100000.0, 4);
                $unitCost          = input_decimal($_POST, 'unit_cost', 0.0, 9999999999.99) ?? 0.0;
                $batchNo           = input_string($_POST, 'batch_no', 60) ?? '';
                $expiryDate        = input_string($_POST, 'expiry_date', 20) ?? '';

                if (!in_array($productType, ['existing', 'new'], true)) {
                    flash_set('error', t('error_invalid_input'));
                    header('Location: index.php?page=purchases&action=create');
                    exit;
                }

                // Persist selected/typed supplier in draft
                $draftSupId   = input_int($_POST, 'supplier_id', 1) ?? 0;
                $draftSupName = trim((string)(input_string($_POST, 'supplier_name', 120, true) ?? ''));
                if ($draftSupId > 0 || $draftSupName !== '') {
                    $draft['supplier_id']   = $draftSupId;
                    $draft['supplier_name'] = $draftSupName;
                }

                if ($inputQty <= 0 || $convFactor === null || $convFactor <= 0 || $unitCost < 0) {
                    flash_set('error', t('error_invalid_number'));
                    header('Location: index.php?page=purchases&action=create');
                    exit;
                }

                $pdo  = Database::getConnection();
                $prod = null;

                if ($productType === 'new') {
                    if ($newProdName === '') {
                        flash_set('error', t('error_required_field'));
                        header('Location: index.php?page=purchases&action=create');
                        exit;
                    }

                    $dupStmt = $pdo->prepare('SELECT prod_id FROM products WHERE user_id = ? AND LOWER(TRIM(name)) = LOWER(?) LIMIT 1');
                    $dupStmt->execute([$userId, $newProdName]);
                    if ((int)$dupStmt->fetchColumn() > 0) {
                        flash_set('error', t('error_product_duplicate_select_existing'));
                        header('Location: index.php?page=purchases&action=create');
                        exit;
                    }

                    try {
                        $pdo->beginTransaction();

                        $resolvedSupId = 0;
                        if ($draftSupId > 0) {
                            $supChk = $pdo->prepare('SELECT supplier_id, name FROM suppliers WHERE supplier_id = ? AND user_id = ? LIMIT 1');
                            $supChk->execute([$draftSupId, $userId]);
                            $supRow = $supChk->fetch();
                            if ($supRow) {
                                $resolvedSupId          = (int)$supRow['supplier_id'];
                                $draft['supplier_id']   = $resolvedSupId;
                                $draft['supplier_name'] = (string)$supRow['name'];
                            }
                        } elseif ($draftSupName !== '') {
                            $supMatch = $pdo->prepare('SELECT supplier_id, name FROM suppliers WHERE user_id = ? AND LOWER(TRIM(name)) = LOWER(?) LIMIT 1');
                            $supMatch->execute([$userId, $draftSupName]);
                            $supRow = $supMatch->fetch();
                            if ($supRow) {
                                $resolvedSupId          = (int)$supRow['supplier_id'];
                                $draft['supplier_id']   = $resolvedSupId;
                                $draft['supplier_name'] = (string)$supRow['name'];
                            } else {
                                $resolvedSupId          = Supplier::create($userId, $draftSupName, 'N/A', '', 'Added via New Purchase');
                                $draft['supplier_id']   = $resolvedSupId;
                                $draft['supplier_name'] = $draftSupName;
                            }
                        }

                        $prodId = Product::create(
                            $userId,
                            $newProdName,
                            'General',
                            $unitCost,
                            $unitCost,
                            0.0,
                            5.0,
                            null,
                            null,
                            $inputUnit,
                            10.0,
                            $resolvedSupId > 0 ? $resolvedSupId : null
                        );
                        $pdo->commit();
                        $prod = $prodId > 0 ? Product::findById($prodId, $userId) : null;
                    } catch (\Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        error_log('EquityFlow New Product in Purchase Error: ' . $e->getMessage());
                        flash_set('error', t('error_operation_failed'));
                        header('Location: index.php?page=purchases&action=create');
                        exit;
                    }
                } else {
                    if ($prodId > 0) {
                        $prod = Product::findById($prodId, $userId);
                    } elseif ($productSearchName !== '') {
                        $findStmt = $pdo->prepare('SELECT prod_id FROM products WHERE user_id = ? AND LOWER(TRIM(name)) = LOWER(?) LIMIT 1');
                        $findStmt->execute([$userId, $productSearchName]);
                        $foundId = (int)$findStmt->fetchColumn();
                        if ($foundId > 0) {
                            $prodId = $foundId;
                            $prod   = Product::findById($prodId, $userId);
                        }
                    }
                }

                if (!$prod) {
                    flash_set('error', t('error_product_not_found'));
                } else {
                    $baseQty   = round($inputQty * $convFactor, 2);
                    $lineTotal = round($baseQty * $unitCost, 2);
                    $draft['items'][] = [
                        'prod_id'           => (int)$prod['prod_id'],
                        'product_name'      => (string)$prod['name'],
                        'base_unit'         => (string)$prod['base_unit'],
                        'input_qty'         => $inputQty,
                        'input_unit'        => $inputUnit,
                        'conversion_factor' => $convFactor,
                        'base_qty'          => $baseQty,
                        'unit_cost'         => $unitCost,
                        'line_total'        => $lineTotal,
                        'batch_no'          => $batchNo,
                        'expiry_date'       => $expiryDate,
                    ];
                }
                header('Location: index.php?page=purchases&action=create');
                exit;
            }

            if ($formAction === 'remove_item') {
                $idx = input_int($_POST, 'item_index', 0) ?? -1;
                if (isset($draft['items'][$idx])) {
                    array_splice($draft['items'], $idx, 1);
                }
                header('Location: index.php?page=purchases&action=create');
                exit;
            }

            if ($formAction === 'clear_draft') {
                $draft['items'] = [];
                header('Location: index.php?page=purchases&action=create');
                exit;
            }

            if ($formAction === 'save_purchase') {
                if (!form_id_consume($_POST['form_id'] ?? null, 'purchase_save')) {
                    flash_set('danger', t('error_duplicate_submit'));
                    header('Location: index.php?page=purchases&action=create');
                    exit;
                }
                $supplierId    = input_int($_POST, 'supplier_id', 1) ?? 0;
                $supplierName  = input_string($_POST, 'supplier_name', 120, true) ?? '';
                $invoiceNo     = input_string($_POST, 'invoice_no', 50) ?? '';
                $purchaseDate  = input_string($_POST, 'purchase_date', 20) ?? date('Y-m-d');
                $paidAmount    = input_decimal($_POST, 'paid_amount', 0.0) ?? 0.0;
                $paymentMethod = input_string($_POST, 'payment_method', 20) ?? 'cash';
                $note          = input_string($_POST, 'note', 255) ?? '';

                try {
                    if ($supplierId <= 0 && $supplierName !== '') {
                        $pdo = Database::getConnection();
                        $supStmt = $pdo->prepare('SELECT supplier_id FROM suppliers WHERE user_id = ? AND LOWER(name) = LOWER(?) LIMIT 1');
                        $supStmt->execute([$userId, $supplierName]);
                        $foundSupId = (int)$supStmt->fetchColumn();
                        $supplierId = $foundSupId > 0
                            ? $foundSupId
                            : Supplier::create($userId, $supplierName, 'N/A', '', 'Added via New Purchase');
                    }
                    $created = Purchase::create($userId, $supplierId, $draft['items'], [
                        'invoice_no'     => $invoiceNo,
                        'purchase_date'  => $purchaseDate,
                        'paid_amount'    => $paidAmount,
                        'payment_method' => $paymentMethod,
                        'note'           => $note,
                    ]);
                    $draft['items'] = [];
                    unset($draft['supplier_id'], $draft['supplier_name']);
                    flash_set('success', sprintf(t('pur_created'), (string)$created['invoice_no']));
                    header('Location: index.php?page=purchases&action=view&id=' . (int)$created['purchase_id']);
                    exit;
                } catch (\Throwable $e) {
                    error_log('EquityFlow Purchase Create Error: ' . $e->getMessage());
                    flash_set('danger', t('error_operation_failed'));
                    header('Location: index.php?page=purchases&action=create');
                    exit;
                }
            }
        }

        $draft          = $_SESSION['purchase_draft'][$userId] ?? ['items' => []];
        $purchaseFormId = form_id_create('purchase_save');
        release_session_lock_for_get();

        $draftTotal = 0.0;
        foreach ($draft['items'] as $it) {
            $draftTotal = round($draftTotal + (float)$it['line_total'], 2);
        }

        $activePage = 'purchases';
        $pageTitle  = t('pur_create');
        require __DIR__ . '/../views/purchases/create.php';
    }

    public function view(): void
    {
        $userId = current_user_id();
        release_session_lock_for_get();
        $purchaseId = input_int($_GET, 'id', 1) ?? 0;
        $purchase   = $purchaseId > 0 ? Purchase::findById($purchaseId, $userId) : null;
        if (!$purchase) {
            $this->render404();
        }

        $activePage = 'purchases';
        $pageTitle  = (string)$purchase['invoice_no'];
        require __DIR__ . '/../views/purchases/view.php';
    }
}
