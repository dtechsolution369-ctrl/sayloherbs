# Database Architecture & Migration Plan — Saylo Herbs India

Date: **2026-12-16**  
Local MySQL: **8.0.46** (`sayloherbs_local` — Migrations **002, 003, 004, and 005** applied & verified; all migration & rollback tests ran exclusively on `sayloherbs_test`).  
Target Production: **Hostinger MariaDB** (InnoDB, `utf8mb4_unicode_ci`).

## 1. Current vs Recommended Schema Summary

- All **12** tables in `sayloherbs_local` use **InnoDB** and `utf8mb4_unicode_ci`.
- **Active tables (7):** `saylo_products`, `saylo_settings`, `saylo_testimonials`, `saylo_orders`, `saylo_enquiries`, `saylo_reviews`, `saylo_subscribers` (added in Migration 005).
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

## 4. Phase 7B Migration Artifacts & Status

| File | Scope | Test Status (`sayloherbs_test`) | `sayloherbs_local` Status |
|---|---|---|---|
| [001_proposed_schema_improvements.sql](../database/migrations/001_proposed_schema_improvements.sql) | Original 6-index + optional columns proposal | `EXPLAIN` verified (4 keep, 2 deferred) | Superseded by 002 |
| [002_four_approved_indexes.sql](../database/migrations/002_four_approved_indexes.sql) | **4 approved additive `BTREE` indexes** (7 column entries) | Verified + rollback verified | **APPLIED & VERIFIED** via MySQL Workbench (intact post-7C closure) |
| [003_reviews_product_id_proposal.sql](../database/migrations/003_reviews_product_id_proposal.sql) | `saylo_reviews.product_id` `INT` → `VARCHAR(50) NULL` (no FK yet) | **31-test suite verified + reverted** | **APPLIED & VERIFIED** via MySQL Workbench (`varchar(50)`, `Null=YES`, `Default=NULL`; schema-aware backend live; 3 rollback guard queries documented) |
| [004_consolidate_product_banners_proposal.sql](../database/migrations/004_consolidate_product_banners_proposal.sql) + [tools/migrate_banners.php](../tools/migrate_banners.php) | Migrate 46 banner slots (39 local `/images/` + 7 text-only) into `saylo_products.banners` & sync `products_data.json` | **Verified** (all failure/rollback/idempotency cases) | **APPLIED & VERIFIED** (`14/14` updated, `46` slots, `39` local `/images/`, `7` text-only, `0` missing, `0` legacy host refs in `products_data.json`; repeat dry-run reports `0` pending; pre-state backup `banners_pre_mig004_sayloherbs_local_2026-12-15_140955.json`) |
| [005_phase8_business_integration.sql](../database/migrations/005_phase8_business_integration.sql) | Additive Phase 8 fields (12 cols across reviews/orders/enquiries, 9 indexes) + `saylo_subscribers` table | **Verified + rollback + re-apply verified** (`43/43` Phase 8 suite on `sayloherbs_test`) | **APPLIED & VERIFIED** via MySQL Workbench (2026-12-15; warning `1681` non-blocking on `TINYINT(1)`; **do NOT re-execute**) |

## 7. Recommended Migration Execution Order (Existing Installations)

1. Verify full DB SQL backup + separate `storage/data/products_data.json` backup outside `public/`.
2. Execute **Migration 002** (`002_four_approved_indexes.sql`) in MySQL Workbench / DBA session *(done on `sayloherbs_local`)*.
3. Deploy application code containing `ProductBannerService` + schema-aware `AdminController` (protects banners immediately even before Migration 004).
4. Run **Migration 004** dry-run, review report, then `--apply` (`php tools/migrate_banners.php --target-db=<db> --apply`) *(done on `sayloherbs_local`)*.
5. Execute **Migration 003** (`003_reviews_product_id_proposal.sql`) in MySQL Workbench / DBA session *(done on `sayloherbs_local`)*.
6. Execute **Migration 005** (`005_phase8_business_integration.sql`) in MySQL Workbench / DBA session *(done on `sayloherbs_local`; enables `saylo_subscribers`, `saylo_reviews.city`, structured `order_ref`/`items_json`/`email`/`notes`/`idempotency_key`, and structured `enquiry_ref`/`business_name`/`email`/`subject`/`interest`/`idempotency_key`)*.
7. Canonical [database/schema/schema.sql](../database/schema/schema.sql) reflects Migrations **002, 003, and 005** for new installations; Migration 004 remains a separate **data migration** for existing installations.

