-- =============================================================================
-- EquityFlow - Database Schema (Multi-Tenant / Scoped per Shop Owner)
-- Project: Digital Khata Ledger for Small Retail Shops in Bangladesh
-- Engine: MySQL / MariaDB / TiDB (InnoDB, utf8mb4)
-- =============================================================================

CREATE DATABASE IF NOT EXISTS `equityflow`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE `equityflow`;

SET FOREIGN_KEY_CHECKS = 0;

-- -----------------------------------------------------------------------------
-- 1. Table: users
-- Stores authenticated shop owners.
-- Supports email + password (local), Google OAuth 2.0 (google), or linked (both).
-- password_hash is NULL for Google-only accounts.
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
    `user_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(191) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NULL,
    `google_id` VARCHAR(191) NULL UNIQUE,
    `avatar_url` VARCHAR(255) NULL,
    `auth_provider` ENUM('local', 'google', 'both') NOT NULL DEFAULT 'local',
    `pin_hash` VARCHAR(255) NULL,
    `shop_name` VARCHAR(150) NOT NULL,
    `failed_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `locked` TINYINT(1) NOT NULL DEFAULT 0,
    `locked_until` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_login` DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 1b. Table: login_attempts
-- Tracks failed login attempts by normalized (email, ip) so unknown emails
-- share the same rate-limit / lockout behavior as registered accounts.
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `login_attempts`;
CREATE TABLE `login_attempts` (
    `email` VARCHAR(191) NOT NULL,
    `ip` VARCHAR(45) NOT NULL,
    `failed_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until` DATETIME NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`email`, `ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. Table: customers
