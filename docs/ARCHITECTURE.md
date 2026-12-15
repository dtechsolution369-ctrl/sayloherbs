# Architecture Overview — Saylo Herbs India

## High-Level Request Flow

```text
Browser (Storefront / Admin)
  ├── Static Assets: public/assets/{css,js}/, public/images/
  ├── Public Pages:  public/index.html, public/saylo_admin.html
  ├── API Router:    public/saylo_api.php?action=<name>
  │     └── boots config/app.php (PSR-4 autoloader + .env + Logger)
  │     └── connects via config/database.php (PDO)
  │     └── dispatches to:
  │           ├── App\Controllers\PublicController
  │           ├── App\Controllers\AdminController (Auth + CSRF)
  │           └── App\Controllers\BackupController (Auth + CSRF)
  └── Legacy Admin Pages (Auth + CSRF guarded):
        ├── public/banner_manager.php
        ├── public/settings_manager.php
        ├── public/video_manager.php
        └── public/check_banners.php
```

## Frontend Modules (`public/assets/`)

### Storefront
- `css/main.css` — CSS custom properties, reset, loader, header, nav, hero, bottle renders, footer, sticky mobile bar, back-to-top.
- `css/components.css` — Product cards, side panel, offer card, trust/why, YouTube videos & modal, testimonials, AI assistant, reviews, business forms, WhatsApp popup, order modal, about section.
- `css/responsive.css` — Media queries preserving original cascade order.
- `js/api.js` — `WA`, `API_URL`, `escapeHtml()`, `safeAssetUrl()`, `safeExternalUrl()`, `getYtId()`, cached `fetchPublicData()`.
- `js/banners.js` — Hero banner slider (`#customBanner` + text-slide fallback), safe title formatter.
- `js/products.js` — Product catalog rendering, category filtering, quick-view side panel, WhatsApp sharing.
- `js/ui.js` — Loader, site settings hydration, YouTube videos, testimonials slider, AI health assistant, mobile nav, order modal, business forms, reviews, WhatsApp chat popup, newsletter, scroll reveal.
- `js/main.js` — Bootstrapper performing **1** `public_data` request per load with stale-tab refresh guard.

### Admin Panel
- `css/admin.css` — Admin layout, login screen, auth gating (`body:not(.admin-authenticated)` hides shell), responsive rules, `object-fit: contain` hero preview fix.
- `js/admin/admin-api.js` — In-memory CSRF token, `adminApi()` fetch wrapper, XSS/URL helpers, modal/toast helpers.
- `js/admin/admin-auth.js` — Server-side `admin_check`, `doLogin()`, `doLogout()`, session-expiry handling.
- `js/admin/admin-data.js` — Server-backed Dashboard, Orders, Customers, Products, Reviews, Testimonials, Enquiries.
- `js/admin/admin-settings.js` — Server-backed Logo, Hero Banners, Social Links, General Settings, Announcement, Backup & Restore (`dry_run` pre-validation).
- `js/admin/admin-main.js` — Sidebar/page navigation, clock, initialization.

## Backend Modules (`app/`)

- `Helpers/Env.php` — Zero-dependency `.env` file loader.
- `Helpers/Logger.php` — Structured JSONL logger writing to `storage/logs/app.log` with automatic secret-key redaction.
- `Helpers/Response.php` — Security headers, strict origin-allowlisted CORS, JSON `ok()`/`err()`, method enforcement, sanitization/URL/YouTube validators.
- `Middleware/Auth.php` — Hardened session cookie (`HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS, `use_strict_mode`), idle/absolute timeouts, session ID regeneration, CSRF tokens, hashed-IP login rate limiting.
- `Services/SettingsService.php` — `saylo_settings` accessors + `password_verify()` with seamless legacy plaintext-to-hash upgrade on login.
- `Services/UploadService.php` — Strict MIME (`finfo`), `getimagesize()`, allowlisted extension mapping, random filenames, traversal checks.
- `Services/BackupService.php` — Private-storage JSON backups, retention limit (10), `MAIL_ENABLED=false` guard, pre-flight table/column validation, atomic transactional restore preserving string primary keys.
