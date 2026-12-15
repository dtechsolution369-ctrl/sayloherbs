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
| *(this commit)* | Second-pass security fixes (backup credential exclusion/preservation, fail-closed `SAYLO_REQUIRED_DB`, skip `saylo_config.php` when `.env` sets `DB_NAME`, duplicate settings sync, `renderOrders` session handling, delegated product button handlers, `pm-mrp` field, bfcache back-button guard, `saveProductsFile` sanitization, MIME equality check), DB/workflow audits, `tests/authenticated_e2e_test.php`, `database/schema/setup_test_db.sql` | **79/79** unauth/unit passed; E2E suite blocked on `sayloherbs_test` DB provisioning |

## What Is Verified

- PHP 8.3.37 CLI + built-in server on `127.0.0.1:8000` with `-t public`.
- All **20/20** PHP files pass `php -l`; all **10/10** JS files pass `node --check`.
- Unauthenticated/security/unit suite `php tests/run_tests.php`: **79/79 passed, 0 failed**.
- `tests/authenticated_e2e_test.php` fail-closed guard verified (exits `2` when `SAYLO_ENV_FILE` is missing).
- All 11 tables in `sayloherbs_local` verified **InnoDB** (atomic `DELETE`+`INSERT` rollback guaranteed in InnoDB).
- `saylo_dev` grants verified restricted to `SELECT, INSERT, UPDATE, DELETE` on `sayloherbs_local.*` only (cannot create `sayloherbs_test`).
- Storefront verified: `1` `public_data` call, `14/14` product cards/images, `0` console errors.
- Admin login verified: zero hardcoded credentials/hints, no auto-login, hidden shell, wrong password returns 401 cleanly.

## Blocked / Awaiting Action

- **Isolated `sayloherbs_test` E2E run:** `saylo_dev` lacks `CREATE DATABASE` / `CREATE USER` privileges and no root credential is available in this environment. Run [database/schema/setup_test_db.sql](../database/schema/setup_test_db.sql) in MySQL Workbench (or `mysql -u root -p`), load [database/schema/schema.sql](../database/schema/schema.sql), and supply/configure `.env.test` to run `tests/authenticated_e2e_test.php` + authenticated browser QA on port `8001`.
- **Apache `.htaccess` execution block test:** Unverified under PHP built-in server; verify on Apache/Hostinger staging.

## Known Issues / Pending Decisions

1. **Product pricing:** Some products in `saylo_products` currently store identical `price` and `mrp` values (e.g., `30.00 / 30.00`). Business data decision needed.
2. **Hero Slide 3 & Website Logo:** `hero_banners.h3img` and `logo_url` are empty in `saylo_settings`. Upload via admin panel once confirmed by company.
3. **Admin password storage:** Legacy plaintext `saylo_settings.admin_password` will auto-upgrade in-place to `password_hash()` on first successful admin login (`SettingsService::verifyAdminPassword()`). Plan credential rotation with company approval before production deployment.
4. **Redundant DB tables:** `products` vs `saylo_products` and `orders` vs `saylo_orders` remain intact pending company review. No destructive changes performed.
5. **Untracked image assets & duplicate images:** `public/images/` holds 160 files (many 1.5–2.3 MB PNGs, plus duplicates). Review and optimize (WebP/compression) in a future approved batch.
6. **Storefront order/enquiry persistence:** `sendOrder()` and `sendBF()` currently store in `localStorage` and open WhatsApp (`wa.me`). Backend `save_order` / `save_enquiry` endpoints are fixed for the real DB schema and ready to wire when approved.
7. **Empty unused root directory:** `backups/` (0 items) can be removed once approved; `public/admin/`, `public/api/`, `public/assets/images/` are also empty placeholders.
8. **Authenticated end-to-end admin QA:** Perform full admin login, CRUD, upload, and backup/restore tests against a **disposable test DB** (and with the real local admin password entered directly by the owner).
