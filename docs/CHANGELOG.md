# Changelog — Saylo Herbs India

## [Unreleased — Branch `modernize/phase4-5`] — 2026-12-15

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
