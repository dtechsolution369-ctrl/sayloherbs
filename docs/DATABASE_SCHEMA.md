# Database Schema — `sayloherbs_local`

DDL snapshot (no data): [database/schema/schema.sql](../database/schema/schema.sql)
Proposed additive migration: [database/migrations/001_proposed_schema_improvements.sql](../database/migrations/001_proposed_schema_improvements.sql)

## Tables Overview (11 Total)

| Table | Rows (verified) | Active Usage | Notes |
|---|---:|---|---|
| `saylo_products` | 14 | **Active** | String PK `id VARCHAR(50)`. |
| `saylo_settings` | 13 | **Active** | Key-value store (`UNIQUE(key)`). Contains JSON settings and `admin_password`. |
| `saylo_testimonials` | 1 | **Active** | Default `status='approved'`; API queries `IN ('active','approved')`. |
| `saylo_orders` | 0 | **Active** | Columns: `id, name, phone, address, product, quantity, total, status, created_at`. |
| `saylo_enquiries` | 0 | **Active** | Columns: `id, name, phone, city, type, message, status, created_at`. |
| `saylo_reviews` | 0 | **Active** | Columns: `id, product_id, name, rating, review, created_at, status`. |
| `categories` | 5 | Legacy / Unused | Not referenced by current PHP endpoints. |
| `products` | 14 | Legacy / Redundant | Duplicate catalog table; **do not delete without approval**. |
| `orders` | 0 | Legacy / Redundant | Duplicate orders table; **do not delete without approval**. |
| `saylo_products_backup_20261205` | 14 | Local backup | Local snapshot table. |
| `saylo_settings_backup_20261205` | 13 | Local backup | Local snapshot table. |

## Schema Mismatches Resolved in Application Code

Previously `public/saylo_api.php` failed at runtime on orders and reviews because it referenced non-existent columns (`customer_name`, `city`, `note` in `saylo_orders`; `customer_name`, `location`, `product`, `stars`, `review_text` in `saylo_reviews`).

`PublicController` and `AdminController` now map cleanly onto the real database columns without modifying existing table schemas, while exposing compatible JSON response aliases (`customer_name`, `stars`, `review_text`).
