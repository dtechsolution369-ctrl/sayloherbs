# Changelog — Saylo Herbs India

## [Unreleased — Branch `modernize/phase4-5`] — 2026-12-15

### Phase 8 — Complete Website-Admin Integration & Business Functionality — 2026-12-15
- **Root cause:** Public review (`submitRev`), order (`sendOrder`), and business enquiry (`sendBF`) forms wrote only to browser `localStorage`, newsletter (`subNL`) was alert-only, and admin `saveAbout`/`saveWAChat` used `localStorage` (`wac-*` vs `wc-*` ID mismatch).
- **Reviews:** Added public `POST save_review_public` (rate-limited, forces `status='pending'`, ignores client `status`/`verified`, duplicate guard `409`, Migration 003 guard), joined `product_name` + status/search filters + quick Approve/Reject + pending badge in Admin Review Manager, exact SQL `review_summary` (`count`/`average`/`distribution`), removed hardcoded `250+`/`4.9`/`Verified` badges, dynamic `.rs-stars` average fill, and product-specific side-panel reviews.
- **Shopping Cart & Checkout:** Added `public/assets/js/cart.js` (`localStorage` stores only `[{product_id, qty}]`, live availability & qty caps `1–999`, unavailable-item checkout block). Upgraded `POST save_order` to recalculate totals authoritatively from DB `price`, reject inactive/missing products, support multi-item carts + `idempotency_key` + `order_ref` + encoded `wa_url` fallback, and clear cart only after confirmed DB write. Added admin `update_order_status`, status filter, and order details modal.
- **Customers:** Added `GET get_customers` aggregating ALL `saylo_orders` by normalized phone (`SchemaInspector::normalizePhone()`), excluding enquiries, separating `confirmed_purchase_value` vs `total_order_value`, search, and order history modal.
- **Business Enquiries, Contact & Newsletter:** Wired Distributorship/Franchise/Wholesale (`sendBF`) and new Contact Us form (`sendContact`, `type='Contact'`) to `POST save_enquiry` with `ENQ-`/`CNT-` refs, filters, inline status (`new`/`contacted`/`resolved`/`closed`), detail modal, and single delete. Wired newsletter with opt-in consent (`subscribe_newsletter`/`unsubscribe_newsletter`): honest HTTP `503` pre-Migration-005 and full admin Subscribers module (`#pg-subscribers`).
- **Dashboard, Content & Product Guide:** Upgraded `dashboard_stats` with real SQL aggregates (order/review/enquiry status breakdowns, `total_order_value`, `confirmed_sales`, `paid_revenue: null`, `newsletter_subscribers`, 7-day trends). Migrated `About Us`, `WhatsApp Chat` (fixing `wac-*` IDs), `Announcement Bar`, and `YT videos` to `saylo_settings`. Updated rule-based Product Guide honestly to active catalog products with non-medical disclaimer.
- **Security, Schema & Visual QA:** Added `app/Helpers/RateLimiter.php`, `app/Services/SchemaInspector.php` (using `information_schema.TABLES` compatible with MySQL 8 native prepares), schema-aware `BackupService` for optional `saylo_subscribers`, and proposed `database/migrations/005_phase8_business_integration.sql` (tested & rolled back cleanly on `sayloherbs_test`; NOT applied to `sayloherbs_local`). Fixed 3 visual bugs caught in screenshot inspection (admin sidebar logo fallback, dynamic summary stars, `360px` admin sidebar hide). Added `docs/BUSINESS_WORKFLOWS.md`, `tests/phase8_integration_test.php` (`35/35`), and `tests/cart_and_guide_test.js` (`11/11`).

