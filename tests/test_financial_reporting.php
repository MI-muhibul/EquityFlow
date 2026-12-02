<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('Asia/Dhaka');

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/Customer.php';
require_once __DIR__ . '/../models/QuickSale.php';
require_once __DIR__ . '/../models/Transaction.php';
require_once __DIR__ . '/../models/Expense.php';
require_once __DIR__ . '/../models/CashBook.php';
require_once __DIR__ . '/../models/Report.php';

$pdo = Database::getConnection();
$passed = 0;
$failed = 0;

function assertEq(float|string|int|bool $expected, float|string|int|bool $actual, string $msg): void
{
    global $passed, $failed;
    $ok = (is_float($expected) || is_float($actual))
        ? abs((float)$expected - (float)$actual) < 0.01
        : ($expected === $actual);
    if ($ok) {
        $passed++;
        echo "[PASS] {$msg}\n";
    } else {
        $failed++;
        echo "[FAIL] {$msg} (expected=" . var_export($expected, true) . ", actual=" . var_export($actual, true) . ")\n";
    }
}

// Create a dedicated isolated test user so existing user_id=1 data cannot skew exact totals
$tag = 'FIN_' . bin2hex(random_bytes(3));
$stmtUser = $pdo->prepare(
    'INSERT INTO users (name, email, password_hash, shop_name) VALUES (:n, :e, :p, :s)'
);
$stmtUser->execute([
    ':n' => $tag . ' Owner',
    ':e' => strtolower($tag) . '@test.local',
    ':p' => password_hash('Secret123!', PASSWORD_DEFAULT),
    ':s' => $tag . ' Shop',
]);
$testUserId = (int)$pdo->lastInsertId();

