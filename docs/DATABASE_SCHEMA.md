# Database Schema & Architecture Review — `sayloherbs_local`

DDL snapshot (no data): [database/schema/schema.sql](../database/schema/schema.sql)
Disposable test DB setup: [database/schema/setup_test_db.sql](../database/schema/setup_test_db.sql)
Proposed additive migration: [database/migrations/001_proposed_schema_improvements.sql](../database/migrations/001_proposed_schema_improvements.sql)

## Tables Overview (12 Total — All Verified `InnoDB`)

All **12** tables in `sayloherbs_local` use the **InnoDB** storage engine, which guarantees transactional atomicity for `DELETE`/`INSERT` + `rollBack()` during `BackupService::restoreBackup()` (provided DDL/`TRUNCATE` are not executed).

| Table | Rows | Engine | Indexes | Status / Recommendation |
|---|---:|---|---|---|
| `saylo_products` | 14 | InnoDB | `PRIMARY (id)` | **Active.** String PK `id VARCHAR(50)`. Add index `(status, created_at)` (proposed). |
| `saylo_settings` | 13 | InnoDB | `PRIMARY (id)`, `UNIQUE (key)` | **Active.** Key-value settings store. Sensitive keys (`admin_password`, `backup_email`) excluded from JSON backup exports and protected during restore. |
| `saylo_testimonials` | 1 | InnoDB | `PRIMARY (id)` | **Active.** Default `status='approved'`; API queries `IN ('active','approved')`. Add index `(status, created_at)`. |
| `saylo_orders` | 0 | InnoDB | `PRIMARY (id)`, `UNIQUE idx_saylo_orders_ref (order_ref)`, `UNIQUE idx_saylo_orders_idem (idempotency_key)`, `idx_saylo_orders_phone (phone)`, `idx_saylo_orders_status_created (status, created_at)` | **Active (Migration 005 applied).** Columns: `id, order_ref, name, phone, email, address, product, items_json, quantity, total, status, notes, idempotency_key, created_at`. |
| `saylo_enquiries` | 0 | InnoDB | `PRIMARY (id)`, `UNIQUE idx_saylo_enquiries_ref (enquiry_ref)`, `UNIQUE idx_saylo_enquiries_idem (idempotency_key)`, `idx_saylo_enquiries_status_created (status, created_at)`, `idx_saylo_enquiries_type_created (type, created_at)` | **Active (Migration 005 applied).** Columns: `id, enquiry_ref, name, business_name, phone, email, city, type, subject, interest, message, status, idempotency_key, created_at`. |
| `saylo_reviews` | 0 | InnoDB | `PRIMARY (id)`, `idx_saylo_reviews_status_created (status, created_at)` | **Active (Migrations 003 & 005 applied).** Columns: `id, product_id VARCHAR(50) NULL, name, city VARCHAR(100) NULL, rating, review, created_at, status`. |
| `saylo_subscribers` | 0 | InnoDB | `PRIMARY (id)`, `UNIQUE uq_saylo_subscribers_email (email)`, `UNIQUE uq_saylo_subscribers_token (unsubscribe_token)`, `idx_saylo_subscribers_status_created (status, created_at)` | **Active (Migration 005 applied).** Newsletter opt-in storage (`id, email, status, consent tinyint(1), source, unsubscribe_token, subscribed_at, unsubscribed_at, created_at`). Note: MySQL 8.0 warning `1681` on `tinyint(1)` display width is non-blocking. |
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
- **Migration 005 (APPLIED & VERIFIED on `sayloherbs_local`, 2026-12-15):** [005_phase8_business_integration.sql](../database/migrations/005_phase8_business_integration.sql) added **12** columns (`saylo_reviews.city`; `saylo_orders.{order_ref, email, items_json, notes, idempotency_key}`; `saylo_enquiries.{enquiry_ref, business_name, email, subject, interest, idempotency_key}`), **9** secondary/unique indexes (`BTREE`), and table `saylo_subscribers`. All 4 statements succeeded; only non-blocking MySQL warning `1681` (`TINYINT(1)` display width) was emitted. Do **not** re-execute.
- **Canonical schema updated:** [database/schema/schema.sql](../database/schema/schema.sql) now reflects Migrations **002, 003, and 005** (**10** clean schema tables excluding dated local snapshot tables). Migration 004 remains a separate **data migration** executed via `tools/migrate_banners.php` for existing installations.
- Local `saylo_settings.admin_password` verified at length **60** (already a bcrypt hash, not plaintext — value never inspected/printed).
