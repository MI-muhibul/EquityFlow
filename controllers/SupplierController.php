<?php
declare(strict_types=1);

/**
 * controllers/SupplierController.php
 * -----------------------------------------------------------------------------
 * Controller for Supplier management: list, create, edit, profile (with
 * purchase & payment history), and recording partial/full supplier payments.
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/auth_guard.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../helpers/input.php';
require_once __DIR__ . '/../models/Supplier.php';
require_once __DIR__ . '/../models/Product.php';

class SupplierController
{
    public function handleRequest(): void
    {
        require_login();
        $action = input_string($_GET, 'action', 40) ?? 'index';

        switch ($action) {
            case 'create':
                $this->create();
                break;
            case 'edit':
                $this->edit();
                break;
            case 'view':
                $this->view();
                break;
            case 'pay':
                $this->pay();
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

    public function index(): void
    {
        $userId         = current_user_id();
        $draft          = $_SESSION['purchase_draft'][$userId] ?? ['items' => []];
        $purchaseFormId = form_id_create('purchase_save');
        release_session_lock_for_get();

        $page   = max(1, input_int($_GET, 'p', 1) ?? 1);
        $filters = [
            'q'        => input_string($_GET, 'q', 100) ?? '',
            'with_due' => (input_int($_GET, 'with_due', 0) ?? 0) === 1,
        ];

        $result     = Supplier::paginate($userId, $filters, $page, 20);
        $draftTotal = 0.0;
        foreach ($draft['items'] as $it) {
            $draftTotal = round($draftTotal + (float)$it['line_total'], 2);
        }
        $activePage = 'suppliers';
        $pageTitle  = t('sup_title');
        require __DIR__ . '/../views/suppliers/index.php';
    }

    public function create(): void
    {
        $userId = current_user_id();
        $supplier = ['name' => '', 'phone' => '', 'address' => '', 'notes' => ''];
        $isEdit = false;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!csrf_verify($_POST['csrf_token'] ?? null)) {
                flash_set('danger', t('error_csrf'));
                header('Location: index.php?page=suppliers');
                exit;
            }

            $name    = input_string($_POST, 'name', 120) ?? '';
            $phone   = input_string($_POST, 'phone', 30) ?? '';
            $address = input_string($_POST, 'address', 255) ?? '';
            $notes   = input_string($_POST, 'notes', 255) ?? '';

            try {
                $newId = Supplier::create($userId, $name, $phone, $address, $notes);
                flash_set('success', t('sup_created'));
                header('Location: index.php?page=suppliers&action=view&id=' . $newId);
                exit;
            } catch (\Throwable $e) {
                error_log('EquityFlow Supplier Create Error: ' . $e->getMessage());
                flash_set('danger', t('error_operation_failed'));
                $supplier = compact('name', 'phone', 'address', 'notes');
            }
        }

        $activePage = 'suppliers';
        $pageTitle  = t('sup_add');
        require __DIR__ . '/../views/suppliers/form.php';
    }

    public function edit(): void
    {
        $userId     = current_user_id();
        $supplierId = input_int($_GET, 'id', 1) ?? 0;
        $supplier   = $supplierId > 0 ? Supplier::findById($supplierId, $userId) : null;
        if (!$supplier) {
            $this->render404();
        }
        $isEdit = true;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!csrf_verify($_POST['csrf_token'] ?? null)) {
                flash_set('danger', t('error_csrf'));
                header('Location: index.php?page=suppliers&action=view&id=' . $supplierId);
                exit;
            }

            $name    = input_string($_POST, 'name', 120) ?? '';
            $phone   = input_string($_POST, 'phone', 30) ?? '';
            $address = input_string($_POST, 'address', 255) ?? '';
            $notes   = input_string($_POST, 'notes', 255) ?? '';

            try {
                Supplier::update($supplierId, $userId, $name, $phone, $address, $notes);
                flash_set('success', t('sup_updated'));
                header('Location: index.php?page=suppliers&action=view&id=' . $supplierId);
                exit;
            } catch (\Throwable $e) {
                error_log('EquityFlow Supplier Update Error: ' . $e->getMessage());
                flash_set('danger', t('error_operation_failed'));
            }
        }

        $activePage = 'suppliers';
        $pageTitle  = t('sup_edit');
        require __DIR__ . '/../views/suppliers/form.php';
    }

    public function view(): void
    {
        $userId    = current_user_id();
        $payFormId = form_id_create('supplier_pay');
        release_session_lock_for_get();
        $supplierId = input_int($_GET, 'id', 1) ?? 0;
        $supplier   = $supplierId > 0 ? Supplier::findById($supplierId, $userId) : null;
        if (!$supplier) {
            $this->render404();
        }

        $purchases = Supplier::getPurchaseHistory($supplierId, $userId, 50);
        $payments  = Supplier::getPaymentHistory($supplierId, $userId, 50);

        $activePage = 'suppliers';
        $pageTitle  = (string)$supplier['name'];
        require __DIR__ . '/../views/suppliers/view.php';
    }

    public function pay(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?page=suppliers');
            exit;
        }

        $userId     = current_user_id();
        $supplierId = input_int($_POST, 'supplier_id', 1) ?? 0;

        if (!csrf_verify($_POST['csrf_token'] ?? null)) {
            flash_set('danger', t('error_csrf'));
            header('Location: index.php?page=suppliers&action=view&id=' . $supplierId);
            exit;
        }

        if (!form_id_consume($_POST['form_id'] ?? null, 'supplier_pay')) {
            flash_set('danger', t('error_duplicate_submit'));
            header('Location: index.php?page=suppliers&action=view&id=' . $supplierId);
            exit;
        }

        if ($supplierId <= 0 || !Supplier::findById($supplierId, $userId)) {
            $this->render404();
        }

        $amount        = input_decimal($_POST, 'amount', 0.01, 9999999999.99) ?? 0.0;
        $paymentMethod = input_string($_POST, 'payment_method', 20) ?? 'cash';
        $purchaseId    = input_int($_POST, 'purchase_id', 0) ?? 0;
        $paymentDate   = input_string($_POST, 'payment_date', 20) ?? date('Y-m-d');
        $note          = input_string($_POST, 'note', 255) ?? '';

        try {
            Supplier::recordPayment(
                $supplierId,
                $userId,
                $amount,
                $paymentMethod,
                $purchaseId > 0 ? $purchaseId : null,
                $paymentDate,
                $note
            );
            flash_set('success', t('sup_payment_recorded'));
        } catch (\Throwable $e) {
            error_log('EquityFlow Supplier Payment Error: ' . $e->getMessage());
            flash_set('danger', t('error_operation_failed'));
        }

        header('Location: index.php?page=suppliers&action=view&id=' . $supplierId);
        exit;
    }
}
