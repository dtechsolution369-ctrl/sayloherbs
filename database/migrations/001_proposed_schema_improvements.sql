-- ============================================================
-- PROPOSED MIGRATION 001 (DO NOT EXECUTE WITHOUT APPROVAL)
-- Purpose: Reconcile optional columns historically expected by
--          legacy admin UI / API payloads while preserving all
--          existing rows and columns.
-- Note:    Current application controllers already map cleanly
--          to existing columns without requiring this migration.
-- ============================================================

-- Optional additions to saylo_orders:
-- ALTER TABLE `saylo_orders`
--   ADD COLUMN `city` VARCHAR(100) NULL AFTER `address`,
--   ADD COLUMN `note` TEXT NULL AFTER `status`;

-- Optional additions to saylo_reviews:
-- ALTER TABLE `saylo_reviews`
--   ADD COLUMN `location` VARCHAR(150) NULL AFTER `name`,
--   ADD COLUMN `product_name` VARCHAR(200) NULL AFTER `product_id`;

-- Performance indexes (safe additive, review before applying to MariaDB/MySQL):
-- ALTER TABLE `saylo_products` ADD INDEX `idx_saylo_products_status_created` (`status`, `created_at`);
-- ALTER TABLE `saylo_reviews` ADD INDEX `idx_saylo_reviews_status_created` (`status`, `created_at`);
-- ALTER TABLE `saylo_testimonials` ADD INDEX `idx_saylo_testimonials_status_created` (`status`, `created_at`);
-- ALTER TABLE `saylo_orders` ADD INDEX `idx_saylo_orders_created` (`created_at`);
-- ALTER TABLE `saylo_orders` ADD INDEX `idx_saylo_orders_phone` (`phone`);
-- ALTER TABLE `saylo_enquiries` ADD INDEX `idx_saylo_enquiries_status_created` (`status`, `created_at`);
