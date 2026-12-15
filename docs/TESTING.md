# Testing & QA Guide — Saylo Herbs India

## Automated Checks

1. **PHP syntax lint:**
   ```powershell
   Get-ChildItem -Recurse -Filter '*.php' 'app','config','public' | ForEach-Object { php -l $_.FullName }
   ```
2. **JavaScript syntax lint:**
   ```powershell
   Get-ChildItem -Recurse -Filter '*.js' 'public\assets\js' | ForEach-Object { node --check $_.FullName }
   ```
3. **API, Security, Isolation & Unit Regression Suite:**
   ```powershell
   php -S 127.0.0.1:8000 -t public
   php tests\run_tests.php
   ```
   Currently covers **77 automated assertions**: public API contract, header hardening, routing/HTTP methods, 401 enforcement on all admin API actions and standalone managers, 404 isolation of private files, URL/YouTube validators, rate-limiting logic, fake PHP upload rejection, and backup traversal/schema validation.

## Manual / Browser Verification Checklist

### Storefront (`http://127.0.0.1:8000/`)
- Verify 1 request to `saylo_api.php?action=public_data` on load (0 failed requests, 0 console errors).
- Desktop (`1280x800`): sticky navbar (no wrap/clip), hero banner slides, 14 product cards & images, category filters, double-click quick-view panel, footer category scroll to `#prods`, YouTube video titles (no `"undefined"`), AI Health Assistant recommendations.
- Mobile (`390x844`): 2-column grid, no horizontal overflow, topbar phone single line, sticky bottom bar visible.

### Admin Panel (`http://127.0.0.1:8000/saylo_admin.html`)
- Login screen renders cleanly with zero password hint and hidden dashboard shell.
- Wrong password returns HTTP 401 without echoing input or unlocking UI.
- *(Disposable test DB only)* Verify real login, CSRF enforcement, logout, product CRUD, image upload rejection/acceptance, hero/logo/settings persistence, and full backup + atomic restore test.

> Never test real WhatsApp messages, emails, orders, or enquiries against production services.
