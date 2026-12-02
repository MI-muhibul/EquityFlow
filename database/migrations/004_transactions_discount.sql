-- =============================================================================
-- Migration 004: Explicit Discount Tracking on Transactions
-- =============================================================================

ALTER TABLE `transactions`
    ADD COLUMN `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `amount`;
