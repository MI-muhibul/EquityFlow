<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * tests/test_financial_correctness.php
 * Verifies all 12 financial correctness test cases:
 *  1. Normal credit sale
 *  2. Payment
 *  3. Partial payment
 *  4. Full payment
 *  5. Overpayment (rejected)
 *  6. Amount greater than product subtotal (rejected)
 *  7. Zero amount (rejected)
 *  8. Negative amount (rejected)
 *  9. Discount exceeding subtotal (rejected)
 * 10. Concurrent transactions (2 parallel processes under FOR UPDATE)
 * 11. Failed transaction rollback
 * 12. Customer balance reconciliation & 1:1 ledger verification
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Customer.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/Transaction.php';

$pdo    = Database::getConnection();
$userId = 1;
$pass   = 0;
$fail   = 0;

function fin_assert(bool $cond, string $label, string $detail = ''): void {
    global $pass, $fail;
    if ($cond) {
        echo "  [PASS] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
        $pass++;
    } else {
        echo "  [FAIL] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
        $fail++;
    }
}

echo "=== EQUITYFLOW FINANCIAL CORRECTNESS SUITE ===\n\n";

$phone  = '015' . substr((string)time(), -8);
$custId = Customer::create($userId, 'Fin QA Customer', $phone, 'Dhaka', 5000.00, date('Y-m-d'));
$prodId = Product::create($userId, 'Fin QA Rice ' . time(), 'Grocery', 100.00, 70.00, 20.00, 2.00);

// 1. Normal credit sale (3 x 100.00 = 300.00)
$r1 = Transaction::record($custId, $userId, 0.0, 'credit', 'Normal credit sale', [['prod_id' => $prodId, 'qty' => 3.0]]);
fin_assert($r1['success'] === true && $r1['new_balance'] === 300.0, '1. Normal credit sale (300.00)', 'bal=' . ($r1['new_balance'] ?? 'null'));

// 2 & 3. Partial payment (100.00 -> 200.00)
$r2 = Transaction::record($custId, $userId, 100.00, 'payment', 'Partial payment');
fin_assert($r2['success'] === true && $r2['new_balance'] === 200.0, '2 & 3. Payment / Partial payment (100.00 -> 200.00)', 'bal=' . ($r2['new_balance'] ?? 'null'));

// 4. Full payment (200.00 -> 0.00)
$r4 = Transaction::record($custId, $userId, 200.00, 'payment', 'Full payment');
fin_assert($r4['success'] === true && $r4['new_balance'] === 0.0, '4. Full payment (200.00 -> 0.00)', 'bal=' . ($r4['new_balance'] ?? 'null'));

// 5. Overpayment (rejected)
$r5 = Transaction::record($custId, $userId, 50.00, 'payment', 'Overpay');
fin_assert($r5['success'] === false && $r5['error_key'] === 'error_payment_exceeds_balance', '5. Overpayment rejected', (string)$r5['error_key']);

// 6. Amount greater than product subtotal (2 x 100 = 200, directAmount = 250 -> rejected)
$r6 = Transaction::record($custId, $userId, 250.00, 'credit', 'Over subtotal', [['prod_id' => $prodId, 'qty' => 2.0]]);
fin_assert($r6['success'] === false && $r6['error_key'] === 'error_amount_exceeds_subtotal', '6. Amount > product subtotal rejected', (string)$r6['error_key']);

// 7. Zero amount (rejected)
$r7 = Transaction::record($custId, $userId, 0.0, 'credit', 'Zero');
fin_assert($r7['success'] === false && $r7['error_key'] === 'error_amount_positive', '7. Zero amount rejected', (string)$r7['error_key']);

// 8. Negative amount (rejected)
$r8 = Transaction::record($custId, $userId, -25.00, 'credit', 'Negative');
fin_assert($r8['success'] === false && $r8['error_key'] === 'error_amount_positive', '8. Negative amount rejected', (string)$r8['error_key']);

// 9. Discount exceeding subtotal (1 x 100 = 100, discount = 120 -> rejected)
$r9 = Transaction::record($custId, $userId, 0.0, 'credit', 'Bad discount', [['prod_id' => $prodId, 'qty' => 1.0]], false, 120.00);
fin_assert($r9['success'] === false && $r9['error_key'] === 'error_discount_exceeds_subtotal', '9. Discount > subtotal rejected', (string)$r9['error_key']);

// 10. Concurrent transactions (2 parallel PHP processes adding 100.00 credit each simultaneously)
$workerCode = sprintf(
    'require %s; require %s; $r = Transaction::record(%d, %d, 100.00, "credit", "Concurrent"); exit($r["success"] ? 0 : 1);',
    var_export(__DIR__ . '/../config/Database.php', true),
    var_export(__DIR__ . '/../models/Transaction.php', true),
    $custId,
    $userId
);
$workerFile = sys_get_temp_dir() . '/fin_concurrent_worker.php';
file_put_contents($workerFile, "<?php\n" . $workerCode . "\n");
$p1 = proc_open('php ' . escapeshellarg($workerFile), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes1);
$p2 = proc_open('php ' . escapeshellarg($workerFile), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes2);
$ec1 = proc_close($p1);
$ec2 = proc_close($p2);
@unlink($workerFile);

$balAfterConcurrent = (float)$pdo->query("SELECT balance FROM customers WHERE cust_id = {$custId}")->fetchColumn();
fin_assert($ec1 === 0 && $ec2 === 0 && $balAfterConcurrent === 200.0, '10. Concurrent transactions preserve exact balance (0 + 100 + 100 = 200.00)', "bal={$balAfterConcurrent}");

// 11. Failed transaction rollback
$balBeforeFail = (float)$pdo->query("SELECT balance FROM customers WHERE cust_id = {$custId}")->fetchColumn();
$r11 = Transaction::record($custId, $userId, 500.00, 'credit', 'Rollback test', [], true);
$balAfterFail = (float)$pdo->query("SELECT balance FROM customers WHERE cust_id = {$custId}")->fetchColumn();
fin_assert($r11['success'] === false && $r11['error_key'] === 'SIMULATED_TRANSACTION_FAILURE' && $balAfterFail === $balBeforeFail, '11. Failed transaction rolls back cleanly', "bal={$balAfterFail}");

// 12. Customer balance reconciliation & 1:1 ledger verification
$rec = Transaction::reconcileCustomerBalance($custId, $userId);
fin_assert($rec['balanced'] === true && $rec['txn_count'] === $rec['ledger_count'], '12. Customer balance reconciles with ledger (1:1 audit)', "stored={$rec['stored_balance']}, ledger={$rec['ledger_balance']}, txns={$rec['txn_count']}/{$rec['ledger_count']}");

// Cleanup temporary test rows
$pdo->prepare('DELETE FROM sale_items WHERE txn_id IN (SELECT txn_id FROM transactions WHERE cust_id = ?)')->execute([$custId]);
$pdo->prepare('DELETE FROM ledger_entries WHERE txn_id IN (SELECT txn_id FROM transactions WHERE cust_id = ?)')->execute([$custId]);
$pdo->prepare('DELETE FROM transactions WHERE cust_id = ?')->execute([$custId]);
$pdo->prepare('DELETE FROM customers WHERE cust_id = ?')->execute([$custId]);
$pdo->prepare('DELETE FROM products WHERE prod_id = ?')->execute([$prodId]);

echo "\n=== SUMMARY: PASS={$pass}, FAIL={$fail} ===\n";
exit($fail === 0 ? 0 : 1);
