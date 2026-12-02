-- =============================================================================
-- Migration 003: Soft Delete Support for Customers
-- =============================================================================

ALTER TABLE `customers`
    ADD COLUMN `deleted_at` DATETIME NULL AFTER `created_at`,
    ADD INDEX `idx_customers_deleted_at` (`deleted_at`);
