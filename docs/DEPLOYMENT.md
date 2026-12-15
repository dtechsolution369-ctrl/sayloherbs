# Hostinger Deployment Checklist (DO NOT DEPLOY WITHOUT APPROVAL)

## Pre-Deployment Requirements

1. Create and verify a full **production website backup** and **production database SQL dump**.
2. Confirm Hostinger PHP version is **8.2 or 8.3** with `pdo_mysql`, `fileinfo`, `gd` (for `getimagesize`), `mbstring`, and `json` extensions enabled.
3. Confirm Hostinger **HTTPS/SSL** is active so session cookies automatically receive the `Secure` flag.
4. Rotate production database password and admin password (never reuse legacy plaintext passwords).
5. Create `.env` **outside** `public_html` (copy from `.env.example`):
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_URL=https://sayloherbs.com`
   - `ALLOWED_ORIGINS=https://sayloherbs.com,https://www.sayloherbs.com`
   - Fill `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, and `ADMIN_PASSWORD_HASH` (generated via `password_hash()`).
   - Keep `MAIL_ENABLED=false` until SMTP/email policy is explicitly approved.

## Document Root Layout

- **Option A (Preferred):** Point domain document root directly to `public/`. Keep `app/`, `config/`, `database/`, `storage/`, and `.env` one level above `public/`.
- **Option B (If Hostinger locks document root to `public_html`):** Place `app/`, `config/`, `database/`, `storage/`, and `.env` in the parent directory alongside `public_html`, deploy contents of `public/` into `public_html/`, and verify `dirname(__DIR__)` resolves to the parent directory.

## File Permissions

- Directories: `755` (`storage/backups` and `storage/logs`: `750` if supported).
- PHP/HTML/CSS/JS files: `644`.
- `.env` and `config/saylo_config.php`: `600` (owner read/write only).
- `public/images/`: writable by PHP process, protected by `public/images/.htaccess` disabling PHP execution.

## Post-Deployment Smoke Tests

- Verify `https://sayloherbs.com/` loads cleanly with 1 `public_data` call, 0 console errors, and all images loading.
- Verify `/config/app.php`, `/.env`, `/storage/backups/`, and `/app/Middleware/Auth.php` return `403` or `404`.
- Verify unauthenticated requests to `saylo_api.php?action=get_products`, `banner_manager.php`, `settings_manager.php`, `video_manager.php`, and `check_banners.php` return `401`.
- Verify uploading a `.php` file renamed to `.jpg` is rejected (`400`) and direct execution inside `/images/` is blocked by Apache.
- Verify admin login, logout, CSRF enforcement, product edit, and `backup_create` work properly.
