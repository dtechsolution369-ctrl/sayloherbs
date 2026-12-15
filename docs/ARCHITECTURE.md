# Architecture Overview — Saylo Herbs India

## High-Level Request Flow

```text
Browser (Storefront / Admin)
  ├── Static Assets: public/assets/{css,js}/, public/images/
  ├── Public Pages:  public/index.php (SSR logo hydration + IMAGE_OPT_ENABLED WebP kill-switch wrapper) → public/index.html (non-WebP fallback), public/saylo_admin.html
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
- `js/image-opt.js` — Manifest-driven `<picture>` WebP renderer (`safeOptimizedUrl()`, `ImageOpt.pictureHtml()`, `createPictureElement()`, capture-phase 404 fallback to original PNG/JPEG).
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
- `Services/ProductBannerService.php` — Strict 4-slot banner validation/normalization, legacy URL mapping, populated-slot detection, advisory-locked atomic JSON replacement (`flock` + temp write + verify + `rename`), and recovery snapshot writer.
- `Services/ImageOptimizationService.php` — Manifest loader with on-disk `is_file()` verification, traversal rejection, and `IMAGE_OPT_ENABLED` kill-switch (also honored by `public/index.php` for the static loader logo).
- `Services/SettingsService.php` — `saylo_settings` accessors including batched `getMany()` (collapses 12 settings queries into 1 on `public_data`), centralized `DEFAULT_LOGO_URL` / `resolveLogoUrl()` / `getActiveLogoUrl()` (validates scheme/traversal + local file existence), and `password_verify()` with seamless legacy plaintext-to-hash upgrade on login.
- `Services/UploadService.php` — Strict MIME (`finfo`), `getimagesize()`, allowlisted extension mapping, random filenames, traversal checks.
- `Services/BackupService.php` — Private-storage JSON backups, retention limit (10), `MAIL_ENABLED=false` guard, excludes `admin_password`/`backup_email` from exports and preserves them across restore, pre-flight table/column validation, atomic InnoDB transactional restore preserving string primary keys.

## Storefront Order, Enquiry, Review & Newsletter Flow Analysis

| Workflow | Current Mechanism | Saves to DB? | Sends Email? | Opens WhatsApp? | API Endpoint Ready? |
|---|---|---|---|---|---|
| Product Order (`sendOrder()`) | Saves to browser `localStorage` (`saylo_orders`), opens `wa.me/<WA>` pre-filled message | **No** | No | Yes | **Yes** (`POST save_order`) |
| Business Enquiry (`sendBF()`) | Saves to browser `localStorage` (`saylo_enquiries`), opens `wa.me/<WA>` pre-filled message | **No** | No | Yes | **Yes** (`POST save_enquiry`) |
| Customer Review (`submitRev()`) | Saves to browser `localStorage` (`saylo_reviews`) only (local to user's device) | **No** | No | No | Needs public moderated endpoint (`status='pending'`) |
| Newsletter (`subNL()`) | Shows confirmation `alert()` only | **No** | No | No | No table/endpoint yet |

**Recommended integration (requires approval before changing customer workflow):**
1. Wire `sendOrder()` to `POST saylo_api.php?action=save_order` first (with graceful fallback if offline), then open WhatsApp including the returned order reference ID.
2. Wire `sendBF()` to `POST saylo_api.php?action=save_enquiry` first, then open WhatsApp with the enquiry ID.
3. Add a rate-limited, validated public review submission endpoint storing rows with `status='pending'` for admin moderation (removing client-side `localStorage` fake `"Verified"` reviews).
4. Add a `saylo_subscribers` table and endpoint (or remove the newsletter UI) so emails are not silently discarded.
