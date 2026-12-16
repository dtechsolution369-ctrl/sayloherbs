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
- `js/cart.js` — Shopping cart drawer storing strictly `[{ product_id, qty }]` in `localStorage` (`saylo_cart_v1`), live catalog availability check, subtotal calculation, unavailable-item checkout block.
- `js/products.js` — Product catalog rendering, category filtering, quick-view side panel, product-specific approved reviews (no fake ratings or `Verified` badges), Add-to-Cart button, WhatsApp sharing.
- `js/ui.js` — Loader, site settings/About/WhatsApp Chat/Announcement hydration, YouTube videos, testimonials slider, rule-based Product Guide (`aiAsk()`, non-medical disclaimer), mobile nav, DB-backed order/checkout/business enquiry/contact/review/newsletter forms (zero silent `localStorage` fallbacks), dynamic review summary stars, scroll reveal.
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
- `Helpers/RateLimiter.php` — File-locked sliding-window hashed-IP rate limiter for public submission endpoints (`review`, `order`, `enquiry`, `newsletter`), stored outside `public/`.
- `Services/SchemaInspector.php` — Per-request cached `information_schema` table/column detector and Indian phone normalizer (`normalizePhone()`), keeping code safe before & after Migration 005.
- `Services/BackupService.php` — Private-storage JSON backups, retention limit (10), `MAIL_ENABLED=false` guard, excludes `admin_password`/`backup_email` from exports and preserves them across restore, schema-aware optional `saylo_subscribers` support, pre-flight table/column validation, atomic InnoDB transactional restore preserving string primary keys.

## Storefront Order, Enquiry, Review & Newsletter Flow (Updated Phase 8)

All persistent business workflows now use MySQL authoritatively — see [BUSINESS_WORKFLOWS.md](BUSINESS_WORKFLOWS.md) for the complete reference.

| Workflow | Authoritative Backend | Saves to DB? | Sends Email? | Opens WhatsApp? | Status |
|---|---|---|---|---|---|
| Product Review (`submitRev()`) | `POST save_review_public` (`status='pending'`) | **Yes** | No | No | Completed & verified |
| Cart + Checkout (`cart.js` + `sendOrder()`) | `POST save_order` (server-recalculated DB prices) | **Yes** | No | Optional link w/ `order_ref` | Completed & verified |
| Business Enquiry (`sendBF()`) | `POST save_enquiry` (`Distributorship`/`Franchise`/`Wholesale`) | **Yes** | No | Optional link w/ `enquiry_ref` | Completed & verified |
| Contact Form (`sendContact()`) | `POST save_enquiry` (`type='Contact'`) | **Yes** | No | No | Completed & verified |
| Newsletter (`subNL()`) | `POST subscribe_newsletter` (opt-in consent + 48-hex CSPRNG token unsub) | **Yes** (`saylo_subscribers`, Migration 005 applied locally; fail-closed `503` if absent) | No | No | Completed & verified (`43/43` + browser QA) |
| About Us / WhatsApp Chat / Announcement / YT Videos | `saylo_settings` via `AdminController` → `public_data` | **Yes** | No | No | Completed & verified |