-- Stores customer profiles scoped to a specific shop owner (`user_id`).
-- Phone numbers are unique per shop owner: UNIQUE(user_id, phone).
-- Indexes on name, phone, and user_id.
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `customers`;
CREATE TABLE `customers` (
    `cust_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `address` TEXT NULL,
    `balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `credit_limit` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `join_date` DATE NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `deleted_at` DATETIME NULL,
    UNIQUE KEY `uq_user_phone` (`user_id`, `phone`),
    INDEX `idx_customers_user_id` (`user_id`),
    INDEX `idx_customers_name` (`name`),
    INDEX `idx_customers_phone` (`phone`),
    INDEX `idx_customers_deleted_at` (`deleted_at`),
    CONSTRAINT `fk_customers_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. Table: transactions
-- Records daily Khata entries (credit/baki vs payment/joma).
-- Indexes: transactions.created_at, transactions.cust_id.
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `transactions`;
CREATE TABLE `transactions` (
    `txn_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `cust_id` INT UNSIGNED NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `type` ENUM('credit', 'payment') NOT NULL,
    `note` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_transactions_cust_id` (`cust_id`),
    INDEX `idx_transactions_created_at` (`created_at`),
    CONSTRAINT `fk_transactions_customer`
        FOREIGN KEY (`cust_id`) REFERENCES `customers` (`cust_id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. Table: products
-- Inventory items scoped to a specific shop owner (`user_id`).
-- Product names are unique per shop owner: UNIQUE(user_id, name).
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `products`;
CREATE TABLE `products` (
    `prod_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `sku` VARCHAR(64) NULL,
    `barcode` VARCHAR(64) NULL,
    `category` VARCHAR(100) NOT NULL,
    `base_unit` ENUM('piece','packet','dozen','kg','g','litre','ml','carton') NOT NULL DEFAULT 'piece',
    `retail_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `cost_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `stock` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `min_stock` DECIMAL(12,2) NOT NULL DEFAULT 5.00,
    `reorder_level` DECIMAL(12,2) NOT NULL DEFAULT 10.00,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_user_product_name` (`user_id`, `name`),
    UNIQUE KEY `uq_user_product_sku` (`user_id`, `sku`),
    INDEX `idx_products_user_id` (`user_id`),
    INDEX `idx_products_category` (`category`),
    INDEX `idx_products_barcode` (`barcode`),
    CONSTRAINT `fk_products_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 5. Table: sale_items
-- Line items associated with credit sales transactions.
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `sale_items`;
CREATE TABLE `sale_items` (
    `item_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `txn_id` INT UNSIGNED NOT NULL,
    `prod_id` INT UNSIGNED NOT NULL,
    `qty` DECIMAL(10,2) NOT NULL DEFAULT 1.00,
    `unit_price` DECIMAL(12,2) NOT NULL,
    `unit_cost` DECIMAL(12,2) NOT NULL,
    INDEX `idx_sale_items_txn_id` (`txn_id`),
    INDEX `idx_sale_items_prod_id` (`prod_id`),
    CONSTRAINT `fk_sale_items_transaction`
        FOREIGN KEY (`txn_id`) REFERENCES `transactions` (`txn_id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_sale_items_product`
        FOREIGN KEY (`prod_id`) REFERENCES `products` (`prod_id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 6. Table: ledger_entries
-- Audit ledger trail mapping each transaction to an authorized owner (`user_id`).
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `ledger_entries`;
CREATE TABLE `ledger_entries` (
    `ledger_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `owner_id` INT UNSIGNED NOT NULL,
    `txn_id` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ledger_entries_owner_id` (`owner_id`),
    INDEX `idx_ledger_entries_txn_id` (`txn_id`),
    CONSTRAINT `fk_ledger_entries_owner`
        FOREIGN KEY (`owner_id`) REFERENCES `users` (`user_id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_ledger_entries_transaction`
        FOREIGN KEY (`txn_id`) REFERENCES `transactions` (`txn_id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 7. Table: reports
-- Pre-computed financial aggregations scoped to a specific shop owner (`user_id`).
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `reports`;
CREATE TABLE `reports` (
    `report_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `period` VARCHAR(50) NOT NULL,
    `type` VARCHAR(50) NOT NULL,
    `total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `generated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_reports_user_id` (`user_id`),
    INDEX `idx_reports_period` (`period`),
    INDEX `idx_reports_type` (`type`),
    CONSTRAINT `fk_reports_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 8. Table: settings
-- Key-value storage for shop configuration, scoped to shop owner (`user_id`).
-- PRIMARY KEY: (user_id, skey).
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `settings`;
CREATE TABLE `settings` (
    `user_id` INT UNSIGNED NOT NULL,
    `skey` VARCHAR(64) NOT NULL,
    `svalue` TEXT NULL,
    PRIMARY KEY (`user_id`, `skey`),
    CONSTRAINT `fk_settings_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 8. Table: inventory_movements
-- Auditable stock movement ledger scoped to user_id & prod_id.
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `inventory_movements`;
CREATE TABLE `inventory_movements` (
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

-- -----------------------------------------------------------------------------
-- 9. Tables: quick_sales & quick_sale_items (POS Counter)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `quick_sale_items`;
DROP TABLE IF EXISTS `quick_sales`;
CREATE TABLE `quick_sales` (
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

CREATE TABLE `quick_sale_items` (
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

-- Migration 007 & 008 tables
CREATE TABLE IF NOT EXISTS `suppliers` (
    `supplier_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `phone` VARCHAR(30) NOT NULL,
    `address` VARCHAR(255) NULL,
    `balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `notes` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_suppliers_user` (`user_id`, `name`),
    CONSTRAINT `fk_suppliers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `purchases` (
    `purchase_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `supplier_id` INT UNSIGNED NOT NULL,
    `invoice_no` VARCHAR(50) NOT NULL,
    `purchase_date` DATE NOT NULL,
    `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `due_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `payment_status` ENUM('paid','partial','unpaid') NOT NULL DEFAULT 'unpaid',
    `payment_method` ENUM('cash','bkash','nagad','bank','other') NOT NULL DEFAULT 'cash',
    `note` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_purchases_user_invoice` (`user_id`, `invoice_no`),
    INDEX `idx_purchases_supplier` (`user_id`, `supplier_id`, `purchase_date`),
    CONSTRAINT `fk_purchases_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_purchases_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`supplier_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `purchase_items` (
    `purchase_item_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `purchase_id` INT UNSIGNED NOT NULL,
    `prod_id` INT UNSIGNED NOT NULL,
    `product_name` VARCHAR(150) NOT NULL,
    `input_qty` DECIMAL(12,2) NOT NULL,
    `input_unit` VARCHAR(30) NOT NULL,
    `conversion_factor` DECIMAL(12,4) NOT NULL DEFAULT 1.0000,
    `base_qty` DECIMAL(12,2) NOT NULL,
    `unit_cost` DECIMAL(12,2) NOT NULL,
    `line_total` DECIMAL(12,2) NOT NULL,
    `batch_no` VARCHAR(60) NULL,
    `expiry_date` DATE NULL,
    INDEX `idx_pitems_purchase` (`purchase_id`),
    INDEX `idx_pitems_prod` (`prod_id`),
    CONSTRAINT `fk_pitems_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`purchase_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pitems_prod` FOREIGN KEY (`prod_id`) REFERENCES `products` (`prod_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `supplier_payments` (
    `sup_pay_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `supplier_id` INT UNSIGNED NOT NULL,
    `purchase_id` INT UNSIGNED NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `payment_method` ENUM('cash','bkash','nagad','bank','other') NOT NULL DEFAULT 'cash',
    `payment_date` DATE NOT NULL,
    `note` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_sup_pay_supplier` (`user_id`, `supplier_id`, `payment_date`),
    CONSTRAINT `fk_sup_pay_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sup_pay_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`supplier_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_sup_pay_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`purchase_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_batches` (
    `batch_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `prod_id` INT UNSIGNED NOT NULL,
    `purchase_id` INT UNSIGNED NULL,
    `batch_no` VARCHAR(60) NOT NULL,
    `expiry_date` DATE NULL,
    `qty_received` DECIMAL(12,2) NOT NULL,
    `qty_remaining` DECIMAL(12,2) NOT NULL,
    `unit_cost` DECIMAL(12,2) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_batches_prod` (`user_id`, `prod_id`, `expiry_date`),
    CONSTRAINT `fk_batches_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_batches_prod` FOREIGN KEY (`prod_id`) REFERENCES `products` (`prod_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_batches_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`purchase_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `expenses` (
    `expense_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `category` ENUM('rent','electricity','wages','transport','internet','other') NOT NULL DEFAULT 'other',
    `amount` DECIMAL(12,2) NOT NULL,
    `payment_method` ENUM('cash','bkash','nagad','bank','other') NOT NULL DEFAULT 'cash',
    `expense_date` DATE NOT NULL,
    `description` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_expenses_user_date` (`user_id`, `expense_date`, `category`),
    CONSTRAINT `fk_expenses_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cash_book_daily` (
    `cash_day_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `business_date` DATE NOT NULL,
    `opening_cash` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `note` VARCHAR(255) NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_cash_book_user_date` (`user_id`, `business_date`),
    CONSTRAINT `fk_cash_book_daily_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cash_book_entries` (
    `entry_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `business_date` DATE NOT NULL,
    `entry_type` ENUM('refund','withdrawal') NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `note` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_cb_entries_user_date` (`user_id`, `business_date`, `entry_type`),
    CONSTRAINT `fk_cb_entries_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