try {
    $today = Expense::todayDhaka();

    // Product: retail 100.00, cost 70.00, stock 50
    $prodId = Product::create($testUserId, $tag . '_চাল (Rice)', 'Grains', 100.00, 70.00, 50.00, 5.00, $tag . '-R', null, 'kg', 10.00);
    // Slow-moving product with 0 sales
    Product::create($testUserId, $tag . '_Spice', 'Spices', 50.00, 30.00, 20.00, 2.00, $tag . '-S', null, 'packet', 5.00);

    $custId = Customer::create($testUserId, $tag . '_Cust', '01722' . random_int(100000, 999999), 'Dhaka', 5000.00, $today);

    // 1. Opening Cash = 1000.00
    CashBook::setOpeningCash($testUserId, $today, 1000.00, 'Morning drawer');

    // 2. Cash sale: 2 units @ 100 - 10 discount = 190.00 (COGS = 140)
    QuickSale::checkout($testUserId, [['prod_id' => $prodId, 'qty' => 2]], ['payment_method' => 'cash', 'discount' => 10.00]);

    // 3. bKash sale: 1 unit @ 100 = 100.00 (COGS = 70)
    QuickSale::checkout($testUserId, [['prod_id' => $prodId, 'qty' => 1]], ['payment_method' => 'bkash']);

    // 4. Nagad sale: 1 unit @ 100 = 100.00 (COGS = 70)
    QuickSale::checkout($testUserId, [['prod_id' => $prodId, 'qty' => 1]], ['payment_method' => 'nagad']);

    // 5. Baki sale: 3 units @ 100 = 300.00 (COGS = 210)
    QuickSale::checkout($testUserId, [['prod_id' => $prodId, 'qty' => 3]], ['payment_method' => 'baki', 'cust_id' => $custId]);

    // 6. Voided cash sale: 1 unit @ 100 (Returns = 100, COGS excluded)
    $voidedSale = QuickSale::checkout($testUserId, [['prod_id' => $prodId, 'qty' => 1]], ['payment_method' => 'cash']);
    QuickSale::voidSale((int)$voidedSale['sale_id'], $testUserId, 'Damaged packet');

    // 7. Customer payments (Joma): 150 Cash, 50 bKash
    Transaction::record($custId, $testUserId, 150.00, 'payment', 'Cash joma', [], false, 0.0, 'cash');
    Transaction::record($custId, $testUserId, 50.00, 'payment', 'bKash joma', [], false, 0.0, 'bkash');

    // 8. Operating Expenses: Rent (cash) = 120, Electricity (bkash) = 80
    Expense::create($testUserId, 'rent', 120.00, $today, 'Shop rent', 'cash');
    Expense::create($testUserId, 'electricity', 80.00, $today, 'DESCO bill', 'bkash');

    // 9. Cash Book entries: Refund = 25, Withdrawal = 50
    CashBook::recordEntry($testUserId, $today, 'refund', 25.00, 'Cash refund');
    CashBook::recordEntry($testUserId, $today, 'withdrawal', 50.00, 'Owner drawing');

    // Verify Financial Statement against manual calculation
    $stmt = Report::getFinancialStatement($testUserId, $today, $today);
    assertEq(800.00, $stmt['revenue'], 'Revenue = 200+100+100+300+100 = 800.00');
    assertEq(490.00, $stmt['cogs'], 'COGS = 140+70+70+210 = 490.00');
    assertEq(10.00, $stmt['discounts'], 'Discounts = 10.00');
    assertEq(125.00, $stmt['returns'], 'Returns = 100 (void) + 25 (refund) = 125.00');
    assertEq(175.00, $stmt['gross_profit'], 'Gross Profit = 800 - 490 - 10 - 125 = 175.00');
    assertEq(200.00, $stmt['operating_expenses'], 'Operating Expenses = 120 + 80 = 200.00');
    assertEq(-25.00, $stmt['net_profit'], 'Net Profit = 175 - 200 = -25.00');

    // Verify Collections & Balances (strictly separate from profit, no baki double counting)
    assertEq(340.00, $stmt['cash_received'], 'Cash Received = 190 + 150 = 340.00');
    assertEq(150.00, $stmt['bkash_received'], 'bKash Received = 100 + 50 = 150.00');
    assertEq(100.00, $stmt['nagad_received'], 'Nagad Received = 100.00');
    assertEq(300.00, $stmt['credit_sales_baki'], 'Credit Sales (Baki) = 300.00');
    assertEq(200.00, $stmt['customer_joma'], 'Customer Joma = 150 + 50 = 200.00');
    assertEq(100.00, $stmt['total_outstanding'], 'Outstanding = 300 - 200 = 100.00');

    // Verify Physical Cash Book (excludes bKash, Nagad, Baki, and bKash expense!)
    $cb = CashBook::getDailySummary($testUserId, $today);
    assertEq(1000.00, $cb['opening_cash'], 'CashBook Opening = 1000.00');
    assertEq(190.00, $cb['cash_sales'], 'CashBook Cash Sales = 190.00 (excludes bKash/Nagad/Baki)');
    assertEq(150.00, $cb['cash_customer_payments'], 'CashBook Cash Joma = 150.00 (excludes bKash joma)');
    assertEq(120.00, $cb['cash_expenses'], 'CashBook Cash Expenses = 120.00 (excludes bKash electricity)');
    assertEq(25.00, $cb['refunds'], 'CashBook Refunds = 25.00');
    assertEq(50.00, $cb['cash_withdrawals'], 'CashBook Withdrawals = 50.00');
    assertEq(1145.00, $cb['closing_cash'], 'CashBook Closing = 1000+190+150-120-25-50 = 1145.00');

    // Verify Best-Selling & Slow-Moving Products & Expense Breakdown & CSV UTF-8 BOM
    $perf = Report::getProductPerformance($testUserId, $today, $today);
    assertEq($tag . '_চাল (Rice)', $perf['best_selling'][0]['name'] ?? '', 'Best-selling product identified');
    assertEq($tag . '_Spice', $perf['slow_moving'][0]['name'] ?? '', 'Slow-moving product identified');

    $expBrk = Expense::getBreakdown($testUserId, $today, $today);
    assertEq(2, count($expBrk), 'Expense breakdown has 2 categories');

    $csv = Report::exportFinancialCsv($testUserId, 'daily', $today);
    assertEq(true, str_starts_with($csv, "\xEF\xBB\xBF"), 'CSV export starts with UTF-8 BOM for Bangla');
    assertEq(true, str_contains($csv, $tag . '_চাল (Rice)'), 'CSV contains Bangla product name intact');

    // Verify Asia/Dhaka weekly & monthly period resolution
    $wk = Report::resolveDhakaPeriod('weekly', '2026-12-03');
    assertEq('2026-11-30', $wk['start_date'], 'Weekly start resolves to Monday');
    assertEq('2026-12-06', $wk['end_date'], 'Weekly end resolves to Sunday');

} finally {
    // Cascade delete the isolated test user (cleans all child rows)
    $pdo->prepare('DELETE FROM quick_sale_items WHERE sale_id IN (SELECT sale_id FROM quick_sales WHERE user_id = :uid)')->execute([':uid' => $testUserId]);
    $pdo->prepare('DELETE FROM quick_sales WHERE user_id = :uid')->execute([':uid' => $testUserId]);
    $pdo->prepare('DELETE FROM sale_items WHERE txn_id IN (SELECT t.txn_id FROM transactions t JOIN customers c ON t.cust_id = c.cust_id WHERE c.user_id = :uid)')->execute([':uid' => $testUserId]);
    $pdo->prepare('DELETE FROM ledger_entries WHERE txn_id IN (SELECT t.txn_id FROM transactions t JOIN customers c ON t.cust_id = c.cust_id WHERE c.user_id = :uid)')->execute([':uid' => $testUserId]);
    $pdo->prepare('DELETE FROM transactions WHERE cust_id IN (SELECT cust_id FROM customers WHERE user_id = :uid)')->execute([':uid' => $testUserId]);
    $pdo->prepare('DELETE FROM users WHERE user_id = :uid')->execute([':uid' => $testUserId]);
}

echo "\nTotal Passed: {$passed}, Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
