# API Reference — `public/saylo_api.php`

All responses return JSON: `{ "ok": true, "data": ... }` or `{ "ok": false, "error": "..." }`.

## Public Endpoints

| Action | Method | Auth | Notes |
|---|---|---|---|
| `public_data` | `GET` | None | Returns active products, approved reviews (with `product_name`, optional `city`, no `verified`), SQL-computed `review_summary`, active testimonials, hero banners, `about`, `wa_chat`, `announcement`, brand, tagline, logo, WhatsApp, social links, `yt_videos`, and verified `image_map` (empty when `IMAGE_OPT_ENABLED=false`). Never exposes private customer PII, `admin_password`, or `backup_email`. |
| `get_products_file` | `GET` | None | Reads private `storage/data/products_data.json` snapshot. |
| `save_review_public` | `POST` | None | Rate-limited (`10/10m`). Validates name/rating (`1–5`)/review (`>=15` chars)/active `product_id` (or `NULL`), blocks 5-min duplicates (`409`), always forces `status='pending'`. |
| `save_order` | `POST` | None | Rate-limited (`15/10m`). Accepts multi-item `items[]` or single `product_id`/`product`. Rejects inactive/missing products & invalid qty (`400`), recalculates authoritative total strictly from DB `price`, supports `idempotency_key` (including concurrent MySQL `1062` duplicate-key recovery returning HTTP `200` `duplicate: true`), retries rare `order_ref` collisions, returns `order_ref` & encoded `wa_url`. |
| `save_enquiry` | `POST` | None | Rate-limited (`15/10m`). Handles `Distributorship`, `Franchise`, `Wholesale`, `Contact` (email or phone allowed), and `General`; stores structured Migration 005 columns (`business_name`, `email`, `subject`, `interest`, `enquiry_ref`, `idempotency_key`) with concurrent `1062` duplicate recovery; returns `enquiry_ref` & optional `wa_url`. |
| `subscribe_newsletter` | `POST` | None | Rate-limited (`15/10m`). Validates email + explicit `consent: true` (never relies on DB default). Persists in `saylo_subscribers` with 48-hex CSPRNG `unsubscribe_token`; handles duplicates (incl. concurrent `1062`) and resubscribes with rotated token. Returns fail-closed HTTP `503` if table missing. |
| `unsubscribe_newsletter` | `POST` | None | Safe token-based unsubscribe (`unsubscribe_token`); returns `404` on reused/unknown token and `503` if table missing. |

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
| Settings | `GET get_settings` (includes `resolved_logo_url`, `about_us`, `wa_chat`), `POST save_settings`, `POST save_announcement`, `POST save_about`, `POST save_wachat`, `POST save_yt_videos` |
| Orders | `GET get_orders` (`&search=`, `&status=`), `POST update_order_status` (`pending`/`confirmed`/`processing`/`shipped`/`completed`/`cancelled`), `POST delete_order`, `POST clear_orders` |
| Customers | `GET get_customers` (`&search=`; aggregates ALL `saylo_orders` by normalized phone, excludes enquiries) |
| Enquiries | `GET get_enquiries` (`&search=`, `&type=`, `&status=`), `POST update_enquiry_status` (`new`/`contacted`/`resolved`/`closed`), `POST delete_enquiry`, `POST clear_enquiries` |
| Subscribers | `GET get_subscribers` (`&search=`, `&status=`; `schema_ready: true` post-Migration-005), `POST update_subscriber_status`, `POST delete_subscriber` |
| Reviews | `GET get_reviews` (`&search=`, `&status=`, joined `product_name`), `POST save_review` (schema-aware `product_id` + optional `city`, supports `approved`/`pending`/`rejected`), `POST delete_review` |
| Testimonials | `GET get_testimonials`, `POST save_testimonial`, `POST delete_testimonial` |
| Dashboard | `GET dashboard_stats` (live SQL aggregates incl. status breakdowns, `total_order_value`, `confirmed_sales`, `paid_revenue: null`, `pending_reviews`, `avg_approved_rating`, `contact_enquiries`, `business_enquiries`, `newsletter_subscribers`, `order_trends`) |
| Backups | `POST backup_create`, `GET backup_list`, `GET backup_download?file=`, `POST backup_restore` (supports `dry_run: true`), `GET get_backup_email`, `POST save_backup_email` |

## Removed / Changed Legacy Behavior

- Removed unauthenticated `test_save` endpoint (HTTP 404).
- Missing `action` returns HTTP 400 (previously returned HTTP 401).
- Wrong HTTP method returns HTTP 405 with `Allow` header.
- Wildcard `Access-Control-Allow-Origin: *` removed; origins are allowlisted via `ALLOWED_ORIGINS`.
