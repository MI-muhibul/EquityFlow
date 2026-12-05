# AGENT.md — EquityFlow Engineering & Agent Guide

This document describes the architecture, conventions, security invariants, financial rules, and test commands for **EquityFlow** so engineers and AI coding agents can work safely and consistently.

---

## 1. Project Overview & Stack

- **Purpose:** Bilingual (`বাংলা` / `English`) digital **Khata** credit ledger, inventory, and financial reporting system for small grocery and retail shops in Bangladesh.
- **Stack:** PHP 8.x (OOP + MVC, no framework), MySQL / MariaDB (`InnoDB`, `utf8mb4`, PDO + BCMath), HTML5, CSS3 (Glassmorphism dark theme).
- **Zero-JS Policy:** No JavaScript frameworks or external scripts. Minimal inline HTML attributes (such as `onsubmit` button disable on transaction submit) are permitted only where explicitly required.
- **Timezone:** `Asia/Dhaka` (`+06:00`) enforced in both [index.php](index.php) (`date_default_timezone_set('Asia/Dhaka')`) and [config/Database.php](config/Database.php) (`SET time_zone = '+06:00'`).

---

## 2. Directory Structure

```text
EquityFlow/
├── assets/css/style.css     # Dual-theme Light & Dark CSS, responsive layout, print CSS
├── backups/                 # Local user-scoped .sql dumps (.htaccess protected)
├── config/
│   ├── auth_guard.php       # require_login(), redirect_if_logged_in(), secure_logout()
│   ├── constants.php        # Precedence: real env > .env > config/config.php > defaults; APP_CURRENCY, APP_URL
│   ├── csrf.php             # csrf_token(), csrf_field(), csrf_verify(), form_id_create/consume()
│   ├── Database.php         # Singleton PDO connection (native prepared statements, +06:00)
│   ├── env.php              # Minimal .env loader (never overwrites real env vars)
│   ├── lang.php             # t(), _e(), set_lang() (host-validated redirect)
│   └── session.php          # Hardened cookie session + 30m inactivity timeout
├── controllers/             # AuthController, CustomerController, DashboardController,
│                            # ProductController, ReportController, SettingController,
│                            # TransactionController, HomeController, BackupController
├── database/
│   ├── schema.sql           # Full schema (utf8mb4, InnoDB)
│   ├── seed.sql             # Initial demo dataset
│   └── migrations/          # Incremental SQL migrations (002..005)
├── helpers/
│   ├── chart.php            # Pure inline SVG bar comparison chart
│   ├── format.php           # e(), format_money(), format_qty(), flash_set(), flash_show()
│   ├── input.php            # input_string(), input_decimal(), input_int()
│   ├── sparkline.php        # Pure inline SVG profit sparkline
│   └── validation.php       # BD phone & numeric helpers
├── lang/                    # bn.php & en.php (must maintain 1:1 key parity)
├── models/                  # Backup, Customer, Product, Report, Setting, Transaction, User
├── tests/                   # CLI-only test scripts + .htaccess ("Require all denied")
├── views/                   # Server-rendered PHP templates (layout/header.php has top-right hamburger menu)
├── index.php                # Front controller, security headers, /health check, route whitelist
├── Dockerfile               # Render PHP 8.3 + Apache container (binds 0.0.0.0:$PORT)
└── render.yaml              # Render deployment blueprint (Docker + TiDB Cloud env vars)
```

---

## 3. Security & Auth Invariants

- **HTTP Security Headers:** [index.php](index.php) sends `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin`, and `Content-Security-Policy` before output. `display_errors` is disabled when `APP_ENV !== 'local'`.
- **Input Validation:** Always parse `$_POST` / `$_GET` through `helpers/input.php` (`input_string()`, `input_decimal()`, `input_int()`) using DB column limits (`name`: 100, `email`: 191, `shop_name`: 150, `phone`: 20, `note`: 255, `category`: 100, product `name`: 150, money max: `9999999999.99`).
- **CSRF & Double-Submit:**
  - Every `POST` handler (including `logout`) must call `csrf_verify($_POST['csrf_token'] ?? null)`.
  - `TransactionController::create()` also enforces one-time `form_id_consume($_POST['form_id'] ?? null, 'txn_create')`.
