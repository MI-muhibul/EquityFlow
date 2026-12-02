<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Supplier.php';
require_once __DIR__ . '/../models/Purchase.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/Customer.php';
require_once __DIR__ . '/../models/Transaction.php';
require_once __DIR__ . '/../models/QuickSale.php';

$pdo = Database::getConnection();
$passed = 0;
$failed = 0;

function assertOk(bool $cond, string $msg): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$msg}\n";
    } else {
        $failed++;
        echo "[FAIL] {$msg}\n";
    }
}

$userId      = 1;
$otherUserId = 2;
$tag         = 'GROC_' . bin2hex(random_bytes(3));

$supIds  = [];
$prodIds = [];
$custIds = [];
$purIds  = [];
$saleIds = [];

try {
    // Setup product (base unit: piece) & customer
    $prodId = Product::create(
        $userId,
        $tag . '_Biscuit',
        'Snacks',
        12.00,
        9.00,
        0.00,
        10.00,
        $tag . '-SKU',
        null,
        'piece',
        20.00
    );
    $prodIds[] = $prodId;

    $custId = Customer::create($userId, $tag . '_Karim', '01711' . random_int(100000, 999999), 'Mirpur', 3000.00, date('Y-m-d'));
    $custIds[] = $custId;

    // PRIORITY 1: Supplier management
    $supId = Supplier::create($userId, $tag . '_Distributor', '01811000111', 'Chawk Bazaar, Dhaka', 'Weekly delivery');
    $supIds[] = $supId;
    $sup = Supplier::findById($supId, $userId);
    assertOk($sup !== null && $sup['name'] === $tag . '_Distributor', 'P1a. Supplier created');

    Supplier::update($supId, $userId, $tag . '_Distributor_Updated', '01811000222', 'Moulvibazar', 'Updated note');
    $supUpdated = Supplier::findById($supId, $userId);
    assertOk($supUpdated['phone'] === '01811000222', 'P1b. Supplier updated');

    // PRIORITY 2 & 3: Purchase invoice with carton->piece conversion (2 cartons * 24 = 48 pieces @ 8.50)
    $pur1 = Purchase::create($userId, $supId, [
        [
            'prod_id'           => $prodId,
            'input_qty'         => 2,
            'input_unit'        => 'carton',
            'conversion_factor' => 24,
            'unit_cost'         => 8.50,
            'batch_no'          => 'B1-' . $tag,
            'expiry_date'       => date('Y-m-d', strtotime('+180 days')),
        ],
    ], [
        'paid_amount'    => 200.00,
        'payment_method' => 'bkash',
    ]);
    $purIds[] = (int)$pur1['purchase_id'];

    assertOk(abs((float)$pur1['total_amount'] - 408.00) < 0.01, 'P2a. Purchase total = 48 * 8.50 = 408.00');
    assertOk(abs((float)$pur1['due_amount'] - 208.00) < 0.01, 'P2b. Purchase partial due = 208.00');
    assertOk($pur1['payment_status'] === 'partial', 'P2c. Purchase status is partial');
    assertOk(abs((float)Product::findById($prodId, $userId)['stock'] - 48.00) < 0.01, 'P2d. Inventory auto-updated to 48 pieces');
    assertOk(abs((float)Supplier::findById($supId, $userId)['balance'] - 208.00) < 0.01, 'P1c. Supplier outstanding balance = 208.00');

    // Partial supplier payment on invoice
    $payRes = Supplier::recordPayment($supId, $userId, 208.00, 'bank', (int)$pur1['purchase_id']);
    assertOk(abs((float)$payRes['new_balance'] - 0.00) < 0.01, 'P1d. Supplier balance cleared to 0.00');
    assertOk(Purchase::findById((int)$pur1['purchase_id'], $userId)['payment_status'] === 'paid', 'P2e. Linked purchase invoice marked paid');

    // Overpayment rejected
    $overpayBlocked = false;
    try {
        Supplier::recordPayment($supId, $userId, 50.00, 'cash');
    } catch (\InvalidArgumentException $e) {
        $overpayBlocked = true;
    }
    assertOk($overpayBlocked, 'P1e. Supplier overpayment rejected');

    // PRIORITY 3: Second batch with different purchase cost & expiry
    $pur2 = Purchase::create($userId, $supId, [
        [
            'prod_id'           => $prodId,
            'input_qty'         => 1,
            'input_unit'        => 'carton',
            'conversion_factor' => 24,
            'unit_cost'         => 9.25,
            'batch_no'          => 'B2-' . $tag,
            'expiry_date'       => date('Y-m-d', strtotime('+365 days')),
        ],
    ], ['paid_amount' => 0.00, 'payment_method' => 'cash']);
    $purIds[] = (int)$pur2['purchase_id'];

    $batches = Product::getBatches($prodId, $userId);
    assertOk(count($batches) === 2, 'P3. Multiple batches with different purchase costs tracked (count=2)');

    // PRIORITY 4 & 5: Customer payment with bank method, last payment date, due reminders, WhatsApp URL
    $txCred = Transaction::record($custId, $userId, 0.0, 'credit', 'Baki test', [['prod_id' => $prodId, 'qty' => 10.0]]);
    assertOk($txCred['success'] === true, 'P4a. Customer credit recorded');

    $txPay = Transaction::record($custId, $userId, 50.0, 'payment', 'Bank transfer', [], false, 0.0, 'bank');
    assertOk($txPay['success'] === true, 'P5a. Customer payment via bank recorded');

    $lastPayDate = Customer::getLastPaymentDate($custId, $userId);
    assertOk(!empty($lastPayDate), 'P4b. Customer last payment date returned');

    $custRow = Customer::findById($custId, $userId);
    $waUrl = Customer::buildWhatsAppReminderUrl($custRow, 'TestShop');
    assertOk(str_starts_with($waUrl, 'https://wa.me/8801711'), 'P4c. WhatsApp reminder link formatted for BD phone');

    // PRIORITY 5 & 6: Bank Quick Sale, favorites, frequent/recent, repeat last sale
    Product::toggleFavorite($prodId, $userId);
    $favProd = Product::findById($prodId, $userId);
    assertOk((int)$favProd['is_favorite'] === 1, 'P6a. Product favorite toggled ON');

    $bankSale = QuickSale::checkout($userId, [
        ['prod_id' => $prodId, 'qty' => 2.0],
    ], [
        'payment_method' => 'bank',
    ]);
    $saleIds[] = (int)$bankSale['sale_id'];
    assertOk($bankSale['payment_method'] === 'bank', 'P5b. Quick Sale supports bank payment method');

    $conv = QuickSale::getConvenienceProducts($userId);
    assertOk(!empty($conv['favorites']) && !empty($conv['frequent']) && !empty($conv['recent']), 'P6b. Favorites, frequent, and recent products surfaced');

    $lastItems = QuickSale::getLastSaleItems($userId);
    assertOk(!empty($lastItems), 'P6c. Repeat last sale items loaded');

    // Cross-tenant isolation
    assertOk(Supplier::findById($supId, $otherUserId) === null, 'Sec1. Other user cannot read supplier');
    assertOk(Purchase::findById((int)$pur1['purchase_id'], $otherUserId) === null, 'Sec2. Other user cannot read purchase');

} finally {
    if (!empty($saleIds)) {
        $inS = implode(',', array_map('intval', $saleIds));
        $pdo->exec("DELETE FROM quick_sale_items WHERE sale_id IN ({$inS})");
        $pdo->exec("DELETE FROM quick_sales WHERE sale_id IN ({$inS})");
    }
    if (!empty($purIds)) {
        $inP = implode(',', array_map('intval', $purIds));
        $pdo->exec("DELETE FROM product_batches WHERE purchase_id IN ({$inP})");
        $pdo->exec("DELETE FROM supplier_payments WHERE purchase_id IN ({$inP})");
        $pdo->exec("DELETE FROM purchase_items WHERE purchase_id IN ({$inP})");
        $pdo->exec("DELETE FROM purchases WHERE purchase_id IN ({$inP})");
    }
    if (!empty($supIds)) {
        $inSup = implode(',', array_map('intval', $supIds));
        $pdo->exec("DELETE FROM supplier_payments WHERE supplier_id IN ({$inSup})");
        $pdo->exec("DELETE FROM suppliers WHERE supplier_id IN ({$inSup})");
    }
    if (!empty($prodIds)) {
        $inPr = implode(',', array_map('intval', $prodIds));
        $pdo->exec("DELETE FROM sale_items WHERE prod_id IN ({$inPr})");
        $pdo->exec("DELETE FROM inventory_movements WHERE prod_id IN ({$inPr})");
        $pdo->exec("DELETE FROM products WHERE prod_id IN ({$inPr})");
    }
    if (!empty($custIds)) {
        $inCu = implode(',', array_map('intval', $custIds));
        $pdo->exec("DELETE FROM ledger_entries WHERE txn_id IN (SELECT txn_id FROM transactions WHERE cust_id IN ({$inCu}))");
        $pdo->exec("DELETE FROM transactions WHERE cust_id IN ({$inCu})");
        $pdo->exec("DELETE FROM customers WHERE cust_id IN ({$inCu})");
    }
}

echo "\nTotal Passed: {$passed}, Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
