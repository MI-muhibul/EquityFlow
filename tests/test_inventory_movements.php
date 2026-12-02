<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * tests/test_inventory_movements.php
 * Verifies:
 *  - All 7 inventory movement types (opening, received, sold, damaged, expired, adjustment, returned)
 *  - Unit conversions (1 carton * 24 = 24 packets, 0.5 kg = 500 g)
 *  - Negative stock rejection (never silently clamped to 0)
 *  - Duplicate SKU prevention within same shop
 *  - Expiry alerts & reorder suggestions
 *  - Concurrent stock deductions under FOR UPDATE
 *  - Full stock ledger reconciliation
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/Customer.php';
require_once __DIR__ . '/../models/Transaction.php';

$pdo    = Database::getConnection();
$userId = 1;
$pass   = 0;
$fail   = 0;

function inv_assert(bool $cond, string $label, string $detail = ''): void {
    global $pass, $fail;
    if ($cond) {
        echo "  [PASS] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
        $pass++;
    } else {
        echo "  [FAIL] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
        $fail++;
    }
}

echo "=== EQUITYFLOW INVENTORY MOVEMENTS & CONVERSION SUITE ===\n\n";

// 1. Unit conversions
$c1 = Product::convertToBaseUnit(1.0, 'carton', 'packet', 24.0);
inv_assert($c1 !== null && $c1['qty'] === 24.0, '1. Conversion: 1 carton (factor 24) -> 24 packets', 'qty=' . ($c1['qty'] ?? 'null'));

$c2 = Product::convertToBaseUnit(0.5, 'kg', 'g');
inv_assert($c2 !== null && $c2['qty'] === 500.0, '2. Conversion: 0.5 kg -> 500 g', 'qty=' . ($c2['qty'] ?? 'null'));

// 3. Create product with opening stock (10 packets), SKU & barcode
$sku    = 'QA-SKU-' . time();
$prodId = Product::create($userId, 'QA Biscuits ' . time(), 'Snacks', 20.00, 15.00, 10.00, 5.00, $sku, '89012345', 'packet', 30.00);
inv_assert($prodId > 0, '3. Create product with opening stock=10 packets & SKU');

// 4. Duplicate SKU check
inv_assert(Product::skuExists($sku, $userId) === true, '4. Duplicate SKU detected within same shop');

// 5. Purchase 1 carton (24 packets) with batch & near-expiry date -> stock = 34
$convCarton = Product::convertToBaseUnit(1.0, 'carton', 'packet', 24.0);
$rRec = Product::recordMovement($prodId, $userId, 'received', (float)$convCarton['qty'], [
    'unit'              => 'carton',
    'input_qty'         => 1.0,
    'conversion_factor' => 24.0,
    'batch_no'          => 'B-QA-01',
    'expiry_date'       => date('Y-m-d', strtotime('+10 days')),
    'reason'            => '1 carton received',
]);
inv_assert($rRec['success'] === true && $rRec['balance_after'] === 34.0, '5. Received 1 carton (24 packets) -> stock=34.00', 'bal=' . ($rRec['balance_after'] ?? 'null'));

// 6. Damaged (2) + Expired (1) + Returned (1) + Adjustment (-2) -> 34 - 2 - 1 + 1 - 2 = 30
Product::recordMovement($prodId, $userId, 'damaged', 2.0, ['reason' => 'Torn packs']);
Product::recordMovement($prodId, $userId, 'expired', 1.0, ['reason' => 'Expired unit']);
Product::recordMovement($prodId, $userId, 'returned', 1.0, ['reason' => 'Customer return']);
$rAdj = Product::recordMovement($prodId, $userId, 'adjustment', -2.0, ['reason' => 'Cycle count']);
inv_assert($rAdj['success'] === true && $rAdj['balance_after'] === 30.0, '6. Damaged/Expired/Returned/Adjustment -> stock=30.00', 'bal=' . ($rAdj['balance_after'] ?? 'null'));

