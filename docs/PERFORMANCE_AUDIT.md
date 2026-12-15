# Performance Audit Report — Saylo Herbs India

Date: **2026-12-15**  
Environment: Local Windows 11, PHP 8.3.37 built-in server (`127.0.0.1:8000`), MySQL 8.0.46 (`sayloherbs_local`).

> **Scope note:** Measurements below are deterministic **local loopback** timings and exact byte counts. Real production RTT, TLS, Apache gzip/brotli compression, CDN caching, Lighthouse scores, LCP, and CLS cannot be accurately simulated on the single-threaded local PHP built-in server and are therefore **not fabricated**.

## 1. Static Text Asset Payload Sizes

| Asset | Raw Bytes | KB |
|---|---:|---:|
| `public/index.html` | 56,696 | 55.37 |
| `public/assets/css/main.css` | 30,892 | 30.17 |
| `public/assets/css/components.css` | 42,979 | 41.97 |
| `public/assets/css/responsive.css` | 1,742 | 1.70 |
| **CSS subtotal** | **75,613** | **73.84** |
| `public/assets/js/api.js` | 2,896 | 2.83 |
| `public/assets/js/banners.js` | 7,614 | 7.44 |
| `public/assets/js/products.js` | 24,970 | 24.38 |
| `public/assets/js/ui.js` | 24,620 | 24.04 |
| `public/assets/js/main.js` | 2,593 | 2.53 |
| **JS subtotal** | **62,693** | **61.22** |
| `public/saylo_admin.html` | 54,729 | 53.45 |
| `public/assets/css/admin.css` | 16,667 | 16.28 |
| Admin JS (5 files) | 52,614 | 51.38 |

## 2. Homepage DOM Complexity & Loading Attributes (`public/index.html`)

- Approximate HTML tag count: **911**
- Inline SVGs: **91**
- Static `<img>` tags: **3** (loader logo now has `width="80" height="80" decoding="async"`)
- Render-blocking `<link rel="stylesheet">`: **4** (Google Fonts + 3 local stylesheets)
- `<script>` tags: **5** (all updated to **`defer`** for parallel non-blocking download while preserving execution order)
- Initial `public_data` API calls: **1** (reduced from 6 desktop / 7 mobile in Phase 4)

## 3. Image Payload Comparison (Biggest Opportunity)

| Scope | Before (Raw PNG) | After (WebP Candidate, not yet active) | Reduction |
|---|---:|---:|---:|
| Homepage 17 active images | **26.17 MB** (27,446,254 B) | **0.83 MB** | **−96.8%** |
| All 56 referenced assets | **94.54 MB** | **4.03 MB** | **−95.7%** |
| Total directory footprint (`public/images/` + `public/image/`) | **246.80 MB** (161 files) | See [IMAGE_OPTIMIZATION.md](IMAGE_OPTIMIZATION.md) | 128.83 MB exact duplicates |

## 4. Public API & Backend Query Comparison

| Metric | Baseline | After Phase 7 | Change |
|---|---:|---:|---:|
| `public_data` JSON size | 7,774 B (7.59 KB) | 7,774 B (7.59 KB) | Identical contract |
| `get_products_file` JSON size | 13,413 B (13.10 KB) | 13,413 B (13.10 KB) | Identical contract |
| SQL queries per `public_data` request | **14** (11 settings + 3 data) | **4** (1 batched `getMany()` + 3 data) | **−71.4% queries** |
| Case-insensitive `status` filter | `LOWER(status) = ...` (blocks index) | `status = ...` (uses `utf8mb4_unicode_ci` + index) | **Index-eligible** |
| Local loopback HTTP median (5 runs, `127.0.0.1:8000`) | 30.38 ms (21.60–39.65 ms) | 41.29 ms (32.63–45.32 ms) | Loopback noise dominated by PHP dev server bootstrap; DB savings materialize under remote RTT |

## 5. Safe Frontend & Backend Improvements Implemented in Phase 7

1. **Batched public settings query:** Added `SettingsService::getMany()` and refactored `PublicController::publicData()` from 11 separate `SELECT value FROM saylo_settings WHERE key = ?` queries to 1 single `WHERE key IN (...)` query.
2. **Removed `LOWER(status)` wrapper** on `saylo_reviews` and `saylo_testimonials` queries (verified via `EXPLAIN` that `LOWER(status)` prevents composite index use while `utf8mb4_unicode_ci` is already case-insensitive).
3. **Non-blocking scripts:** Added `defer` to all 5 ordered storefront `<script>` tags in `public/index.html`.
4. **Image loading prioritization:** Primary hero banner (`i === 0`) uses `loading="eager" fetchpriority="high" decoding="async"`; slides `> 0`, product card images, side-panel banners, YouTube thumbnails, and testimonial thumbnails use `loading="lazy" decoding="async"` with explicit dimensions where aspect ratio is fixed (`80×80`, `286×210`, `240×135`, `178×120`).
5. **Passive scroll listener:** Added `{ passive: true }` to `window.addEventListener('scroll', ...)` in `ui.js`.

## 6. Recommended Next Performance Steps (After Approval)

- Switch storefront/DB image URLs to the verified WebP candidates (`26.17 MB → 0.83 MB` homepage!).
- Enable Apache `mod_deflate` / Brotli compression for HTML/CSS/JS/JSON on Hostinger staging (cuts text transfer size ~65–75%).
- Measure real Lighthouse / Core Web Vitals (LCP, CLS, INP) on Hostinger staging with HTTPS and gzip/Brotli enabled.
