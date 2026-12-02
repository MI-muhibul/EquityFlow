<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/QuickSale.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/Customer.php';
require_once __DIR__ . '/../models/Transaction.php';

$pdo = Database::getConnection();

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $msg): void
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

function assertEquals(mixed $expected, mixed $actual, string $msg): void
{
    $ok = (is_float($expected) || is_float($actual))
        ? abs((float)$expected - (float)$actual) < 0.001
        : ($expected === $actual);
    assertTrue($ok, $msg . ($ok ? '' : " (expected=" . var_export($expected, true) . ", actual=" . var_export($actual, true) . ")"));
}

// Create isolated test data inside existing user_id = 1 and user_id = 2
$userId      = 1;
$otherUserId = 2;
$tag         = 'QSTEST_' . bin2hex(random_bytes(3));

$createdProdIds = [];
$createdCustIds = [];
$createdSaleIds = [];

try {
    // Setup 2 products for user 1
    $prodRiceId = Product::create(
        $userId,
        $tag . '_Rice',
        'Grains',
        75.00,
        60.00,
        20.00,
        5.00,
        $tag . '-SKU1',
        null,
        'kg',
        5.00
    );
    $createdProdIds[] = $prodRiceId;

    $prodOilId = Product::create(
        $userId,
        $tag . '_Oil',
        'Oil',
        180.00,
        155.00,
        10.00,
        2.00,
        $tag . '-SKU2',
        null,
        'litre',
        2.00
    );
    $createdProdIds[] = $prodOilId;

    // Setup customer for user 1 (baki)
    $custId = Customer::create($userId, $tag . '_Customer', '01700' . random_int(100000, 999999), 'Dhaka', 5000.00, date('Y-m-d'));
    $createdCustIds[] = $custId;

    $custCountBefore = (int)$pdo->query("SELECT COUNT(*) FROM customers WHERE user_id = {$userId}")->fetchColumn();

    // 1. Cash sale (walk-in, no customer created, stock decreases once)
    $cashSale = QuickSale::checkout($userId, [
        ['prod_id' => $prodRiceId, 'qty' => 2.00],
        ['prod_id' => $prodOilId, 'qty' => 1.00],
    ], [
        'payment_method' => 'cash',
        'paid_amount'    => 400.00,
    ]);
    $createdSaleIds[] = (int)$cashSale['sale_id'];

    $custCountAfter = (int)$pdo->query("SELECT COUNT(*) FROM customers WHERE user_id = {$userId}")->fetchColumn();
    assertEquals($custCountBefore, $custCountAfter, '1a. Walk-in cash sale does not auto-create a customer');
    assertEquals(null, $cashSale['cust_id'], '1b. Cash sale has NULL cust_id');
    assertEquals(330.00, (float)$cashSale['total_amount'], '1c. Cash sale total_amount = 2*75 + 1*180 = 330.00');
    assertEquals(400.00, (float)$cashSale['paid_amount'], '1d. Cash sale paid_amount = 400.00');
    assertEquals(70.00, (float)$cashSale['change_amount'], '1e. Cash sale change_amount = 70.00');

    $riceAfterCash = Product::findById($prodRiceId, $userId);
    $oilAfterCash  = Product::findById($prodOilId, $userId);
    assertEquals(18.00, (float)$riceAfterCash['stock'], '1f. Rice stock deducted once (20 -> 18)');
    assertEquals(9.00, (float)$oilAfterCash['stock'], '1g. Oil stock deducted once (10 -> 9)');

    // 2. Mobile payment (bKash)
    $bkashSale = QuickSale::checkout($userId, [
        ['prod_id' => $prodOilId, 'qty' => 1.50],
    ], [
        'payment_method' => 'bkash',
    ]);
    $createdSaleIds[] = (int)$bkashSale['sale_id'];
    assertEquals('bkash', $bkashSale['payment_method'], '2a. Mobile payment method recorded as bkash');
    assertEquals(270.00, (float)$bkashSale['total_amount'], '2b. Mobile payment total = 1.5 * 180 = 270.00');
    assertEquals(0.00, (float)$bkashSale['change_amount'], '2c. Mobile payment exact change = 0.00');
    assertEquals(7.50, (float)Product::findById($prodOilId, $userId)['stock'], '2d. Partial stock 1.50 litre deducted (9.00 -> 7.50)');

    // 3. Baki sale (stock decreases ONCE, customer balance increases, ledger updated)
    $bakiSale = QuickSale::checkout($userId, [
        ['prod_id' => $prodRiceId, 'qty' => 3.00],
    ], [
        'payment_method' => 'baki',
        'cust_id'        => $custId,
    ]);
    $createdSaleIds[] = (int)$bakiSale['sale_id'];

    $riceAfterBaki = Product::findById($prodRiceId, $userId);
    $custAfterBaki = Customer::findById($custId, $userId);
    assertEquals(15.00, (float)$riceAfterBaki['stock'], '3a. Baki sale deducts stock exactly once (18 -> 15)');
    assertEquals(225.00, (float)$custAfterBaki['balance'], '3b. Baki sale increases customer balance by 225.00');
    assertTrue(!empty($bakiSale['linked_txn_id']), '3c. Baki sale links to transactions.txn_id');

    // 4. Partial stock (fractional 0.50 kg)
    $partialSale = QuickSale::checkout($userId, [
        ['prod_id' => $prodRiceId, 'qty' => 0.50],
    ], [
        'payment_method' => 'nagad',
    ]);
    $createdSaleIds[] = (int)$partialSale['sale_id'];
    assertEquals(37.50, (float)$partialSale['total_amount'], '4a. Fractional qty 0.50 * 75 = 37.50');
    assertEquals(14.50, (float)Product::findById($prodRiceId, $userId)['stock'], '4b. Fractional stock 15.00 -> 14.50');

    // 5. Insufficient stock
    $insufficientThrown = false;
    try {
        QuickSale::checkout($userId, [
            ['prod_id' => $prodRiceId, 'qty' => 999.00],
        ], ['payment_method' => 'cash']);
    } catch (\RuntimeException $e) {
        $insufficientThrown = str_contains($e->getMessage(), 'Insufficient stock');
    }
    assertTrue($insufficientThrown, '5a. Insufficient stock throws RuntimeException');
    assertEquals(14.50, (float)Product::findById($prodRiceId, $userId)['stock'], '5b. Stock unchanged after insufficient stock failure');

    // 6. Discount (valid + exceeding subtotal)
    $discSale = QuickSale::checkout($userId, [
        ['prod_id' => $prodRiceId, 'qty' => 2.00],
    ], [
        'payment_method' => 'cash',
        'discount'       => 20.00,
    ]);
    $createdSaleIds[] = (int)$discSale['sale_id'];
    assertEquals(150.00, (float)$discSale['subtotal_amount'], '6a. Subtotal = 150.00');
    assertEquals(20.00, (float)$discSale['discount_amount'], '6b. Discount = 20.00');
    assertEquals(130.00, (float)$discSale['total_amount'], '6c. Payable = 130.00');

    $excessDiscThrown = false;
    try {
        QuickSale::checkout($userId, [
            ['prod_id' => $prodRiceId, 'qty' => 1.00],
        ], [
            'payment_method' => 'cash',
            'discount'       => 100.00,
        ]);
    } catch (\InvalidArgumentException $e) {
        $excessDiscThrown = str_contains($e->getMessage(), 'Discount');
    }
    assertTrue($excessDiscThrown, '6d. Discount exceeding subtotal throws InvalidArgumentException');

    // 7. Double-click checkout (idempotency)
    $idemKey = 'IDEM_' . bin2hex(random_bytes(8));
    $stockBeforeIdem = (float)Product::findById($prodRiceId, $userId)['stock'];
    $firstSubmit = QuickSale::checkout($userId, [
        ['prod_id' => $prodRiceId, 'qty' => 1.00],
    ], [
        'payment_method'  => 'cash',
        'idempotency_key' => $idemKey,
    ]);
    $createdSaleIds[] = (int)$firstSubmit['sale_id'];

    $secondSubmit = QuickSale::checkout($userId, [
        ['prod_id' => $prodRiceId, 'qty' => 1.00],
    ], [
        'payment_method'  => 'cash',
        'idempotency_key' => $idemKey,
    ]);

    assertEquals((int)$firstSubmit['sale_id'], (int)$secondSubmit['sale_id'], '7a. Double-click returns same sale_id');
    assertTrue(!empty($secondSubmit['idempotent_replay']), '7b. Second submit marked as idempotent_replay');
    assertEquals($stockBeforeIdem - 1.00, (float)Product::findById($prodRiceId, $userId)['stock'], '7c. Stock deducted only once on double-click');

    // 8. Duplicate receipt number
    $customReceipt = 'DUP-' . bin2hex(random_bytes(4));
    $r1 = QuickSale::checkout($userId, [
        ['prod_id' => $prodRiceId, 'qty' => 1.00],
    ], [
        'payment_method' => 'cash',
        'receipt_no'     => $customReceipt,
    ]);
    $createdSaleIds[] = (int)$r1['sale_id'];

    $dupReceiptThrown = false;
    try {
        QuickSale::checkout($userId, [
            ['prod_id' => $prodRiceId, 'qty' => 1.00],
        ], [
            'payment_method' => 'cash',
            'receipt_no'     => $customReceipt,
        ]);
    } catch (\RuntimeException $e) {
        $dupReceiptThrown = str_contains($e->getMessage(), 'Duplicate receipt');
    }
    assertTrue($dupReceiptThrown, '8. Duplicate receipt number rejected');

    // 9. Voiding a sale (cash + baki)
    $stockBeforeVoid = (float)Product::findById($prodRiceId, $userId)['stock'];
    $voidedBaki = QuickSale::voidSale((int)$bakiSale['sale_id'], $userId, 'Customer cancelled order');
    assertEquals('voided', $voidedBaki['status'], '9a. Voided sale status is voided');
    assertEquals('Customer cancelled order', $voidedBaki['void_reason'], '9b. Void reason saved');
    assertEquals($stockBeforeVoid + 3.00, (float)Product::findById($prodRiceId, $userId)['stock'], '9c. Voiding restores stock once (+3.00)');
    assertEquals(0.00, (float)Customer::findById($custId, $userId)['balance'], '9d. Voiding baki sale reverses customer balance back to 0.00');

    // 10. Voiding an already voided sale
    $doubleVoidThrown = false;
    try {
        QuickSale::voidSale((int)$bakiSale['sale_id'], $userId, 'Second void attempt');
    } catch (\RuntimeException $e) {
        $doubleVoidThrown = str_contains($e->getMessage(), 'already voided');
    }
    assertTrue($doubleVoidThrown, '10a. Voiding an already voided sale throws RuntimeException');
    assertEquals($stockBeforeVoid + 3.00, (float)Product::findById($prodRiceId, $userId)['stock'], '10b. Stock not restored twice on double void');

    // 11. Another user's receipt (cross-tenant isolation)
    $otherRead = QuickSale::findById((int)$cashSale['sale_id'], $otherUserId);
    assertEquals(null, $otherRead, '11a. Another user cannot read receipt (returns null -> 404)');

    $otherVoidThrown = false;
    try {
        QuickSale::voidSale((int)$cashSale['sale_id'], $otherUserId, 'Unauthorized void');
    } catch (\RuntimeException $e) {
        $otherVoidThrown = str_contains($e->getMessage(), 'not found');
    }
    assertTrue($otherVoidThrown, '11b. Another user cannot void receipt');

} finally {
    // Clean up test records so local DB stays clean
    if (!empty($createdSaleIds)) {
        $inSales = implode(',', array_map('intval', $createdSaleIds));
        $pdo->exec("DELETE FROM quick_sale_items WHERE sale_id IN ({$inSales})");
        $pdo->exec("DELETE FROM quick_sales WHERE sale_id IN ({$inSales})");
    }
    if (!empty($createdProdIds)) {
        $inProds = implode(',', array_map('intval', $createdProdIds));
        $pdo->exec("DELETE FROM sale_items WHERE prod_id IN ({$inProds})");
        $pdo->exec("DELETE FROM inventory_movements WHERE prod_id IN ({$inProds})");
        $pdo->exec("DELETE FROM products WHERE prod_id IN ({$inProds})");
    }
    if (!empty($createdCustIds)) {
        $inCusts = implode(',', array_map('intval', $createdCustIds));
        $pdo->exec("DELETE FROM ledger_entries WHERE txn_id IN (SELECT txn_id FROM transactions WHERE cust_id IN ({$inCusts}))");
        $pdo->exec("DELETE FROM transactions WHERE cust_id IN ({$inCusts})");
        $pdo->exec("DELETE FROM customers WHERE cust_id IN ({$inCusts})");
    }
}

echo "\nTotal Passed: {$passed}, Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
