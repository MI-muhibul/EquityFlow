<?php
declare(strict_types=1);

/**
 * controllers/ProductController.php
 * -----------------------------------------------------------------------------
 * Controller handling inventory and product catalog:
 *   - List products (?page=inventory or ?page=products)
 *   - Add product (?page=inventory&action=create)
 *   - Edit product (?page=inventory&action=edit&id=X)
 *   - Adjust / Update stock (?page=inventory&action=stock&id=X)
 *   - Product detail analytics (?page=inventory&action=detail&id=X)
 * -----------------------------------------------------------------------------
 * Rules:
 *   - require_login() enforced
 *   - All reads & writes strictly scoped to current_user_id()
 *   - 404 rendered for any ID that does not belong to the logged-in user
 *   - Zero JavaScript
 *   - Prepared statements only via model
 *   - CSRF protection on every POST submission
 *   - htmlspecialchars on all output via e()
 *   - Money formatted as ৳ with 2 decimals
 *   - Non-negative validation for prices and stock
 *   - Product name uniqueness validated per user
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/auth_guard.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../helpers/input.php';
require_once __DIR__ . '/../models/Product.php';

class ProductController
{
    /**
     * Dispatcher method called by index.php router.
     */
    public function handleRequest(): void
    {
        require_login();

        $action = isset($_GET['action']) && is_string($_GET['action']) ? trim($_GET['action']) : 'index';

        switch ($action) {
            case 'view':
            case 'detail':
                $this->detail();
                break;
            case 'create':
                $this->create();
                break;
            case 'edit':
                $this->edit();
                break;
            case 'stock':
                $this->stock();
                break;
            case 'index':
            default:
                $this->index();
                break;
        }
    }

    /**
     * Render the styled 404 view if a resource does not belong to the user.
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
     * List products — with optional GET filters and pagination, scoped to user.
     */
    public function index(): void
    {
        $userId = current_user_id() ?? (int)$_SESSION['user_id'];
        release_session_lock_for_get();

        // --- Collect filter values -------------------------------------------
        $filters = [
            'name'     => input_string($_GET, 'name', 150) ?? '',
            'category' => input_string($_GET, 'category', 100) ?? '',
            'status'   => input_string($_GET, 'status', 30) ?? '',
        ];

        $page = input_int($_GET, 'p', 1) ?? 1;

        $valuation  = Product::getInventoryValuation($userId);
        $result     = Product::paginate($userId, $filters, $page, 20, $valuation['total_skus']);

        $products   = $result['items'];
        $pagination = $result;

        // Category list for the filter dropdown scoped to current user
        $allCategories = Product::allCategories($userId);
        $expiryAlerts  = Product::getExpiryAlerts($userId, 30);
        $stockAlerts   = Product::getStockAlerts($userId);

        $pageTitle  = t('product_title');
        $activePage = 'inventory';

        require __DIR__ . '/../views/layout/header.php';
        require __DIR__ . '/../views/products/index.php';
        require __DIR__ . '/../views/layout/footer.php';
    }

    /**
     * Product detail page with unit profit, margin %, loss warning, and sales profit sparkline trend.
     */
    public function detail(): void
    {
        $userId = current_user_id() ?? (int)$_SESSION['user_id'];
        release_session_lock_for_get();
        $id     = (int)($_GET['id'] ?? 0);
        $product = Product::findById($id, $userId);

        // Return 404 if product does not exist or belongs to another user
        if (!$product) {
            $this->render404();
        }

        require_once __DIR__ . '/../helpers/sparkline.php';

        $saleHistory = Product::getSaleProfitHistory($id, $userId);
        $movements   = Product::getMovements($id, $userId, 50);
        $reconcile   = Product::reconcileStock($id, $userId);

        // Extract trend values: total profit per sale item
        $profitTrendPoints = [];
        foreach ($saleHistory as $item) {
            $profitTrendPoints[] = (float)$item['total_profit'];
        }

        $pageTitle  = $product['name'] . ' — ' . t('product_detail_title');
        $activePage = 'inventory';

        require __DIR__ . '/../views/layout/header.php';
        require __DIR__ . '/../views/products/detail.php';
        require __DIR__ . '/../views/layout/footer.php';
    }

    /**
     * Add a new product to inventory scoped to current user.
     */
    public function create(): void
    {
        $userId = current_user_id() ?? (int)$_SESSION['user_id'];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // CSRF Token Check
            if (!csrf_verify($_POST['csrf_token'] ?? '')) {
                flash_set('error', t('error_csrf_invalid'));
                header('Location: index.php?page=inventory&action=create');
                exit;
            }

            $name            = input_string($_POST, 'name', 150, true);
            $sku             = input_string($_POST, 'sku', 64) ?? '';
            $barcode         = input_string($_POST, 'barcode', 64) ?? '';
            $categorySelect  = input_string($_POST, 'category', 100) ?? '';
            $otherCategory   = input_string($_POST, 'other_category', 100) ?? '';
            $baseUnit        = input_string($_POST, 'base_unit', 20) ?? 'piece';

            // If "others" is chosen, use the written category
            if ($categorySelect === 'others' || $categorySelect === 'Other') {
                $category = $otherCategory;
            } else {
                $category = $categorySelect;
            }

            $retailPrice  = input_decimal($_POST, 'retail_price', 0.0, 9999999999.99);
            $costPrice    = input_decimal($_POST, 'cost_price', 0.0, 9999999999.99);
            $stock        = input_decimal($_POST, 'stock', 0.0, 9999999999.99);
            $minStock     = input_decimal($_POST, 'min_stock', 0.0, 9999999999.99);
            $reorderLevel = input_decimal($_POST, 'reorder_level', 0.0, 9999999999.99) ?? 10.0;

            $errors = [];
            if ($name === null) {
                $errors[] = t('error_required_field');
            }
            if ($category === '') {
                $errors[] = t('error_required_field');
            }
            if ($retailPrice === null || $costPrice === null || $stock === null || $minStock === null) {
                $errors[] = t('error_invalid_number');
            }
            if ($name !== null && Product::nameExists($name, $userId)) {
                $errors[] = t('error_product_exists');
            }
            if ($sku !== '' && Product::skuExists($sku, $userId)) {
                $errors[] = t('error_sku_exists');
            }

            if (!empty($errors)) {
                foreach ($errors as $e) {
                    flash_set('error', $e);
                }
                header('Location: index.php?page=inventory&action=create');
                exit;
            }

            try {
                Product::create($userId, $name, $category, $retailPrice, $costPrice, $stock, $minStock, $sku, $barcode, $baseUnit, $reorderLevel);
                flash_set('success', t('msg_product_added'));
                header('Location: index.php?page=inventory');
            } catch (PDOException $e) {
                error_log('EquityFlow Product Create Error: ' . $e->getMessage());
                flash_set('error', t('error_db_error'));
                header('Location: index.php?page=inventory&action=create');
            }
            exit;
        }

        $pageTitle  = t('product_add_title');
        $activePage = 'inventory';

        require __DIR__ . '/../views/layout/header.php';
        require __DIR__ . '/../views/products/add.php';
        require __DIR__ . '/../views/layout/footer.php';
    }

    /**
     * Edit existing product information, verifying ownership.
     */
    public function edit(): void
    {
        $userId = current_user_id() ?? (int)$_SESSION['user_id'];
        $id     = (int)($_GET['id'] ?? 0);
        $product = Product::findById($id, $userId);

        // Return 404 if product does not exist or belongs to another user
        if (!$product) {
            $this->render404();
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // CSRF Token Check
            if (!csrf_verify($_POST['csrf_token'] ?? '')) {
                flash_set('error', t('error_csrf_invalid'));
                header("Location: index.php?page=inventory&action=edit&id={$id}");
                exit;
            }

            $name            = input_string($_POST, 'name', 150, true);
            $sku             = input_string($_POST, 'sku', 64) ?? '';
            $barcode         = input_string($_POST, 'barcode', 64) ?? '';
            $categorySelect  = input_string($_POST, 'category', 100) ?? '';
            $otherCategory   = input_string($_POST, 'other_category', 100) ?? '';
            $baseUnit        = input_string($_POST, 'base_unit', 20) ?? ($product['base_unit'] ?? 'piece');

            // If "others" is chosen, use the written category
            if ($categorySelect === 'others' || $categorySelect === 'Other') {
                $category = $otherCategory;
            } else {
                $category = $categorySelect;
            }

            $retailPrice  = input_decimal($_POST, 'retail_price', 0.0, 9999999999.99);
            $costPrice    = input_decimal($_POST, 'cost_price', 0.0, 9999999999.99);
            $stock        = input_decimal($_POST, 'stock', 0.0, 9999999999.99);
            $minStock     = input_decimal($_POST, 'min_stock', 0.0, 9999999999.99);
            $reorderLevel = input_decimal($_POST, 'reorder_level', 0.0, 9999999999.99) ?? (float)($product['reorder_level'] ?? 10.0);

            $errors = [];
            if ($name === null) {
                $errors[] = t('error_required_field');
            }
            if ($category === '') {
                $errors[] = t('error_required_field');
            }
            if ($retailPrice === null || $costPrice === null || $stock === null || $minStock === null) {
                $errors[] = t('error_invalid_number');
            }
            if ($name !== null && Product::nameExists($name, $userId, $id)) {
                $errors[] = t('error_product_exists');
            }
            if ($sku !== '' && Product::skuExists($sku, $userId, $id)) {
                $errors[] = t('error_sku_exists');
            }

            if (!empty($errors)) {
                foreach ($errors as $e) {
                    flash_set('error', $e);
                }
                header("Location: index.php?page=inventory&action=edit&id={$id}");
                exit;
            }

            try {
                Product::update($id, $userId, $name, $category, $retailPrice, $costPrice, $stock, $minStock, $sku, $barcode, $baseUnit, $reorderLevel);
                flash_set('success', t('msg_product_updated'));
                header('Location: index.php?page=inventory');
            } catch (PDOException $e) {
                error_log('EquityFlow Product Update Error: ' . $e->getMessage());
                flash_set('error', t('error_db_error'));
                header("Location: index.php?page=inventory&action=edit&id={$id}");
            }
            exit;
        }

        $pageTitle  = t('product_edit_title') . ' — ' . $product['name'];
        $activePage = 'inventory';

        require __DIR__ . '/../views/layout/header.php';
        require __DIR__ . '/../views/products/edit.php';
        require __DIR__ . '/../views/layout/footer.php';
    }

    /**
     * Dedicated stock adjustment page (restock, set, or deduct).
     */
    public function stock(): void
    {
        $userId = current_user_id() ?? (int)$_SESSION['user_id'];
        $id     = (int)($_GET['id'] ?? 0);
        $product = Product::findById($id, $userId);

        // Return 404 if product does not exist or belongs to another user
        if (!$product) {
            $this->render404();
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!csrf_verify($_POST['csrf_token'] ?? '')) {
                flash_set('error', t('error_csrf_invalid'));
                header("Location: index.php?page=inventory&action=stock&id={$id}");
                exit;
            }

            $action        = input_string($_POST, 'stock_action', 20) ?? 'set';
            $quantity      = input_decimal($_POST, 'quantity', 0.0, 9999999999.99);
            $purchaseUnit  = input_string($_POST, 'purchase_unit', 20) ?? ($product['base_unit'] ?? 'piece');
            $convFactorRaw = input_string($_POST, 'conversion_factor', 30);
            $convFactor    = ($convFactorRaw === '')
                ? 1.0
                : input_decimal($_POST, 'conversion_factor', 0.0001, 100000.0, 4);
            $batchNo       = input_string($_POST, 'batch_no', 64);
            $expiryDate    = input_string($_POST, 'expiry_date', 20);
            $reason        = input_string($_POST, 'reason', 255);
            $allowNegative = !empty($_POST['allow_negative']);

            if ($quantity === null || $convFactor === null) {
                flash_set('error', t('error_invalid_number'));
                header("Location: index.php?page=inventory&action=stock&id={$id}");
                exit;
            }

            $baseUnit = (string)($product['base_unit'] ?? 'piece');
            $conv     = Product::convertToBaseUnit($quantity, $purchaseUnit, $baseUnit, $convFactor);
            if ($conv === null) {
                flash_set('error', t('error_invalid_number'));
                header("Location: index.php?page=inventory&action=stock&id={$id}");
                exit;
            }

            $convertedQty = $conv['qty'];
            $usedFactor   = $conv['factor'];

            $movementMap = [
                'add'      => 'received',
                'received' => 'received',
                'subtract' => 'adjustment',
                'damaged'  => 'damaged',
                'expired'  => 'expired',
                'returned' => 'returned',
                'set'      => 'adjustment',
            ];
            $movementType = $movementMap[$action] ?? 'adjustment';
            $qtyForMove   = ($action === 'subtract') ? -$convertedQty : $convertedQty;

            $meta = [
                'mode'              => $action === 'set' ? 'set' : 'delta',
                'allow_negative'    => $allowNegative,
                'unit'              => $purchaseUnit,
                'input_qty'         => $quantity,
                'conversion_factor' => $usedFactor,
                'batch_no'          => $batchNo,
                'expiry_date'       => ($expiryDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiryDate)) ? $expiryDate : null,
                'reason'            => $reason ?: ('Stock ' . $action),
            ];

            try {
                $res = Product::recordMovement($id, $userId, $movementType, $qtyForMove, $meta);
                if (!$res['success']) {
                    flash_set('error', t($res['error_key'] ?? 'error_db_error'));
                    header("Location: index.php?page=inventory&action=stock&id={$id}");
                    exit;
                }
                flash_set('success', t('msg_stock_updated'));
                header('Location: index.php?page=inventory');
            } catch (PDOException $e) {
                error_log('EquityFlow Product Stock Error: ' . $e->getMessage());
                flash_set('error', t('error_db_error'));
                header("Location: index.php?page=inventory&action=stock&id={$id}");
            }
            exit;
        }

        $pageTitle  = t('product_stock_title') . ' — ' . $product['name'];
        $activePage = 'inventory';

        require __DIR__ . '/../views/layout/header.php';
        require __DIR__ . '/../views/products/stock.php';
        require __DIR__ . '/../views/layout/footer.php';
    }
}
