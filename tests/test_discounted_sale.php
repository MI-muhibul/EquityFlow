<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * tests/test_discounted_sale.php
 * Verifies discounted itemized credit sale scales unit_price proportionally
 * so SUM((unit_price - unit_cost) * qty) equals billed amount minus cost.
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Customer.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/Transaction.php';

$pdo    = Database::getConnection();
$userId = 1;

// Create temporary customer & two products
$phone  = '016' . substr((string)time(), -8);
$custId = Customer::create($userId, 'QA Discount Customer', $phone, 'Dhaka', 5000.00, date('Y-m-d'));
$p1Id   = Product::create($userId, 'QA Disc Item A ' . time(), 'Grocery', 100.00, 60.00, 10.00, 2.00);
$p2Id   = Product::create($userId, 'QA Disc Item B ' . time(), 'Grocery', 50.00, 30.00, 10.00, 2.00);

// Catalog total: 1*100 + 2*50 = 200.00; Total cost: 1*60 + 2*30 = 120.00
// Billed discounted amount: 150.00 -> Expected profit: 150.00 - 120.00 = 30.00
$res = Transaction::record(
    $custId,
    $userId,
    150.00,
    'credit',
    'Discounted sale test',
    [
        ['prod_id' => $p1Id, 'qty' => 1.0],
        ['prod_id' => $p2Id, 'qty' => 2.0],
    ]
);

$txnId = (int)($res['txn_id'] ?? 0);
$stmt = $pdo->prepare('SELECT COALESCE(SUM((unit_price - unit_cost) * qty), 0) AS profit, COALESCE(SUM(unit_price * qty), 0) AS revenue FROM sale_items WHERE txn_id = ?');
$stmt->execute([$txnId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

$profit  = round((float)($row['profit'] ?? 0), 2);
$revenue = round((float)($row['revenue'] ?? 0), 2);

echo "Recorded txn_id={$txnId}, billed=150.00, stored_revenue={$revenue}, stored_profit={$profit}\n";
$ok = $res['success'] === true && $revenue === 150.00 && $profit === 30.00;
echo $ok ? "[PASS] Discounted sale profit equals billed amount minus cost (30.00).\n" : "[FAIL] Profit/revenue mismatch.\n";

// Cleanup temporary rows
if ($txnId > 0) {
    $pdo->prepare('DELETE FROM sale_items WHERE txn_id = ?')->execute([$txnId]);
    $pdo->prepare('DELETE FROM ledger_entries WHERE txn_id = ?')->execute([$txnId]);
    $pdo->prepare('DELETE FROM transactions WHERE txn_id = ?')->execute([$txnId]);
}
$pdo->prepare('DELETE FROM customers WHERE cust_id = ?')->execute([$custId]);
$pdo->prepare('DELETE FROM products WHERE prod_id IN (?, ?)')->execute([$p1Id, $p2Id]);

exit($ok ? 0 : 1);