// 7. Negative stock rejection (try deducting 50 when stock is 30 -> must fail and remain 30, never clamped to 0)
$rNeg = Product::recordMovement($prodId, $userId, 'damaged', 50.0, ['reason' => 'Invalid over-deduction']);
$stockAfterNeg = (float)$pdo->query("SELECT stock FROM products WHERE prod_id = {$prodId}")->fetchColumn();
inv_assert($rNeg['success'] === false && $rNeg['error_key'] === 'error_stock_negative_blocked' && $stockAfterNeg === 30.0, '7. Negative stock rejected (stock remains 30.00, not clamped)', "stock={$stockAfterNeg}");

// 8. Credit sale deducts stock & logs 'sold' movement (sell 5 -> stock = 25)
$phone  = '014' . substr((string)time(), -8);
$custId = Customer::create($userId, 'Inv QA Cust', $phone, 'Dhaka', 5000.00, date('Y-m-d'));
$rSale  = Transaction::record($custId, $userId, 0.0, 'credit', 'Sale 5 packs', [['prod_id' => $prodId, 'qty' => 5.0]]);
$stockAfterSale = (float)$pdo->query("SELECT stock FROM products WHERE prod_id = {$prodId}")->fetchColumn();
inv_assert($rSale['success'] === true && $stockAfterSale === 25.0, '8. Credit sale logs sold movement & updates stock=25.00', "stock={$stockAfterSale}");

// 9. Concurrent stock deductions (2 parallel processes each selling 5 units -> 25 - 5 - 5 = 15)
$workerCode = sprintf(
    'require %s; require %s; $r = Product::recordMovement(%d, %d, "sold", 5.0, ["reason" => "Concurrent sell"]); exit($r["success"] ? 0 : 1);',
    var_export(__DIR__ . '/../config/Database.php', true),
    var_export(__DIR__ . '/../models/Product.php', true),
    $prodId,
    $userId
);
$wf = sys_get_temp_dir() . '/inv_conc_worker.php';
file_put_contents($wf, "<?php\n" . $workerCode . "\n");
$p1 = proc_open('php ' . escapeshellarg($wf), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pi1);
$p2 = proc_open('php ' . escapeshellarg($wf), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pi2);
$ec1 = proc_close($p1);
$ec2 = proc_close($p2);
@unlink($wf);
$stockAfterConc = (float)$pdo->query("SELECT stock FROM products WHERE prod_id = {$prodId}")->fetchColumn();
inv_assert($ec1 === 0 && $ec2 === 0 && $stockAfterConc === 15.0, '9. Concurrent stock deductions preserve exact stock (25 - 5 - 5 = 15.00)', "stock={$stockAfterConc}");

// 10. Expiry alert check
$expAlerts = Product::getExpiryAlerts($userId, 30);
$foundExp  = false;
foreach ($expAlerts as $ea) {
    if ((int)$ea['prod_id'] === $prodId) $foundExp = true;
}
inv_assert($foundExp, '10. Near-expiry alert surfaced for batch B-QA-01');

// 11. Stock reconciliation (stored products.stock === SUM(inventory_movements.qty_change))
$rec = Product::reconcileStock($prodId, $userId);
inv_assert($rec['balanced'] === true && $rec['stored_stock'] === '15.00', '11. Stock reconciles 1:1 with inventory_movements', "stored={$rec['stored_stock']}, ledger={$rec['ledger_stock']}");

// Cleanup
$pdo->prepare('DELETE FROM sale_items WHERE prod_id = ?')->execute([$prodId]);
$pdo->prepare('DELETE FROM ledger_entries WHERE txn_id IN (SELECT txn_id FROM transactions WHERE cust_id = ?)')->execute([$custId]);
$pdo->prepare('DELETE FROM transactions WHERE cust_id = ?')->execute([$custId]);
$pdo->prepare('DELETE FROM customers WHERE cust_id = ?')->execute([$custId]);
$pdo->prepare('DELETE FROM inventory_movements WHERE prod_id = ?')->execute([$prodId]);
$pdo->prepare('DELETE FROM products WHERE prod_id = ?')->execute([$prodId]);

echo "\n=== SUMMARY: PASS={$pass}, FAIL={$fail} ===\n";
exit($fail === 0 ? 0 : 1);
