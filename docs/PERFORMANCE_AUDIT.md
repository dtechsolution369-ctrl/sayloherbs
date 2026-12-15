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

| Scope | Before (Raw PNG) | After (WebP Active Locally — Phase 7B) | Reduction |
|---|---:|---:|---:|
| Homepage 17 active images | **26.17 MB** (27,446,254 B) | **0.83 MB** | **−96.8%** |
| All 56 referenced assets | **94.54 MB** | **4.03 MB** | **−95.7%** |
| Total directory footprint (`public/images/` + `public/image/`) | **246.80 MB** (161 files) | See [ASSET_ARCHIVE_MANIFEST.md](ASSET_ARCHIVE_MANIFEST.md) | 83 dupes (128.83 MB), 105 unref (152.26 MB) — 100% overlap |

## 4. Public API & Backend Query Comparison (Phase 7B Rigorous Benchmarks)

### A. In-Process SQL & Manifest Layer (Warm PDO, 15 Warm-Ups + 100 Measured Runs)

| Configuration | SQL Queries | Min | Median | Mean | p95 | Max | Change vs Legacy |
|---|---:|---:|---:|---:|---:|---:|---|
| Legacy 15-query pattern (12 `SettingsService::get()` + `LOWER(status)`) | 15 | 2.775 ms | **3.117 ms** | 3.173 ms | 3.597 ms | 3.943 ms | Baseline |
| Phase 7 batched 4-query pattern (`getMany()` + collated status) | 4 | 0.901 ms | **1.029 ms** | 1.031 ms | 1.152 ms | 1.237 ms | **−67.0% (3.0× faster)** |
| Phase 7B 4-query + `ImageOptimizationService::getVerifiedMap()` (16 entries) | 4 | 1.738 ms | **1.923 ms** | 1.956 ms | 2.243 ms | 2.393 ms | **−38.3% (1.6× faster)** |

### B. HTTP Loopback Latency (10 Warm-Ups + 60 Measured Requests, `127.0.0.1:8000`)

| Endpoint & Connection Mode | HTTP | Raw Bytes | Est. Gzip | Min | Median | Mean | p95 | Max |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| `public_data` (fresh TCP) | 200 | 9,908 B | 2,730 B | 9.558 ms | **35.850 ms** | 35.014 ms | 44.966 ms | 58.445 ms |
| `public_data` (keep-alive) | 200 | 9,908 B | 2,730 B | 18.539 ms | **35.194 ms** | 35.566 ms | 45.888 ms | 58.150 ms |
| `get_products_file` (**0 SQL queries**, fresh TCP) | 200 | 13,413 B | 3,428 B | 7.382 ms | **34.596 ms** | 33.357 ms | 42.629 ms | 44.979 ms |

### C. Diagnosis of Earlier 5-Run Discrepancy (`30.38 ms → 41.29 ms`)

- **Root cause confirmed:** `get_products_file` executes **zero SQL queries** yet exhibits virtually the exact same **34.60 ms median** (7.38–44.98 ms range) as `public_data` (35.85 ms median, 9.56–58.45 ms range). Single-threaded Windows PHP built-in server bootstrap + OS TCP/loopback scheduling jitter (~25–35 ms) dominates the ~1–2 ms local MySQL query cost, so 5-run samples swung wildly with noise rather than reflecting a SQL regression.
- **Additional `DB_HOST` finding (20 fresh PDO connections):** Configured `localhost` averaged **12.860 ms** (median 13.465 ms, min 1.040 ms) vs `127.0.0.1` averaging **8.591 ms** (median 12.013 ms, min 0.525 ms) — ~4.3 ms faster mean connect on Windows (local config left unchanged for Phase 7B).
- **Do not claim HTTP API latency improved locally:** Proven improvement is at the **SQL query layer (−73% query count / −67% DB ms without image map, −38% including live disk WebP verification)** and **image payload layer (26.17 MB → 0.83 MB homepage)**. End-to-end HTTP latency gains must be measured on Apache/Hostinger staging under real network RTT.

### D. Storefront Code Payload (Phase 7B)

- Total raw HTML + 3 CSS + 6 JS (incl. `image-opt.js` at 5,938 B / ~1,898 B gzip): **203,561 B** (~198.8 KB raw, est. **~44.4 KB** gzipped).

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