### Phase 8 Task 03 — Original Company Logo Restoration — 2026-12-15
- **Root cause:** No `logo_url` row existed in `saylo_settings` or `saylo_settings_backup_20261205`, and the pre-refactoring baseline only hardcoded the authentic logo (`public/images/img_1779878019_4503.png`) inside the splash loader while defaulting header, About card, footer, admin login, and admin sidebar to generic SVG leaves or `🌿`, omitting mobile drawer logo and HTML favicons.
- **Centralized backend logo resolution:** Added `SettingsService::DEFAULT_LOGO_URL`, `resolveLogoUrl()` (validating URL scheme/traversal and checking local `/images/` file existence), and `getActiveLogoUrl()` in `app/Services/SettingsService.php`. Wired `PublicController::publicData()` to resolve via `resolveLogoUrl()` (still 4 SQL queries total, now returning 56 verified `image_map` entries including the logo WebP).
- **SSR hydration & kill-switch consistency:** Updated `public/index.php` to hydrate all 5 `data-saylo-logo="1"` slots + favicon/apple-touch-icon server-side from `SettingsService::getActiveLogoUrl()` (try/catch fallback) and wrap them in `<picture class="opt-pic">` WebP **only** when `IMAGE_OPT_ENABLED=true` (0 `.webp` refs when `false`). Removed unused `use App\Helpers\Response;` import.
- **Storefront & admin restoration:** Added PNG `<link rel="icon">` + `apple-touch-icon` and replaced generic SVGs/`#abLogoFallback`/`🌿` with the authentic logo across `public/index.html` (loader, desktop/mobile header, mobile drawer `.mn-logo-orb`, About card `#abLogoImg`, footer `#ft-logo-img`) and `public/saylo_admin.html` (login `.login-logo`, sidebar `.sb-logo-ico`, `#logo-preview-img` default + `"✕ Reset to Default Logo"`). Styled crisp white circular/rounded-square containers with `object-fit: contain` in `main.css` and `admin.css`.
- **Client-side centralization & fallback:** Added `applySiteLogo()` and a two-stage capture-phase `error` fallback (allows `image-opt.js` to retry original custom logo before falling back to `DEFAULT_LOGO_URL`) in `public/assets/js/ui.js`, and added `syncAdminLogos()` on `fetchAdminSettings()`, `loadLogoPage()`, `saveLogo()`, and `clearLogo()` in `public/assets/js/admin/admin-settings.js`.
- **Tests & verification:** Added `tests/logo_branding_test.php` (**25/25**), updated `tests/image_opt_test.php` (**20/20**, `56` live `image_map` WebPs), passed isolated admin logo E2E (**9/9** on `sayloherbs_test`), `product_ux_test.js` (**23/23**), `run_tests.php` (**79/79**), `phase7c_migrations_test.php` (**31/31**), `authenticated_e2e_test.php` (**83/83**), JS image-opt (**11/11**), **28/28** PHP lint, **12/12** JS lint, **161/161** original images, **6** viewports (`360–1440px`), and unchanged `sayloherbs_local` (`logo_url` row NOT written pending approval).

### Phase 8 Task 02 — Targeted UI Polish — 2026-12-15
- **Loading screen (`#loader`) leaf overlap fix:** Repositioned all 5 `.ld-leaf` elements into outer margin lanes (`left: 2%/6%/3%`, `right: 2%/6%` on mobile; `left: 5%/14%/22%`, `right: 5%/14%` at `>=768px`) instead of center (`left: 50%`), set `.ld-leaf` to `z-index: 1`, `pointer-events: none`, `opacity: 0`, `animation-fill-mode: both` (no stuck unrotated leaves at `y=0`), and lifted `.ld-logo-wrap` to `z-index: 2` (`overflow: hidden` on `#loader`). Preserved original background, logo, brand, tagline, progress bar, zoom-in reveal, and leaf animation concept.
- **Empty discount badge fix:** Added `getValidDiscountBadge()` in `public/assets/js/products.js` and `.sp-off:empty { display: none; }` in `public/assets/css/components.css`. Hides `.pc-off` and `#sp-off` whenever selling price equals/exceeds MRP or values are invalid, while preserving genuine discounts (zero DB/price edits).
- **Duplicate heading removal (presentation layer):** Added `isRedundantBannerHeading()` in `public/assets/js/products.js` suppressing 12 standalone tab-title notes (`Benefits`, `Key Ingredients`, `How To Use`, `How It Works`) while preserving all meaningful text-only descriptions (`Saylo Khaj Ointement`, `Common Dental Problems`, full usage instructions).
- Expanded `tests/product_ux_test.js` to **23/23 passed**; re-verified `79/79` regression, `20/20` image-opt PHP, `11/11` image-opt JS, `27/27` PHP lint, `12/12` JS lint, `161/161` original images, and unchanged `sayloherbs_local` data (`247/247` assertions).

