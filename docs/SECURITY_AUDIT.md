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

## Second-Pass Security Regression Review Fixes (2026-12-15)

| Severity | Finding | Remediation |
|---|---|---|
| High | `BackupService::createBackup()` exported `admin_password` and `backup_email` from `saylo_settings`, and `restoreBackup()` deleted all rows in `saylo_settings` (risking credential overwrite or admin lockout). | Added `BackupService::EXCLUDED_SETTING_KEYS`: excluded from exports, stripped from incoming restore payloads, and preserved via `DELETE ... WHERE key NOT IN (...)`. Also rejects empty `tables: {}` payloads. |
| High | `config/database.php` loaded `config/saylo_config.php` even when `DB_NAME` was supplied via `.env`, risking accidental connection to `sayloherbs_local` from isolated test runs. | Skips `saylo_config.php` whenever `DB_NAME` is explicitly configured via env, and added fail-closed `SAYLO_REQUIRED_DB` verification immediately after connecting. |
| Medium | `admin-data.js` `renderOrders()` used raw `fetch()` instead of `adminApi()`, bypassing automatic `401` session-expiry handling. | Added `queryParams` support to `adminApi()` and routed `renderOrders()` through it. |
| Medium | `admin-data.js` interpolated product `id` into inline `onclick="editProduct('...')"` strings. | Replaced with `data-action`/`data-id` attributes and delegated click handler on `#productsGrid`. |
| Medium | `AdminController::saveProductsFile()` wrote raw unsanitized JSON payloads. | Added server-side field and URL sanitization (`cleanUrl(..., true)`) matching `saveProduct()`. |
| Medium | `UploadService::storeImage()` did not confirm `finfo` MIME matched `getimagesize()` MIME. | Added strict `$imgMime === $detectedMime` equality check. |
| Medium | `AdminController::saveSettings()` did not sync legacy duplicate `saylo_settings` keys or validate minimum WA digit count; whitespace-only passwords were accepted. | Added WA >= 10-digit validation, non-whitespace password check, and synchronization of `whatsapp`, `social_yt`, `social_ig`, and `social` JSON keys. |
| Low | Browser Back button (bfcache) could potentially flash stale admin HTML after logout. | Added `no-cache`/`no-store` meta tags to `public/saylo_admin.html` and `pageshow` (`e.persisted`) session re-check in `admin-main.js`. |
| Low | `productModal` lacked an MRP input, causing edits to overwrite distinct MRP values with sale price. | Added `pm-mrp` input and preserved existing `mrp` on edits. |

## Phase 7C Data-Loss & Integrity Hardening (2026-12-15)

| Severity | Finding | Remediation |
|---|---|---|
| Critical | `AdminController::saveProduct()` called `syncProductsJsonFile()` unconditionally, risking silent wipe of all 46 unmigrated legacy banner entries in `storage/data/products_data.json` on any product edit. | Added `ProductBannerService`: preserves omitted/legacy banners, rejects non-array/invalid JSON (`400`), blocks silent clearing of populated banners without explicit `allow_clear_banners: true` (`409`), uses DB transactions + `flock`/temp-file/rename atomic JSON sync with recovery snapshot copy on post-commit error, and adds confirmation prompt in `admin-data.js`. |
| Medium | `AdminController::saveReview()` silently coerced valid non-numeric string `product_id` values (`'p001'`) to `NULL`. | Added schema-aware `resolveReviewProductId()`: validates format (`<=50`, `/^[a-zA-Z0-9_-]+$/`) and DB existence; returns `409` if column is still `INT`, stores string IDs verbatim once Migration 003 (`VARCHAR(50) NULL`) is applied. |
| Low | `IMAGE_OPT_ENABLED=false` did not disable the hardcoded `.webp` loader logo inside static `public/index.html`. | Restored plain `<img>` in `public/index.html` and added `public/index.php` (`DirectoryIndex index.php index.html` in `public/.htaccess`) so `IMAGE_OPT_ENABLED=false` produces zero `.webp` references across the entire storefront. |

## Remaining Risks Requiring Company Action

1. **Rotate credentials before production deployment:** Rotate DB password (`config/saylo_config.php` / Hostinger) and admin password (via Admin Settings or `ADMIN_PASSWORD_HASH` in `.env`). Note: `saylo_settings_backup_20261205` may retain an older plaintext snapshot in `sayloherbs_local`.
2. **Legacy commented credentials in `config/saylo_config.php`:** Remove commented-out production credentials once backed up securely in a password manager (file is gitignored).
3. **Apache-specific upload execution rules:** `public/images/.htaccess` and `public/.htaccess` are **unverified** under PHP's built-in dev server; verify directly on Apache/Hostinger staging before launch.
4. **Hostinger document root & `storage/`:** Confirm production web root points to `public/` or keep `app/`, `config/`, `storage/` outside `public_html`.
5. **Production HTTPS:** Verify `HTTPS` / `X-Forwarded-Proto: https` so session cookies carry the `Secure` attribute.
6. **PHP `gd` extension:** Not currently enabled locally (not required for `getimagesize()`, but required if future image resizing/WebP conversion is added).
7. **Review `public/images/` assets:** Audit untracked images and remove stale duplicates/test uploads (`test_1779787335.jpg`).
8. **Authenticated E2E verification:** **Completed (`83/83 passed`)** on isolated `sayloherbs_test` (port `8001`). Also removed internal key name echoes (`excluded_settings` / `preserved_settings`) from `BackupService` JSON responses so backup API bodies never mention `admin_password` or `backup_email`.
