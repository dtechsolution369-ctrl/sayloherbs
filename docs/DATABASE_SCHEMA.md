# Database Schema & Architecture Review — `sayloherbs_local`

DDL snapshot (no data): [database/schema/schema.sql](../database/schema/schema.sql)
Disposable test DB setup: [database/schema/setup_test_db.sql](../database/schema/setup_test_db.sql)
Proposed additive migration: [database/migrations/001_proposed_schema_improvements.sql](../database/migrations/001_proposed_schema_improvements.sql)

## Tables Overview (11 Total — All Verified `InnoDB`)

All 11 tables in `sayloherbs_local` use the **InnoDB** storage engine, which guarantees transactional atomicity for `DELETE`/`INSERT` + `rollBack()` during `BackupService::restoreBackup()` (provided DDL/`TRUNCATE` are not executed).

| Table | Rows | Engine | Indexes | Status / Recommendation |
|---|---:|---|---|---|
| `saylo_products` | 14 | InnoDB | `PRIMARY (id)` | **Active.** String PK `id VARCHAR(50)`. Add index `(status, created_at)` (proposed). |
| `saylo_settings` | 13 | InnoDB | `PRIMARY (id)`, `UNIQUE (key)` | **Active.** Key-value settings store. Sensitive keys (`admin_password`, `backup_email`) excluded from JSON backup exports and protected during restore. |
| `saylo_testimonials` | 1 | InnoDB | `PRIMARY (id)` | **Active.** Default `status='approved'`; API queries `IN ('active','approved')`. Add index `(status, created_at)`. |
| `saylo_orders` | 0 | InnoDB | `PRIMARY (id)` | **Active.** Columns: `id, name, phone, address, product, quantity, total, status, created_at`. Add indexes on `created_at` and `phone`. |
| `saylo_enquiries` | 0 | InnoDB | `PRIMARY (id)` | **Active.** Columns: `id, name, phone, city, type, message, status, created_at`. Add index `(status, created_at)`. |
| `saylo_reviews` | 0 | InnoDB | `PRIMARY (id)` | **Active.** Columns: `id, product_id (INT), name, rating, review, created_at, status`. Note type mismatch vs `saylo_products.id (VARCHAR(50))`. |
| `products` | 14 | InnoDB | `PRIMARY (id)` | **Legacy / Redundant.** Contains the exact same 14 product names as `saylo_products`, zero references in current PHP/JS. **Recommendation:** Archive via SQL dump and retire after company approval; do NOT drop blindly. |
| `orders` | 0 | InnoDB | `PRIMARY (id)` | **Legacy / Redundant.** Zero rows, zero references in current PHP/JS. **Recommendation:** Archive schema and retire after company approval. |
| `categories` | 5 | InnoDB | `PRIMARY (id)` | **Legacy / Unused.** Lists `Pain Relief`, `Hair Care`, `Skin Care`, `Immunity`, `Digestive` (missing `Oral Care`, which has 3 active products). Not queried by storefront/API. **Recommendation:** Either adopt as source-of-truth for dynamic category nav (adding `Oral Care`) or archive after approval. |
| `saylo_products_backup_20261205` | 14 | InnoDB | `PRIMARY (id)` | **Local snapshot table.** Keep until company confirms external SQL backup retention, then remove from DB if approved. |
| `saylo_settings_backup_20261205` | 13 | InnoDB | `PRIMARY (id)`, `UNIQUE (key)` | **Local snapshot table.** Note: likely contains legacy plaintext password snapshot — keep strictly local and plan cleanup/rotation. |

## Duplicate / Inconsistent Settings Keys Found (`saylo_settings`)

Live audit of `sayloherbs_local.saylo_settings` identified duplicate legacy keys:
- WhatsApp: `wa_number` and `whatsapp` (both currently `919822966574`).
- YouTube: `yt_url`, `social_yt`, and `social.yt` (all currently matching).
- Instagram: `ig_url`, `social_ig`, and `social.ig` (all currently matching).
- Facebook / Twitter / Email: stored under `fb_url`/`tw_url`/`email` and `social.{fb,tw,email}`.