### Phase 8 Task 01 — Product Interaction & Side Panel UX Fixes — 2026-12-15
- **Bugs 1 & 3 (double-click required & card disappears after close):** Replaced `flipCard()` 600 ms double-click / `.flipped` `rotateY(180deg)` backface rotation (cards had no `.pc-back` and `.pc-front` used `backface-visibility: hidden`) with direct single-click `openPanel(i, this)` + keyboard `Enter`/`Space` support in `public/assets/js/products.js` and removed hidden backface/flip CSS rules in `public/assets/css/components.css`. Added defensive `.flipped` cleanup, `Escape` close handler, and `preventScroll` focus restoration; `.pc-share` and `.pc-add` retain `stopPropagation()`.
- **Bug 2 (detail banners rendered below tabs):** Added `Overview` tab (`Overview | Benefits | Ingredients | How To Use | Reviews`) in `public/index.html`, mapped `p.about` in `buildProdsFromAdmin()`, and added `renderSidePanelImage(p, tabId)` so a single top `#sp-img` swaps cleanly per tab (`benefits → [3]`, `ingr → [1]`, `howto → [0]`, `overview/reviews/missing → mainImg`), using `#sp-img.is-banner` (`object-fit: contain`) to avoid cropping. Removed all duplicate banner `<img>` tags from `#spc-*` text panes while preserving all **7** text-only slots (`Saylo Khaj Ointement` + 6 `"How It Works"` overview notes). Reset tab to `overview` and `scrollTop = 0` on every open.
- Tightened mobile `.sp-tabs` / `.sp-tab` sizing (`<=440px`) in `public/assets/css/responsive.css` so all 5 tabs fit cleanly at `360px` and `390px` without clipping.
- Added `tests/product_ux_test.js` (`15/15` passed). Verified all 14 products, 3 close methods (`.sp-x`, `#panelDim`, `Escape`), repeated cycles, filter/scroll preservation, 6 viewports (`360–1440px`), **239/239** automated assertions, **39/39** syntax checks, **161/161** original images, and unchanged `sayloherbs_local` data.

### Phase 7C Closure — Migrations 003 & 004 Complete — 2026-12-15
- Independently verified **Migration 003** applied via MySQL Workbench (`saylo_reviews.product_id VARCHAR(50) NULL DEFAULT NULL`; all 4 Migration 002 indexes intact; `11/11` table checksums matched baseline pre-004).
- Executed **Migration 004** on `sayloherbs_local` (`php tools/migrate_banners.php --target-db=sayloherbs_local --apply`): `14/14` products updated, `46` populated slots (`39` local `/images/` refs + `7` text-only), `0` missing files, `0` legacy `ektaayur.com` refs in `products_data.json`, pre-state snapshot saved to `storage/backups/banners_pre_mig004_sayloherbs_local_2026-12-15_140955.json`; repeat dry-run confirmed `0` pending updates.
- Updated canonical `database/schema/schema.sql` with applied Migration 002 indexes and Migration 003 `product_id VARCHAR(50)` (explicitly noting Migration 004 is a separate data migration).
- Updated `tests/image_opt_test.php` to verify all **55** live `image_map` WebP entries (`2` hero + `14` products + `39` consolidated detail banners) return HTTP `200 image/webp`. Re-verified **224/224** automated assertions (`79 + 83 + 31 + 20 + 11`), **38/38** syntax checks, **161/161** original image checksums, and **10/10** unrelated table checksums intact.

