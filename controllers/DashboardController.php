<?php
declare(strict_types=1);

/**
 * controllers/DashboardController.php
 * -----------------------------------------------------------------------------
 * Protected shop overview dashboard.
 *
 * Enforces active authentication using require_login() and prepares the
 * 4 summary card values using real database queries scoped to the logged-in user:
 *   1. Total Customers: SELECT COUNT(*) FROM customers WHERE user_id = :uid
 *   2. Total Outstanding (Due): SELECT COALESCE(SUM(balance), 0.00) FROM customers WHERE user_id = :uid AND balance > 0
 *   3. Low-Stock Items: SELECT COUNT(*) FROM products WHERE user_id = :uid AND stock <= min_stock
 *   4. This Month's Collections: SELECT COALESCE(SUM(t.amount), 0.00) FROM transactions t
 *      JOIN customers c ON t.cust_id = c.cust_id
 *      WHERE c.user_id = :uid AND t.type = 'payment'
 *        AND YEAR(t.created_at) = YEAR(CURDATE()) AND MONTH(t.created_at) = MONTH(CURDATE())
 *
 * All queries are strictly scoped to user_id via PDO prepared statements.
 * -----------------------------------------------------------------------------
 * Rules:
 *   • Prepared statements only
 *   • Strictly zero JavaScript
 *   • htmlspecialchars via e() on all output
 *   • Money displayed as ৳ with 2 decimals
 *   • All strings from lang files via t()
 *   • Beginner-readable code with short comments
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/lang.php';
require_once __DIR__ . '/../config/auth_guard.php';
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/Supplier.php';
require_once __DIR__ . '/../models/Report.php';
require_once __DIR__ . '/../models/Expense.php';
require_once __DIR__ . '/../models/CashBook.php';

class DashboardController {
    /**
     * Display the protected shop overview dashboard.
     */
    public function index(): void {
        // Enforce active login and 30-minute inactivity timeout
        require_login();

        $userId = (int)$_SESSION['user_id'];
        $draft  = $_SESSION['purchase_draft'][$userId] ?? ['items' => []];
        release_session_lock_for_get();

        $pdo = Database::getConnection();
        $todayDhaka = Expense::todayDhaka();

        // Today's full financial statement (Asia/Dhaka)
        $todayStmt = Report::getFinancialStatement($userId, $todayDhaka, $todayDhaka);
        $cashBook  = CashBook::getDailySummary($userId, $todayDhaka, false);

        // Fetch low-stock and out-of-stock items for the dashboard panel
        $stmtLowStockItems = $pdo->prepare(
            'SELECT * FROM products WHERE user_id = :uid AND stock <= min_stock ORDER BY stock ASC, name ASC LIMIT 10'
        );
        $stmtLowStockItems->execute(['uid' => $userId]);
        $lowStockProducts = $stmtLowStockItems->fetchAll();

        if (count($lowStockProducts) < 10) {
            $lowStockCount = count($lowStockProducts);
        } else {
            $stmtLowStockCount = $pdo->prepare('SELECT COUNT(*) FROM products WHERE user_id = :uid AND stock <= min_stock');
            $stmtLowStockCount->execute(['uid' => $userId]);
            $lowStockCount = (int)$stmtLowStockCount->fetchColumn();
        }

        $stats = [
            'today_total_sales' => $todayStmt['net_sales'],
            'cash_received'     => $todayStmt['cash_received'],
            'bkash_received'    => $todayStmt['bkash_received'],
            'nagad_received'    => $todayStmt['nagad_received'],
            'credit_sales_baki' => $todayStmt['credit_sales_baki'],
            'customer_joma'     => $todayStmt['customer_joma'],
            'today_expenses'    => $todayStmt['operating_expenses'],
            'gross_profit'      => $todayStmt['gross_profit'],
            'net_profit'        => $todayStmt['net_profit'],
            'total_outstanding' => $todayStmt['total_outstanding'],
            'closing_cash'      => $cashBook['closing_cash'],
            'low_stock'         => $lowStockCount,
        ];

        foreach ($lowStockProducts as &$item) {
            $item['status_info'] = Product::computeStatus((float)$item['stock'], (float)$item['min_stock']);
        }
        unset($item);

        // Fetch recent transactions (both customer ledger transactions & walk-in quick sales)
        $stmtRecentTxns = $pdo->prepare(
            "SELECT t.txn_id, t.type, t.payment_method, t.amount, t.note, t.created_at,
                    c.cust_id, c.name AS customer_name
             FROM transactions t
             JOIN customers c ON t.cust_id = c.cust_id
             WHERE c.user_id = :uid
             ORDER BY t.created_at DESC, t.txn_id DESC
             LIMIT 10"
        );
        $stmtRecentTxns->execute([':uid' => $userId]);
        $recentTransactions = $stmtRecentTxns->fetchAll();

        $draftTotal = 0.0;
        foreach ($draft['items'] as $it) {
            $draftTotal = round($draftTotal + (float)$it['line_total'], 2);
        }

        // Page title and active navigation slug
        $pageTitle  = t('nav_dashboard');
        $activePage = 'dashboard';

        // Render layout: header, dashboard view, footer
        require __DIR__ . '/../views/layout/header.php';
        require __DIR__ . '/../views/dashboard/index.php';
        require __DIR__ . '/../views/layout/footer.php';
    }

    /**
     * handleRequest() — called by the front controller.
     * Dashboard has no sub-actions; always delegates to index().
     */
    public function handleRequest(): void {
        $this->index();
    }
}
