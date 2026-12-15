# Changelog — Saylo Herbs India

## [Unreleased — Branch `modernize/phase4-5`] — 2026-12-15

### Phase 7 — Database Architecture, Asset Optimization & Performance — 2026-12-15
- Audited all 161 image files (`246.80 MB`, `105` unreferenced/`152.26 MB`, `24` SHA-256 duplicate groups/`128.83 MB` wasted) and generated 56 non-destructive WebP candidates in `public/assets/images/optimized/` (gitignored): all 56 `94.54 → 4.03 MB` (**−95.7%**), homepage 17 images `26.17 → 0.83 MB` (**−96.8%**), loader logo `937 → 5 KB` (**−99.4%**). All `161/161` original checksums verified untouched.
- Added `SettingsService::getMany()` and refactored `PublicController::publicData()` from 14 to 4 SQL queries (−71.4% DB round trips) while keeping the exact JSON response contract.
- Removed `LOWER(status)` wrappers on `saylo_reviews` and `saylo_testimonials` queries so `utf8mb4_unicode_ci` comparisons can utilize composite indexes.
- Verified `EXPLAIN` before/after and clean `DROP INDEX` rollback of 6 additive indexes strictly on `sayloherbs_test` (`sayloherbs_local` untouched).
- Added `defer` on all 5 storefront scripts, `loading="eager" fetchpriority="high" decoding="async"` on primary hero banner, `loading="lazy" decoding="async"` + explicit dimensions on below-the-fold images, `width="80" height="80"` on loader logo, and `{ passive: true }` on scroll listener.
- Added `docs/PERFORMANCE_AUDIT.md`, `docs/IMAGE_OPTIMIZATION.md`, and `docs/DATABASE_MIGRATION_PLAN.md`; updated `.gitignore` to exclude `/public/assets/images/optimized/`.

### Authenticated E2E QA & Backup UI Polish — 2026-12-15
- Verified `sayloherbs_test` schema (`9/9` tables match `schema.sql`, all `InnoDB`) and executed full `tests/authenticated_e2e_test.php` (**83/83 passing**) plus authenticated admin browser QA on isolated port `8001`.
- Fixed `#backupPageLastInfo` display on `#pg-backup` (previously `updateLastBackupInfo()` only updated `#lastBackupInfo` inside `#pg-settings`) and added created filename to toast notification.
- Replaced `BackupService` metadata key arrays (`excluded_settings`/`preserved_settings`) with boolean flags (`sensitive_settings_excluded`/`sensitive_settings_preserved`) so setting key names are not echoed in API responses.
- Re-verified `tests/run_tests.php` (**79/79 passing**), `20/20` PHP lint, `10/10` JS syntax, and untouched `sayloherbs_local` row counts.

### Second-Pass Security & Integrity Fixes — 2026-12-15
- `BackupService`: excluded `admin_password` and `backup_email` from backup exports, stripped them from restore payloads, preserved them across `DELETE FROM saylo_settings`, and rejected empty `tables` payloads.
- `config/app.php`, `config/database.php`, `Auth.php`: added isolated env overrides (`SAYLO_ENV_FILE`, `SAYLO_UPLOADS_DIR`, `SAYLO_BACKUPS_DIR`, `SAYLO_LOGS_DIR`, `SAYLO_PRODUCTS_JSON`, `SAYLO_SESSION_PATH`), skipped loading `saylo_config.php` when `DB_NAME` is explicitly set in env, and added fail-closed `SAYLO_REQUIRED_DB` check.
- `AdminController` & `settings_manager.php`: sanitized `saveProductsFile()`, added WA >= 10-digit validation, rejected whitespace-only passwords, and kept legacy duplicate social/WhatsApp keys synchronized.
- `UploadService`: enforced `$detectedMime === $imgMime` equality check.
- `admin-api.js`, `admin-data.js`, `admin-main.js`, `public/saylo_admin.html`: routed `renderOrders()` through `adminApi()` with `queryParams`, replaced inline product ID `onclick` interpolation with delegated `data-action`/`data-id` handlers, added `pm-mrp` field and preserved existing MRP on edits, added `no-cache` meta headers and `pageshow` bfcache auth re-check.
- Added `database/schema/setup_test_db.sql` and fail-closed `tests/authenticated_e2e_test.php`; expanded `tests/run_tests.php` to **79/79 passing**.

### Added
- `public/assets/css/{main,components,responsive,admin}.css`
- `public/assets/js/{api,banners,products,ui,main}.js`
- `public/assets/js/admin/{admin-api,admin-auth,admin-data,admin-settings,admin-main}.js`
- `.env.example`, `config/app.php`, `config/database.php`
- `app/Helpers/{Env,Logger,Response}.php`
- `app/Middleware/Auth.php`
- `app/Services/{SettingsService,UploadService,BackupService}.php`
- `app/Controllers/{PublicController,AdminController,BackupController}.php`
- `public/images/.htaccess` (disable script execution in uploads dir)
- `storage/.htaccess` (defense-in-depth deny-all, untracked/local)
- `database/schema/schema.sql` (structure-only DDL snapshot)
- `database/migrations/001_proposed_schema_improvements.sql` (proposed, unexecuted)
- `tests/run_tests.php` (77 automated security, contract & unit assertions)
- `README.md` and `docs/*.md` documentation suite

### Changed
- Slimmed `public/index.html` from 2,574 to 623 lines with zero inline `<style>`/`<script>` blocks.
- Slimmed `public/saylo_admin.html` from 1,923 to 783 lines with zero inline `<style>`/`<script>` blocks and zero hardcoded credentials.
- Rewrote `public/saylo_api.php` as a thin front controller preserving the `?action=...` contract.
- Secured `banner_manager.php`, `settings_manager.php`, `video_manager.php`, and `check_banners.php` with server-side session auth, CSRF protection, and validated uploads.
- Hardened `public/.htaccess` with security headers, dotfile/sensitive-extension blocks, and asset caching.
- Mapped order/review endpoints onto actual `saylo_orders` and `saylo_reviews` columns without modifying existing table schemas.

### Security / Removed
- Removed hardcoded/fallback admin credentials, auto-login script, visible default password hint, and `localStorage` password storage.
- Removed unauthenticated `test_save` API action.
- Removed wildcard CORS (`Access-Control-Allow-Origin: *`).
- Disabled outgoing backup email when `MAIL_ENABLED=false` (default locally).
