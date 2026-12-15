# Image & Asset Optimization Report — Saylo Herbs India

Date: **2026-12-15** (Updated: **Phase 7B Local Rollout**)  
Generator: `tools/optimize_images.py` using Python Pillow **13.0.0** (`tools/requirements-images.txt`; PHP `gd` and `imagick` are not installed locally).

> **Non-destructive guarantee:** All optimized WebP files live in `public/assets/images/optimized/` (gitignored). All **161/161** original images in `public/images/` and `public/image/` passed post-rollout SHA-256 checksum verification with **0 mismatches**. No database image paths were modified.

## Phase 7B — Local WebP Delivery Activated (Reversible)

- **Backend:** `app/Services/ImageOptimizationService.php` loads `storage/data/image_optimization_manifest.json`, checks `is_file()` + non-empty size on disk for every mapped WebP & responsive `_800.webp` variant, filters traversal/invalid paths, and returns a compact `image_map` inside `public_data` (16 dynamic entries: 2 hero banners + 14 products). `public/index.php` (`DirectoryIndex index.php index.html`) upgrades the static loader logo in `public/index.html` to `<picture>` **only** when `IMAGE_OPT_ENABLED=true`.
- **Kill-switch (100% consistent in Phase 7C):** Set `IMAGE_OPT_ENABLED=false` in `.env` to instantly disable WebP everywhere — **including the loader logo** — producing zero `.webp` references (verified by `tests/image_opt_test.php`). Static fallback `public/index.html` contains zero hardcoded `.webp` URLs.
- **Frontend:** `public/assets/js/image-opt.js` emits `<picture class="opt-pic"><source type="image/webp" srcset="..."><img src="/images/..." data-orig-src="..."></picture>` with `.opt-pic { display: contents; }` in `components.css`, plus a capture-phase `error` listener (and `checkExistingPictures()`) that strips broken `<source>` elements and reloads the original PNG/JPEG (guarded by `dataset.optRetried='1'`).
- **Future admin uploads:** Unmapped URLs without an optimized WebP candidate cleanly render plain `<img>` pointing to the uploaded original file. Admin previews continue serving original uploaded files.

## Reproducible Asset Generation & Deployment Packaging Workflow

1. Install dependency:
   ```powershell
   pip install -r tools/requirements-images.txt
   ```
2. Export referenced local image paths from DB, `products_data.json`, and `public/index.html` (use `--map-legacy-host` only to normalize legacy local-only URL strings without making network requests):
   ```powershell
   php tools/export_image_refs.php --map-legacy-host --out=storage/data/image_refs.json
   ```
3. Generate WebPs + checksum manifest (incremental: unchanged SHA-256 files are skipped):
   ```powershell
   python tools/optimize_images.py --refs storage/data/image_refs.json
   ```
4. Validate all originals, WebPs, responsive variants, and SHA-256 checksums before packaging:
   ```powershell
   python tools/optimize_images.py --validate-only
   ```
5. **Deployment packaging strategy:** Keep `public/assets/images/optimized/` **gitignored** (do not commit generated binary assets into Git). Generate optimized WebPs + `storage/data/image_optimization_manifest.json` during **release build/preparation**, verify with `--validate-only`, and include both in the deployment artifact package (checksum-verified). Even if an asset were ever omitted, `ImageOptimizationService` fails open to the original PNG/JPEG path for that image.

## Asset Audit Summary (`public/images/`, `public/image/`, `public/assets/images/`)

| Metric | Value |
|---|---:|
| Total image files (excl. `.htaccess`) | **161** |
| Total combined raw size | **246.80 MB** |
| Referenced assets (active DB + legacy `products` + `products_data.json` + static HTML) | **56 files (94.54 MB)** |
| Unreferenced / potentially orphaned files | **105 files (152.26 MB)** |
| Exact SHA-256 duplicate groups | **24 groups (83 redundant copies, 128.83 MB)** |
| Referenced files missing on disk | **0** |

> Note: **39** of the 56 referenced files are product detail banners stored in `storage/data/products_data.json` and legacy `products.banners_json` (while `saylo_products.banners` is currently empty for all 14 rows). Do **not** delete those 39 files without reviewing whether product detail tab banners should be migrated into `saylo_products.banners`.

## Measured WebP Compression Savings

| Scope | Original PNG | Optimized WebP | Savings |
|---|---:|---:|---:|
| **All 56 referenced assets** | **94.54 MB** | **4.03 MB** | **−95.7%** |
| **Homepage 17 active images** (2 hero + 14 products + loader logo) | **26.17 MB** | **0.83 MB** | **−96.8%** |

