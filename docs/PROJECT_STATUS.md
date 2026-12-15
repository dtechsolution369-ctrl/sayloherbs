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
| *(this commit)* | **Phase 7B:** Pre-7B local DB backup (`44,920 B`, SHA-256 verified), reusable `tools/optimize_images.py` + `tools/export_image_refs.php` + `tools/requirements-images.txt`, activated reversible WebP `<picture>` delivery (`ImageOptimizationService`, `image-opt.js`, `IMAGE_OPT_ENABLED` kill-switch) with **0 `.png` requests** after `main.js` fix & responsive `_800.webp` hero srcset, visually verified **all 56/56 WebP** images, packaged `002_four_approved_indexes.sql` (manual Workbench run; `saylo_dev` lacks `ALTER`/`INDEX`), tested `003_reviews_product_id_proposal.sql` & `004_consolidate_product_banners_proposal.sql` on `sayloherbs_test`, completed 60-request HTTP + 100-run SQL benchmarks, deduplicated `ASSET_ARCHIVE_MANIFEST.md` (100% overlap: 83 dupes inside 105 unref = 152.26 MB unique union) | **83/83** E2E + **79/79** regression + **18/18** image PHP + **11/11** image JS + **23/23** PHP lint + **11/11** JS lint |

## What Is Verified

- PHP 8.3.37 CLI + built-in server (`127.0.0.1:8000` dev read-only; `127.0.0.1:8001` isolated test server stopped after QA).
- All **23/23** PHP files pass `php -l`; all **11/11** JS files pass `node --check`.
- Isolated `sayloherbs_test` verified: `9/9` tables match `database/schema/schema.sql` (`0` mismatches, all `InnoDB`, `legacy_saylo_config_loaded: NO`, `SAYLO_REQUIRED_DB` mismatch guard verified, `saylo_test` restricted to `sayloherbs_test.*`).
- Authenticated E2E suite (`tests/authenticated_e2e_test.php`): **83/83 passed, 0 failed** (legacy plaintext→`password_hash()` migration, session ID regeneration, `HttpOnly`/`SameSite=Lax`/`Path=/` cookie, idle timeout, CSRF 403 rejection & valid acceptance, rate limiting 429, full admin CRUD, isolated upload security, backup secret omission across API response/data/disk file, 100% checksum restore, induced mid-restore InnoDB rollback, empty table restore, password change, logout CSRF + invalidation, standalone manager auth/CSRF/XSS, log redaction).
- Unauthenticated/security/unit suite (`tests/run_tests.php`): **79/79 passed, 0 failed**.
- Authenticated Admin Browser QA (`http://127.0.0.1:8001/saylo_admin.html`): **PASS** across login, refresh persistence, product create/edit/MRP/delegated Edit button, order search, customers, enquiries, reviews, testimonials, social links persistence, hero banner persistence, backup API (`201`), sidebar logout, topbar logout, browser Back button after logout, `0` console errors, `0` failed requests.
- `sayloherbs_local` row counts (`categories=5`, `orders=0`, `products=14`, `saylo_enquiries=0`, `saylo_orders=0`, `saylo_products=14`, `saylo_products_backup_20261205=14`, `saylo_reviews=0`, `saylo_settings=13`, `saylo_settings_backup_20261205=13`, `saylo_testimonials=1`), `public/images/` (`161`), and `storage/backups/` (`1`) verified 100% unchanged.
- Zero `localStorage`/`sessionStorage` password or CSRF token calls in `public/assets/js/admin/*.js`.

## Unverified / Remaining Items

- **Apache `.htaccess` execution block test:** Unverified under PHP built-in server; verify directly on Apache/Hostinger staging.
- **Migration 002 (4 approved additive indexes on `sayloherbs_local`):** Revalidated + rollback-verified on `sayloherbs_test`, awaiting manual execution in MySQL Workbench (`saylo_dev` only has `SELECT/INSERT/UPDATE/DELETE`).
- **`#backupPageLastInfo` visual re-check:** DOM/JS binding confirmed in `saylo_admin.html:501` and `admin-settings.js:471`; confirm visually in authenticated admin browser session on next staging run.
- **Testimonial thumbnail paint timing:** **RESOLVED** in Phase 7B storefront QA — `Mr Patil` and both YouTube thumbnails returned HTTP `200` and visually painted real imagery.

## Known Issues / Pending Decisions

1. **Product pricing:** All 14 active products in `saylo_products` currently store identical `price` and `mrp` values. Business data decision needed.
2. **Hero Slide 3 & Website Logo:** `hero_banners.h3img` and `logo_url` are empty in `saylo_settings`. Upload via admin panel once confirmed by company.
3. **Admin password storage:** Legacy plaintext `saylo_settings.admin_password` will auto-upgrade in-place to `password_hash()` on first successful real admin login (`SettingsService::verifyAdminPassword()`, verified in `sayloherbs_test`). Plan credential rotation with company approval before production deployment.
4. **Redundant DB tables:** `products` vs `saylo_products` and `orders` vs `saylo_orders` remain intact pending company review. No destructive changes performed.
5. **Untracked image assets & duplicate images:** `public/images/` holds 160 files (many 1.5–2.3 MB PNGs, plus duplicates). Review and optimize (WebP/compression) in a future approved batch.
6. **Storefront order/enquiry persistence:** `sendOrder()` and `sendBF()` currently store in `localStorage` and open WhatsApp (`wa.me`). Backend `save_order` / `save_enquiry` endpoints are verified end-to-end against `sayloherbs_test` and ready to wire when approved.
7. **Empty unused root directory:** `backups/` (0 items) can be removed once approved; `public/admin/`, `public/api/`, `public/assets/images/` are also empty placeholders.