### Phase 7C — Migration 002 Verified, Banner Data-Loss Fix, Migrations 003/004 & UI Polish — 2026-12-15
- Independently verified **Migration 002** applied locally (4 `BTREE` indexes, 7 column entries, `11/11` table checksums matched baseline, `EXPLAIN` verified); created fresh pre-7C DB (`45,131 B`) & `products_data.json` (`13,394 B`) backups (gitignored).
- Added `app/Services/ProductBannerService.php` and hardened `AdminController::{saveProduct,deleteProduct,saveProductsFile}` + `public/assets/js/admin/admin-data.js` to permanently prevent silent banner loss (preserves omitted/legacy banners, rejects invalid JSON `400`, blocks silent wipe `409` without `allow_clear_banners: true`, DB transaction + `flock`/temp-file/rename atomic JSON sync with recovery copy).
- Added `tools/migrate_banners.php` (fail-closed Migration 004 CLI with `--dry-run`/`--apply`, legacy consistency check, idempotency, transactional rollback); verified all scenarios on `sayloherbs_test` and passed read-only dry-run on `sayloherbs_local` (**14/14** ID matches, 46 slots, 39 images, 7 text-only, 0 missing).
- Added schema-aware `AdminController::resolveReviewProductId()` for **Migration 003** (`409` before VARCHAR, full string-ID support & existence/format/length validation after) and strengthened `003_reviews_product_id_proposal.sql` with 3 rollback guard queries (non-numeric, leading-zero, signed 32-bit overflow).
- Added `public/index.php` (`DirectoryIndex index.php index.html` in `public/.htaccess`) and reverted `public/index.html` loader logo to plain `<img>` so `IMAGE_OPT_ENABLED=false` disables WebP uniformly across the entire storefront (0 `.webp` refs).
- Fixed responsive navbar clipping (`768–1024px`) and `360px` topbar overflow in `public/assets/css/responsive.css`; verified across 6 viewports (`360/390/768/1024/1280/1440px`) + `Mr Patil` / YouTube thumbnail real-image rendering.
- Added `tests/phase7c_migrations_test.php` (`31/31` passed) and expanded `tests/image_opt_test.php` (`20/20` passed); re-verified `79/79` regression, `83/83` E2E, `11/11` JS image-opt, `27/27` PHP lint, `11/11` JS lint, `161/161` original image checksums, and `11/11` `sayloherbs_local` table checksums intact.

### Phase 7B — Local WebP Rollout, Tooling & Database Refinement — 2026-12-15
- Created and verified pre-rollout `sayloherbs_local` SQL backup in `storage/backups/` (`44,920` bytes, 11 `CREATE TABLE`, 74 `INSERT INTO`, SHA-256 verified, gitignored).
- Added reproducible image optimization workflow: `tools/requirements-images.txt`, `tools/export_image_refs.php` (`--map-legacy-host` local-only normalizer), and `tools/optimize_images.py` (incremental SHA-256 skip, `--validate-only`, deterministic filenames, alpha preservation).
- Activated reversible local WebP delivery via `app/Services/ImageOptimizationService.php`, `config/app.php` (`IMAGE_OPT_ENABLED` kill-switch), `public/assets/js/image-opt.js` (`<picture>` + capture-phase fallback), `.opt-pic { display: contents; }` in `components.css`, and updates across `index.html`, `banners.js`, `products.js`, `ui.js`, and `main.js`. Fixed duplicate hero `.png` fetch for returning cached visitors by gating early `lsHero` fast-paint on cached `saylo_image_map`.
- Visually verified **all 56/56** optimized WebP images (contact sheets + side-by-side PNG vs WebP) and confirmed **0 `.png` requests**, **1 `public_data` call**, responsive `_800.webp` hero srcset on mobile, and real-image testimonial thumbnail paint in browser QA.
- Packaged `database/migrations/002_four_approved_indexes.sql` (manual MySQL Workbench execution; `saylo_dev` lacks `ALTER`/`INDEX` grants), `003_reviews_product_id_proposal.sql`, and `004_consolidate_product_banners_proposal.sql`; revalidated all three strictly on `sayloherbs_test` with rollback verification.
- Completed 60-run HTTP loopback + 100-run SQL benchmarks (confirming SQL dropped `3.117 → 1.029 ms` / `1.923 ms` with live WebP disk verification; HTTP ~35 ms median dominated by single-threaded Windows PHP dev-server jitter, matching 0-SQL `get_products_file` at `34.60 ms`).
- Added `docs/ASSET_ARCHIVE_MANIFEST.md` (deduplicated set intersection: 100% overlap between 83 dupes / `128.83 MB` and 105 unreferenced / `152.26 MB`; zero originals modified).
- Added `tests/image_opt_test.php` (`18/18` passed); re-verified `79/79` regression, `83/83` authenticated E2E, `11/11` JS image-opt unit tests, `23/23` PHP lint, `11/11` JS lint, `161/161` original image checksums, and `11/11` `sayloherbs_local` table checksums intact.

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