## Visual Quality Verification (All 56 Assets — Phase 7B)

- Generated labeled contact sheets covering **all 56/56** optimized WebP files (2 hero banners, 1 loader logo, 14 product main images, and 39 product detail banners) plus a side-by-side **Original PNG vs WebP** comparison sheet (`hero1`, `hero2`, `Saylo Hair Oil`, `Herbal Tooth Powder`).
- Verified crisp English and Devanagari packaging text, intact colors, preserved aspect ratios, and clean transparency/white edges across all 56 images. Zero clipping, banding, or readability regressions detected.
- Responsive `800×800` variants generated for hero banners (`hero1_800.webp`: 65 KB; `hero2_800.webp`: 84 KB) and wired via `srcset` + `sizes="(max-width: 800px) 100vw, 1254px"`.
- Incidental note on original artwork (preserved verbatim, not altered): `img_1779875729_2498.png` reads `"Actiev"`, `img_1789644840_3097.png` repeats `"Dalchini Oil Dalchini Oil"`, and `img_1788702315_6259.png` reads `"Harada"`.
- See [ASSET_ARCHIVE_MANIFEST.md](ASSET_ARCHIVE_MANIFEST.md) for the deduplicated analysis showing **100% overlap** between the 83 duplicate copies (`128.83 MB`) and 105 unreferenced files (`152.26 MB`).

## Original → Optimized Mapping (All 56 Referenced Assets)

