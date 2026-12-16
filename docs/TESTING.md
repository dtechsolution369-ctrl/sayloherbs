# Testing & QA Guide — Saylo Herbs India

## Automated Checks

1. **PHP syntax lint (31 files):**
   ```powershell
   Get-ChildItem -Recurse -Filter '*.php' 'app','config','public','tests','tools' | ForEach-Object { php -l $_.FullName }
   ```
2. **JavaScript syntax lint (14 files):**
   ```powershell
   Get-ChildItem -Recurse -Include '*.js' 'public\assets\js','tests' | ForEach-Object { node --check $_.FullName }
   ```

## Phase 8 Closure Verified Test Inventory (Freshly Executed 2026-12-16)

> Reconciles the previous `d3731ae` typo in `PROJECT_STATUS.md` (`327/327` written vs `317/317` actual sum: `88+25+20+23+11+35+31+84`).

| Suite | Executed | Passed | Failed | Skipped | Result |
|---|---:|---:|---:|---:|---|
| `tests/run_tests.php` | 88 | 88 | 0 | 0 | PASS |
| `tests/logo_branding_test.php` | 25 | 25 | 0 | 0 | PASS |
| `tests/image_opt_test.php` | 20 | 20 | 0 | 0 | PASS |
| `tests/product_ux_test.js` | 23 | 23 | 0 | 0 | PASS |
| `tests/cart_and_guide_test.js` | 11 | 11 | 0 | 0 | PASS |
| `tests/phase8_integration_test.php` *(incl. concurrent `curl_multi` `1062` & CSPRNG checks)* | 43 | 43 | 0 | 0 | PASS |
| `tests/phase7c_migrations_test.php` | 31 | 31 | 0 | 0 | PASS |
| `tests/authenticated_e2e_test.php` | 84 | 84 | 0 | 0 | PASS |
| **Repo Suites Subtotal** | **325** | **325** | **0** | **0** | **PASS** |
| `scratch/test_image_opt_js.js` | 11 | 11 | 0 | 0 | PASS |
| `scratch/test_admin_logo_e2e.php` | 9 | 9 | 0 | 0 | PASS |
| **Grand Total** | **345** | **345** | **0** | **0** | **PASS** |
| Syntax (`php -l` 31 + `node --check` 14) | 45 | 45 | 0 | 0 | PASS |

3. **Phase 8 Website-Admin Integration & Migration 005 Suite (`43/43 passed` on `sayloherbs_test`):**
   ```powershell
   $env:SAYLO_ENV_FILE = "$PWD\.env.test"
   php tests\phase8_integration_test.php
   ```
   Verifies pre-Migration-005 honest newsletter `503` + `schema_ready: false`, review submission/pending/duplicate-`409`/moderation/exact-summary/zero-`verified`/rejection, DB-backed `save_about`/`save_wachat`/`save_yt_videos`, applying Migration 005 on `sayloherbs_test`, review `city`, server-recalculated multi-item order pricing + idempotency + `wa_url` encoding, inactive/over-qty rejections, status transitions, business & Contact enquiries, normalized-phone customer aggregation, newsletter opt-in/duplicate/token-unsubscribe/resubscribe, exact SQL `dashboard_stats` (`paid_revenue: null`), `public_data` PII isolation, `BackupService` `saylo_subscribers` round-trip, `RateLimiter` `429`, and clean Migration 005 rollback back to the canonical 9-table schema.
4. **Shopping Cart & Rule-Based Product Guide Suite (`11/11 passed`):**
   ```powershell
   node tests\cart_and_guide_test.js
   ```
3. **Original Company Logo Branding Suite (`25/25 passed`):**
   ```powershell
   php tests\logo_branding_test.php
   ```
   Covers authentic logo PNG existence & SHA-256, `SettingsService::DEFAULT_LOGO_URL`, static HTML favicon + all 5 storefront logo slots + admin login/sidebar/preview (zero placeholder leaf SVGs/`🌿`/`#abLogoFallback`), `resolveLogoUrl()` fallback/XSS/traversal/missing-file checks, live `public_data` logo + WebP map, SSR `public/index.php` hydration (`IMAGE_OPT_ENABLED=true` and `false` → 0 `.webp` refs), and Node.js `applySiteLogo()` + two-stage WebP→original→default error fallback tests.
   Also verified isolated `save_logo` E2E on `127.0.0.1:8001` (`sayloherbs_test`): **9/9 passed** (invalid URL `400`, traversal `400`, custom logo reflected in `public_data` + all 5 SSR slots + favicon, missing local file fallback, `{clear:true}` reset).