**Resolution implemented:** `AdminController::saveSettings()` and `settings_manager.php` now keep the legacy duplicate keys (`whatsapp`, `social_yt`, `social_ig`, and `social` JSON) synchronized whenever canonical keys are updated, preventing drift between admin screens and storefront reads.

## Product Pricing Anomaly (`saylo_products`)

All **14/14** active products currently have identical `price` and `mrp` values (e.g., `30.00 / 30.00`, `399.00 / 399.00`). Admin panel `productModal` now includes a dedicated `MRP (₹)` field (`pm-mrp`) and preserves existing `mrp` on edits. Confirm actual business MRP values before launch.

## Schema Mismatches & Foreign Key Notes

- `saylo_orders`: Previously `saylo_api.php` referenced non-existent `customer_name`, `city`, `note`. Fixed in `PublicController`/`AdminController` (composes `address | City: ... | Note: ...` and exposes `customer_name` alias).
- `saylo_reviews`: Previously `saylo_api.php` referenced non-existent `customer_name`, `location`, `product`, `stars`, `review_text`. Fixed in `PublicController`/`AdminController` (exposes compatible aliases). However, `saylo_reviews.product_id` is `INT`, incompatible with `saylo_products.id` (`VARCHAR(50)`); no foreign key exists.
- No foreign keys exist across any table in the database.
- `saylo_products.main_img` and `saylo_products.banners` use `LONGTEXT`; `VARCHAR(500)` suffices for URLs once legacy base64 support is fully retired.
- See [001_proposed_schema_improvements.sql](../database/migrations/001_proposed_schema_improvements.sql) for proposed additive columns and indexes (**not executed** on `sayloherbs_local`; `EXPLAIN` + rollback verified on `sayloherbs_test`).
- See [DATABASE_MIGRATION_PLAN.md](DATABASE_MIGRATION_PLAN.md) for full before/after `EXPLAIN` evidence, MariaDB compatibility, and rollback plan.
- **Migration 002 (APPLIED & VERIFIED on `sayloherbs_local`):** Four `BTREE` performance indexes (7 column entries total): `saylo_products.idx_saylo_products_status_created (status, created_at)`, `saylo_reviews.idx_saylo_reviews_status_created (status, created_at)`, `saylo_orders.idx_saylo_orders_phone (phone)`, `saylo_enquiries.idx_saylo_enquiries_status_created (status, created_at)`.
- **Migration 003 (APPLIED & VERIFIED on `sayloherbs_local`):** `saylo_reviews.product_id` is now `VARCHAR(50) NULL DEFAULT NULL`, matching `saylo_products.id`. Schema-aware validation lives in `AdminController::resolveReviewProductId()`.
- **Migration 004 (APPLIED & VERIFIED on `sayloherbs_local`):** All **14** products in `saylo_products.banners` hold normalized 4-slot JSON (**46** populated slots: **39** local `/images/` refs + **7** text-only slots, `0` missing files, `0` legacy `ektaayur.com` URLs remaining in `products_data.json`). Permanent banner preservation + atomic JSON sync live in `ProductBannerService`.
- **Migration 005 (PROPOSED — tested & rolled back on `sayloherbs_test`; NOT applied to `sayloherbs_local`):** [005_phase8_business_integration.sql](../database/migrations/005_phase8_business_integration.sql) adds `saylo_reviews.city`, `saylo_orders.{order_ref, email, items_json, notes, idempotency_key}` + indexes, `saylo_enquiries.{enquiry_ref, business_name, email, subject, interest, idempotency_key}` + indexes, and `saylo_subscribers` table (newsletter opt-in/unsubscribe). Awaiting explicit approval before running on `sayloherbs_local`.
- **Canonical schema updated:** [database/schema/schema.sql](../database/schema/schema.sql) now reflects Migrations 002 and 003. Migration 004 is a separate **data migration** executed via `tools/migrate_banners.php` for existing installations.
- Local `saylo_settings.admin_password` verified at length **60** (already a bcrypt hash, not plaintext — value never inspected/printed).
