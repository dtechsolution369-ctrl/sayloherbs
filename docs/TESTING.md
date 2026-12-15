# Testing & QA Guide — Saylo Herbs India

## Automated Checks

1. **PHP syntax lint (23 files):**
   ```powershell
   Get-ChildItem -Recurse -Filter '*.php' 'app','config','public','tests','tools' | ForEach-Object { php -l $_.FullName }
   ```
2. **JavaScript syntax lint (11 files):**
   ```powershell
   Get-ChildItem -Recurse -Filter '*.js' 'public\assets\js' | ForEach-Object { node --check $_.FullName }
   ```
3. **Image Optimization & Fallback Suite (`18/18` PHP + `11/11` JS unit tests):**
   ```powershell
   php tests\image_opt_test.php
   ```
   Verifies all 56 manifest items + SHA-256 checksums, `ImageOptimizationService` kill-switch (`IMAGE_OPT_ENABLED=false`), missing-manifest fail-open, traversal filtering, unmapped upload passthrough, live HTTP `200 image/webp` delivery for all 16 dynamic + 1 static loader logo + 2 `_800.webp` hero variants, and `<picture>`/`defer` script order.
4. **Unauthenticated API, Security, Isolation & Unit Regression Suite (`79/79 passed`):**
   ```powershell
   php -S 127.0.0.1:8000 -t public
   php tests\run_tests.php
   ```
   Covers public API contract, security headers, no wildcard CORS, 400/404/405 routing, 401 enforcement on all admin API actions and standalone managers, 404 isolation of private files, URL/YouTube validators, rate-limiting logic, fake PHP upload rejection, backup traversal/schema/empty-tables validation, and credential stripping on restore.

4. **Authenticated E2E, Upload Security & Backup Integrity Suite (`tests/authenticated_e2e_test.php`):**
   **Fail-closed** — exits with code `2` unless `SAYLO_ENV_FILE` points to an isolated test env file with `DB_NAME=sayloherbs_test` and `SELECT DATABASE() === 'sayloherbs_test'`.
   After running [database/schema/setup_test_db.sql](../database/schema/setup_test_db.sql) and importing `database/schema/schema.sql`, create a temporary untracked `.env.test` (with `DB_NAME=sayloherbs_test`, `SAYLO_REQUIRED_DB=sayloherbs_test`, isolated temp upload/backup/log/session dirs, `MAIL_ENABLED=false`), start the isolated loopback server on port `8001`, and execute:
   ```powershell
   $env:SAYLO_ENV_FILE = "$PWD\.env.test"
   php -S 127.0.0.1:8001 -t public
   # In a second terminal:
   $env:SAYLO_ENV_FILE = "$PWD\.env.test"
   $env:SAYLO_TEST_LEGACY_PASS = '<temporary-test-password>'
   php tests\authenticated_e2e_test.php
   ```
   **Latest result:** **83/83 passed, 0 failed** (re-verified in Phase 7 against isolated `sayloherbs_test` on `127.0.0.1:8001` with `SAYLO_REQUIRED_DB=sayloherbs_test` and isolated `storage/test_runtime/` paths).
   Phase 7 also verified: `161/161` original image SHA-256 checksums unchanged, `EXPLAIN` + `DROP INDEX` rollback of 6 proposed additive indexes on `sayloherbs_test`, and `56/56` WebP candidates decoded cleanly with Pillow 13.0.0.
   Also verified authenticated admin browser QA across login, session persistence on reload, product create/edit/MRP/delegated button, order search, customers, enquiries, reviews, testimonials, social links persistence, hero banner persistence, backup creation (`201`), sidebar logout, topbar logout, and browser Back button after logout (`0` console errors, `0` failed requests).

> **Apache Note:** Built-in PHP server ignores `.htaccess`; `public/images/.htaccess` execution blocks must be verified on Apache/Hostinger staging.
> Never test real WhatsApp messages, emails, orders, or enquiries against production services.

## Manual / Browser Verification Checklist

### Storefront (`http://127.0.0.1:8000/`)
- Verify 1 request to `saylo_api.php?action=public_data` on load (0 failed requests, 0 console errors).
- Desktop (`1280x800`): sticky navbar (no wrap/clip), hero banner slides, 14 product cards & images, category filters, double-click quick-view panel, footer category scroll to `#prods`, YouTube video titles (no `"undefined"`), AI Health Assistant recommendations.
- Mobile (`390x844`): 2-column grid, no horizontal overflow, topbar phone single line, sticky bottom bar visible.

### Admin Panel (`http://127.0.0.1:8000/saylo_admin.html`)
- Login screen renders cleanly with zero password hint and hidden dashboard shell.
- Wrong password returns HTTP 401 without echoing input or unlocking UI.
- *(Disposable test DB only)* Verify real login, CSRF enforcement, logout, product CRUD, image upload rejection/acceptance, hero/logo/settings persistence, and full backup + atomic restore test.

> Never test real WhatsApp messages, emails, orders, or enquiries against production services.
