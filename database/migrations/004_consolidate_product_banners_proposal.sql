-- ============================================================
-- PROPOSED MIGRATION 004 — CONSOLIDATE PRODUCT BANNERS
-- STATUS: PROPOSAL ONLY — DO NOT EXECUTE ON sayloherbs_local
--         WITHOUT SEPARATE EXPLICIT APPROVAL.
--
-- Findings (Phase 7B Audit):
--   - saylo_products.banners currently holds 0 banner refs across all 14 rows.
--   - storage/data/products_data.json holds 46 non-empty slot entries
--     (39 unique image refs + 7 text-only slots), ALL using legacy external
--     URLs https://ektaayur.com/Saylo/images/<file>.
--   - Legacy table `products.banners_json` matches products_data.json
--     100% (0 conflicts across all 14 products matched by name).
--   - All 39 banner image files exist locally under public/images/.
--   - CRITICAL DATA-LOSS RISK: Because AdminController::saveProduct() calls
--     syncProductsJsonFile() from saylo_products, saving ANY product in
--     saylo_admin.html before consolidating banners will overwrite
--     products_data.json and discard all 46 banner slot entries!
--   - Recommended action (after approval):
--     Run a reviewed PHP migration script (wrapping all 14 UPDATEs in one
--     InnoDB transaction) that converts legacy ektaayur.com URLs to local
--     /images/<file> paths and writes normalized 4-slot JSON into
--     saylo_products.banners, then re-syncs products_data.json.
--     Verified on sayloherbs_test: 14/14 valid 4-slot rows, 39/39 local
--     image refs, 0 missing files, exact SHA-256 rollback verified.
--
-- Explicit Rollback (if ever applied):
--   Restore saylo_products.banners from the pre-migration backup SQL:
--   storage/backups/sayloherbs_local_pre_phase7b_2026-12-15_125535.sql
-- ============================================================

-- Preflight verification (read-only):
SELECT id, name, CHAR_LENGTH(banners) AS banners_len
FROM `saylo_products`
ORDER BY created_at ASC;
