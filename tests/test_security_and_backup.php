<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('Asia/Dhaka');

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../models/Backup.php';
require_once __DIR__ . '/../models/Customer.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/QuickSale.php';
require_once __DIR__ . '/../models/Transaction.php';
require_once __DIR__ . '/../models/Supplier.php';
require_once __DIR__ . '/../models/Purchase.php';
require_once __DIR__ . '/../models/Expense.php';
require_once __DIR__ . '/../models/CashBook.php';

$pdo = Database::getConnection();
$passed = 0;
$failed = 0;

function secAssert(bool $cond, string $msg): void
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

// 1. Root .htaccess & .gitignore checks
$rootHtaccess = file_get_contents(__DIR__ . '/../.htaccess') ?: '';
secAssert(str_contains($rootHtaccess, '^\.(env|git|htaccess)'), '1a. Root .htaccess blocks .env and .git');
secAssert(str_contains($rootHtaccess, 'backups'), '1b. Root .htaccess blocks direct access to backups/');
$gitignore = file_get_contents(__DIR__ . '/../.gitignore') ?: '';
secAssert(str_contains($gitignore, '.env') && str_contains($gitignore, '*.zip'), '1c. .gitignore excludes .env and *.zip');

// 2. CSRF verification checks
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$validCsrf = csrf_token();
secAssert(csrf_verify($validCsrf) === true, '2a. CSRF accepts valid token');
secAssert(csrf_verify('') === false, '2b. CSRF rejects empty token');
secAssert(csrf_verify('invalid_tampered_token') === false, '2c. CSRF rejects tampered token');

// 3. Create 2 isolated test users for IDOR & Backup multi-tenant isolation + restore test
$tag = 'SEC_' . bin2hex(random_bytes(3));
$stmtU = $pdo->prepare('INSERT INTO users (name, email, password_hash, shop_name) VALUES (:n, :e, :p, :s)');
$stmtU->execute([':n' => $tag . '_U1', ':e' => strtolower($tag) . '_u1@test.local', ':p' => password_hash('Pass1234!', PASSWORD_DEFAULT), ':s' => $tag . ' Shop 1']);
$u1 = (int)$pdo->lastInsertId();
$stmtU->execute([':n' => $tag . '_U2', ':e' => strtolower($tag) . '_u2@test.local', ':p' => password_hash('Pass1234!', PASSWORD_DEFAULT), ':s' => $tag . ' Shop 2']);
$u2 = (int)$pdo->lastInsertId();

$backupPath  = null;
$restoreDb   = 'equityflow_restore_verify_' . strtolower(bin2hex(random_bytes(2)));

