-- =============================================================================
-- Migration 010: Link products.supplier_id -> suppliers.supplier_id
-- Safe & idempotent for MySQL / MariaDB / TiDB
-- =============================================================================

USE `equityflow`;

ALTER TABLE `products`
    ADD COLUMN IF NOT EXISTS `supplier_id` INT UNSIGNED NULL AFTER `user_id`;

CREATE INDEX IF NOT EXISTS `idx_products_user_supplier`
    ON `products` (`user_id`, `supplier_id`);

ALTER TABLE `products`
    ADD CONSTRAINT `fk_products_supplier`
    FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`supplier_id`)
    ON DELETE SET NULL;
