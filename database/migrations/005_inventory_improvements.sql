-- =============================================================================
-- Migration 005: Grocery Inventory Movements, Units, SKU/Barcode & Expiry
-- Incremental migration — preserves all existing products, customers & txns.
-- =============================================================================

ALTER TABLE `products`
    ADD COLUMN `sku` VARCHAR(64) NULL AFTER `name`,
    ADD COLUMN `barcode` VARCHAR(64) NULL AFTER `sku`,
    ADD COLUMN `base_unit` ENUM('piece','packet','dozen','kg','g','litre','ml','carton') NOT NULL DEFAULT 'piece' AFTER `category`,
    ADD COLUMN `reorder_level` DECIMAL(12,2) NOT NULL DEFAULT 10.00 AFTER `min_stock`,
    ADD UNIQUE KEY `uq_user_product_sku` (`user_id`, `sku`),
    ADD INDEX `idx_products_barcode` (`barcode`);

CREATE TABLE IF NOT EXISTS `inventory_movements` (
    `movement_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `prod_id` INT UNSIGNED NOT NULL,
    `movement_type` ENUM('opening','received','sold','damaged','expired','adjustment','returned') NOT NULL,
    `qty_change` DECIMAL(12,2) NOT NULL,
    `balance_after` DECIMAL(12,2) NOT NULL,
    `unit` VARCHAR(20) NOT NULL DEFAULT 'piece',
    `input_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `conversion_factor` DECIMAL(12,4) NOT NULL DEFAULT 1.0000,
    `unit_cost` DECIMAL(12,2) NULL,
    `batch_no` VARCHAR(64) NULL,
    `expiry_date` DATE NULL,
    `reason` VARCHAR(255) NULL,
    `reference_txn_id` INT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_inv_mov_user_prod_date` (`user_id`, `prod_id`, `created_at`),
    INDEX `idx_inv_mov_type` (`movement_type`),
    INDEX `idx_inv_mov_expiry` (`expiry_date`),
    CONSTRAINT `fk_inv_mov_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_inv_mov_product`
        FOREIGN KEY (`prod_id`) REFERENCES `products` (`prod_id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_inv_mov_txn`
        FOREIGN KEY (`reference_txn_id`) REFERENCES `transactions` (`txn_id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill opening stock movements for existing products so stock reconciles 1:1
INSERT INTO `inventory_movements` (
    `user_id`, `prod_id`, `movement_type`, `qty_change`, `balance_after`,
    `unit`, `input_qty`, `conversion_factor`, `unit_cost`, `reason`, `created_at`
)
SELECT
    p.`user_id`, p.`prod_id`, 'opening', p.`stock`, p.`stock`,
    p.`base_unit`, p.`stock`, 1.0000, p.`cost_price`, 'Initial opening balance backfill', p.`created_at`
FROM `products` p
WHERE p.`stock` > 0
  AND NOT EXISTS (
      SELECT 1 FROM `inventory_movements` im WHERE im.`prod_id` = p.`prod_id`
  );