try {
    $today = Expense::todayDhaka();

    // User 1 data
    $c1 = Customer::create($u1, $tag . '_Cust1', '01733' . random_int(100000, 999999), 'Dhaka', 2000.00, $today);
    $p1 = Product::create($u1, $tag . '_Prod1', 'Cat1', 120.00, 90.00, 30.00, 5.00, $tag . '-P1', null, 'kg', 10.00);
    $s1 = Supplier::create($u1, $tag . '_Sup1', '01833000111', 'Chawk', 'Note');
    $pur1 = Purchase::create($u1, $s1, [['prod_id' => $p1, 'input_qty' => 2, 'input_unit' => 'kg', 'conversion_factor' => 1, 'unit_cost' => 90.00]], ['paid_amount' => 100.00, 'payment_method' => 'cash']);
    $qs1 = QuickSale::checkout($u1, [['prod_id' => $p1, 'qty' => 2]], ['payment_method' => 'baki', 'cust_id' => $c1]);
    $tx1 = Transaction::record($c1, $u1, 40.00, 'payment', 'Partial pay', [], false, 0.0, 'cash');
    Expense::create($u1, 'rent', 500.00, $today, $tag . '_Rent', 'cash');
    CashBook::setOpeningCash($u1, $today, 1500.00, 'Drawer');

    // User 2 secret data (must NEVER appear in User 1's queries or backups)
    $secretName = $tag . '_SECRET_USER2_CUST';
    $c2 = Customer::create($u2, $secretName, '01944' . random_int(100000, 999999), 'Sylhet', 1000.00, $today);
    $p2 = Product::create($u2, $tag . '_SECRET_USER2_PROD', 'Cat2', 50.00, 30.00, 10.00, 2.00, $tag . '-P2', null, 'piece', 5.00);

    // 4. IDOR checks across models
    secAssert(Customer::findById($c1, $u2) === null, '3a. IDOR blocked: User 2 cannot read User 1 customer');
    secAssert(Product::findById($p1, $u2) === false, '3b. IDOR blocked: User 2 cannot read User 1 product');
    secAssert(Transaction::findById((int)$tx1['txn_id'], $u2) === false, '3c. IDOR blocked: User 2 cannot read User 1 transaction');
    secAssert(QuickSale::findById((int)$qs1['sale_id'], $u2) === null, '3d. IDOR blocked: User 2 cannot read User 1 receipt');
    secAssert(Supplier::findById($s1, $u2) === null, '3e. IDOR blocked: User 2 cannot read User 1 supplier');
    secAssert(Purchase::findById((int)$pur1['purchase_id'], $u2) === null, '3f. IDOR blocked: User 2 cannot read User 1 purchase');

    // 5. Backup generation & security checks
    $dump = Backup::createDump($u1);
    secAssert($dump['success'] === true && !empty($dump['filepath']), '4a. Backup::createDump succeeds for User 1');
    $backupPath = $dump['filepath'];
    $backupFile = $dump['filename'];

    $sqlContent = file_get_contents($backupPath) ?: '';
    secAssert(str_contains($sqlContent, 'CREATE TABLE IF NOT EXISTS `quick_sales`'), '4b. Backup includes quick_sales table');
    secAssert(str_contains($sqlContent, 'CREATE TABLE IF NOT EXISTS `suppliers`'), '4c. Backup includes suppliers table');
    secAssert(str_contains($sqlContent, 'CREATE TABLE IF NOT EXISTS `expenses`'), '4d. Backup includes expenses table');
    secAssert(str_contains($sqlContent, 'CREATE TABLE IF NOT EXISTS `cash_book_daily`'), '4e. Backup includes cash_book_daily table');
    secAssert(!str_contains($sqlContent, 'INSERT INTO `users`'), '4f. Backup strictly excludes users table');
    secAssert(!str_contains($sqlContent, $secretName), '4g. Backup strictly excludes User 2 records');

    // 6. Backup download path traversal & cross-user checks
    secAssert(Backup::getDownloadPath($backupFile, $u1) !== false, '5a. User 1 can resolve own backup path');
    secAssert(Backup::getDownloadPath($backupFile, $u2) === false, '5b. User 2 cannot download User 1 backup');
    secAssert(Backup::getDownloadPath('../.env', $u1) === false, '5c. Path traversal ../.env rejected');
    secAssert(Backup::getDownloadPath("..\\config\\constants.php", $u1) === false, '5d. Windows path traversal rejected');
    secAssert(Backup::getDownloadPath($backupFile . "\0.txt", $u1) === false, '5e. Null-byte filename rejected');

    // 7. Restore verification on a SEPARATE database
    $pdo->exec("CREATE DATABASE `{$restoreDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $cmd = sprintf(
        'cmd /c "C:\\xampp\\mysql\\bin\\mysql.exe -u root %s < %s" 2>&1',
        escapeshellarg($restoreDb),
        escapeshellarg($backupPath)
    );
    $out = [];
    $exitCode = 0;
    exec($cmd, $out, $exitCode);
    secAssert($exitCode === 0, '6a. MySQL restore into separate database exited with code 0' . ($exitCode !== 0 ? ' (' . implode(' ', $out) . ')' : ''));

    // Connect to the separate restored DB and verify integrity
    $restorePdo = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, $restoreDb),
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $rCustCount = (int)$restorePdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
    $rCustBal   = (float)$restorePdo->query('SELECT balance FROM customers LIMIT 1')->fetchColumn();
    $rProdStock = (float)$restorePdo->query('SELECT stock FROM products LIMIT 1')->fetchColumn();
    $rExpAmt    = (float)$restorePdo->query('SELECT amount FROM expenses LIMIT 1')->fetchColumn();
    $rOpenCash  = (float)$restorePdo->query('SELECT opening_cash FROM cash_book_daily LIMIT 1')->fetchColumn();
    $rSecretCnt = (int)$restorePdo->query("SELECT COUNT(*) FROM customers WHERE name = " . $restorePdo->quote($secretName))->fetchColumn();
    $rUsersTbl  = (int)$restorePdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $restorePdo->quote($restoreDb) . " AND table_name = 'users'")->fetchColumn();

    secAssert($rCustCount === 1, '6b. Restored DB has exact customer count (1)');
    secAssert(abs($rCustBal - 200.00) < 0.01, '6c. Restored customer balance matches (240 - 40 = 200.00)');
    secAssert(abs($rProdStock - 30.00) < 0.01, '6d. Restored product stock matches (30 + 2 - 2 = 30.00)');
    secAssert(abs($rExpAmt - 500.00) < 0.01, '6e. Restored expense amount matches (500.00)');
    secAssert(abs($rOpenCash - 1500.00) < 0.01, '6f. Restored cash book opening cash matches (1500.00)');
    secAssert($rSecretCnt === 0, '6g. Restored DB contains 0 records from User 2');
    secAssert($rUsersTbl === 0, '6h. Restored DB does not contain users table');

} finally {
    $pdo->exec("DROP DATABASE IF EXISTS `{$restoreDb}`");
    if ($backupPath !== null && file_exists($backupPath)) {
        @unlink($backupPath);
    }
    foreach ([$u1, $u2] as $uid) {
        $pdo->prepare('DELETE FROM quick_sale_items WHERE sale_id IN (SELECT sale_id FROM quick_sales WHERE user_id = :uid)')->execute([':uid' => $uid]);
        $pdo->prepare('DELETE FROM quick_sales WHERE user_id = :uid')->execute([':uid' => $uid]);
        $pdo->prepare('DELETE FROM purchase_items WHERE purchase_id IN (SELECT purchase_id FROM purchases WHERE user_id = :uid)')->execute([':uid' => $uid]);
        $pdo->prepare('DELETE FROM supplier_payments WHERE user_id = :uid')->execute([':uid' => $uid]);
        $pdo->prepare('DELETE FROM purchases WHERE user_id = :uid')->execute([':uid' => $uid]);
        $pdo->prepare('DELETE FROM sale_items WHERE txn_id IN (SELECT t.txn_id FROM transactions t JOIN customers c ON t.cust_id = c.cust_id WHERE c.user_id = :uid)')->execute([':uid' => $uid]);
        $pdo->prepare('DELETE FROM ledger_entries WHERE owner_id = :uid')->execute([':uid' => $uid]);
        $pdo->prepare('DELETE FROM transactions WHERE cust_id IN (SELECT cust_id FROM customers WHERE user_id = :uid)')->execute([':uid' => $uid]);
        $pdo->prepare('DELETE FROM users WHERE user_id = :uid')->execute([':uid' => $uid]);
    }
}

echo "\nTotal Passed: {$passed}, Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
