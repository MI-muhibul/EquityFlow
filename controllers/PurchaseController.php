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

    public function index(): void
    {
        $userId = current_user_id();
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
        $draft  = &$this->getDraft($userId);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!csrf_verify($_POST['csrf_token'] ?? null)) {
                flash_set('danger', t('error_csrf'));
                header('Location: index.php?page=purchases&action=create');
                exit;
            }

            $formAction = input_string($_POST, 'form_action', 40) ?? 'add_item';

            if ($formAction === 'add_item') {
                $prodId     = input_int($_POST, 'prod_id', 1) ?? 0;
                $inputQty   = input_decimal($_POST, 'input_qty', 0.01, 9999999999.99) ?? 0.0;
                $inputUnit  = input_string($_POST, 'input_unit', 30) ?? 'piece';
                $convFactor = input_decimal($_POST, 'conversion_factor', 0.0001, 100000.0) ?? 1.0;
                $unitCost   = input_decimal($_POST, 'unit_cost', 0.0, 9999999999.99) ?? 0.0;
                $batchNo    = input_string($_POST, 'batch_no', 60) ?? '';
                $expiryDate = input_string($_POST, 'expiry_date', 20) ?? '';

                $prod = $prodId > 0 ? Product::findById($prodId, $userId) : null;
                if (!$prod) {
                    flash_set('danger', t('error_product_not_found'));
                } elseif ($inputQty <= 0 || $convFactor <= 0 || $unitCost < 0) {
                    flash_set('danger', t('error_invalid_number'));
                } else {
                    $baseQty   = round($inputQty * $convFactor, 2);
                    $lineTotal = round($baseQty * $unitCost, 2);
                    $draft['items'][] = [
                        'prod_id'           => $prodId,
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
                $supplierId    = input_int($_POST, 'supplier_id', 1) ?? 0;
                $invoiceNo     = input_string($_POST, 'invoice_no', 50) ?? '';
                $purchaseDate  = input_string($_POST, 'purchase_date', 20) ?? date('Y-m-d');
                $paidAmount    = input_decimal($_POST, 'paid_amount', 0.0) ?? 0.0;
                $paymentMethod = input_string($_POST, 'payment_method', 20) ?? 'cash';
                $note          = input_string($_POST, 'note', 255) ?? '';

                try {
                    $created = Purchase::create($userId, $supplierId, $draft['items'], [
                        'invoice_no'     => $invoiceNo,
                        'purchase_date'  => $purchaseDate,
                        'paid_amount'    => $paidAmount,
                        'payment_method' => $paymentMethod,
                        'note'           => $note,
                    ]);
                    $draft['items'] = [];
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

        $suppliers = Supplier::all($userId);
        $products  = Product::all($userId);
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
        $userId     = current_user_id();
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
