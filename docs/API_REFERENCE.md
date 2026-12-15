# API Reference — `public/saylo_api.php`

All responses return JSON: `{ "ok": true, "data": ... }` or `{ "ok": false, "error": "..." }`.

## Public Endpoints

| Action | Method | Auth | Notes |
|---|---|---|---|
| `public_data` | `GET` | None | Returns active products, approved reviews, active testimonials, hero banners, brand, tagline, logo, WhatsApp, social links, `yt_videos`, and verified `image_map` (empty when `IMAGE_OPT_ENABLED=false`). Never exposes `admin_password` or `backup_email`. |
| `get_products_file` | `GET` | None | Reads private `storage/data/products_data.json` snapshot. |
| `save_order` | `POST` | None | Validates name, 10-digit phone, product; inserts into `saylo_orders`. |
| `save_enquiry` | `POST` | None | Validates name, 10-digit phone; inserts into `saylo_enquiries`. |

## Authentication Endpoints

| Action | Method | Auth | CSRF | Notes |
|---|---|---|---|---|
| `admin_check` | `GET` | None | No | Returns `{ logged_in, csrf_token }` (empty token if unauthenticated). |
| `admin_login` | `POST` | None | No | Rate limited (HTTP 429). Verifies password via `SettingsService`. Regenerates session ID and returns `csrf_token`. |
| `admin_logout` | `POST` | Session (if active) | Yes (if active) | Destroys session and expires cookie. |

## Administrative Endpoints (Require Session; All `POST` Require `X-CSRF-Token` or `_csrf`)

| Domain | Actions |
|---|---|
| Uploads | `POST upload_image` (`multipart/form-data`, field `image`, max 5 MB JPG/PNG/WebP/GIF) |
| Products | `GET get_products`, `POST save_product` (preserves omitted/legacy banners; returns `409` on silent wipe without `allow_clear_banners: true`; atomic DB+JSON sync), `POST delete_product`, `POST save_products_file` (sanitized + atomic + banner-wipe guard) |
| Hero & Logo | `POST save_hero_banners`, `POST save_logo` |
| Settings | `GET get_settings`, `POST save_settings`, `POST save_announcement` |
| Orders | `GET get_orders` (optional `&search=`), `POST delete_order`, `POST clear_orders` |
| Enquiries | `GET get_enquiries`, `POST update_enquiry_status`, `POST clear_enquiries` |
| Reviews | `GET get_reviews`, `POST save_review` (schema-aware `product_id`: supports string IDs after Migration 003, returns `409` for string IDs before Migration 003, validates length ≤50 & reference existence), `POST delete_review` |
| Testimonials | `GET get_testimonials`, `POST save_testimonial`, `POST delete_testimonial` |
| Dashboard | `GET dashboard_stats` |
| Backups | `POST backup_create`, `GET backup_list`, `GET backup_download?file=`, `POST backup_restore` (supports `dry_run: true`), `GET get_backup_email`, `POST save_backup_email` |

## Removed / Changed Legacy Behavior

- Removed unauthenticated `test_save` endpoint (HTTP 404).
- Missing `action` returns HTTP 400 (previously returned HTTP 401).
- Wrong HTTP method returns HTTP 405 with `Allow` header.
- Wildcard `Access-Control-Allow-Origin: *` removed; origins are allowlisted via `ALLOWED_ORIGINS`.
