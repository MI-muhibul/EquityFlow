<?php
declare(strict_types=1);

/**
 * controllers/TransactionController.php
 * -----------------------------------------------------------------------------
 * Controller handling:
 *   - Listing recent transactions (?page=transactions)
 *   - Showing form to record credit sale (with itemized products) or payment
 *   - Processing POST submissions with CSRF verification and PDO atomic transactions
 * -----------------------------------------------------------------------------
 * Rules:
 *   - require_login() enforced
 *   - Strictly scoped to current_user_id()
 *   - Return 404 page for any cust_id or prod_id belonging to another user
 *   - Zero JavaScript
 *   - Prepared statements only via models
 *   - All output escaped with e()
 *   - Formatted money with ৳ and 2 decimals
 *   - Language strings loaded from lang files via t()
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/auth_guard.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../helpers/input.php';
require_once __DIR__ . '/../models/Customer.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/Transaction.php';

class TransactionController
{
    /**
     * Dispatcher method called by index.php router.
     */
    public function handleRequest(): void
    {
        require_login();

        $action = isset($_GET['action']) && is_string($_GET['action']) ? trim($_GET['action']) : 'index';

        switch ($action) {
            case 'create':
                $this->create();
                break;
            case 'index':
            default:
                $this->index();
                break;
        }
    }

    /**
     * Render the styled 404 view if a customer or product does not belong to the user.
     */
    private function render404(): void
    {
        http_response_code(404);
        $activePage = '404';
        $pageTitle  = t('page_not_found');
        require __DIR__ . '/../views/404.php';
        exit;
    }

    /**
     * List transactions — with optional GET filters and pagination, scoped to user.
     */
    public function index(): void
    {
        $userId = current_user_id() ?? (int)$_SESSION['user_id'];
        release_session_lock_for_get();

        // --- Collect filter values -------------------------------------------
        $custIdFilter = input_int($_GET, 'cust_id', 0) ?? 0;

        // If filtering by specific customer, verify customer belongs to this user
        if ($custIdFilter > 0) {
            $checkCustomer = Customer::findById($custIdFilter, $userId);
            if (!$checkCustomer) {
                $this->render404();
            }
        }

        $filters = [
            'start_date' => input_string($_GET, 'start_date', 20) ?? '',
            'end_date'   => input_string($_GET, 'end_date', 20) ?? '',
            'cust_id'    => $custIdFilter,
            'type'       => input_string($_GET, 'type', 20) ?? '',
        ];

        $page = input_int($_GET, 'p', 1) ?? 1;

        $result = Transaction::paginate($userId, $filters, $page, 20);

        $transactions = $result['items'];
        $pagination   = $result;

        // Customer dropdown list for the filter form, scoped to user
        $allCustomers = Customer::all($userId);

        $pageTitle  = t('nav_transactions');
        $activePage = 'transactions';

        require __DIR__ . '/../views/layout/header.php';
        require __DIR__ . '/../views/transactions/index.php';
        require __DIR__ . '/../views/layout/footer.php';
    }

    /**
     * Display transaction creation form and handle POST submission.
     */
    public function create(): void
    {
        $userId = current_user_id() ?? (int)$_SESSION['user_id'];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // CSRF Verification
            if (!csrf_verify($_POST['csrf_token'] ?? null)) {
                flash_set('error', t('error_csrf_invalid'));
                header('Location: index.php?page=transactions&action=create');
                exit;
            }

            // Double-submit protection via one-time form_id (unconditional)
            if (!form_id_consume($_POST['form_id'] ?? null, 'txn_create')) {
                flash_set('error', t('error_duplicate_submit'));
                header('Location: index.php?page=transactions&action=create');
                exit;
            }

            // Extract and clean input parameters
            $custId       = input_int($_POST, 'cust_id', 1) ?? 0;
            $type         = input_string($_POST, 'type', 20, true) ?? '';
            $directAmount = input_decimal($_POST, 'amount', 0.0, 9999999999.99) ?? 0.0;
            $discountRaw  = $_POST['discount'] ?? '';
            $discount     = ($discountRaw === '' || $discountRaw === null)
                ? 0.0
                : input_decimal($_POST, 'discount', 0.0, 9999999999.99);
            $note         = input_string($_POST, 'note', 255);

            if ($discount === null) {
                flash_set('error', t('error_discount_invalid'));
                header('Location: index.php?page=transactions&action=create' . ($custId > 0 ? '&cust_id=' . $custId : ''));
                exit;
            }

            // Verify customer belongs to the logged-in user; return 404 if not
            $customer = Customer::findById($custId, $userId);
            if (!$customer) {
                $this->render404();
            }

            // Extract and verify items if submitted for credit sale
            $items = [];
            if ($type === 'credit' && isset($_POST['items']) && is_array($_POST['items'])) {
                foreach ($_POST['items'] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $prodId = input_int($row, 'prod_id', 1) ?? 0;
                    $qty    = input_decimal($row, 'qty', 0.01, 9999999999.99) ?? 0.0;
                    if ($prodId > 0 && $qty > 0.0) {
                        // Verify product belongs to this user; return 404 if from another user
                        $product = Product::findById($prodId, $userId);
                        if (!$product) {
                            $this->render404();
                        }
                        $items[] = [
                            'prod_id' => $prodId,
                            'qty'     => $qty,
                        ];
                    }
                }
            }

            $paymentMethod = input_string($_POST, 'payment_method', 20) ?? '';

            // Execute transactional recording in model scoped to userId
            try {
                $result = Transaction::record($custId, $userId, $directAmount, $type, $note, $items, false, $discount, $paymentMethod);
            } catch (\Throwable $e) {
                error_log('EquityFlow Transaction Error: ' . $e->getMessage());
                flash_set('error', t('error_db_error'));
                header('Location: index.php?page=transactions&action=create' . ($custId > 0 ? '&cust_id=' . $custId : ''));
                exit;
            }

            if (!$result['success']) {
                if ($result['error_key'] === 'error_customer_not_found' || $result['error_key'] === 'error_product_not_found') {
                    $this->render404();
                }

                $errorMsg = t($result['error_key'] ?? 'error_db_error');

                // Replace placeholders if any
                if (!empty($result['error_params'])) {
                    foreach ($result['error_params'] as $k => $v) {
                        $errorMsg = str_replace($k, $v, $errorMsg);
                    }
                }

                flash_set('error', $errorMsg);
                header('Location: index.php?page=transactions&action=create' . ($custId > 0 ? '&cust_id=' . $custId : ''));
                exit;
            }

            flash_set('success', t('msg_txn_recorded'));
            header('Location: index.php?page=transactions');
            exit;
        }

        // GET request: show form with customer and product lists scoped to this user
        $preselectCustId = input_int($_GET, 'cust_id', 0) ?? 0;
        if ($preselectCustId > 0) {
            $customer = Customer::findById($preselectCustId, $userId);
            if (!$customer) {
                $this->render404();
            }
        }

        $formId = form_id_create('txn_create');
        release_session_lock_for_get();
        $customers  = Customer::all($userId);
        $products   = Product::all($userId);
        $pageTitle  = t('txn_new_title');
        $activePage = 'transactions';

        require __DIR__ . '/../views/layout/header.php';
        require __DIR__ . '/../views/transactions/create.php';
        require __DIR__ . '/../views/layout/footer.php';
    }
}