| Role | Original | Optimized | Orig Dims | Opt Dims | Orig | Opt | Saved | Alpha |
|---|---|---|---|---|---:|---:|---:|---|
| `hero_banner` | `/images/hero1.png` | `/assets/images/optimized/hero1.webp` | 1254x1254 | 1254x1254 | 2241 KB | 120 KB | −94.6% | Yes |
| `hero_banner` | `/images/hero2.png` | `/assets/images/optimized/hero2.webp` | 1254x1254 | 1254x1254 | 1716 KB | 177 KB | −89.7% | No |
| `product_main` | `/images/img_1779801916_3562.png` | `/assets/images/optimized/img_1779801916_3562.webp` | 1254x1254 | 600x600 | 1507 KB | 40 KB | −97.3% | No |
| `product_main` | `/images/img_1779802110_4249.png` | `/assets/images/optimized/img_1779802110_4249.webp` | 1254x1254 | 600x600 | 1653 KB | 40 KB | −97.5% | No |
| `product_main` | `/images/img_1779868373_1791.png` | `/assets/images/optimized/img_1779868373_1791.webp` | 1254x1254 | 600x600 | 1071 KB | 24 KB | −97.7% | No |
| `product_main` | `/images/img_1779868548_4030.png` | `/assets/images/optimized/img_1779868548_4030.webp` | 1254x1254 | 600x600 | 1619 KB | 37 KB | −97.7% | No |
| `product_main` | `/images/img_1779868562_8030.png` | `/assets/images/optimized/img_1779868562_8030.webp` | 1254x1254 | 600x600 | 1830 KB | 29 KB | −98.4% | No |
| `product_main` | `/images/img_1779870080_3594.png` | `/assets/images/optimized/img_1779870080_3594.webp` | 1254x1254 | 600x600 | 1557 KB | 49 KB | −96.8% | No |
| `product_main` | `/images/img_1779870985_2315.png` | `/assets/images/optimized/img_1779870985_2315.webp` | 1254x1254 | 600x600 | 1185 KB | 23 KB | −98.0% | No |
| `product_main` | `/images/img_1779871263_2351.png` | `/assets/images/optimized/img_1779871263_2351.webp` | 1254x1254 | 600x600 | 1526 KB | 19 KB | −98.7% | No |
| `product_main` | `/images/img_1779871809_7820.png` | `/assets/images/optimized/img_1779871809_7820.webp` | 1254x1254 | 600x600 | 1772 KB | 54 KB | −96.9% | No |
| `product_main` | `/images/img_1779872101_1651.png` | `/assets/images/optimized/img_1779872101_1651.webp` | 1254x1254 | 600x600 | 1122 KB | 27 KB | −97.6% | No |
| `product_banner` | `/images/img_1779875574_7402.png` | `/assets/images/optimized/img_1779875574_7402.webp` | 1942x809 | 1200x500 | 1357 KB | 61 KB | −95.5% | No |
| `product_banner` | `/images/img_1779875592_6050.png` | `/assets/images/optimized/img_1779875592_6050.webp` | 1942x809 | 1200x500 | 1832 KB | 90 KB | −95.1% | No |
| `product_banner` | `/images/img_1779875729_2498.png` | `/assets/images/optimized/img_1779875729_2498.webp` | 1942x809 | 1200x500 | 1157 KB | 49 KB | −95.8% | No |
| `loader_logo` | `/images/img_1779878019_4503.png` | `/assets/images/optimized/img_1779878019_4503.webp` | 1254x1254 | 160x160 | 937 KB | 5 KB | −99.4% | No |
| `product_main` | `/images/img_1788697217_9556.png` | `/assets/images/optimized/img_1788697217_9556.webp` | 1254x1254 | 600x600 | 1544 KB | 40 KB | −97.4% | No |
| `product_banner` | `/images/img_1788698630_6938.png` | `/assets/images/optimized/img_1788698630_6938.webp` | 1942x809 | 1200x500 | 1818 KB | 94 KB | −94.8% | No |
| `product_banner` | `/images/img_1788699791_5115.png` | `/assets/images/optimized/img_1788699791_5115.webp` | 1942x809 | 1200x500 | 1654 KB | 82 KB | −95.0% | No |
| `product_main` | `/images/img_1788700370_4811.png` | `/assets/images/optimized/img_1788700370_4811.webp` | 1254x1254 | 600x600 | 1933 KB | 50 KB | −97.4% | No |
| `product_banner` | `/images/img_1788700782_6107.png` | `/assets/images/optimized/img_1788700782_6107.webp` | 1942x809 | 1200x500 | 1783 KB | 86 KB | −95.2% | No |
| `product_banner` | `/images/img_1788700936_6020.png` | `/assets/images/optimized/img_1788700936_6020.webp` | 1942x809 | 1200x500 | 1693 KB | 79 KB | −95.3% | No |
| `product_banner` | `/images/img_1788701226_6696.png` | `/assets/images/optimized/img_1788701226_6696.webp` | 1942x809 | 1200x500 | 1939 KB | 93 KB | −95.2% | No |
| `product_banner` | `/images/img_1788701848_1972.png` | `/assets/images/optimized/img_1788701848_1972.webp` | 1942x809 | 1200x500 | 1549 KB | 70 KB | −95.5% | No |
| `product_banner` | `/images/img_1788702315_6259.png` | `/assets/images/optimized/img_1788702315_6259.webp` | 1942x809 | 1200x500 | 2045 KB | 107 KB | −94.8% | No |
| `product_banner` | `/images/img_1788702511_7038.png` | `/assets/images/optimized/img_1788702511_7038.webp` | 1942x809 | 1200x500 | 1967 KB | 96 KB | −95.1% | No |
| `product_main` | `/images/img_1788702902_9955.png` | `/assets/images/optimized/img_1788702902_9955.webp` | 1254x1254 | 600x600 | 1877 KB | 56 KB | −97.0% | No |
| `product_banner` | `/images/img_1788708205_3559.png` | `/assets/images/optimized/img_1788708205_3559.webp` | 1942x809 | 1200x500 | 1927 KB | 94 KB | −95.1% | No |
| `product_banner` | `/images/img_1788708367_5615.png` | `/assets/images/optimized/img_1788708367_5615.webp` | 1942x809 | 1200x500 | 1846 KB | 88 KB | −95.2% | No |
| `product_banner` | `/images/img_1788708504_1639.png` | `/assets/images/optimized/img_1788708504_1639.webp` | 1942x809 | 1200x500 | 1955 KB | 97 KB | −95.0% | No |
| `product_banner` | `/images/img_1788710434_8978.png` | `/assets/images/optimized/img_1788710434_8978.webp` | 1942x809 | 1200x500 | 1860 KB | 87 KB | −95.3% | No |
| `product_banner` | `/images/img_1788710449_6551.png` | `/assets/images/optimized/img_1788710449_6551.webp` | 1942x809 | 1200x500 | 1829 KB | 86 KB | −95.3% | No |
| `product_banner` | `/images/img_1788710509_3549.png` | `/assets/images/optimized/img_1788710509_3549.webp` | 1942x809 | 1200x500 | 1864 KB | 91 KB | −95.1% | No |
| `product_banner` | `/images/img_1788710530_7982.png` | `/assets/images/optimized/img_1788710530_7982.webp` | 1942x809 | 1200x500 | 1907 KB | 95 KB | −95.0% | No |
| `product_banner` | `/images/img_1788710675_9512.png` | `/assets/images/optimized/img_1788710675_9512.webp` | 1942x809 | 1200x500 | 1808 KB | 83 KB | −95.4% | No |
| `product_banner` | `/images/img_1789644353_6635.png` | `/assets/images/optimized/img_1789644353_6635.webp` | 1942x809 | 1200x500 | 1947 KB | 92 KB | −95.2% | No |
| `product_banner` | `/images/img_1789644451_5048.png` | `/assets/images/optimized/img_1789644451_5048.webp` | 1942x809 | 1200x500 | 1986 KB | 99 KB | −95.0% | No |
| `product_banner` | `/images/img_1789644756_4605.png` | `/assets/images/optimized/img_1789644756_4605.webp` | 1944x809 | 1200x499 | 1955 KB | 101 KB | −94.8% | No |
| `product_banner` | `/images/img_1789644812_7140.png` | `/assets/images/optimized/img_1789644812_7140.webp` | 1942x809 | 1200x500 | 1726 KB | 82 KB | −95.2% | No |
| `product_banner` | `/images/img_1789644840_3097.png` | `/assets/images/optimized/img_1789644840_3097.webp` | 1942x809 | 1200x500 | 1738 KB | 80 KB | −95.4% | No |
| `product_banner` | `/images/img_1789644852_5101.png` | `/assets/images/optimized/img_1789644852_5101.webp` | 1942x809 | 1200x500 | 1737 KB | 81 KB | −95.3% | No |
| `product_banner` | `/images/img_1789725569_6571.png` | `/assets/images/optimized/img_1789725569_6571.webp` | 1942x809 | 1200x500 | 1927 KB | 89 KB | −95.4% | No |
| `product_banner` | `/images/img_1789725580_8264.png` | `/assets/images/optimized/img_1789725580_8264.webp` | 1942x809 | 1200x500 | 1794 KB | 76 KB | −95.7% | No |
| `product_banner` | `/images/img_1789725594_5143.png` | `/assets/images/optimized/img_1789725594_5143.webp` | 1944x809 | 1200x499 | 1713 KB | 65 KB | −96.2% | No |
| `product_banner` | `/images/img_1789726717_7716.png` | `/assets/images/optimized/img_1789726717_7716.webp` | 1942x809 | 1200x500 | 1858 KB | 86 KB | −95.3% | No |
| `product_banner` | `/images/img_1789726808_3969.png` | `/assets/images/optimized/img_1789726808_3969.webp` | 1942x809 | 1200x500 | 1707 KB | 73 KB | −95.7% | No |
| `product_banner` | `/images/img_1789727211_5755.png` | `/assets/images/optimized/img_1789727211_5755.webp` | 1942x809 | 1200x500 | 1679 KB | 74 KB | −95.6% | No |
| `product_banner` | `/images/img_1789727217_1109.png` | `/assets/images/optimized/img_1789727217_1109.webp` | 1942x809 | 1200x500 | 1783 KB | 81 KB | −95.4% | No |
| `product_banner` | `/images/img_1789727828_8416.png` | `/assets/images/optimized/img_1789727828_8416.webp` | 1942x809 | 1200x500 | 1904 KB | 84 KB | −95.6% | No |
| `product_banner` | `/images/img_1789727971_7383.png` | `/assets/images/optimized/img_1789727971_7383.webp` | 1942x809 | 1200x500 | 1914 KB | 91 KB | −95.2% | No |
| `product_banner` | `/images/img_1789727991_8911.png` | `/assets/images/optimized/img_1789727991_8911.webp` | 1942x809 | 1200x500 | 1830 KB | 79 KB | −95.7% | No |
| `product_banner` | `/images/img_1789728115_7241.png` | `/assets/images/optimized/img_1789728115_7241.webp` | 1944x809 | 1200x499 | 1795 KB | 80 KB | −95.5% | No |
| `product_banner` | `/images/img_1789728192_7670.png` | `/assets/images/optimized/img_1789728192_7670.webp` | 1942x809 | 1200x500 | 1713 KB | 66 KB | −96.1% | No |
| `product_banner` | `/images/img_1789728549_8731.png` | `/assets/images/optimized/img_1789728549_8731.webp` | 1942x809 | 1200x500 | 1676 KB | 68 KB | −95.9% | No |
| `product_main` | `/images/img_1789919084_6274.png` | `/assets/images/optimized/img_1789919084_6274.webp` | 1254x1254 | 600x600 | 1704 KB | 50 KB | −97.0% | No |
| `product_banner` | `/images/img_1789919844_8154.png` | `/assets/images/optimized/img_1789919844_8154.webp` | 1942x809 | 1200x500 | 1808 KB | 87 KB | −95.2% | No |

