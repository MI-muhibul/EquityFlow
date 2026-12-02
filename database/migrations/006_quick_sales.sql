-- =============================================================================
-- Migration 006: Quick Sale (POS) Tables
-- =============================================================================

CREATE TABLE IF NOT EXISTS `quick_sales` (
    `sale_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `receipt_no` VARCHAR(64) NOT NULL,
    `idempotency_key` VARCHAR(64) NOT NULL,
    `cust_id` INT UNSIGNED NULL,
    `payment_method` ENUM('cash','bkash','nagad','other','baki') NOT NULL DEFAULT 'cash',
    `subtotal_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `change_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `linked_txn_id` INT UNSIGNED NULL,
    `status` ENUM('completed','voided') NOT NULL DEFAULT 'completed',
    `void_reason` VARCHAR(255) NULL,
    `voided_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_quick_sales_user_receipt` (`user_id`, `receipt_no`),
    UNIQUE KEY `uq_quick_sales_user_idem` (`user_id`, `idempotency_key`),
    INDEX `idx_quick_sales_user_date` (`user_id`, `created_at`),
    INDEX `idx_quick_sales_status` (`status`),
    INDEX `idx_quick_sales_txn` (`linked_txn_id`),
    CONSTRAINT `fk_quick_sales_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_quick_sales_customer`
        FOREIGN KEY (`cust_id`) REFERENCES `customers` (`cust_id`)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT `fk_quick_sales_txn`
        FOREIGN KEY (`linked_txn_id`) REFERENCES `transactions` (`txn_id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quick_sale_items` (
    `sale_item_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `sale_id` INT UNSIGNED NOT NULL,
    `prod_id` INT UNSIGNED NOT NULL,
    `product_name` VARCHAR(150) NOT NULL,
    `unit` VARCHAR(20) NOT NULL DEFAULT 'piece',
    `qty` DECIMAL(12,2) NOT NULL,
    `unit_price` DECIMAL(12,2) NOT NULL,
    `unit_cost` DECIMAL(12,2) NOT NULL,
    `line_total` DECIMAL(12,2) NOT NULL,
    INDEX `idx_qs_items_sale` (`sale_id`),
    INDEX `idx_qs_items_prod` (`prod_id`),
    CONSTRAINT `fk_qs_items_sale`
        FOREIGN KEY (`sale_id`) REFERENCES `quick_sales` (`sale_id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_qs_items_product`
        FOREIGN KEY (`prod_id`) REFERENCES `products` (`prod_id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
