-- Saylo Herbs India — Migration 005 (APPLIED to sayloherbs_local on 2026-12-15 — DO NOT RE-EXECUTE)
-- Local MySQL note: All 4 statements succeeded; only warning was non-blocking warning 1681
-- (deprecated integer display width for TINYINT(1) on saylo_subscribers.consent).
-- Purpose: Minimal additive schema enhancements for Phase 8 complete website-admin integration:
--   1. saylo_reviews.city            — store optional reviewer city/state cleanly
--   2. saylo_orders                  — order_ref, email, items_json, notes, idempotency_key + indexes
--   3. saylo_enquiries               — enquiry_ref, business_name, email, subject, interest, idempotency_key + indexes
--   4. saylo_subscribers             — dedicated newsletter subscriber table with consent & unsubscribe token
--
-- Compatibility: MySQL 8.0+ and Hostinger MariaDB 10.4+ (no MySQL-incompatible ADD COLUMN IF NOT EXISTS).
-- Safety:
--   * Strictly additive — preserves all existing rows, string product IDs, Migration 002 indexes,
--     Migration 003 VARCHAR(50) review product_id, Migration 004 banners, and all legacy tables.
--   * Run a verified mysqldump backup BEFORE executing against sayloherbs_local or production.
--   * Tested exclusively on isolated disposable database `sayloherbs_test`.
--
-- ============================================================
-- PREFLIGHT VERIFICATION (run read-only first)
-- ============================================================
-- SELECT DATABASE();
-- SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
--   WHERE TABLE_SCHEMA = DATABASE()
--     AND TABLE_NAME IN ('saylo_reviews','saylo_orders','saylo_enquiries','saylo_subscribers');
-- Confirm none of the new columns/table already exist before running ALTER/CREATE statements below.

-- 1. Reviews: optional city / state
ALTER TABLE `saylo_reviews`
  ADD COLUMN `city` VARCHAR(100) NULL DEFAULT NULL AFTER `name`;

-- 2. Orders: unique reference, email, structured line-item snapshot, customer notes, idempotency
ALTER TABLE `saylo_orders`
  ADD COLUMN `order_ref` VARCHAR(32) NULL DEFAULT NULL AFTER `id`,
  ADD COLUMN `email` VARCHAR(255) NULL DEFAULT NULL AFTER `phone`,
  ADD COLUMN `items_json` TEXT NULL DEFAULT NULL AFTER `product`,
  ADD COLUMN `notes` TEXT NULL DEFAULT NULL AFTER `status`,
  ADD COLUMN `idempotency_key` VARCHAR(64) NULL DEFAULT NULL AFTER `notes`,
  ADD UNIQUE KEY `idx_saylo_orders_ref` (`order_ref`),
  ADD UNIQUE KEY `idx_saylo_orders_idem` (`idempotency_key`),
  ADD KEY `idx_saylo_orders_status_created` (`status`, `created_at`);

-- 3. Enquiries (covers Distributorship, Franchise, Wholesale & Contact): ref, business_name, email, subject, interest, idempotency
ALTER TABLE `saylo_enquiries`
  ADD COLUMN `enquiry_ref` VARCHAR(32) NULL DEFAULT NULL AFTER `id`,
  ADD COLUMN `business_name` VARCHAR(200) NULL DEFAULT NULL AFTER `name`,
  ADD COLUMN `email` VARCHAR(255) NULL DEFAULT NULL AFTER `phone`,
  ADD COLUMN `subject` VARCHAR(200) NULL DEFAULT NULL AFTER `type`,
  ADD COLUMN `interest` VARCHAR(200) NULL DEFAULT NULL AFTER `subject`,
  ADD COLUMN `idempotency_key` VARCHAR(64) NULL DEFAULT NULL AFTER `status`,
  ADD UNIQUE KEY `idx_saylo_enquiries_ref` (`enquiry_ref`),
  ADD UNIQUE KEY `idx_saylo_enquiries_idem` (`idempotency_key`),
  ADD KEY `idx_saylo_enquiries_type_created` (`type`, `created_at`);

-- 4. Newsletter subscribers (opt-in consent, unique email, safe token unsubscribe)
CREATE TABLE IF NOT EXISTS `saylo_subscribers` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` VARCHAR(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'subscribed',
  `consent` TINYINT(1) NOT NULL DEFAULT '1',
  `source` VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'website_footer',
  `unsubscribe_token` VARCHAR(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subscribed_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `unsubscribed_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_saylo_subscribers_email` (`email`),
  UNIQUE KEY `uq_saylo_subscribers_token` (`unsubscribe_token`),
  KEY `idx_saylo_subscribers_status_created` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- ROLLBACK INSTRUCTIONS (DATA-LOSS WARNING)
-- Dropping columns/tables permanently discards data recorded in them after migration.
-- Export a verified backup before executing rollback.
-- ============================================================
-- DROP TABLE IF EXISTS `saylo_subscribers`;
--
-- ALTER TABLE `saylo_enquiries`
--   DROP INDEX `idx_saylo_enquiries_type_created`,
--   DROP INDEX `idx_saylo_enquiries_idem`,
--   DROP INDEX `idx_saylo_enquiries_ref`,
--   DROP COLUMN `idempotency_key`,
--   DROP COLUMN `interest`,
--   DROP COLUMN `subject`,
--   DROP COLUMN `email`,
--   DROP COLUMN `business_name`,
--   DROP COLUMN `enquiry_ref`;
--
-- ALTER TABLE `saylo_orders`
--   DROP INDEX `idx_saylo_orders_status_created`,
--   DROP INDEX `idx_saylo_orders_idem`,
--   DROP INDEX `idx_saylo_orders_ref`,
--   DROP COLUMN `idempotency_key`,
--   DROP COLUMN `notes`,
--   DROP COLUMN `items_json`,
--   DROP COLUMN `email`,
--   DROP COLUMN `order_ref`;
--
-- ALTER TABLE `saylo_reviews`
--   DROP COLUMN `city`;