## Exact SHA-256 Duplicate Groups (Top 10 by Group Size)

1. **17 identical copies:** `/images/hero1.png`, `/images/hero1_1779960974.png`, `/images/hero2_1779960974.png`, `/images/hero3_1779960974.png`, `/images/img_1779957832_4263.png`, `/images/img_1779958060_3135.png`, `/images/img_1779958067_1040.png`, `/images/img_1779958243_9387.png`, `/images/img_1779958254_7482.png`, `/images/img_1779958260_6183.png`, `/images/img_1779958622_5624.png`, `/images/img_1779959204_2335.png`, `/images/img_1779959213_6633.png`, `/images/img_1779959999_7338.png`, `/images/img_1779960005_5840.png`, `/images/img_1779960313_8209.png`, `/images/img_1779960318_2390.png`
2. **12 identical copies:** `/images/img_1779887530_3310.png`, `/images/img_1779887539_2857.png`, `/images/img_1779887543_1109.png`, `/images/img_1779887591_6462.png`, `/images/img_1779887597_4573.png`, `/images/img_1779887601_3563.png`, `/images/img_1779891622_6784.png`, `/images/img_1779891626_9312.png`, `/images/img_1779891634_4065.png`, `/images/img_1779891779_2696.png`, `/images/img_1779892050_6871.png`, `/images/img_1779947521_9092.png`
3. **11 identical copies:** `/images/img_1779785645_6004.png`, `/images/img_1779785779_5634.png`, `/images/img_1779786136_5290.png`, `/images/img_1779786149_8046.png`, `/images/img_1779786890_1291.png`, `/images/img_1779787128_5135.png`, `/images/img_1779787632_9793.png`, `/images/img_1779787744_1390.png`, `/images/img_1779787966_6500.png`, `/images/img_1779807590_6679.png`, `/images/test_1779787335.jpg`
4. **6 identical copies:** `/images/hero1_1779961059.png`, `/images/hero2.png`, `/images/img_1779952663_7036.png`, `/images/img_1779958614_9119.png`, `/images/img_1779959988_4886.png`, `/images/img_1779960299_9976.png`
5. **6 identical copies:** `/images/img_1779785714_1474.jpg`, `/images/img_1779785828_9252.jpg`, `/images/img_1779787662_2748.jpg`, `/images/img_1779787823_3438.jpg`, `/images/img_1779787989_7337.jpg`, `/images/img_1779798302_7572.jpg`
6. **6 identical copies:** `/images/img_1779884263_2164.png`, `/images/img_1779884283_6161.png`, `/images/img_1779884789_5106.png`, `/images/img_1779886617_9924.png`, `/images/img_1779886780_8611.png`, `/images/img_1779886791_7395.png`
7. **5 identical copies:** `/images/img_1779787674_2912.jpg`, `/images/img_1779787731_8574.jpg`, `/images/img_1779787918_1660.jpg`, `/images/img_1779798389_8488.jpg`, `/images/img_1779807599_3757.jpg`
8. **4 identical copies:** `/images/img_1779785924_3513.png`, `/images/img_1779787850_9219.png`, `/images/img_1779787933_8275.png`, `/images/img_1779788585_8124.png`
9. **4 identical copies:** `/images/img_1779801427_5581.png`, `/images/img_1779809938_2142.png`, `/images/img_1779871228_6617.png`, `/images/img_1788697217_9556.png`
10. **4 identical copies:** `/images/img_1789644349_2060.png`, `/images/img_1789644353_6635.png`, `/images/img_1789644467_9461.png`, `/images/img_1789644481_2086.png`

## Recommended Approval Steps Before Switching Production Paths

1. Approve visual QA of WebP candidates across all 14 products (desktop & mobile).
2. Choose rollout strategy: keep PNG originals as fallback (`<picture>` / `srcset`) or update `saylo_products.main_img` + `saylo_settings.hero_banners` + `public/index.html` loader logo to WebP via a reversible migration.
3. Review the **105 unreferenced files (152.26 MB)** and **83 duplicate copies (128.83 MB)** before archiving/moving them out of `public/images/`.
4. Note: `sayloherbs.com` loader logo (`img_1779878019_4503.png`) drops from **937 KB → 5 KB (−99.4%)** alone.
