# Database Architecture & Migration Plan — Saylo Herbs India

Date: **2026-12-15**  
Local MySQL: **8.0.46** (`sayloherbs_local` — **not modified**; all migration & rollback tests ran exclusively on `sayloherbs_test`).  
Target Production: **Hostinger MariaDB** (InnoDB, `utf8mb4_unicode_ci`).

## 1. Current vs Recommended Schema Summary

- All **11** tables in `sayloherbs_local` use **InnoDB** and `utf8mb4_unicode_ci`.
- **Active tables (6):** `saylo_products`, `saylo_settings`, `saylo_testimonials`, `saylo_orders`, `saylo_enquiries`, `saylo_reviews`.
- **Legacy/redundant tables (3):** `products` (14 rows matching `saylo_products`), `orders` (0 rows), `categories` (5 rows, missing `Oral Care`).
- **Local snapshot tables (2):** `saylo_products_backup_20261205`, `saylo_settings_backup_20261205` (keep locally until rotation/retention confirmed).
- **Recommended future improvements (approval required):**
  1. Apply additive performance indexes (see Section 2).
  2. Reconcile `saylo_reviews.product_id` (`INT`) vs `saylo_products.id` (`VARCHAR(50)`): change to `VARCHAR(50) NULL` (after checking any existing production rows are numeric/null) so reviews can properly reference products with a real `FOREIGN KEY ... ON DELETE SET NULL`.
  3. Add optional `city`/`note` columns on `saylo_orders` and `location`/`product_name` on `saylo_reviews` if structured reporting is desired.
  4. Migrate the 39 banner URLs from `storage/data/products_data.json` / legacy `products.banners_json` into `saylo_products.banners` (currently empty for all 14 rows in `saylo_products`).
  5. Consider adopting `categories` as the single source of truth (adding `Oral Care`), then archive and retire `products` and `orders`.
  6. Keep `DECIMAL(10,2)` for `price`/`mrp` (correct monetary type; verify actual business MRP vs sale price values).

## 2. `EXPLAIN` Evidence (Tested on `sayloherbs_test`, 50–200 Synthetic Rows)

| Query | Before Index | After 6 Indexes | Recommendation |
|---|---|---|---|
| `saylo_products WHERE status='active' ORDER BY created_at ASC` | `ALL`, 50 rows, `Using filesort` | **`ref`**, `idx_saylo_products_status_created`, 33 rows, no filesort | **Keep** — primary storefront query |
| `saylo_reviews WHERE LOWER(status)='approved' ...` | `ALL`, 100 rows, `Using filesort` | **`ALL`, 100 rows** (index blocked by `LOWER()`) | Query updated to `status='approved'` in `PublicController` |
| `saylo_reviews WHERE status='approved' ORDER BY created_at DESC LIMIT 20` | `ALL`, 100 rows, `Using filesort` | **`ref`**, `idx_saylo_reviews_status_created`, 50 rows, `Backward index scan` | **Keep** — eliminates filesort |
| `saylo_orders WHERE phone='...'` | `ALL`, 200 rows | **`ref`**, `idx_saylo_orders_phone`, **1 row**, `Using index` | **Keep** — lookup & customer dedupe |
| `saylo_enquiries WHERE status='new' ORDER BY created_at DESC LIMIT 50` | `ALL`, 100 rows, `Using filesort` | **`ref`**, `idx_saylo_enquiries_status_created`, 50 rows, `Backward index scan; Using index` | **Keep** — admin triage |
| `saylo_testimonials WHERE status IN ('active','approved') ORDER BY created_at DESC LIMIT 10` | `ALL`, 30 rows, `Using filesort` | `ALL`, 30 rows (optimizer skips index on tiny table) | **Optional** — defer until table grows past ~500 rows |
| `saylo_orders ORDER BY created_at DESC LIMIT 5` | `ALL`, 200 rows, `Using filesort` | `ALL`, 200 rows (small table, no `WHERE`) | **Optional** — beneficial once order history reaches thousands of rows |

## 3. MySQL 8.0 & Hostinger MariaDB Compatibility

- Standard `ALTER TABLE ... ADD INDEX ...` syntax in [001_proposed_schema_improvements.sql](../database/migrations/001_proposed_schema_improvements.sql) is fully compatible with both **MySQL 8.0** and **MariaDB 10.4–11.x**.
- `utf8mb4_unicode_ci` case-insensitive equality (`status = 'approved'`) behaves identically on both engines.
- Avoid `DROP INDEX IF EXISTS` (MariaDB-only in older versions); use `SHOW INDEX` check or standard `DROP INDEX` during controlled rollback.

## 4. Migration Dependencies, Rollback & Execution Status

- **Status:** Tested add + `ANALYZE TABLE` + `EXPLAIN` + `DROP INDEX` rollback on **`sayloherbs_test`** (**passed cleanly**). **NOT executed** on `sayloherbs_local` or production.
- **Dependencies:** Full verified SQL dump backup before running any migration on `sayloherbs_local` or production; execute code change removing `LOWER(status)` (already committed!) alongside index addition.
- **Rollback strategy:**
  ```sql
  ALTER TABLE `saylo_products` DROP INDEX `idx_saylo_products_status_created`;
  ALTER TABLE `saylo_reviews` DROP INDEX `idx_saylo_reviews_status_created`;
  ALTER TABLE `saylo_testimonials` DROP INDEX `idx_saylo_testimonials_status_created`;
  ALTER TABLE `saylo_orders` DROP INDEX `idx_saylo_orders_created`;
  ALTER TABLE `saylo_orders` DROP INDEX `idx_saylo_orders_phone`;
  ALTER TABLE `saylo_enquiries` DROP INDEX `idx_saylo_enquiries_status_created`;
  ```
- **Risks:** Brief metadata lock on `ALTER TABLE` (negligible at current row counts; < 50 ms). Zero data loss risk because indexes are purely additive.
