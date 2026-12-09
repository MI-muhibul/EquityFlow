<?php
declare(strict_types=1);

/**
 * controllers/ReportController.php
 * -----------------------------------------------------------------------------
 * Controller handling shop analytics and financial reports:
 *   - Monthly summary calculation & breakdown scoped to current_user_id()
 *   - Month/Year selector via GET parameters
 *   - Automatic saving to `reports` table with user_id
 *   - Outstanding customer balances list sorted DESC
 *   - Zero JavaScript SVG comparison bar chart
 * -----------------------------------------------------------------------------
 * Rules:
 *   - require_login() enforced
 *   - All reads & writes strictly scoped to current_user_id()
 *   - Zero JavaScript
 *   - Prepared statements only via models
 *   - htmlspecialchars on all output via e()
 *   - Money formatted as ৳ with 2 decimals
 *   - Bilingual strings from lang packs via t()
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/auth_guard.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../helpers/input.php';
require_once __DIR__ . '/../helpers/chart.php';
require_once __DIR__ . '/../models/Report.php';
require_once __DIR__ . '/../models/Expense.php';

class ReportController
{
    /**
     * Dispatcher method called by router.
     */
    public function handleRequest(): void
    {
        require_login();

        $action = isset($_GET['action']) && is_string($_GET['action']) ? trim($_GET['action']) : 'index';

        switch ($action) {
            case 'export_csv':
                $this->exportCsv();
                break;
            case 'profit_modal':
                $this->profitModal();
                break;
            case 'index':
            default:
                $this->index();
                break;
        }
    }

    public function exportCsv(): void
    {
        $userId     = current_user_id() ?? (int)$_SESSION['user_id'];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $periodType = input_string($_GET, 'period', 20) ?: 'daily';
        $refDate    = input_date($_GET, 'date') ?? Expense::todayDhaka();
        $periodInfo = Report::resolveDhakaPeriod($periodType, $refDate);
        $csv        = Report::exportFinancialCsv($userId, $periodInfo['period_type'], $periodInfo['ref_date']);

        $filename = 'equityflow-report-' . preg_replace('/[^a-z0-9_-]/i', '', $periodInfo['period_type']) . '-' . date('Ymd') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $csv;
        exit;
    }

    /**
     * Build the period-filtered profit & performance report payload (shared by index and AJAX modal).
     *
     * @return array{periodInfo: array, statement: array, productPerf: array, expenseBreakdown: array, profitTrends: array}
     */
    private function buildProfitReportData(int $userId, string $periodType, string $refDate): array
    {
        $periodInfo       = Report::resolveDhakaPeriod($periodType, $refDate);
        $statement        = Report::getFinancialStatement($userId, $periodInfo['start_date'], $periodInfo['end_date']);
        $productPerf      = Report::getProductPerformance($userId, $periodInfo['start_date'], $periodInfo['end_date']);
        $expenseBreakdown = Expense::getBreakdown($userId, $periodInfo['start_date'], $periodInfo['end_date']);

        if ($periodInfo['period_type'] === 'monthly') {
            $trendEnd     = $periodInfo['end_date'];
            $trendStart   = (new \DateTimeImmutable($trendEnd, new \DateTimeZone('Asia/Dhaka')))->modify('-6 days')->format('Y-m-d');
            $profitTrends = Report::getProfitTrends($userId, $trendStart, $trendEnd);
        } else {
            $singleDay    = ($periodInfo['start_date'] === $periodInfo['end_date']) ? $statement : null;
            $profitTrends = Report::getProfitTrends($userId, $periodInfo['start_date'], $periodInfo['end_date'], $singleDay);
        }

        return [
            'periodInfo'       => $periodInfo,
            'statement'        => $statement,
            'productPerf'      => $productPerf,
            'expenseBreakdown' => $expenseBreakdown,
            'profitTrends'     => $profitTrends,
        ];
    }

    /**
     * Lightweight HTML partial endpoint for filtering inside the Business Profit & Performance modal.
     */
    public function profitModal(): void
    {
        $userId     = current_user_id() ?? (int)$_SESSION['user_id'];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $periodType = input_string($_GET, 'period', 20) ?: 'daily';
        $refDate    = input_date($_GET, 'date') ?? Expense::todayDhaka();

        $reportData       = $this->buildProfitReportData($userId, $periodType, $refDate);
        $periodInfo       = $reportData['periodInfo'];
        $statement        = $reportData['statement'];
        $productPerf      = $reportData['productPerf'];
        $expenseBreakdown = $reportData['expenseBreakdown'];
        $profitTrends     = $reportData['profitTrends'];

        $selectedYear  = input_int($_GET, 'year', 2000, 2100) ?? (int)date('Y');
        $selectedMonth = input_int($_GET, 'month', 1, 12) ?? (int)date('n');

        header('Content-Type: text/html; charset=UTF-8');
        require __DIR__ . '/../views/reports/_profit_report_body.php';
        exit;
    }

    /**
     * Display Monthly Report & Outstanding Balance List for the authenticated user.
     */
    public function index(): void
    {
        $userId = current_user_id() ?? (int)$_SESSION['user_id'];

        // Ensure completed monthly snapshots once per session before releasing the session lock
        Report::ensureCompletedMonthlySnapshots($userId);
        release_session_lock_for_get();

        // 1. Resolve selected Year and Month from GET params (defaults to current)
        $currentYear  = (int) date('Y');
        $currentMonth = (int) date('n');

        $selectedYear  = input_int($_GET, 'year', 2000, 2100) ?? $currentYear;
        $selectedMonth = input_int($_GET, 'month', 1, 12) ?? $currentMonth;

        // 2. Fetch monthly aggregated summary & save snapshot scoped to userId
        $summary = Report::getMonthlySummary($userId, $selectedYear, $selectedMonth);

        // 3. Fetch outstanding customer balances list (sorted by balance DESC) scoped to userId
        $outstandingCustomers = Report::getOutstandingBalances($userId);

        // 4. Fetch available years for selector dropdown scoped to userId
        $availableYears = Report::getAvailableYears($userId);

        // 5. Fetch saved monthly snapshots
        $pastReports = Report::getPastReports($userId);

        // 6. Daily / Weekly / Monthly Financial Statement (Asia/Dhaka)
        $todayDhaka       = Expense::todayDhaka();
        $periodType       = input_string($_GET, 'period', 20) ?: 'daily';
        $refDate          = input_date($_GET, 'date') ?? $todayDhaka;
        $reportData       = $this->buildProfitReportData($userId, $periodType, $refDate);
        $periodInfo       = $reportData['periodInfo'];
        $statement        = $reportData['statement'];
        $productPerf      = $reportData['productPerf'];
        $expenseBreakdown = $reportData['expenseBreakdown'];
        $profitTrends     = $reportData['profitTrends'];

        // Always keep the summary card pinned to today's live numbers (Asia/Dhaka)
        $todayStatement = ($periodInfo['period_type'] === 'daily' && $periodInfo['ref_date'] === $todayDhaka)
            ? $statement
            : Report::getFinancialStatement($userId, $todayDhaka, $todayDhaka);

        $openReportModal = (input_int($_GET, 'open_report', 0, 1) === 1);

        $pageTitle  = t('report_title');
        $activePage = 'reports';

        require __DIR__ . '/../views/layout/header.php';
        require __DIR__ . '/../views/reports/index.php';
        require __DIR__ . '/../views/layout/footer.php';
    }
}
