<?php
declare(strict_types=1);

/**
 * models/Expense.php
 * -----------------------------------------------------------------------------
 * Operating expense management for grocery shops:
 *   Categories: rent, electricity, wages, transport, internet, other
 *   Payment methods: cash, bkash, nagad, bank, other
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/Database.php';

class Expense
{
    public const CATEGORIES = ['rent', 'electricity', 'wages', 'transport', 'internet', 'other'];
    public const PAYMENT_METHODS = ['cash', 'bkash', 'nagad', 'bank', 'other'];

    public static function todayDhaka(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
    }

    public static function create(
        int    $userId,
        string $category,
        float  $amount,
        string $expenseDate = '',
        string $description = '',
        string $paymentMethod = 'cash'
    ): int {
        $cat = strtolower(trim($category));
        if (!in_array($cat, self::CATEGORIES, true)) {
            throw new \InvalidArgumentException('Invalid expense category.');
        }

        $pm = strtolower(trim($paymentMethod));
        if (!in_array($pm, self::PAYMENT_METHODS, true)) {
            throw new \InvalidArgumentException('Invalid payment method.');
        }

        $amtStr = number_format($amount, 2, '.', '');
        if (bccomp($amtStr, '0.00', 2) <= 0) {
            throw new \InvalidArgumentException('Expense amount must be greater than zero.');
        }

        $dateStr = trim($expenseDate) !== '' ? trim($expenseDate) : self::todayDhaka();

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO expenses (user_id, category, amount, payment_method, expense_date, description)
             VALUES (:uid, :cat, :amt, :pm, :edate, :desc)'
        );
        $stmt->execute([
            ':uid'   => $userId,
            ':cat'   => $cat,
            ':amt'   => $amtStr,
            ':pm'    => $pm,
            ':edate' => $dateStr,
            ':desc'  => trim($description) !== '' ? substr(trim($description), 0, 255) : null,
        ]);

        return (int)$pdo->lastInsertId();
    }

    public static function delete(int $expenseId, int $userId): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('DELETE FROM expenses WHERE expense_id = :eid AND user_id = :uid');
        $stmt->execute([':eid' => $expenseId, ':uid' => $userId]);
        return $stmt->rowCount() > 0;
    }

    public static function paginate(int $userId, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $pdo     = Database::getConnection();
        $page    = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $where  = ['user_id = :uid'];
        $params = [':uid' => $userId];

        if (!empty($filters['category']) && in_array($filters['category'], self::CATEGORIES, true)) {
            $where[] = 'category = :cat';
            $params[':cat'] = $filters['category'];
        }
        $from = trim((string)($filters['from'] ?? ''));
        if ($from !== '' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $from, $fm) && checkdate((int)$fm[2], (int)$fm[3], (int)$fm[1])) {
            $where[] = 'expense_date >= :dfrom';
            $params[':dfrom'] = $from;
        }
        $to = trim((string)($filters['to'] ?? ''));
        if ($to !== '' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $to, $tm) && checkdate((int)$tm[2], (int)$tm[3], (int)$tm[1])) {
            $where[] = 'expense_date <= :dto';
            $params[':dto'] = $to;
        }

        $whereSql = implode(' AND ', $where);

        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM expenses WHERE {$whereSql}");
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetchColumn();

        $totalPages = max(1, (int)ceil($total / $perPage));
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * $perPage;

        $stmtRows = $pdo->prepare(
            "SELECT * FROM expenses WHERE {$whereSql}
             ORDER BY expense_date DESC, expense_id DESC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $stmtRows->execute($params);

        return [
            'rows'        => $stmtRows->fetchAll(),
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    public static function getBreakdown(int $userId, string $startDate, string $endDate): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT category, COALESCE(SUM(amount), 0.00) AS total_amount, COUNT(*) AS entry_count
             FROM expenses
             WHERE user_id = :uid AND expense_date BETWEEN :start AND :end
             GROUP BY category
             ORDER BY total_amount DESC'
        );
        $stmt->execute([
            ':uid'   => $userId,
            ':start' => $startDate,
            ':end'   => $endDate,
        ]);
        return $stmt->fetchAll();
    }

    public static function getTotalForRange(int $userId, string $startDate, string $endDate): float
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT COALESCE(SUM(amount), 0.00) FROM expenses
             WHERE user_id = :uid AND expense_date BETWEEN :start AND :end'
        );
        $stmt->execute([
            ':uid'   => $userId,
            ':start' => $startDate,
            ':end'   => $endDate,
        ]);
        return round((float)$stmt->fetchColumn(), 2);
    }
}
