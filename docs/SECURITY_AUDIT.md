# Security Audit Summary — Saylo Herbs India

## Critical Findings Resolved

| Severity | Finding | Remediation |
|---|---|---|
| Critical | Hardcoded/fallback passwords, auto-login IIFE, visible default password hint, and `localStorage` password storage in `public/saylo_admin.html` | Removed completely. Replaced with server-side session login (`admin_login`), logout (`admin_logout`), in-memory CSRF token, and auth-gated shell (`body.admin-authenticated`). |
| Critical | Unauthenticated `banner_manager.php`, `settings_manager.php`, `video_manager.php`, `check_banners.php` | Protected with `Auth::requireAdminPage()` / `Auth::requireAdmin()` and CSRF tokens on all POST forms. |
| Critical | Arbitrary file extension upload (RCE risk) in `saylo_api.php`, `banner_manager.php`, `video_manager.php` | Replaced with `UploadService`: `finfo` real MIME check, `getimagesize()`, JPG/PNG/WebP/GIF allowlist, random filenames, traversal checks, plus `public/images/.htaccess` disabling PHP execution. |
| Critical | Unauthenticated admin API actions (`upload_image`, `save_product`, `delete_product`, `save_products_file`, `get_products`, `test_save`) | Enforced session auth + CSRF on all administrative endpoints. Removed `test_save` completely. |
| High | Legacy plaintext `admin_password` comparison | Added `SettingsService::verifyAdminPassword()` supporting `password_verify()` and automatic in-place upgrade from legacy plaintext on login; `save_settings` enforces `min 8 chars` + `password_hash()`. |
| High | Missing CSRF protection & login rate limiting | Implemented per-session `hash_equals()` CSRF verification and hashed-IP rate limiting (5 failures / 15 min → HTTP 429). |
| High | Unsafe backup restore (dropped rows before validation, removed string PKs, suppressed exceptions, attempted `mail()`) | Replaced with `BackupService`: pre-flight table/column validation, atomic InnoDB transactions with rollback, string PK preservation, `dry_run` preview, `MAIL_ENABLED=false` guard, strict filename regex. |
| High | Wildcard CORS (`Access-Control-Allow-Origin: *`) | Removed from `config/saylo_config.php` and `public/saylo_api.php`; replaced with `ALLOWED_ORIGINS` allowlist in `Response::applyCors()`. |
| Medium | Stored/reflected XSS in storefront & admin JS, `banner_manager.php`, `video_manager.php` | Added `escapeHtml()`, `adminEscapeHtml()`, `Response::esc()`, and strict URL/YouTube ID validators across all dynamic renders. |
| Medium | Raw exception message exposure (`check_banners.php`, API `catch` blocks) | Logged privately to `storage/logs/app.log` (secret-redacted); clients receive generic error messages. |
| Medium | `saylo_admin.html` did not hide dashboard DOM before login | Added CSS gating (`body:not(.admin-authenticated)`) hiding sidebar and main content until verified. |

## Remaining Risks Requiring Company Action

1. **Rotate credentials before production deployment:** Rotate DB password (`config/saylo_config.php` / Hostinger) and admin password (via Admin Settings or `ADMIN_PASSWORD_HASH` in `.env`).
2. **Legacy commented credentials in `config/saylo_config.php`:** Remove commented-out production credentials once backed up securely in a password manager (file is gitignored).
3. **Verify Git history:** Confirmed `1dea242` and `cce6d44` contain only `ADMIN_PASSWORD` constant references (not literal secret values). No history rewrite needed.
4. **Hostinger document root & `storage/`:** Confirm production web root points to `public/` or keep `app/`, `config/`, `storage/` outside `public_html`.
5. **Production HTTPS:** Verify `HTTPS` / `X-Forwarded-Proto: https` so session cookies carry the `Secure` attribute.
6. **Review `public/images/` assets:** Audit untracked images and remove stale duplicates/test uploads (`test_1779787335.jpg`).
