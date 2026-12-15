-- ============================================================
-- PROPOSED MIGRATION 003 — REVIEWS.PRODUCT_ID COMPATIBILITY
-- STATUS: PROPOSAL ONLY — DO NOT EXECUTE ON sayloherbs_local
--         WITHOUT SEPARATE EXPLICIT APPROVAL.
--
-- Problem:
--   saylo_reviews.product_id is INT while saylo_products.id is VARCHAR(50)
--   (e.g. 'p001', 'p1779868388036', 'test001'). String product IDs cannot
--   be stored faithfully in an INT column.
--
-- Strategy (backward-compatible, NO foreign key added yet):
--   Convert product_id to VARCHAR(50) NULL. Existing integer values are
--   preserved verbatim as numeric strings (e.g. 7 -> '7', 0 -> '0', NULL -> NULL).
--   No rows are deleted. Foreign key constraints are deferred until legacy
--   table reconciliation (products vs saylo_products) and invalid/orphan ID
--   cleanup are approved.
-- ============================================================

-- Preflight:
-- SELECT DATABASE();
-- SHOW COLUMNS FROM `saylo_reviews` LIKE 'product_id';
-- SELECT COUNT(*) AS total, SUM(product_id IS NULL) AS nulls FROM `saylo_reviews`;

-- Candidate forward migration (tested on sayloherbs_test only):
-- ALTER TABLE `saylo_reviews`
--   MODIFY COLUMN `product_id` VARCHAR(50) NULL DEFAULT NULL;

-- Optional follow-up lookup index (defer until review volume grows):
-- ALTER TABLE `saylo_reviews`
--   ADD INDEX `idx_saylo_reviews_product_status` (`product_id`, `status`);

-- Explicit rollback (ONLY safe if no non-numeric string product_ids were inserted):
-- SELECT id, product_id FROM `saylo_reviews`
--  WHERE product_id IS NOT NULL AND product_id NOT REGEXP '^[0-9]+$';
-- ALTER TABLE `saylo_reviews`
--   MODIFY COLUMN `product_id` INT NULL DEFAULT NULL;
