# Project Status Handover — Saylo Herbs India

Last updated: **2026-12-15**
Active local branch: **`modernize/phase4-5`** (branched cleanly from `main` at `cce6d44`)

## Completed Checkpoints

| Commit | Scope | Status |
|---|---|---|
| `1dea242` | Initial pre-refactoring source code baseline | Verified |
| `cce6d44` | Separated `public/`, `config/`, `storage/` | Verified |
| `ccc9a99` | Modularized storefront CSS/JS (`index.html`: 2,574 → 623 lines; 6–7 duplicate `public_data` calls → **1**) | Verified |
| `6a9513d` | Modularized backend (`app/`), session+CSRF auth, rate limiting, upload/backup hardening, protected legacy PHP endpoints, `tests/run_tests.php` (**77/77 passing**) | Verified |
| `57c8bd4` | Admin panel modularization & credential removal (`saylo_admin.html`: 1,923 → 783 lines), un-ignored sanitized `public/saylo_admin.html`, sanitized schema/migrations, docs suite | Verified (unauth & login-rejection UI) |
| `f3894b0` | Second-pass security fixes (backup credential exclusion/preservation, fail-closed `SAYLO_REQUIRED_DB`, skip `saylo_config.php` when `.env` sets `DB_NAME`, duplicate settings sync, `renderOrders` session handling, delegated product button handlers, `pm-mrp` field, bfcache back-button guard, `saveProductsFile` sanitization, MIME equality check), DB/workflow audits, `tests/authenticated_e2e_test.php`, `database/schema/setup_test_db.sql` | **79/79** unauth/unit passed |
| `fb3a8cc` | Executed full authenticated E2E suite on isolated `sayloherbs_test` (port `8001`): **83/83 passed**; authenticated browser QA passed login/refresh/CRUD/search/settings/hero/backup/logout-both/back-button; fixed `#backupPageLastInfo` display on `#pg-backup` and removed internal key names from backup API metadata | **83/83** E2E + **79/79** regression passed |
| `2ef1165` | Phase 7: Asset/SHA-256 audit (**246.80 MB** total, **128.83 MB** duplicates, **105** unreferenced), generated 56 WebP candidates (`94.54 → 4.03 MB`, **−95.7%**; homepage `26.17 → 0.83 MB`, **−96.8%**), batched `SettingsService::getMany()` (**14–15 → 4** SQL queries per `public_data`), removed `LOWER(status)`, verified `EXPLAIN` + rollback of 6 additive indexes on `sayloherbs_test`, added `defer`/eager-hero/lazy-below-fold/passive-scroll, verified **161/161** original checksums | **83/83** E2E + **79/79** regression + **161/161** checksums OK |
| `a053e67` | **Phase 7B:** Pre-7B local DB backup (`44,920 B`), `tools/optimize_images.py` + `tools/export_image_refs.php` + `tools/requirements-images.txt`, activated reversible WebP `<picture>` delivery (`26.17 → 0.83 MB` homepage, `0` `.png` requests, responsive `_800.webp`), visually inspected **all 56/56 WebP**, packaged `002_four_approved_indexes.sql`, isolated-tested `003`/`004`, 60-run HTTP + 100-run SQL benchmarks, deduplicated `ASSET_ARCHIVE_MANIFEST.md` | **83/83** E2E + **79/79** regression + **18/18** image PHP + **11/11** image JS |
| `ff68ba0` | **Phase 7C:** Verified Migration 002 locally, created pre-7C DB & JSON backups, permanent banner data-loss fix (`ProductBannerService` + transactional atomic JSON sync + `409` guard), Migration 004 CLI (`tools/migrate_banners.php`) + local dry-run, schema-aware Migration 003 (`resolveReviewProductId()` + 3 rollback guards), `public/index.php` WebP kill-switch, responsive `360–1440px` navbar/topbar fixes | **83/83** E2E + **79/79** regression + **31/31** Phase 7C + **20/20** image PHP + **11/11** JS |
| `bf70129` | **Phase 7C Closure:** Verified Migration 003 (`saylo_reviews.product_id VARCHAR(50)`), executed & verified Migration 004 (`14/14` products, `46` slots, `39` local `/images/`, `7` text-only, `0` legacy URLs), updated canonical `schema.sql`, **55/55** live `image_map` WebPs HTTP `200` | **224/224** assertions + **38/38** syntax checks OK |
| `ab59974` | **Phase 8 Task 01:** Fixed all 3 product interaction bugs (single-click `openPanel`, `Overview` tab + single top `#sp-img` banner swap, zero card disappearance on close, `Escape` + focus restore, mobile 5-tab fit), added `tests/product_ux_test.js` (`15/15`) | **239/239** assertions + **39/39** syntax checks OK |
| `e470c63` | **Phase 8 Task 02:** Targeted UI polish — repositioned `#loader` floating leaves strictly into outer margins behind `.ld-logo-wrap` (`z-index: 1 vs 2`, `pointer-events: none`, `opacity: 0` + `both` fill-mode, verified across `360–1440px`), hid empty/invalid discount badges (`#sp-off`, `.pc-off`) whenever `price >= mrp` via `getValidDiscountBadge()`, suppressed 12 redundant standalone tab headings while preserving all meaningful text-only instructions | **247/247** assertions + **39/39** syntax checks + **161/161** images OK |
| *(this commit)* | **Phase 8 Task 03:** Original company logo restoration — identified authentic `public/images/img_1779878019_4503.png` (`1254×1254`, SHA-256 verified, WebP `5.5 KB`), added `SettingsService::DEFAULT_LOGO_URL` + `resolveLogoUrl()` + `getActiveLogoUrl()`, hydrated all 5 storefront logo slots + favicon via `public/index.php` (respecting `IMAGE_OPT_ENABLED`), removed generic leaf SVGs/`#abLogoFallback`/`🌿` across storefront & admin login/sidebar, centralized `applySiteLogo()` & `syncAdminLogos()` with two-stage WebP→original→default error fallback, added `tests/logo_branding_test.php` (`25/25`), updated `tests/image_opt_test.php` (`56` entries) | **281/281** assertions + **40/40** syntax checks + **161/161** images OK |

