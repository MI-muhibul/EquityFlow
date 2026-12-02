-- Migration 007: Supplier Management, Purchase Invoices, Multi-Batch Costing,
-- Payment Methods, and POS Favorites.

CREATE TABLE IF NOT EXISTS suppliers (
    supplier_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    address VARCHAR(255) NULL,
    balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_suppliers_user (user_id, name),
    CONSTRAINT fk_suppliers_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchases (
    purchase_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    supplier_id INT UNSIGNED NOT NULL,
    invoice_no VARCHAR(50) NOT NULL,
    purchase_date DATE NOT NULL,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    due_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    payment_status ENUM('paid','partial','unpaid') NOT NULL DEFAULT 'unpaid',
    payment_method ENUM('cash','bkash','nagad','bank','other') NOT NULL DEFAULT 'cash',
    note VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_purchases_user_invoice (user_id, invoice_no),
    INDEX idx_purchases_supplier (user_id, supplier_id, purchase_date),
    CONSTRAINT fk_purchases_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_purchases_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(supplier_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_items (
    purchase_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    purchase_id INT UNSIGNED NOT NULL,
    prod_id INT UNSIGNED NOT NULL,
    product_name VARCHAR(150) NOT NULL,
    input_qty DECIMAL(12,2) NOT NULL,
    input_unit VARCHAR(30) NOT NULL,
    conversion_factor DECIMAL(12,4) NOT NULL DEFAULT 1.0000,
    base_qty DECIMAL(12,2) NOT NULL,
    unit_cost DECIMAL(12,2) NOT NULL,
    line_total DECIMAL(12,2) NOT NULL,
    batch_no VARCHAR(60) NULL,
    expiry_date DATE NULL,
    INDEX idx_pitems_purchase (purchase_id),
    INDEX idx_pitems_prod (prod_id),
    CONSTRAINT fk_pitems_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(purchase_id) ON DELETE CASCADE,
    CONSTRAINT fk_pitems_prod FOREIGN KEY (prod_id) REFERENCES products(prod_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS supplier_payments (
    sup_pay_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    supplier_id INT UNSIGNED NOT NULL,
    purchase_id INT UNSIGNED NULL,
    amount DECIMAL(12,2) NOT NULL,
    payment_method ENUM('cash','bkash','nagad','bank','other') NOT NULL DEFAULT 'cash',
    payment_date DATE NOT NULL,
    note VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sup_pay_supplier (user_id, supplier_id, payment_date),
    CONSTRAINT fk_sup_pay_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_sup_pay_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(supplier_id) ON DELETE RESTRICT,
    CONSTRAINT fk_sup_pay_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(purchase_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_batches (
    batch_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    prod_id INT UNSIGNED NOT NULL,
    purchase_id INT UNSIGNED NULL,
    batch_no VARCHAR(60) NOT NULL,
    expiry_date DATE NULL,
    qty_received DECIMAL(12,2) NOT NULL,
    qty_remaining DECIMAL(12,2) NOT NULL,
    unit_cost DECIMAL(12,2) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_batches_prod (user_id, prod_id, expiry_date),
    CONSTRAINT fk_batches_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_batches_prod FOREIGN KEY (prod_id) REFERENCES products(prod_id) ON DELETE CASCADE,
    CONSTRAINT fk_batches_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(purchase_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE transactions
    ADD COLUMN IF NOT EXISTS payment_method ENUM('cash','bkash','nagad','bank','other','credit') NOT NULL DEFAULT 'credit' AFTER type;

ALTER TABLE quick_sales
    MODIFY COLUMN payment_method ENUM('cash','bkash','nagad','bank','other','baki') NOT NULL DEFAULT 'cash';

ALTER TABLE products
    ADD COLUMN IF NOT EXISTS is_favorite TINYINT(1) NOT NULL DEFAULT 0 AFTER reorder_level;
