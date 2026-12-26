# Hostinger Deployment Checklist (DO NOT DEPLOY WITHOUT APPROVAL)

## Pre-Deployment Requirements

1. Create and verify a full **production website backup** and **production database SQL dump**.
2. Confirm Hostinger PHP version is **8.2 or 8.3** with `pdo_mysql`, `fileinfo`, `gd` (for `getimagesize`), `mbstring`, and `json` extensions enabled.
3. Confirm Hostinger **HTTPS/SSL** is active so session cookies automatically receive the `Secure` flag.
4. Rotate production database password and admin password (never reuse legacy plaintext passwords).
5. Create `.env` **outside** `public_html` (copy from `.env.example`):
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_URL=https://sayloherbs.com`
   - `ALLOWED_ORIGINS=https://sayloherbs.com,https://www.sayloherbs.com`
   - Fill `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, and `ADMIN_PASSWORD_HASH` (generated via `password_hash()`).
   - Keep `MAIL_ENABLED=false` until SMTP/email policy is explicitly approved.
   - Set `IMAGE_OPT_ENABLED=true` (or `false` as instant rollback kill-switch to serve original PNG/JPEG files everywhere, including the loader logo via `public/index.php`).

## Database Migration Order (Existing Production / Staging Installs)

1. Take & verify full DB SQL backup **and** separate `storage/data/products_data.json` backup outside `public_html`.
2. Run [database/migrations/002_four_approved_indexes.sql](../database/migrations/002_four_approved_indexes.sql) (4 additive `BTREE` indexes; verify via `SHOW INDEX`). *(Fresh installs using updated `database/schema/schema.sql` already include Migrations **002, 003, and 005**.)*
3. Deploy application code (`ProductBannerService` protects banners even before Migration 004; `AdminController::resolveReviewProductId()` is safe before & after Migration 003).
4. *(Existing installs only — separate data migration)* Run `php tools/migrate_banners.php --target-db=<db> --dry-run`; review output; then run with `--apply`.
5. Run [database/migrations/003_reviews_product_id_proposal.sql](../database/migrations/003_reviews_product_id_proposal.sql) on existing installs (verify all 3 rollback guard queries if ever reverting).
6. Run [database/migrations/005_phase8_business_integration.sql](../database/migrations/005_phase8_business_integration.sql) on existing installs *(applied & verified on `sayloherbs_local`; enables `saylo_subscribers`, reviewer `city`, structured `order_ref`/`items_json`/`email`/`notes`/`idempotency_key`, and structured `enquiry_ref`/`business_name`/`email`/`subject`/`interest`/`idempotency_key`; non-blocking MySQL warning `1681` on `TINYINT(1)`)*. *(Application fails closed with HTTP `503` for newsletter if absent.)*
7. Ensure Apache `DirectoryIndex index.php index.html` is active so `/` honors `IMAGE_OPT_ENABLED`.

## Image Assets & WebP Packaging (Included for Private Repo / Hostinger Git)

- All `160` company originals (`159` in `public/images/` + `1` in `public/image/`), `58` optimized WebP assets (`public/assets/images/optimized/`), and `storage/data/image_optimization_manifest.json` are tracked in the **private** repository (with `.gitattributes` enforcing binary handling and `/public/images/test_*` excluded).
- `storage/data/products_data.json` intentionally stays **gitignored** so live admin product updates on Hostinger never cause `git pull` merge conflicts; `AdminController::saveProduct()` and `tools/migrate_banners.php` regenerate it safely outside Git.
- If new images are uploaded or modified, refresh WebPs before release:
  1. `pip install -r tools/requirements-images.txt`
  2. `php tools/export_image_refs.php --map-legacy-host --out=storage/data/image_refs.json`
  3. `python tools/optimize_images.py --refs storage/data/image_refs.json`
  4. `python tools/optimize_images.py --validate-only` (must exit `0` with `errors: []`)
- Note: `ImageOptimizationService` checks `is_file()` for every mapped asset and fails open to original PNG/JPEG if any file is absent.

## Document Root Layout (Hostinger Git Connector Compatible)

- **Option A (Hostinger hPanel Git Connector directly inside `public_html/`):** Root `.htaccess` blocks direct HTTP access to `app/`, `backups/`, `config/`, `database/`, `docs/`, `storage/`, `tests/`, `tools/`, dotfiles (`.env`, `.git`, keeping `/.well-known/` open for AutoSSL), and internal root files (`403 Forbidden`), while routing frontend/API/asset requests internally into `public/` (where `public/.htaccess` and `public/images/.htaccess` apply).
- **Option B (Preferred if Custom Document Root / SSH symlink is available):** Point domain document root directly to `public/` and keep `app/`, `config/`, `database/`, `storage/`, and `.env` outside web root.
- *(Backward-compatible `Option B` deploy: place contents of `public/` into `public_html/` and parent dirs alongside it so `dirname(__DIR__)` resolves to the parent directory.)*

## File Permissions

- Directories: `755` (`storage/backups` and `storage/logs`: `750` if supported).
- PHP/HTML/CSS/JS files: `644`.
- `.env` and `config/saylo_config.php`: `600` (owner read/write only).
- `public/images/`: writable by PHP process, protected by `public/images/.htaccess` disabling PHP execution.

## Post-Deployment Smoke Tests

- Verify `https://sayloherbs.com/` loads cleanly with 1 `public_data` call, 0 console errors, and all images loading.
- Verify `/config/app.php`, `/.env`, `/storage/backups/`, and `/app/Middleware/Auth.php` return `403` or `404`.
- Verify unauthenticated requests to `saylo_api.php?action=get_products`, `banner_manager.php`, `settings_manager.php`, `video_manager.php`, and `check_banners.php` return `401`.
- Verify uploading a `.php` file renamed to `.jpg` is rejected (`400`) and direct execution inside `/images/` is blocked by Apache.
- Verify admin login, logout, CSRF enforcement, product edit, and `backup_create` work properly.
