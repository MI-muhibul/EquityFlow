-- =============================================================================
-- Migration 009: Composite Performance Indexes for Reports, Dashboard & Ledger
-- Safe & idempotent (TiDB / MariaDB CREATE INDEX IF NOT EXISTS)
-- =============================================================================

USE `equityflow`;

CREATE INDEX IF NOT EXISTS `idx_reports_user_period_type`
    ON `reports` (`user_id`, `period`, `type`);

CREATE INDEX IF NOT EXISTS `idx_transactions_cust_type_date`
    ON `transactions` (`cust_id`, `type`, `created_at`);

CREATE INDEX IF NOT EXISTS `idx_customers_user_del_bal`
    ON `customers` (`user_id`, `deleted_at`, `balance`);

CREATE INDEX IF NOT EXISTS `idx_quick_sales_user_status_date`
    ON `quick_sales` (`user_id`, `status`, `created_at`);
