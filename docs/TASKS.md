# Task Tracker — Saylo Herbs India

## Completed

- [x] Phase 1–3: Local PHP/MySQL setup, backups, Git baseline (`1dea242`), folder separation (`cce6d44`).
- [x] Phase 4A: Storefront CSS/JS modularization (`ccc9a99`), collapsed 6–7 duplicate `public_data` calls to 1, fixed XSS escaping, YouTube `"undefined"` titles, footer category scroll, AI `Digestion` matching, `shareProduct()` IDs, `openWA()`, broken `@keyframes spPulse`, stray footer `</div>`, sticky navbar wrapping/clipping.
- [x] Phase 4B & 5: Backend modularization (`app/`), `.env.example`, `config/app.php`, `config/database.php`, session+CSRF auth, rate limiting, `password_hash()`/`password_verify()` transition, `UploadService` hardening, `public/images/.htaccess`, `BackupService` transactional restore, protected legacy manager PHP files, removed `test_save`, removed wildcard CORS, `tests/run_tests.php` (77/77 passing) (`6a9513d`).
- [x] Admin panel modularization (`admin.css`, `admin-api.js`, `admin-auth.js`, `admin-data.js`, `admin-settings.js`, `admin-main.js`), removed all hardcoded/fallback/hinted credentials & auto-login, added visible Logout button, fixed hero preview cropping (`object-fit: contain`), fixed `deleteProduct()` & server-backed settings/orders/reviews/testimonials/backups.
- [x] Sanitized schema snapshot (`database/schema/schema.sql`), proposed additive migration (`database/migrations/001_proposed_schema_improvements.sql`), project documentation (`README.md` + `docs/*.md`).

## Pending (Next Batches / Requiring Approval)

- [ ] Run full authenticated end-to-end admin CRUD, upload, and backup/restore test against a **disposable local test DB** (requires owner to enter real local admin password or provide a disposable test credential).
- [x] Verified zero credentials in `public/saylo_admin.html` and extracted admin JS, and removed `/public/saylo_admin.html` from `.gitignore`.
- [ ] Decide on duplicate DB tables (`products` vs `saylo_products`, `orders` vs `saylo_orders`) — approval required before any drop/merge.
- [ ] Review and apply proposed additive DB indexes in `database/migrations/001_proposed_schema_improvements.sql` — approval required.
- [ ] Wire storefront `sendOrder()` / `sendBF()` to `saylo_api.php?action=save_order` / `save_enquiry` (in addition to WhatsApp link) when approved.
- [ ] Optimize `public/images/` (160 files, many 1.5–2.3 MB PNGs, duplicates, and untracked test image) and clean empty placeholder dirs (`backups/`, `public/admin/`, `public/api/`).
- [ ] Supply missing hero slide 3 image, website logo, and confirm sale price vs MRP values for the 14 products.
- [ ] Rotate database and admin passwords prior to production deployment.
- [ ] Phase 8: Hostinger staging/production deployment (only after explicit approval).
