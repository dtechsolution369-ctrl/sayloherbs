# Duplicate & Unreferenced Asset Archive Manifest — Saylo Herbs India

Date: **2026-12-15**  
Machine-readable full file list: `storage/data/asset_archive_manifest.json` (gitignored, read-only audit output).

> **Zero originals modified:** No image files were deleted, moved, renamed, or overwritten. Approval is required before archiving any file listed below.

## Reference Scope Checked

- Active DB tables: `saylo_products` (`main_img`, `banners`), `saylo_settings` (excluding `admin_password`, `backup_email`), `saylo_testimonials`
- Legacy & snapshot DB tables: `products` (`image`, `images`, `banners_json`), `categories`, `saylo_products_backup_20261205`, `saylo_settings_backup_20261205`
- Product snapshot: `storage/data/products_data.json`
- Static source code: `public/index.html`, `public/saylo_admin.html`, `public/assets/css/*.css`, `public/assets/js/**/*.js`

## Deduplicated Summary (Zero Double-Counting)

Previous summaries cited `105 unreferenced files (152.26 MB)` and `83 duplicate extra copies (128.83 MB)` separately. Exact set intersection confirms **100% overlap**: all **83** redundant duplicate copies are inside the **105** unreferenced files.

| Mutually Exclusive Bucket | Files | Bytes | MB | Action Recommendation |
|---|---:|---:|---:|---|
| Active referenced (`saylo_settings`, `saylo_products`, `index.html`) | **17** | 27,446,254 | **26.17** | **KEEP** |
| Legacy/JSON/backup-only referenced (product detail banners) | **39** | 71,681,435 | **68.36** | **KEEP** until Banner Migration 004 is decided |
| Exact duplicate copies of referenced files | **38** | 76,197,912 | **72.67** | Archive candidate (byte-identical copy retained in active/legacy set) |
| Exact duplicate copies of unreferenced files | **45** | 58,888,852 | **56.16** | Archive candidate (one representative retained if keeping unreferenced set) |
| Unique unreferenced files (no identical SHA-256 copy elsewhere) | **22** | 24,572,316 | **23.43** | Manual review before archiving |
| **TOTAL (`public/images/` + `public/image/`)** | **161** | **258,786,769** | **246.80** | — |

## Unique Recoverable Storage (Without Double-Counting)

| Archive Strategy | Files Archived | Unique Recoverable Storage |
|---|---:|---:|
| Archive **redundant duplicate copies only** (keep 1 copy of every unique image) | **83** | **128.83 MB** (135,086,764 B) |
| Archive **all unreferenced files** (38 dup-of-ref + 45 dup-of-unref + 22 unique-unref) | **105** | **152.26 MB** (159,659,080 B) |

## Special Files Verified

- `public/images/test_1779787335.jpg`: Classified inside duplicate group with 10 other identical files (unreferenced).
- `public/image/pain-rollon.jpg`: Unreferenced legacy directory image outside `public/images/`.
- Full per-file SHA-256, `duplicate_of` keeper, and bucket classification live in `storage/data/asset_archive_manifest.json`.
