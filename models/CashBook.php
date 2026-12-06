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

    public static function getDailySummary(int $userId, string $date = '', bool $includeEntries = true): array
    {
        $bDate = trim($date) !== '' ? trim($date) : self::todayDhaka();
        $start = $bDate . ' 00:00:00';
        $end   = $bDate . ' 23:59:59';

        $pdo = Database::getConnection();

        // Consolidated single round-trip query for all 5 Daily Cash Book components
        $stmt = $pdo->prepare(
            'SELECT
                COALESCE((SELECT opening_cash FROM cash_book_daily WHERE user_id = ? AND business_date = ? LIMIT 1), 0.00) AS opening_cash,
                COALESCE((SELECT SUM(total_amount) FROM quick_sales WHERE user_id = ? AND status = "completed" AND payment_method = "cash" AND created_at BETWEEN ? AND ?), 0.00) AS cash_sales,
                COALESCE((SELECT SUM(t.amount) FROM transactions t JOIN customers c ON t.cust_id = c.cust_id WHERE c.user_id = ? AND t.type = "payment" AND t.payment_method = "cash" AND t.created_at BETWEEN ? AND ?), 0.00) AS cash_payments,
                COALESCE((SELECT SUM(amount) FROM expenses WHERE user_id = ? AND payment_method = "cash" AND expense_date = ?), 0.00) AS cash_expenses,
                COALESCE((SELECT SUM(CASE WHEN entry_type = "refund" THEN amount ELSE 0 END) FROM cash_book_entries WHERE user_id = ? AND business_date = ?), 0.00) AS refunds,
                COALESCE((SELECT SUM(CASE WHEN entry_type = "withdrawal" THEN amount ELSE 0 END) FROM cash_book_entries WHERE user_id = ? AND business_date = ?), 0.00) AS withdrawals'
        );
        $stmt->execute([
            $userId, $bDate,
            $userId, $start, $end,
            $userId, $start, $end,
            $userId, $bDate,
            $userId, $bDate,
            $userId, $bDate,
        ]);
        $row = $stmt->fetch() ?: [];

        $openingCash  = number_format((float)($row['opening_cash'] ?? 0.0), 2, '.', '');
        $cashSales    = number_format((float)($row['cash_sales'] ?? 0.0), 2, '.', '');
        $cashPayments = number_format((float)($row['cash_payments'] ?? 0.0), 2, '.', '');
        $cashExpenses = number_format((float)($row['cash_expenses'] ?? 0.0), 2, '.', '');
        $refunds      = number_format((float)($row['refunds'] ?? 0.0), 2, '.', '');
        $withdrawals  = number_format((float)($row['withdrawals'] ?? 0.0), 2, '.', '');

        // Closing Cash = Opening + Cash Sales + Cash Payments - Cash Expenses - Refunds - Withdrawals
        $inflow      = bcadd(bcadd($openingCash, $cashSales, 2), $cashPayments, 2);
        $outflow     = bcadd(bcadd($cashExpenses, $refunds, 2), $withdrawals, 2);
        $closingCash = bcsub($inflow, $outflow, 2);

        $entries = [];
        if ($includeEntries) {
            $stmtList = $pdo->prepare(
                'SELECT * FROM cash_book_entries
                 WHERE user_id = :uid AND business_date = :bdate
                 ORDER BY entry_id DESC'
            );
            $stmtList->execute([':uid' => $userId, ':bdate' => $bDate]);
            $entries = $stmtList->fetchAll();
        }

        return [
            'business_date'          => $bDate,
            'opening_cash'           => (float)$openingCash,
            'cash_sales'             => (float)$cashSales,
            'cash_customer_payments' => (float)$cashPayments,
            'cash_expenses'          => (float)$cashExpenses,
            'refunds'                => (float)$refunds,
            'cash_withdrawals'       => (float)$withdrawals,
            'closing_cash'           => (float)$closingCash,
            'entries'                => $entries,
        ];
    }
}
