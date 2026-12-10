<?php
declare(strict_types=1);

/**
 * controllers/QuickSaleController.php
 * -----------------------------------------------------------------------------
 * Controller for Quick Sale (POS) counter, checkout, printable receipt,
 * sales history, and authorized sale voiding.
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/auth_guard.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../helpers/input.php';
require_once __DIR__ . '/../models/QuickSale.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/Customer.php';
require_once __DIR__ . '/../models/Setting.php';

class QuickSaleController
{
    public function handleRequest(): void
    {
        require_login();

        $action = input_string($_GET, 'action', 40) ?? 'index';

        switch ($action) {
            case 'search_products':
                $this->searchProducts();
                break;
            case 'checkout':
                $this->checkout();
                break;
            case 'receipt':
                $this->receipt();
                break;
            case 'history':
                $this->history();
                break;
            case 'void':
                $this->voidSale();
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

    private function &getCart(int $userId): array
    {
        if (!isset($_SESSION['pos_cart']) || !is_array($_SESSION['pos_cart'])) {
            $_SESSION['pos_cart'] = [];
        }
        if (!isset($_SESSION['pos_cart'][$userId]) || !is_array($_SESSION['pos_cart'][$userId])) {
            $_SESSION['pos_cart'][$userId] = [
                'items'          => [],
                'discount'       => '0.00',
                'payment_method' => 'cash',
                'cust_id'        => 0,
            ];
        }
        return $_SESSION['pos_cart'][$userId];
    }

    private function redirectToCounter(string $query = '', string $category = ''): void
    {
        $url = 'index.php?page=quick-sale';
        if ($query !== '') {
            $url .= '&q=' . urlencode($query);
        }
        if ($category !== '') {
            $url .= '&category=' . urlencode($category);
        }
        header('Location: ' . $url);
        exit;
    }

    /**
     * Counter page: fast product search + session cart + checkout form.
     */
    public function index(): void
    {
        $userId           = current_user_id();
        $searchQuery      = input_string($_GET, 'q', 100) ?? '';
        $selectedCategory = input_string($_GET, 'category', 100) ?? '';
        $cart             = &$this->getCart($userId);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!csrf_verify($_POST['csrf_token'] ?? null)) {
                flash_set('danger', t('error_csrf'));
                $this->redirectToCounter($searchQuery, $selectedCategory);
            }

            $cartAction   = input_string($_POST, 'cart_action', 40) ?? '';
            $postQuery    = input_string($_POST, 'q', 100) ?? $searchQuery;
            $postCategory = input_string($_POST, 'category', 100) ?? $selectedCategory;

            switch ($cartAction) {
                case 'add_item':
                    $prodId = input_int($_POST, 'prod_id', 1) ?? 0;
                    $qty    = input_decimal($_POST, 'qty', 0.01, 9999999999.99);
                    $prod   = $prodId > 0 ? Product::findById($prodId, $userId) : null;

                    if (!$prod) {
                        flash_set('danger', t('error_product_not_found'));
                    } elseif ($qty === null || $qty <= 0) {
                        flash_set('danger', t('error_invalid_number'));
                    } else {
                        $existingQty = isset($cart['items'][$prodId]) ? (float)$cart['items'][$prodId] : 0.0;
                        $newQty      = round($existingQty + $qty, 2);
                        $stock       = (float)$prod['stock'];

                        if ($newQty > $stock) {
                            flash_set('danger', sprintf(t('pos_insufficient_stock'), (string)$prod['name'], format_qty($stock)));
                        } else {
                            $cart['items'][$prodId] = $newQty;
                        }
                    }
                    $this->redirectToCounter($postQuery, $postCategory);
                    break;

                case 'update_qty':
                    $prodId = input_int($_POST, 'prod_id', 1) ?? 0;
                    $qty    = input_decimal($_POST, 'qty', 0.0) ?? 0.0;

                    if ($qty === null || $qty <= 0) {
                        unset($cart['items'][$prodId]);
                    } else {
                        $prod = $prodId > 0 ? Product::findById($prodId, $userId) : null;
                        if (!$prod) {
                            unset($cart['items'][$prodId]);
                        } elseif ($qty > (float)$prod['stock']) {
                            flash_set('danger', sprintf(t('pos_insufficient_stock'), (string)$prod['name'], format_qty((float)$prod['stock'])));
                        } else {
                            $cart['items'][$prodId] = round($qty, 2);
                        }
                    }
                    $this->redirectToCounter($postQuery, $postCategory);
                    break;

                case 'remove_item':
                    $prodId = input_int($_POST, 'prod_id', 1) ?? 0;
                    unset($cart['items'][$prodId]);
                    $this->redirectToCounter($postQuery, $postCategory);
                    break;

                case 'clear_cart':
                    $cart['items']          = [];
                    $cart['discount']       = '0.00';
                    $cart['payment_method'] = 'cash';
                    $cart['cust_id']        = 0;
                    $this->redirectToCounter($postQuery, $postCategory);
                    break;

                case 'apply_discount':
                    $disc = input_decimal($_POST, 'discount', 0.0);
                    $cart['discount']       = ($disc !== null && $disc >= 0) ? number_format($disc, 2, '.', '') : '0.00';
                    $pm                     = input_string($_POST, 'payment_method', 20) ?? $cart['payment_method'];
                    if (in_array($pm, QuickSale::PAYMENT_METHODS, true)) {
                        $cart['payment_method'] = $pm;
                    }
                    $cart['cust_id'] = input_int($_POST, 'cust_id', 0) ?? 0;
                    $this->redirectToCounter($postQuery, $postCategory);
                    break;

                case 'toggle_favorite':
                    $prodId = input_int($_POST, 'prod_id', 1) ?? 0;
                    if ($prodId > 0) {
                        Product::toggleFavorite($prodId, $userId);
                    }
                    $this->redirectToCounter($postQuery, $postCategory);
                    break;

                case 'repeat_sale':
                    $repeatSaleId = input_int($_POST, 'sale_id', 0) ?? 0;
                    $lastItems    = QuickSale::getLastSaleItems($userId, $repeatSaleId);
                    if (empty($lastItems)) {
                        flash_set('danger', t('pos_no_sales'));
                    } else {
                        $cart['items'] = [];
                        foreach ($lastItems as $li) {
                            $pid  = (int)$li['prod_id'];
                            $prod = Product::findById($pid, $userId);
                            if ($prod && (float)$prod['stock'] > 0) {
                                $qty = min((float)$li['qty'], (float)$prod['stock']);
                                if ($qty > 0) {
                                    $cart['items'][$pid] = round($qty, 2);
                                }
                            }
                        }
                        flash_set('success', t('pos_repeat_loaded'));
                    }
                    $this->redirectToCounter($postQuery, $postCategory);
                    break;
            }
        }

        $categories  = Product::allCategories($userId);
        $products    = ($searchQuery === '' && $selectedCategory === '')
            ? []
            : QuickSale::searchProducts($userId, $searchQuery, 30, $selectedCategory);
        $convenience = QuickSale::getConvenienceProducts($userId);

        // Hydrate cart items with live DB prices & stock
        $cartLines = [];
        $subtotal  = '0.00';

        foreach ($cart['items'] as $prodId => $qty) {
            $prod = Product::findById((int)$prodId, $userId);
            if (!$prod) {
                unset($cart['items'][$prodId]);
                continue;
            }
            $qtyStr    = number_format((float)$qty, 2, '.', '');
            $priceStr  = number_format((float)$prod['retail_price'], 2, '.', '');
            $lineTotal = bcadd(bcmul($qtyStr, $priceStr, 4), '0.005', 2);
            $subtotal  = bcadd($subtotal, $lineTotal, 2);

            $cartLines[] = [
                'prod_id'      => (int)$prod['prod_id'],
                'name'         => (string)$prod['name'],
                'unit'         => (string)$prod['base_unit'],
                'stock'        => (float)$prod['stock'],
                'qty'          => (float)$qtyStr,
                'retail_price' => (float)$priceStr,
                'line_total'   => (float)$lineTotal,
            ];
        }

        $discountStr = number_format((float)$cart['discount'], 2, '.', '');
        if (bccomp($discountStr, $subtotal, 2) > 0) {
            $discountStr = $subtotal;
        }
        $payableTotal = bcsub($subtotal, $discountStr, 2);

        $customers = Customer::all($userId);
        $checkoutFormId = form_id_create('quick_sale_checkout');

        $activePage = 'quick-sale';
        $pageTitle  = t('pos_title');
        require __DIR__ . '/../views/quick_sale/index.php';
    }

    /**
     * JSON endpoint for live Quick Sale product suggestions.
     */
    public function searchProducts(): void
    {
        $userId = current_user_id();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $q        = input_string($_GET, 'q', 100) ?? '';
        $category = input_string($_GET, 'category', 100) ?? '';
        $products = QuickSale::searchProducts($userId, $q, 30, $category);

        $items = array_map(static function (array $prod): array {
            $stockVal = (float)$prod['stock'];
            return [
                'prod_id'         => (int)$prod['prod_id'],
                'name'            => (string)$prod['name'],
                'sku'             => (string)($prod['sku'] ?? ''),
                'base_unit'       => (string)$prod['base_unit'],
                'unit_label'      => t('unit_' . (string)$prod['base_unit']),
                'retail_price'    => (float)$prod['retail_price'],
                'price_formatted' => format_money((float)$prod['retail_price']),
                'stock'           => $stockVal,
                'stock_formatted' => format_qty($stockVal),
                'is_favorite'     => !empty($prod['is_favorite']),
            ];
        }, $products);

        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Process Quick Sale checkout (POST only).
     */
    public function checkout(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirectToCounter();
        }

        $userId = current_user_id();

        if (!csrf_verify($_POST['csrf_token'] ?? null)) {
            flash_set('danger', t('error_csrf'));
            $this->redirectToCounter();
        }

        $idempotencyKey = input_string($_POST, 'form_id', 100) ?? '';
        $cart           = &$this->getCart($userId);

        // Handle double-click replay even if first click already cleared the cart
        if (empty($cart['items']) && $idempotencyKey !== '') {
            $existing = QuickSale::findByIdempotencyKey($userId, $idempotencyKey);
            if ($existing !== null) {
                header('Location: index.php?page=quick-sale&action=receipt&id=' . (int)$existing['sale_id']);
                exit;
            }
        }

        if (empty($cart['items'])) {
            flash_set('danger', t('pos_cart_empty'));
            $this->redirectToCounter();
        }

        $items = [];
        foreach ($cart['items'] as $prodId => $qty) {
            $items[] = [
                'prod_id' => (int)$prodId,
                'qty'     => (float)$qty,
            ];
        }

        $paymentMethod = input_string($_POST, 'payment_method', 20) ?? 'cash';
        $custId        = input_int($_POST, 'cust_id', 0) ?? 0;
        $discount      = input_decimal($_POST, 'discount', 0.0) ?? 0.0;
        $paidRaw    = input_string($_POST, 'paid_amount', 30);
        $paidAmount = null;
        if ($paidRaw === null) {
            flash_set('danger', t('error_invalid_number'));
            $this->redirectToCounter();
        } elseif ($paidRaw !== '') {
            $paidAmount = input_decimal($_POST, 'paid_amount', 0.0, 9999999999.99);
            if ($paidAmount === null) {
                flash_set('danger', t('error_invalid_number'));
                $this->redirectToCounter();
            }
        }
        $note          = input_string($_POST, 'note', 255) ?? '';

        // Consume form_id if present (still pass as idempotency_key to DB layer)
        if ($idempotencyKey !== '') {
            form_id_consume($idempotencyKey, 'quick_sale_checkout');
        }

        try {
            $sale = QuickSale::checkout($userId, $items, [
                'payment_method'  => $paymentMethod,
                'cust_id'         => $custId > 0 ? $custId : null,
                'discount'        => $discount,
                'paid_amount'     => $paidAmount,
                'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
                'note'            => $note,
            ]);

            // Clear cart on success
            $cart['items']          = [];
            $cart['discount']       = '0.00';
            $cart['payment_method'] = 'cash';
            $cart['cust_id']        = 0;

            flash_set('success', sprintf(t('pos_sale_completed'), (string)$sale['receipt_no']));
            header('Location: index.php?page=quick-sale&action=receipt&id=' . (int)$sale['sale_id']);
            exit;
        } catch (\Throwable $e) {
            error_log('EquityFlow Quick Sale Checkout Error: ' . $e->getMessage());
            flash_set('danger', t('error_operation_failed'));
            $this->redirectToCounter();
        }
    }

    /**
     * Printable receipt view for a specific sale (strictly scoped to user_id).
     */
    public function receipt(): void
    {
        $userId = current_user_id();
        $saleId = input_int($_GET, 'id', 1) ?? 0;
        if ($saleId <= 0) {
            $this->render404();
        }

        $sale = QuickSale::findById($saleId, $userId);
        if ($sale === null) {
            $this->render404();
        }

        $shopName    = Setting::get($userId, 'shop_name', APP_NAME);
        $shopPhone   = Setting::get($userId, 'shop_phone', '');
        $shopAddress = Setting::get($userId, 'shop_address', '');

        $activePage = 'quick-sale';
        $pageTitle  = t('pos_receipt_title') . ' - ' . (string)$sale['receipt_no'];
        require __DIR__ . '/../views/quick_sale/receipt.php';
    }

    /**
     * Quick Sale history list with search & filters.
     */
    public function history(): void
    {
        $userId = current_user_id();
        $page   = max(1, input_int($_GET, 'p', 1) ?? 1);
        $filters = [
            'q'              => input_string($_GET, 'q', 100) ?? '',
            'payment_method' => input_string($_GET, 'payment_method', 20) ?? '',
            'status'         => input_string($_GET, 'status', 20) ?? '',
        ];

        $result = QuickSale::paginate($userId, $filters, $page, 20);

        $activePage = 'quick-sale';
        $pageTitle  = t('pos_history_title');
        require __DIR__ . '/../views/quick_sale/history.php';
    }

    /**
     * Void a completed sale with a reason (POST only).
     */
    public function voidSale(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?page=quick-sale&action=history');
            exit;
        }

        $userId = current_user_id();
        $saleId = input_int($_POST, 'sale_id', 1) ?? 0;

        if (!csrf_verify($_POST['csrf_token'] ?? null)) {
            flash_set('danger', t('error_csrf'));
            header('Location: index.php?page=quick-sale&action=history');
            exit;
        }

        if ($saleId <= 0 || QuickSale::findById($saleId, $userId) === null) {
            $this->render404();
        }

        $reason = input_string($_POST, 'void_reason', 255) ?? '';

        try {
            $voided = QuickSale::voidSale($saleId, $userId, $reason);
            flash_set('success', sprintf(t('pos_sale_voided'), (string)$voided['receipt_no']));
        } catch (\Throwable $e) {
            error_log('EquityFlow Quick Sale Void Error: ' . $e->getMessage());
            flash_set('danger', t('error_operation_failed'));
        }

        header('Location: index.php?page=quick-sale&action=receipt&id=' . $saleId);
        exit;
    }
}
