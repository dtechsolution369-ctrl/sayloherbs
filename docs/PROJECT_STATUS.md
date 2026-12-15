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
| *(this commit)* | Admin panel modularization & credential removal (`saylo_admin.html`: 1,923 → 783 lines), un-ignored sanitized `public/saylo_admin.html`, sanitized schema/migrations, docs suite | Verified (unauth & login-rejection UI) |

## What Is Verified

- PHP 8.3.37 CLI + built-in server running on `127.0.0.1:8000` with `-t public`.
- All 18 PHP files pass `php -l`.
- All storefront JS (5 files) and admin JS (5 files) pass `node --check`.
- Storefront renders 14/14 product cards and images (HTTP 200), 2 hero slides, 2 YouTube cards (no `"undefined"`), 1 testimonial, 0 console errors.
- `public_data` fires exactly **1 time** on initial storefront load (down from 6 desktop / 7 mobile).
- Automated test suite `php tests/run_tests.php` passed **77/77** checks (public contract, security headers, no wildcard CORS, 400/404/405 routing, 401 on all protected APIs & standalone managers, 404 private path isolation, URL/YT/rate-limit/upload/backup unit tests).
- Admin login screen verified zero hardcoded credentials, zero default password hint, and no auto-login.

## Known Issues / Pending Decisions

1. **Product pricing:** Some products in `saylo_products` currently store identical `price` and `mrp` values (e.g., `30.00 / 30.00`). Business data decision needed.
2. **Hero Slide 3 & Website Logo:** `hero_banners.h3img` and `logo_url` are empty in `saylo_settings`. Upload via admin panel once confirmed by company.
3. **Admin password storage:** Legacy plaintext `saylo_settings.admin_password` will auto-upgrade in-place to `password_hash()` on first successful admin login (`SettingsService::verifyAdminPassword()`). Plan credential rotation with company approval before production deployment.
4. **Redundant DB tables:** `products` vs `saylo_products` and `orders` vs `saylo_orders` remain intact pending company review. No destructive changes performed.
5. **Untracked image assets & duplicate images:** `public/images/` holds 160 files (many 1.5–2.3 MB PNGs, plus duplicates). Review and optimize (WebP/compression) in a future approved batch.
6. **Storefront order/enquiry persistence:** `sendOrder()` and `sendBF()` currently store in `localStorage` and open WhatsApp (`wa.me`). Backend `save_order` / `save_enquiry` endpoints are fixed for the real DB schema and ready to wire when approved.
7. **Empty unused root directory:** `backups/` (0 items) can be removed once approved; `public/admin/`, `public/api/`, `public/assets/images/` are also empty placeholders.
8. **Authenticated end-to-end admin QA:** Perform full admin login, CRUD, upload, and backup/restore tests against a **disposable test DB** (and with the real local admin password entered directly by the owner).