- **Pre-Migration 005 verified backup (external to repo):**
  - Path: `D:\Pratham\Saylo\database backup\sayloherbs_local_pre_migration005.sql`
  - Size: **`43,578` bytes**, SHA-256: `bcc11afa5366ea12ebdef68d4b314c0c0d7e036e247c27e39fb496f29c09e739`
  - Isolated restore verification strictly into `sayloherbs_test`: **11/11** pre-Migration-005 tables restored cleanly (`80` statements executed, `22` `LOCK/UNLOCK TABLES` skipped for restricted `saylo_test`, `SET NAMES utf8mb4` + `SET TIME_ZONE='+00:00'` preserved) and matched post-Migration-005 `sayloherbs_local` original columns bit-for-bit via SHA-256. Immediately scrubbed from `sayloherbs_test`.

- **Pre-Phase 7C verified backups (gitignored):**
  - DB dump: `storage/backups/sayloherbs_local_pre_phase7c_2026-12-15_133515.sql` (`45,131 B`, SHA-256 `e7fab78ba59cd14414fd5f2c4c42c964d93dee68012b85cd85f62fa1fc7a6782`, 11 `CREATE TABLE`, 74 `INSERT INTO`, 4 `idx_saylo_` indexes)
  - `products_data.json`: `storage/backups/products_data_pre_phase7c_2026-12-15_133515.json` (`13,394 B`, SHA-256 `9b7832be56fa9a6b3d3fecd482d6b676824e1dab7c8264c93eed8e32108d04d5`)
- **Pre-Phase 7B backup (preserved):** `storage/backups/sayloherbs_local_pre_phase7b_2026-12-15_125535.sql` (`44,920 B`).
- **DDL atomicity reminder:** MySQL `ALTER TABLE` performs an implicit commit and is **not** transactionally reversible; use the explicit `DROP INDEX` statements inside `002_four_approved_indexes.sql` to roll back.
- **Confirmed `saylo_dev` grants:** `SELECT, INSERT, UPDATE, DELETE ON sayloherbs_local.*` only (correctly least-privilege).
- **Risks:** Brief metadata lock on `ALTER TABLE` (negligible at current row counts; < 50 ms). Zero data loss risk for additive indexes.

## 5. Product Banner Source & Consolidation Analysis

- **Current storefront controlling source:** `PublicController::publicData()` reads `saylo_products.banners` (currently **0** refs on all 14 rows), so product detail banners do **not** render during normal load.
- **Fallback / legacy sources:** `storage/data/products_data.json` AND legacy `products.banners_json` hold identical data (**46** non-empty slot entries: **39** unique non-empty image URLs pointing to legacy `https://ektaayur.com/Saylo/images/<file>` + **7** text-only slots, **0 conflicts** across all 14 products matched by name). All 39 image files exist locally under `public/images/`.
- **Admin editing risk:** `AdminController::saveProduct()` calls `syncProductsJsonFile()`, overwriting `products_data.json` from `saylo_products`. Until Migration 004 is approved and applied, editing/saving any product in `saylo_admin.html` would wipe the 46 banner entries from `products_data.json`.

## 6. Review `product_id` Reconciliation Analysis

- Currently `saylo_reviews.product_id` is `INT` while `saylo_products.id` is `VARCHAR(50)` (e.g., `p001`, `p1779868388036`, `test001`).
- `AdminController::saveReview()` currently casts non-numeric `product_id` to `null` (`is_numeric($body['product_id']) ? (int) $body['product_id'] : null`).
- Do **not** add a foreign key yet: reconcile `products` vs `saylo_products` and verify production `saylo_reviews` contains no orphan numeric IDs first.
