# Task Tracker — Saylo Herbs India

## Completed

- [x] Phase 1–3: Local PHP/MySQL setup, backups, Git baseline (`1dea242`), folder separation (`cce6d44`).
- [x] Phase 4A: Storefront CSS/JS modularization (`ccc9a99`), collapsed 6–7 duplicate `public_data` calls to 1, fixed XSS escaping, YouTube `"undefined"` titles, footer category scroll, AI `Digestion` matching, `shareProduct()` IDs, `openWA()`, broken `@keyframes spPulse`, stray footer `</div>`, sticky navbar wrapping/clipping.
- [x] Phase 4B & 5: Backend modularization (`app/`), `.env.example`, `config/app.php`, `config/database.php`, session+CSRF auth, rate limiting, `password_hash()`/`password_verify()` transition, `UploadService` hardening, `public/images/.htaccess`, `BackupService` transactional restore, protected legacy manager PHP files, removed `test_save`, removed wildcard CORS, `tests/run_tests.php` (77/77 passing) (`6a9513d`).
- [x] Admin panel modularization (`admin.css`, `admin-api.js`, `admin-auth.js`, `admin-data.js`, `admin-settings.js`, `admin-main.js`), removed all hardcoded/fallback/hinted credentials & auto-login, added visible Logout button, fixed hero preview cropping (`object-fit: contain`), fixed `deleteProduct()` & server-backed settings/orders/reviews/testimonials/backups.
- [x] Sanitized schema snapshot (`database/schema/schema.sql`), proposed additive migration (`database/migrations/001_proposed_schema_improvements.sql`), project documentation (`README.md` + `docs/*.md`).

- [x] Second-pass security review & fixes (`BackupService` credential exclusion/preservation, `config/database.php` isolation & `SAYLO_REQUIRED_DB`, `UploadService` MIME equality check, `saveProductsFile` sanitization, duplicate settings sync, `admin-data.js` `renderOrders` & delegated buttons, `pm-mrp` editor, bfcache `pageshow` guard).
- [x] Database architecture audit (all 11 tables confirmed InnoDB, duplicate settings & `products`/`orders`/`categories` usage documented, 14/14 identical `price`/`mrp` confirmed) and storefront order/enquiry/review/newsletter flow analysis.
- [x] Built fail-closed `tests/authenticated_e2e_test.php` and `database/schema/setup_test_db.sql`. Expanded `tests/run_tests.php` to **79/79 passing**.

- [x] Provisioned isolated `sayloherbs_test` + restricted `saylo_test` user, verified 9/9 table schemas and fail-closed `SAYLO_REQUIRED_DB` guard, ran `tests/authenticated_e2e_test.php` (**83/83 passing**), ran authenticated admin browser QA on port `8001`, fixed `#backupPageLastInfo` display on `#pg-backup` and removed internal key names from backup API metadata.
- [x] Re-verified `tests/run_tests.php` (**79/79 passing**), 20/20 PHP lint, 10/10 JS syntax, and confirmed `sayloherbs_local`, `public/images/`, and `storage/backups/` remained unchanged.

## Pending (Next Batches / Requiring Approval)

- [ ] Verify `public/images/.htaccess` and `public/.htaccess` rules under real Apache / Hostinger staging.
- [x] Verified zero credentials in `public/saylo_admin.html` and extracted admin JS, and removed `/public/saylo_admin.html` from `.gitignore`.
- [ ] Decide on duplicate DB tables (`products` vs `saylo_products`, `orders` vs `saylo_orders`) — approval required before any drop/merge.
- [ ] Review and apply proposed additive DB indexes in `database/migrations/001_proposed_schema_improvements.sql` — approval required.
- [ ] Wire storefront `sendOrder()` / `sendBF()` to `saylo_api.php?action=save_order` / `save_enquiry` (in addition to WhatsApp link) when approved.
- [ ] Optimize `public/images/` (160 files, many 1.5–2.3 MB PNGs, duplicates, and untracked test image) and clean empty placeholder dirs (`backups/`, `public/admin/`, `public/api/`).
- [ ] Supply missing hero slide 3 image, website logo, and confirm sale price vs MRP values for the 14 products.
- [ ] Rotate database and admin passwords prior to production deployment.
- [ ] Phase 8: Hostinger staging/production deployment (only after explicit approval).