- **Authentication & Lockout:**
  - Failed logins are tracked in `login_attempts` keyed by `(lower(email), ip)` and mirrored to `users.locked_until` (`MAX_FAILED_ATTEMPTS = 5`, `LOCKOUT_TIME = 900`). Permanent `users.locked` is unused.
  - Unknown/passwordless emails run `password_verify()` against `User::DUMMY_BCRYPT_HASH` and receive identical generic errors (`t('wrong_credentials')` / `t('too_many_attempts')`).
  - Google OAuth linking clears any pre-existing `password_hash` and prompts the user to set a new password.
  - `GOOGLE_REDIRECT_URI` is derived from `APP_URL` in `.env` (never from `HTTP_HOST`).
- **Multi-Tenant Isolation:** Every read/write model query must be scoped to `user_id` (`current_user_id()`). Unauthorized IDs must return HTTP `404`.
- **Output Escaping:** Escape all dynamic output with `e()`.

---

## 4. Financial & Data Integrity Rules

- **Currency & Precision:** Use `APP_CURRENCY` (`৳`) via `format_money()`. Stored money and `stock`/`min_stock` use `DECIMAL(12,2)` (cast stock/min_stock as `(float)`, display with `format_qty()`). Financial arithmetic in `Transaction::record()` uses **BCMath** (`bcadd`, `bcsub`, `bcmul`, `bcdiv`, `bccomp`) with HALF_UP rounding.
- **Transactions (`models/Transaction.php`):**
  - Wrap customer lock (`SELECT ... FROM customers ... AND deleted_at IS NULL FOR UPDATE`), product locks, stock deductions, `transactions`, `sale_items`, `customers.balance` update, and `ledger_entries` (1:1 audit row) in a single PDO transaction.
  - Itemized credit sales compute subtotal on the server from `products.retail_price * qty`.
  - Reject `directAmount > subtotal` (`error_amount_exceeds_subtotal`), `discount > subtotal` (`error_discount_exceeds_subtotal`), `discount < 0`, `amount <= 0`, `payment > balance`, `credit` exceeding `credit_limit`, and `items[]` on `payment`.
  - Scale `sale_items.unit_price` proportionally on discounted sales (rounding remainder on the last item) so `SUM(unit_price * qty)` equals `transactions.amount`.
- **Customer Soft Delete:** `Customer::delete()` sets `deleted_at = NOW()` only when `balance = 0`. Active customer queries filter `deleted_at IS NULL`, while historical transaction/receipt joins keep deleted customers visible.
- **Reports (`models/Report.php`):** Snapshot `DELETE + INSERT` runs in a single PDO transaction, logs errors via `error_log()`, and skips future months.
- **Shop Name:** `users.shop_name` is the single source of truth across Settings, Session, and Receipts.
- **Inventory Movements & Units (`models/Product.php`):**
  - `inventory_movements` tracks `opening`, `received`, `sold`, `damaged`, `expired`, `adjustment`, and `returned` movements with `balance_after`, `unit`, `input_qty`, `conversion_factor`, `batch_no`, `expiry_date`, `reason`, and `reference_txn_id`.
  - Supports 8 units (`piece`, `packet`, `dozen`, `kg`, `g`, `litre`, `ml`, `carton`) and automatic conversion (`Product::convertToBaseUnit()`, e.g. `1 carton = 24 packets`, `0.5 kg = 500 g`).
  - Never silently clamps negative stock; rejects unauthorized negative deductions (`error_stock_negative_blocked`).
  - Products support unique per-shop `sku`, optional `barcode`, `reorder_level`, expiry alerts (`getExpiryAlerts()`), valuation (`getInventoryValuation()`), and movement reconciliation (`reconcileStock()`).

---

## 5. Testing & Verification Commands

All test scripts live in `tests/` and enforce `PHP_SAPI === 'cli'` (plus `tests/.htaccess` `Require all denied`).

```powershell
# Lint all PHP files
Get-ChildItem -Recurse -Include *.php | ForEach-Object { php -l $_.FullName }

# Financial correctness suite (12 cases including concurrent FOR UPDATE & reconciliation)
php tests/test_financial_correctness.php

# Inventory movements, unit conversions, expiry & concurrent stock deductions
php tests/test_inventory_movements.php

# Discounted sale profit verification
php tests/test_discounted_sale.php

# Atomic rollback verification
php tests/test_rollback.php

# Pagination & filter suite
php tests/test_paginate.php

# Multi-tenant backup isolation, CSRF & path traversal tests (requires running server)
php tests/test_backup_isolation.php http://localhost:8000
```
