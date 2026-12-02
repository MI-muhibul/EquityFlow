# EquityFlow Backup & Restore Procedure

## 1. Multi-Tenant Backup Scope & Security
Every user-initiated SQL backup (`Backup::createDump($userId)`) is strictly scoped to the authenticated shop owner (`user_id`):
- **Included Tables (18):** `customers`, `products`, `inventory_movements`, `suppliers`, `purchases`, `purchase_items`, `supplier_payments`, `product_batches`, `transactions`, `sale_items`, `quick_sales`, `quick_sale_items`, `ledger_entries`, `expenses`, `cash_book_daily`, `cash_book_entries`, `reports`, and `settings`.
- **Excluded Tables:** `users` (authentication credentials, `password_hash`, `google_id`, and `pin_hash` are **never** exported).
- **Download Security:** `Backup::getDownloadPath()` enforces basename equality, null-byte/dot-dot rejection, strict filename regex matching the authenticated `user_id`, and `realpath()` verification inside `backups/`. Direct HTTP access to `backups/` is blocked by `.htaccess`.

## 2. Vercel Serverless (`/tmp`) Limitation
On read-only serverless platforms such as Vercel, `backups/` is not writable across invocations, so `Backup::getBackupDir()` falls back to `sys_get_temp_dir()/equityflow_backups` (`/tmp`). Because `/tmp` is ephemeral and not shared across serverless instances:
- Use **Create & Download Immediately** (`?page=settings&action=backup_download`, POST + CSRF) in production on Vercel so the `.sql` dump streams directly to your browser in the same request.
- Always store downloaded `.sql` files in a secure offline/cloud location.

## 3. Restore Procedure (MySQL / MariaDB)
1. **Create a clean target database** (recommended for verification before overwriting production):
   ```sql
   CREATE DATABASE equityflow_restored CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
2. **Import the base `users` record** (if restoring to a brand-new database where the shop owner's `users` row does not yet exist):
   - Either run `database/schema.sql` and create/migrate the `users` row with the matching `user_id`, or import directly into the target database (the dump sets `SET FOREIGN_KEY_CHECKS = 0;` at the top and `SET FOREIGN_KEY_CHECKS = 1;` at the bottom).
3. **Import the backup SQL file:**
   ```bash
   mysql -u root -p equityflow_restored < equityflow_backup_user_1_YYYY-MM-DD_HH-ii-ss.sql
   ```
4. **Verify restored record counts & balances:**
   ```sql
   SELECT COUNT(*) AS customers, COALESCE(SUM(balance), 0) AS total_due FROM customers;
   SELECT COUNT(*) AS products, COALESCE(SUM(stock), 0) AS total_stock FROM products;
   SELECT COUNT(*) AS quick_sales, COALESCE(SUM(total_amount), 0) AS total_pos FROM quick_sales WHERE status = 'completed';
   SELECT COUNT(*) AS suppliers, COALESCE(SUM(balance), 0) AS supplier_due FROM suppliers;
   SELECT COUNT(*) AS expenses, COALESCE(SUM(amount), 0) AS total_exp FROM expenses;
   ```
