<?php
declare(strict_types=1);

/**
 * models/Report.php
 * =============================================================================
 * Data-access layer for the `reports` table and all report aggregations.
 *
 * Rules:
 *   - Strictly scoped to the logged-in shop owner (user_id).
 *   - 100% PDO prepared statements; no string interpolation on user data.
 *   - Money arithmetic uses DECIMAL; PHP rounds to 2 d.p. before display.
 *   - Profit = sum((unit_price - unit_cost) * qty) for sale_items in period.
 *   - Net change = total payments received − total credit given.
 *   - Snapshot records in `reports` table store user_id on INSERT and DELETE.
 * =============================================================================
 */

require_once __DIR__ . '/../config/Database.php';

class Report
{
    /**
     * Aggregate all financial metrics for the requested month and year scoped to user_id.
     * Saves a snapshot to `reports` table with user_id.
     *
     * @param int $userId
     * @param int $year  e.g. 2026
     * @param int $month 1-12
     * @return array{
     *     year:              int,
     *     month:             int,
     *     period:            string,
     *     period_label:      string,
     *     total_credit:      float,
     *     total_payments:    float,
     *     net_change:        float,
     *     txn_count:         int,
     *     credit_count:      int,
     *     payment_count:     int,
     *     estimated_profit:  float,
     *     total_outstanding: float,
     *     daily_credits:     array,
     *     daily_payments:    array
     * }
     */
    public static function getMonthlySummary(int $userId, int $year, int $month): array
    {
        $pdo = Database::getConnection();

        // Clamp to valid range
        $year  = max(2000, min(2100, $year));
        $month = max(1, min(12, $month));

        // Date range for this month (inclusive)
        $dateStart   = sprintf('%04d-%02d-01 00:00:00', $year, $month);
        $daysInMonth = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
        $dateEnd     = sprintf('%04d-%02d-%02d 23:59:59', $year, $month, $daysInMonth);
        $periodKey   = sprintf('%04d-%02d', $year, $month);

        // 1. Main transaction aggregations joined through customers.user_id
        $stmtAgg = $pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN t.type = 'credit'  THEN t.amount ELSE 0 END), 0.00) AS total_credit,
                COALESCE(SUM(CASE WHEN t.type = 'payment' THEN t.amount ELSE 0 END), 0.00) AS total_payments,
                COUNT(*)                                                                    AS txn_count,
                SUM(CASE WHEN t.type = 'credit'  THEN 1 ELSE 0 END)                          AS credit_count,
                SUM(CASE WHEN t.type = 'payment' THEN 1 ELSE 0 END)                          AS payment_count
             FROM transactions t
             JOIN customers c ON t.cust_id = c.cust_id
             WHERE c.user_id = :uid AND t.created_at BETWEEN :start AND :end"
        );
        $stmtAgg->execute([':uid' => $userId, ':start' => $dateStart, ':end' => $dateEnd]);
        $agg = $stmtAgg->fetch();

        $totalCredit   = round((float) ($agg['total_credit']   ?? 0), 2);
        $totalPayments = round((float) ($agg['total_payments'] ?? 0), 2);
        $txnCount      = (int) ($agg['txn_count']      ?? 0);
        $creditCount   = (int) ($agg['credit_count']   ?? 0);
        $paymentCount  = (int) ($agg['payment_count']  ?? 0);
        $netChange     = round($totalPayments - $totalCredit, 2);

        // 2. Estimated profit from sale_items joined through transactions and customers
        $stmtProfit = $pdo->prepare(
            "SELECT COALESCE(
                SUM((si.unit_price - si.unit_cost) * si.qty),
                0.00
             ) AS estimated_profit
             FROM sale_items si
             JOIN transactions t ON si.txn_id = t.txn_id
             JOIN customers c ON t.cust_id = c.cust_id
             WHERE c.user_id = :uid
               AND t.type = 'credit'
               AND t.created_at BETWEEN :start AND :end"
        );
        $stmtProfit->execute([':uid' => $userId, ':start' => $dateStart, ':end' => $dateEnd]);
        $estimatedProfit = round((float) $stmtProfit->fetchColumn(), 2);

        // 3. Live total outstanding across current user's customers
        $stmtOut = $pdo->prepare("SELECT COALESCE(SUM(balance), 0.00) FROM customers WHERE user_id = :uid AND balance > 0");
        $stmtOut->execute([':uid' => $userId]);
        $totalOutstanding = round((float) $stmtOut->fetchColumn(), 2);

        // 4. Daily breakdown for charts, scoped to user
        $stmtDaily = $pdo->prepare(
            "SELECT
                DATE(t.created_at) AS day,
                SUM(CASE WHEN t.type = 'credit'  THEN t.amount ELSE 0 END) AS daily_credit,
                SUM(CASE WHEN t.type = 'payment' THEN t.amount ELSE 0 END) AS daily_payment
             FROM transactions t
             JOIN customers c ON t.cust_id = c.cust_id
             WHERE c.user_id = :uid AND t.created_at BETWEEN :start AND :end
             GROUP BY DATE(t.created_at)
             ORDER BY day ASC"
        );
        $stmtDaily->execute([':uid' => $userId, ':start' => $dateStart, ':end' => $dateEnd]);
        $dailyRows = $stmtDaily->fetchAll();

        $dailyCredits  = [];
        $dailyPayments = [];
        foreach ($dailyRows as $row) {
            $dayNum = (int) date('j', strtotime((string) $row['day']));
            $dailyCredits[$dayNum]  = round((float) $row['daily_credit'], 2);
            $dailyPayments[$dayNum] = round((float) $row['daily_payment'], 2);
        }

        // 5. Month name string
        $monthNames = [
            1 => 'January', 2 => 'February', 3 => 'March',    4 => 'April',
            5 => 'May',     6 => 'June',      7 => 'July',     8 => 'August',
            9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
        ];
        $periodLabel = $monthNames[$month] . ' ' . $year;

        // 6. Save snapshot into reports table ONLY for completed months (after month end, Asia/Dhaka)
        $dhakaNow      = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Dhaka'));
        $currentYear   = (int) $dhakaNow->format('Y');
        $currentMonth  = (int) $dhakaNow->format('n');
        $isCompletedMonth = ($year < $currentYear) || ($year === $currentYear && $month < $currentMonth);

        if ($isCompletedMonth) {
            $records = [
                ['credit',  $totalCredit],
                ['payment', $totalPayments],
                ['profit',  $estimatedProfit],
                ['net',     $netChange],
            ];

            try {
                $pdo->beginTransaction();
                $stmtDel = $pdo->prepare("DELETE FROM reports WHERE user_id = :uid AND period = :period AND type = :type");
                $stmtIns = $pdo->prepare("INSERT INTO reports (user_id, period, type, total, generated_at) VALUES (:uid, :period, :type, :total, NOW())");

                foreach ($records as [$rtype, $rtotal]) {
                    $stmtDel->execute([':uid' => $userId, ':period' => $periodKey, ':type' => $rtype]);
                    $stmtIns->execute([':uid' => $userId, ':period' => $periodKey, ':type' => $rtype, ':total' => $rtotal]);
                }
                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('EquityFlow Report::getMonthlySummary snapshot error: ' . $e->getMessage());
            }
        }

        return [
            'year'             => $year,
            'month'            => $month,
            'period'           => $periodKey,
            'period_label'     => $periodLabel,
            'total_credit'     => $totalCredit,
            'total_payments'   => $totalPayments,
            'net_change'       => $netChange,
            'txn_count'        => $txnCount,
            'credit_count'     => $creditCount,
            'payment_count'    => $paymentCount,
            'estimated_profit' => $estimatedProfit,
            'total_outstanding'=> $totalOutstanding,
            'daily_credits'    => $dailyCredits,
            'daily_payments'   => $dailyPayments,
        ];
    }

    /**
     * Return all customers of the user with balance > 0, sorted descending by balance.
     *
     * @param int $userId
     * @return array
     */
    public static function getOutstandingBalances(int $userId): array
    {
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            "SELECT
                c.cust_id,
                c.name,
                c.phone,
                c.balance,
                c.credit_limit,
                MAX(t.created_at) AS last_txn_date
             FROM customers c
             LEFT JOIN transactions t ON c.cust_id = t.cust_id
             WHERE c.user_id = :uid AND c.balance > 0
             GROUP BY c.cust_id, c.name, c.phone, c.balance, c.credit_limit
             ORDER BY c.balance DESC"
        );
        $stmt->execute([':uid' => $userId]);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $balance = (float) $row['balance'];
            $limit   = (float) $row['credit_limit'];
            $row['balance']      = $balance;
            $row['credit_limit'] = $limit;
            $row['util_pct']     = ($limit > 0)
                ? round(($balance / $limit) * 100.0, 1)
                : 0.0;
        }
        unset($row);

        return $rows;
    }

    /**
     * Auto-generate monthly report snapshots for all completed months (after month end, Asia/Dhaka)
     * that do not yet have a saved snapshot in `reports`, and remove any premature in-progress month snapshot.
     */
    public static function ensureCompletedMonthlySnapshots(int $userId): void
    {
        $pdo = Database::getConnection();
        $tz  = new \DateTimeZone('Asia/Dhaka');
        $now = new \DateTimeImmutable('now', $tz);

        $currentPeriodKey = $now->format('Y-m');
        $lastCompleted    = $now->modify('first day of this month')->modify('-1 month');

        // Clean up any premature snapshot for the current/future in-progress month
        $stmtClean = $pdo->prepare("DELETE FROM reports WHERE user_id = :uid AND period >= :cur");
        $stmtClean->execute([':uid' => $userId, ':cur' => $currentPeriodKey]);

        // Determine earliest relevant month (earliest transaction or account creation)
        $stmtFirst = $pdo->prepare(
            "SELECT
                (SELECT MIN(t.created_at) FROM transactions t JOIN customers c ON t.cust_id = c.cust_id WHERE c.user_id = :uid1) AS first_txn,
                (SELECT created_at FROM users WHERE user_id = :uid2 LIMIT 1) AS user_created"
        );
        $stmtFirst->execute([':uid1' => $userId, ':uid2' => $userId]);
        $dates = $stmtFirst->fetch() ?: [];

        $candidates = array_filter([
            $dates['first_txn'] ?? null,
            $dates['user_created'] ?? null,
        ]);
        if (empty($candidates)) {
            return;
        }

        $earliestTs = min(array_map('strtotime', $candidates));
        if ($earliestTs === false) {
            return;
        }

        $cursor = (new \DateTimeImmutable('@' . $earliestTs))->setTimezone($tz)->modify('first day of this month');
        $minFloor = $lastCompleted->modify('-23 months');
        if ($cursor < $minFloor) {
            $cursor = $minFloor;
        }
        if ($cursor > $lastCompleted) {
            return;
        }

        $stmtExisting = $pdo->prepare("SELECT DISTINCT period FROM reports WHERE user_id = :uid");
        $stmtExisting->execute([':uid' => $userId]);
        $existing = array_flip(array_map('strval', $stmtExisting->fetchAll(PDO::FETCH_COLUMN)));

        while ($cursor <= $lastCompleted) {
            $pKey = $cursor->format('Y-m');
            if (!isset($existing[$pKey])) {
                self::getMonthlySummary($userId, (int)$cursor->format('Y'), (int)$cursor->format('n'));
            }
            $cursor = $cursor->modify('+1 month');
        }
    }

    /**
     * Fetch all previously saved report rows for the user, grouped by period.
     *
     * @param int $userId
     * @return array<string, array{credit: float, payment: float, profit: float, net: float, generated_at: string}>
     */
    public static function getPastReports(int $userId): array
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare(
            "SELECT period, type, total, generated_at
             FROM reports
             WHERE user_id = :uid
             ORDER BY period DESC, generated_at DESC"
        );
        $stmt->execute([':uid' => $userId]);
        $rows = $stmt->fetchAll();

        $grouped = [];
        foreach ($rows as $row) {
            $period = (string) $row['period'];
            if (!isset($grouped[$period])) {
                $grouped[$period] = [
                    'credit'       => 0.0,
                    'payment'      => 0.0,
                    'profit'       => 0.0,
                    'net'          => 0.0,
                    'generated_at' => (string) $row['generated_at'],
                ];
            }
            $grouped[$period][$row['type']] = (float) $row['total'];
        }

        return $grouped;
    }

    /**
     * Returns an array of years that contain transactions for this user.
     *
     * @param int $userId
     * @return array<int>
     */
    public static function getAvailableYears(int $userId): array
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare(
            "SELECT DISTINCT YEAR(t.created_at) AS yr
             FROM transactions t
             JOIN customers c ON t.cust_id = c.cust_id
             WHERE c.user_id = :uid
             ORDER BY yr DESC"
        );
        $stmt->execute([':uid' => $userId]);
        $dbYears = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $currentYear = (int) date('Y');
        $years = array_map('intval', $dbYears);

        if (!in_array($currentYear, $years, true)) {
            array_unshift($years, $currentYear);
        }

        return $years;
    }

    /**
     * Resolve start & end dates (YYYY-MM-DD) in Asia/Dhaka for daily, weekly, or monthly period.
     */
    public static function resolveDhakaPeriod(string $periodType = 'daily', string $refDate = ''): array
    {
        $tz = new \DateTimeZone('Asia/Dhaka');
        try {
            $dt = trim($refDate) !== ''
                ? new \DateTimeImmutable(trim($refDate), $tz)
                : new \DateTimeImmutable('now', $tz);
        } catch (\Throwable $e) {
            $dt = new \DateTimeImmutable('now', $tz);
        }

        $p = strtolower(trim($periodType));
        if ($p === 'weekly') {
            $start = $dt->modify('monday this week');
            $end   = $dt->modify('sunday this week');
        } elseif ($p === 'monthly') {
            $start = $dt->modify('first day of this month');
            $end   = $dt->modify('last day of this month');
        } else {
            $p     = 'daily';
            $start = $dt;
            $end   = $dt;
        }

        return [
            'period_type' => $p,
            'ref_date'    => $dt->format('Y-m-d'),
            'start_date'  => $start->format('Y-m-d'),
            'end_date'    => $end->format('Y-m-d'),
        ];
    }

    /**
     * Full accounting profit & cash/collection statement for a date range (Asia/Dhaka).
     * Never double-counts baki Quick Sales linked to transactions.
     */
    public static function getFinancialStatement(int $userId, string $startDate, string $endDate): array
    {
        $pdo     = Database::getConnection();
        $startTs = $startDate . ' 00:00:00';
        $endTs   = $endDate . ' 23:59:59';

        // 1. Quick Sales breakdown (completed vs voided)
        $stmtQs = $pdo->prepare(
            "SELECT
                COALESCE(SUM(subtotal_amount), 0.00) AS gross_revenue,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN discount_amount ELSE 0 END), 0.00) AS discounts,
                COALESCE(SUM(CASE WHEN status = 'voided' THEN subtotal_amount ELSE 0 END), 0.00) AS void_returns,
                COALESCE(SUM(CASE WHEN status = 'completed' AND payment_method = 'cash' THEN total_amount ELSE 0 END), 0.00) AS cash_sales,
                COALESCE(SUM(CASE WHEN status = 'completed' AND payment_method = 'bkash' THEN total_amount ELSE 0 END), 0.00) AS bkash_sales,
                COALESCE(SUM(CASE WHEN status = 'completed' AND payment_method = 'nagad' THEN total_amount ELSE 0 END), 0.00) AS nagad_sales,
                COALESCE(SUM(CASE WHEN status = 'completed' AND payment_method = 'bank' THEN total_amount ELSE 0 END), 0.00) AS bank_sales,
                COALESCE(SUM(CASE WHEN status = 'completed' AND payment_method = 'other' THEN total_amount ELSE 0 END), 0.00) AS other_sales,
                COALESCE(SUM(CASE WHEN status = 'completed' AND payment_method = 'baki' THEN total_amount ELSE 0 END), 0.00) AS baki_sales
             FROM quick_sales
             WHERE user_id = :uid AND created_at BETWEEN :s AND :e"
        );
        $stmtQs->execute([':uid' => $userId, ':s' => $startTs, ':e' => $endTs]);
        $qs = $stmtQs->fetch();

        // 2. Direct credit transactions NOT linked to quick_sales (avoids double-counting baki POS sales)
        $stmtDirectCredit = $pdo->prepare(
            "SELECT
                COALESCE(SUM(t.amount + t.discount_amount), 0.00) AS direct_gross,
                COALESCE(SUM(t.discount_amount), 0.00) AS direct_discount,
                COALESCE(SUM(t.amount), 0.00) AS direct_net
             FROM transactions t
             JOIN customers c ON t.cust_id = c.cust_id
             LEFT JOIN quick_sales qs ON qs.linked_txn_id = t.txn_id
             WHERE c.user_id = :uid
               AND t.type = 'credit'
               AND qs.sale_id IS NULL
               AND t.created_at BETWEEN :s AND :e"
        );
        $stmtDirectCredit->execute([':uid' => $userId, ':s' => $startTs, ':e' => $endTs]);
        $dc = $stmtDirectCredit->fetch();

        // 3, 5, 6, 7. Batched scalar aggregates in a single round-trip (COGS, expenses, refunds, outstanding)
        $stmtAgg = $pdo->prepare(
            "SELECT
                COALESCE((SELECT SUM(qsi.unit_cost * qsi.qty)
                          FROM quick_sale_items qsi
                          JOIN quick_sales qs ON qsi.sale_id = qs.sale_id
                          WHERE qs.user_id = ? AND qs.status = 'completed' AND qs.created_at BETWEEN ? AND ?), 0.00) AS qs_cogs,
                COALESCE((SELECT SUM(si.unit_cost * si.qty)
                          FROM sale_items si
                          JOIN transactions t ON si.txn_id = t.txn_id
                          JOIN customers c ON t.cust_id = c.cust_id
                          LEFT JOIN quick_sales qs ON qs.linked_txn_id = t.txn_id
                          WHERE c.user_id = ? AND t.type = 'credit' AND qs.sale_id IS NULL AND t.created_at BETWEEN ? AND ?), 0.00) AS direct_cogs,
                COALESCE((SELECT SUM(amount) FROM expenses WHERE user_id = ? AND expense_date BETWEEN ? AND ?), 0.00) AS operating_expenses,
                COALESCE((SELECT SUM(amount) FROM cash_book_entries WHERE user_id = ? AND entry_type = 'refund' AND business_date BETWEEN ? AND ?), 0.00) AS cb_refunds,
                COALESCE((SELECT SUM(balance) FROM customers WHERE user_id = ? AND deleted_at IS NULL AND balance > 0), 0.00) AS total_outstanding"
        );
        $stmtAgg->execute([
            $userId, $startTs, $endTs,
            $userId, $startTs, $endTs,
            $userId, $startDate, $endDate,
            $userId, $startDate, $endDate,
            $userId,
        ]);
        $agg = $stmtAgg->fetch() ?: [];
        $qsCogs            = number_format((float)($agg['qs_cogs'] ?? 0.0), 2, '.', '');
        $directCogs        = number_format((float)($agg['direct_cogs'] ?? 0.0), 2, '.', '');
        $operatingExpenses = number_format((float)($agg['operating_expenses'] ?? 0.0), 2, '.', '');
        $cbRefunds         = number_format((float)($agg['cb_refunds'] ?? 0.0), 2, '.', '');
        $totalOutstanding  = number_format((float)($agg['total_outstanding'] ?? 0.0), 2, '.', '');

        // 4. Customer collections (joma) by payment method
        $stmtPay = $pdo->prepare(
            "SELECT
                COALESCE(SUM(t.amount), 0.00) AS total_joma,
                COALESCE(SUM(CASE WHEN t.payment_method = 'cash' THEN t.amount ELSE 0 END), 0.00) AS cash_joma,
                COALESCE(SUM(CASE WHEN t.payment_method = 'bkash' THEN t.amount ELSE 0 END), 0.00) AS bkash_joma,
                COALESCE(SUM(CASE WHEN t.payment_method = 'nagad' THEN t.amount ELSE 0 END), 0.00) AS nagad_joma,
                COALESCE(SUM(CASE WHEN t.payment_method = 'bank' THEN t.amount ELSE 0 END), 0.00) AS bank_joma,
                COALESCE(SUM(CASE WHEN t.payment_method = 'other' THEN t.amount ELSE 0 END), 0.00) AS other_joma
             FROM transactions t
             JOIN customers c ON t.cust_id = c.cust_id
             WHERE c.user_id = :uid AND t.type = 'payment'
               AND t.created_at BETWEEN :s AND :e"
        );
        $stmtPay->execute([':uid' => $userId, ':s' => $startTs, ':e' => $endTs]);
        $pay = $stmtPay->fetch();

        // Accounting Profit Formula: Revenue - COGS - Discounts - Returns - Operating Expenses = Net Profit
        $revenue   = bcadd(number_format((float)$qs['gross_revenue'], 2, '.', ''), number_format((float)$dc['direct_gross'], 2, '.', ''), 2);
        $cogs      = bcadd($qsCogs, $directCogs, 2);
        $discounts = bcadd(number_format((float)$qs['discounts'], 2, '.', ''), number_format((float)$dc['direct_discount'], 2, '.', ''), 2);
        $returns   = bcadd(number_format((float)$qs['void_returns'], 2, '.', ''), $cbRefunds, 2);

        $netSales    = bcsub(bcsub($revenue, $discounts, 2), $returns, 2);
        $grossProfit = bcsub($netSales, $cogs, 2);
        $netProfit   = bcsub($grossProfit, $operatingExpenses, 2);

        $cashReceived  = bcadd(number_format((float)$qs['cash_sales'], 2, '.', ''), number_format((float)$pay['cash_joma'], 2, '.', ''), 2);
        $bkashReceived = bcadd(number_format((float)$qs['bkash_sales'], 2, '.', ''), number_format((float)$pay['bkash_joma'], 2, '.', ''), 2);
        $nagadReceived = bcadd(number_format((float)$qs['nagad_sales'], 2, '.', ''), number_format((float)$pay['nagad_joma'], 2, '.', ''), 2);
        $bankReceived  = bcadd(number_format((float)$qs['bank_sales'], 2, '.', ''), number_format((float)$pay['bank_joma'], 2, '.', ''), 2);
        $bakiSales     = bcadd(number_format((float)$qs['baki_sales'], 2, '.', ''), number_format((float)$dc['direct_net'], 2, '.', ''), 2);

        return [
            'start_date'         => $startDate,
            'end_date'           => $endDate,
            'revenue'            => (float)$revenue,
            'cogs'               => (float)$cogs,
            'discounts'          => (float)$discounts,
            'returns'            => (float)$returns,
            'net_sales'          => (float)$netSales,
            'gross_profit'       => (float)$grossProfit,
            'operating_expenses' => (float)$operatingExpenses,
            'net_profit'         => (float)$netProfit,
            'cash_received'      => (float)$cashReceived,
            'bkash_received'     => (float)$bkashReceived,
            'nagad_received'     => (float)$nagadReceived,
            'bank_received'      => (float)$bankReceived,
            'credit_sales_baki'  => (float)$bakiSales,
            'customer_joma'      => round((float)$pay['total_joma'], 2),
            'total_outstanding'  => (float)$totalOutstanding,
        ];
    }

    /**
     * Best-selling and slow-moving products for a period.
     */
    public static function getProductPerformance(int $userId, string $startDate, string $endDate): array
    {
        $pdo     = Database::getConnection();
        $startTs = $startDate . ' 00:00:00';
        $endTs   = $endDate . ' 23:59:59';

        $stmtBest = $pdo->prepare(
            "SELECT p.prod_id, p.name, p.base_unit, p.stock,
                    COALESCE(SUM(qsi.qty), 0.00) AS qty_sold,
                    COALESCE(SUM(qsi.line_total), 0.00) AS sales_revenue
             FROM products p
             JOIN quick_sale_items qsi ON p.prod_id = qsi.prod_id
             JOIN quick_sales qs ON qsi.sale_id = qs.sale_id
             WHERE qs.user_id = :uid AND qs.status = 'completed'
               AND qs.created_at BETWEEN :s AND :e
             GROUP BY p.prod_id, p.name, p.base_unit, p.stock
             ORDER BY qty_sold DESC, sales_revenue DESC
             LIMIT 10"
        );
        $stmtBest->execute([':uid' => $userId, ':s' => $startTs, ':e' => $endTs]);

        $stmtSlow = $pdo->prepare(
            "SELECT p.prod_id, p.name, p.base_unit, p.stock,
                    COALESCE((
                        SELECT SUM(qsi.qty)
                        FROM quick_sale_items qsi
                        JOIN quick_sales qs ON qsi.sale_id = qs.sale_id
                        WHERE qsi.prod_id = p.prod_id
                          AND qs.user_id = :uid1
                          AND qs.status = 'completed'
                          AND qs.created_at BETWEEN :s AND :e
                    ), 0.00) AS qty_sold
             FROM products p
             WHERE p.user_id = :uid2 AND p.stock > 0
             ORDER BY qty_sold ASC, p.stock DESC, p.name ASC
             LIMIT 10"
        );
        $stmtSlow->execute([':uid1' => $userId, ':uid2' => $userId, ':s' => $startTs, ':e' => $endTs]);

        return [
            'best_selling' => $stmtBest->fetchAll(),
            'slow_moving'  => $stmtSlow->fetchAll(),
        ];
    }

    /**
     * Daily profit trend across a date range (Asia/Dhaka).
     */
    public static function getProfitTrends(int $userId, string $startDate, string $endDate): array
    {
        $tz    = new \DateTimeZone('Asia/Dhaka');
        $cur   = new \DateTimeImmutable($startDate, $tz);
        $endDt = new \DateTimeImmutable($endDate, $tz);

        $trends = [];
        while ($cur <= $endDt) {
            $d = $cur->format('Y-m-d');
            $stmt = self::getFinancialStatement($userId, $d, $d);
            $trends[] = [
                'date'         => $d,
                'net_sales'    => $stmt['net_sales'],
                'gross_profit' => $stmt['gross_profit'],
                'expenses'     => $stmt['operating_expenses'],
                'net_profit'   => $stmt['net_profit'],
            ];
            $cur = $cur->modify('+1 day');
        }

        return $trends;
    }

    /**
     * Build Bangla-safe UTF-8 BOM CSV export for a period.
     */
    public static function exportFinancialCsv(int $userId, string $periodType = 'daily', string $refDate = ''): string
    {
        require_once __DIR__ . '/Expense.php';

        $period = self::resolveDhakaPeriod($periodType, $refDate);
        $stmt   = self::getFinancialStatement($userId, $period['start_date'], $period['end_date']);
        $perf   = self::getProductPerformance($userId, $period['start_date'], $period['end_date']);
        $expBrk = Expense::getBreakdown($userId, $period['start_date'], $period['end_date']);

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel Bangla compatibility

        fputcsv($fh, ['EquityFlow Financial Report', strtoupper($period['period_type']), $period['start_date'] . ' to ' . $period['end_date'], 'Asia/Dhaka']);
        fputcsv($fh, []);
        fputcsv($fh, ['Metric', 'Amount (BDT)']);
        fputcsv($fh, ['Revenue (Gross Sales)', number_format($stmt['revenue'], 2, '.', '')]);
        fputcsv($fh, ['Cost of Goods Sold (COGS)', number_format($stmt['cogs'], 2, '.', '')]);
        fputcsv($fh, ['Discounts', number_format($stmt['discounts'], 2, '.', '')]);
        fputcsv($fh, ['Returns / Voided', number_format($stmt['returns'], 2, '.', '')]);
        fputcsv($fh, ['Estimated Gross Profit', number_format($stmt['gross_profit'], 2, '.', '')]);
        fputcsv($fh, ['Operating Expenses', number_format($stmt['operating_expenses'], 2, '.', '')]);
        fputcsv($fh, ['Net Profit', number_format($stmt['net_profit'], 2, '.', '')]);
        fputcsv($fh, []);
        fputcsv($fh, ['Collections & Balances (Separate from Profit)', 'Amount (BDT)']);
        fputcsv($fh, ['Cash Received', number_format($stmt['cash_received'], 2, '.', '')]);
        fputcsv($fh, ['bKash Received', number_format($stmt['bkash_received'], 2, '.', '')]);
        fputcsv($fh, ['Nagad Received', number_format($stmt['nagad_received'], 2, '.', '')]);
        fputcsv($fh, ['Bank Received', number_format($stmt['bank_received'], 2, '.', '')]);
        fputcsv($fh, ['Credit Sales (Baki)', number_format($stmt['credit_sales_baki'], 2, '.', '')]);
        fputcsv($fh, ['Customer Payments (Joma)', number_format($stmt['customer_joma'], 2, '.', '')]);
        fputcsv($fh, ['Total Customer Outstanding', number_format($stmt['total_outstanding'], 2, '.', '')]);
        fputcsv($fh, []);
        fputcsv($fh, ['Expense Breakdown', 'Entries', 'Amount (BDT)']);
        foreach ($expBrk as $eb) {
            fputcsv($fh, [(string)$eb['category'], (int)$eb['entry_count'], number_format((float)$eb['total_amount'], 2, '.', '')]);
        }
        fputcsv($fh, []);
        fputcsv($fh, ['Best-Selling Products', 'Qty Sold', 'Revenue (BDT)']);
        foreach ($perf['best_selling'] as $bp) {
            fputcsv($fh, [(string)$bp['name'], number_format((float)$bp['qty_sold'], 2, '.', ''), number_format((float)$bp['sales_revenue'], 2, '.', '')]);
        }

        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);
        return $csv !== false ? $csv : '';
    }
}
