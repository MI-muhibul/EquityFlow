<?php
declare(strict_types=1);

/**
 * models/CashBook.php
 * -----------------------------------------------------------------------------
 * Daily Physical Cash Book (Asia/Dhaka business dates):
 *   Opening Cash
 *   + Cash Sales (Quick Sale payment_method = 'cash', completed)
 *   + Cash Customer Payments (transactions type = 'payment', payment_method = 'cash')
 *   - Cash Expenses (expenses payment_method = 'cash')
 *   - Cash Refunds (cash_book_entries entry_type = 'refund')
 *   - Cash Withdrawals (cash_book_entries entry_type = 'withdrawal')
 *   = Closing Cash
 *
 * Mobile payments (bKash, Nagad), Bank, and Credit (baki) are strictly excluded.
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/Database.php';

class CashBook
{
    public const ENTRY_TYPES = ['refund', 'withdrawal'];

    public static function todayDhaka(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
    }

    public static function setOpeningCash(int $userId, string $date, float $amount, string $note = ''): void
    {
        $amtStr = number_format($amount, 2, '.', '');
        if (bccomp($amtStr, '0.00', 2) < 0) {
            throw new \InvalidArgumentException('Opening cash cannot be negative.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO cash_book_daily (user_id, business_date, opening_cash, note)
             VALUES (:uid, :bdate, :open, :note)
             ON DUPLICATE KEY UPDATE opening_cash = VALUES(opening_cash), note = VALUES(note)'
        );
        $stmt->execute([
            ':uid'   => $userId,
            ':bdate' => $date,
            ':open'  => $amtStr,
            ':note'  => trim($note) !== '' ? substr(trim($note), 0, 255) : null,
        ]);
    }

    public static function recordEntry(int $userId, string $date, string $entryType, float $amount, string $note = ''): int
    {
        $type = strtolower(trim($entryType));
        if (!in_array($type, self::ENTRY_TYPES, true)) {
            throw new \InvalidArgumentException('Invalid cash book entry type.');
        }

        $amtStr = number_format($amount, 2, '.', '');
        if (bccomp($amtStr, '0.00', 2) <= 0) {
            throw new \InvalidArgumentException('Entry amount must be greater than zero.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO cash_book_entries (user_id, business_date, entry_type, amount, note)
             VALUES (:uid, :bdate, :etype, :amt, :note)'
        );
        $stmt->execute([
            ':uid'   => $userId,
            ':bdate' => $date,
            ':etype' => $type,
            ':amt'   => $amtStr,
            ':note'  => trim($note) !== '' ? substr(trim($note), 0, 255) : null,
        ]);

        return (int)$pdo->lastInsertId();
    }

    public static function getDailySummary(int $userId, string $date = ''): array
    {
        $bDate = trim($date) !== '' ? trim($date) : self::todayDhaka();
        $start = $bDate . ' 00:00:00';
        $end   = $bDate . ' 23:59:59';

        $pdo = Database::getConnection();

        // 1. Opening cash
        $stmtOpen = $pdo->prepare(
            'SELECT opening_cash FROM cash_book_daily WHERE user_id = :uid AND business_date = :bdate LIMIT 1'
        );
        $stmtOpen->execute([':uid' => $userId, ':bdate' => $bDate]);
        $openRow     = $stmtOpen->fetchColumn();
        $openingCash = number_format($openRow !== false ? (float)$openRow : 0.0, 2, '.', '');

        // 2. Physical cash sales (Quick Sale payment_method = 'cash' & status = 'completed')
        $stmtCashSales = $pdo->prepare(
            'SELECT COALESCE(SUM(total_amount), 0.00)
             FROM quick_sales
             WHERE user_id = :uid AND status = "completed" AND payment_method = "cash"
               AND created_at BETWEEN :start AND :end'
        );
        $stmtCashSales->execute([':uid' => $userId, ':start' => $start, ':end' => $end]);
        $cashSales = number_format((float)$stmtCashSales->fetchColumn(), 2, '.', '');

        // 3. Cash customer payments (transactions type = 'payment' & payment_method = 'cash')
        $stmtCashPay = $pdo->prepare(
            'SELECT COALESCE(SUM(t.amount), 0.00)
             FROM transactions t
             JOIN customers c ON t.cust_id = c.cust_id
             WHERE c.user_id = :uid AND t.type = "payment" AND t.payment_method = "cash"
               AND t.created_at BETWEEN :start AND :end'
        );
        $stmtCashPay->execute([':uid' => $userId, ':start' => $start, ':end' => $end]);
        $cashPayments = number_format((float)$stmtCashPay->fetchColumn(), 2, '.', '');

        // 4. Cash expenses (expenses payment_method = 'cash')
        $stmtExp = $pdo->prepare(
            'SELECT COALESCE(SUM(amount), 0.00)
             FROM expenses
             WHERE user_id = :uid AND payment_method = "cash" AND expense_date = :bdate'
        );
        $stmtExp->execute([':uid' => $userId, ':bdate' => $bDate]);
        $cashExpenses = number_format((float)$stmtExp->fetchColumn(), 2, '.', '');

        // 5. Refunds & Withdrawals
        $stmtEnt = $pdo->prepare(
            'SELECT
                COALESCE(SUM(CASE WHEN entry_type = "refund" THEN amount ELSE 0 END), 0.00) AS refunds,
                COALESCE(SUM(CASE WHEN entry_type = "withdrawal" THEN amount ELSE 0 END), 0.00) AS withdrawals
             FROM cash_book_entries
             WHERE user_id = :uid AND business_date = :bdate'
        );
        $stmtEnt->execute([':uid' => $userId, ':bdate' => $bDate]);
        $ent = $stmtEnt->fetch();

        $refunds     = number_format((float)($ent['refunds'] ?? 0.0), 2, '.', '');
        $withdrawals = number_format((float)($ent['withdrawals'] ?? 0.0), 2, '.', '');

        // Closing Cash = Opening + Cash Sales + Cash Payments - Cash Expenses - Refunds - Withdrawals
        $inflow      = bcadd(bcadd($openingCash, $cashSales, 2), $cashPayments, 2);
        $outflow     = bcadd(bcadd($cashExpenses, $refunds, 2), $withdrawals, 2);
        $closingCash = bcsub($inflow, $outflow, 2);

        $stmtList = $pdo->prepare(
            'SELECT * FROM cash_book_entries
             WHERE user_id = :uid AND business_date = :bdate
             ORDER BY entry_id DESC'
        );
        $stmtList->execute([':uid' => $userId, ':bdate' => $bDate]);

        return [
            'business_date'          => $bDate,
            'opening_cash'           => (float)$openingCash,
            'cash_sales'             => (float)$cashSales,
            'cash_customer_payments' => (float)$cashPayments,
            'cash_expenses'          => (float)$cashExpenses,
            'refunds'                => (float)$refunds,
            'cash_withdrawals'       => (float)$withdrawals,
            'closing_cash'           => (float)$closingCash,
            'entries'                => $stmtList->fetchAll(),
        ];
    }
}
