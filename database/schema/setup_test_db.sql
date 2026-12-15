-- ============================================================
-- Disposable Isolated Test Database Setup — Saylo Herbs India
-- Run in MySQL Workbench or: mysql -u root -p
-- NEVER use production credentials or modify sayloherbs_local.
-- ============================================================

CREATE DATABASE IF NOT EXISTS `sayloherbs_test`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

-- Replace <STRONG_RANDOM_TEST_PASSWORD> with a temporary random password
-- (also put that exact value in your temporary local .env.test, NEVER commit it).
CREATE USER IF NOT EXISTS 'saylo_test'@'127.0.0.1' IDENTIFIED BY '<STRONG_RANDOM_TEST_PASSWORD>';
CREATE USER IF NOT EXISTS 'saylo_test'@'localhost' IDENTIFIED BY '<STRONG_RANDOM_TEST_PASSWORD>';

-- Restricted privileges strictly scoped to sayloherbs_test only
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX
  ON `sayloherbs_test`.* TO 'saylo_test'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX
  ON `sayloherbs_test`.* TO 'saylo_test'@'localhost';

FLUSH PRIVILEGES;

-- After creating sayloherbs_test, load the sanitized DDL snapshot:
--   mysql -u saylo_test -p sayloherbs_test < database/schema/schema.sql
