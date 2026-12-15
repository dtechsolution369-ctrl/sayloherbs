-- ============================================================
-- MIGRATION 002 — FOUR APPROVED ADDITIVE PERFORMANCE INDEXES
-- Target DB (local manual run): sayloherbs_local
-- Compatibility: MySQL 8.0 & Hostinger MariaDB 10.x+
-- Status: READY FOR MANUAL EXECUTION IN MYSQL WORKBENCH
--         (saylo_dev only holds SELECT/INSERT/UPDATE/DELETE and
--          intentionally lacks ALTER/INDEX privileges)
--
-- SAFETY NOTES:
--   1. Verified backup exists before execution:
--      storage/backups/sayloherbs_local_pre_phase7b_2026-12-15_125535.sql
--   2. MySQL DDL causes an implicit commit; it is NOT transactionally
--      reversible. Use the explicit DROP INDEX statements below to roll back.
--   3. Do NOT execute this file against a database without first verifying
--      SELECT DATABASE(); and SHOW INDEX FROM <table>;
--   4. Only the 4 approved indexes below are included (the 2 low-selectivity
--      indexes idx_saylo_testimonials_status_created and idx_saylo_orders_created
--      are intentionally excluded per Phase 7 EXPLAIN evidence).
-- ============================================================

-- Preflight checks (read-only):
SELECT DATABASE() AS current_db;
SHOW INDEX FROM `saylo_products`;
SHOW INDEX FROM `saylo_reviews`;
SHOW INDEX FROM `saylo_orders`;
SHOW INDEX FROM `saylo_enquiries`;

-- Apply the 4 approved additive indexes:
ALTER TABLE `saylo_products`
  ADD INDEX `idx_saylo_products_status_created` (`status`, `created_at`);

ALTER TABLE `saylo_reviews`
  ADD INDEX `idx_saylo_reviews_status_created` (`status`, `created_at`);

ALTER TABLE `saylo_orders`
  ADD INDEX `idx_saylo_orders_phone` (`phone`);

ALTER TABLE `saylo_enquiries`
  ADD INDEX `idx_saylo_enquiries_status_created` (`status`, `created_at`);

-- Post-apply verification:
SHOW INDEX FROM `saylo_products`;
SHOW INDEX FROM `saylo_reviews`;
SHOW INDEX FROM `saylo_orders`;
SHOW INDEX FROM `saylo_enquiries`;

-- ============================================================
-- EXPLICIT ROLLBACK SQL (run only if reverting Migration 002):
-- ============================================================
-- ALTER TABLE `saylo_products`  DROP INDEX `idx_saylo_products_status_created`;
-- ALTER TABLE `saylo_reviews`   DROP INDEX `idx_saylo_reviews_status_created`;
-- ALTER TABLE `saylo_orders`    DROP INDEX `idx_saylo_orders_phone`;
-- ALTER TABLE `saylo_enquiries` DROP INDEX `idx_saylo_enquiries_status_created`;