3. **Product Interaction, Side Panel UX & UI Polish Regression Suite (`23/23 passed`):**
   ```powershell
   node tests\product_ux_test.js
   ```
   Covers single-click `openPanel(i, this)` (no `.flipped` rotation), independent share/buy `stopPropagation()`, all 14 migrated products swapping `#sp-img` across `Overview`/`Benefits`/`Ingredients`/`How To Use`/`Reviews`, zero duplicate images inside `#spc-*`, meaningful text-only note preservation (`Saylo Khaj Ointement`) while suppressing 12 redundant standalone headings, `getValidDiscountBadge()` (hides when `price >= mrp` or invalid, preserves genuine discounts), `#loader` leaf layering/lane CSS safeguards, `IMAGE_OPT_ENABLED=false` PNG fallback, `Escape` close, focus restoration (`preventScroll`), 5× repeated open/close, and category filter preservation.
3. **Image Optimization & Kill-Switch Suite (`20/20` PHP + `11/11` JS unit tests):**
   ```powershell
   php tests\image_opt_test.php
   ```
   Verifies all 56 manifest items + SHA-256 checksums, `ImageOptimizationService` kill-switch (`IMAGE_OPT_ENABLED=false`), `public/index.php` 5-slot logo kill-switch (0 `.webp` refs when false), static `public/index.html` fallback containing no hardcoded `.webp`, missing-manifest fail-open, traversal filtering, unmapped upload passthrough, live HTTP `200 image/webp` delivery for all **56** dynamic `image_map` entries (1 logo + 2 hero + 14 products + 39 consolidated detail banners) + 2 `_800.webp` hero variants, and `<picture>`/`defer` script order.
4. **Phase 7C Banner Preservation, Migration 004 & Migration 003 Suite (`31/31 passed` on `sayloherbs_test`):**
   ```powershell
   $env:SAYLO_ENV_FILE = "$PWD\.env.test"
   php tests\phase7c_migrations_test.php
   ```
   Covers `ProductBannerService` validation/atomic writes, Migration 004 apply/idempotency/dry-run/rollback-on-sync-fail/conflict/invalid-JSON/missing-map/missing-image/mismatched-target-DB, `save_product` omitted-banner preservation, `409` silent-wipe block, pre-Migration-004 rescue from `products_data.json`, explicit `allow_clear_banners`, Migration 003 pre-mig `409` guard, `'p001'`/long-ID/legacy-numeric/`NULL`, `400` invalid/malformed/overlength, moderation, backup/restore round-trip, and 3 rollback guard queries.
5. **Unauthenticated API, Security, Isolation & Unit Regression Suite (`88/88 passed`):**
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
   **Latest result:** **84/84 passed, 0 failed** (re-verified in Phase 8 closure against isolated `sayloherbs_test` on `127.0.0.1:8001` with `SAYLO_REQUIRED_DB=sayloherbs_test` and isolated `storage/test_runtime/` paths).
   Phase 7 also verified: `161/161` original image SHA-256 checksums unchanged, `EXPLAIN` + `DROP INDEX` rollback of 6 proposed additive indexes on `sayloherbs_test`, and `56/56` WebP candidates decoded cleanly with Pillow 13.0.0.
   Also verified authenticated admin browser QA across login, session persistence on reload, product create/edit/MRP/delegated button, order search, customers, enquiries, reviews, testimonials, social links persistence, hero banner persistence, backup creation (`201`), sidebar logout, topbar logout, and browser Back button after logout (`0` console errors, `0` failed requests).

> **Apache Note:** Built-in PHP server ignores `.htaccess`; `public/images/.htaccess` execution blocks must be verified on Apache/Hostinger staging.
> Never test real WhatsApp messages, emails, orders, or enquiries against production services.

## Manual / Browser Verification Checklist

### Storefront (`http://127.0.0.1:8000/`)
- Verify 1 request to `saylo_api.php?action=public_data` on load (0 failed requests, 0 console errors).
- Desktop (`1280x800`): sticky navbar (no wrap/clip), hero banner slides, 14 product cards & images, category filters, single-click quick-view panel, footer category scroll to `#prods`, YouTube video titles (no `"undefined"`), rule-based Product Guide recommendations.
- Mobile (`390x844`): 2-column grid, no horizontal overflow, topbar phone single line, sticky bottom bar visible.

### Admin Panel (`http://127.0.0.1:8000/saylo_admin.html`)
- Login screen renders cleanly with zero password hint and hidden dashboard shell.
- Wrong password returns HTTP 401 without echoing input or unlocking UI.
- *(Disposable test DB only)* Verify real login, CSRF enforcement, logout, product CRUD, image upload rejection/acceptance, hero/logo/settings persistence, and full backup + atomic restore test.

> Never test real WhatsApp messages, emails, orders, or enquiries against production services.