## What Is Verified

- PHP 8.3.37 CLI + built-in server (`127.0.0.1:8000` dev read-only; `127.0.0.1:8001` isolated test server stopped after QA).
- All **28/28** PHP files pass `php -l`; all **12/12** JS files pass `node --check`.
- Isolated `sayloherbs_test` verified: `9/9` tables match `database/schema/schema.sql` (`0` mismatches, all `InnoDB`, `legacy_saylo_config_loaded: NO`, `SAYLO_REQUIRED_DB` mismatch guard verified, `saylo_test` restricted to `sayloherbs_test.*`).
- Authenticated E2E suite (`tests/authenticated_e2e_test.php`): **83/83 passed, 0 failed** (legacy plaintext→`password_hash()` migration, session ID regeneration, `HttpOnly`/`SameSite=Lax`/`Path=/` cookie, idle timeout, CSRF 403 rejection & valid acceptance, rate limiting 429, full admin CRUD, isolated upload security, backup secret omission across API response/data/disk file, 100% checksum restore, induced mid-restore InnoDB rollback, empty table restore, password change, logout CSRF + invalidation, standalone manager auth/CSRF/XSS, log redaction).
- Unauthenticated/security/unit suite (`tests/run_tests.php`): **79/79 passed, 0 failed**.
- Authenticated Admin Browser QA (`http://127.0.0.1:8001/saylo_admin.html`): **PASS** across login, refresh persistence, product create/edit/MRP/delegated Edit button, order search, customers, enquiries, reviews, testimonials, social links persistence, hero banner persistence, backup API (`201`), sidebar logout, topbar logout, browser Back button after logout, `0` console errors, `0` failed requests.
- `sayloherbs_local` row counts (`categories=5`, `orders=0`, `products=14`, `saylo_enquiries=0`, `saylo_orders=0`, `saylo_products=14`, `saylo_products_backup_20261205=14`, `saylo_reviews=0`, `saylo_settings=13`, `saylo_settings_backup_20261205=13`, `saylo_testimonials=1`), `public/images/` (`161`), and `storage/backups/` (`1`) verified 100% unchanged.
- Zero `localStorage`/`sessionStorage` password or CSRF token calls in `public/assets/js/admin/*.js`.

## Unverified / Remaining Items

- **Apache `.htaccess` execution block test (`DirectoryIndex`, upload RCE block, headers):** Unverified under PHP built-in server; verify directly on Apache/Hostinger staging.
- **`#backupPageLastInfo` visual screenshot check:** DOM/JS binding confirmed in `saylo_admin.html:501` and `admin-settings.js:471`; visual screenshot confirmation remains pending staging/manual admin session.
- **All local technical migrations (002, 003, 004) are COMPLETE & VERIFIED.** Waiting for company requirements before starting Phase 8.

## Known Issues / Pending Decisions

1. **Product pricing:** All 14 active products in `saylo_products` currently store identical `price` and `mrp` values. Business data decision needed.
2. **Hero Slide 3 & `logo_url` DB row:** `hero_banners.h3img` is empty and no `logo_url` row exists in `sayloherbs_local.saylo_settings`. The authentic logo (`/images/img_1779878019_4503.png`) now displays across all branding locations via `SettingsService::DEFAULT_LOGO_URL`; explicit DB persistence SQL is pending owner approval.
3. **Admin password storage:** Legacy plaintext `saylo_settings.admin_password` will auto-upgrade in-place to `password_hash()` on first successful real admin login (`SettingsService::verifyAdminPassword()`, verified in `sayloherbs_test`). Plan credential rotation with company approval before production deployment.
4. **Redundant DB tables:** `products` vs `saylo_products` and `orders` vs `saylo_orders` remain intact pending company review. No destructive changes performed.
5. **Untracked image assets & duplicate images:** `public/images/` holds 160 files (many 1.5–2.3 MB PNGs, plus duplicates). Review and optimize (WebP/compression) in a future approved batch.
6. **Storefront order/enquiry persistence:** `sendOrder()` and `sendBF()` currently store in `localStorage` and open WhatsApp (`wa.me`). Backend `save_order` / `save_enquiry` endpoints are verified end-to-end against `sayloherbs_test` and ready to wire when approved.
7. **Empty unused root directory:** `backups/` (0 items) can be removed once approved; `public/admin/`, `public/api/`, `public/assets/images/` are also empty placeholders.
