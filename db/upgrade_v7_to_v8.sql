-- CHN | Cyprus Health-Care Network
-- DATABASE UPGRADE SCRIPT: v7 -> v8 (Email-OTP Two-Factor Authentication)
-- Safe to run on an existing v7 chn_db installation after taking a backup.
-- Compatible with MySQL 8 and MariaDB 10.x.
-- All existing accounts keep two_factor_enabled = 0 (OFF by default).

USE `chn_db`;

-- 1. Add two_factor_enabled (default 0) and two_factor_enabled_at (nullable) to `user`
--    Uses INFORMATION_SCHEMA checks so re-running is safe on MySQL 8 and MariaDB 10.x.
SET @col_enabled_exists := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'user'
    AND COLUMN_NAME = 'two_factor_enabled'
);
SET @sql_add_enabled := IF(
  @col_enabled_exists = 0,
  'ALTER TABLE `user` ADD COLUMN `two_factor_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_banned`',
  'SELECT 1'
);
PREPARE stmt_add_enabled FROM @sql_add_enabled;
EXECUTE stmt_add_enabled;
DEALLOCATE PREPARE stmt_add_enabled;

SET @col_enabled_at_exists := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'user'
    AND COLUMN_NAME = 'two_factor_enabled_at'
);
SET @sql_add_enabled_at := IF(
  @col_enabled_at_exists = 0,
  'ALTER TABLE `user` ADD COLUMN `two_factor_enabled_at` DATETIME NULL AFTER `two_factor_enabled`',
  'SELECT 1'
);
PREPARE stmt_add_enabled_at FROM @sql_add_enabled_at;
EXECUTE stmt_add_enabled_at;
DEALLOCATE PREPARE stmt_add_enabled_at;

-- 2. Create transient `user_2fa_challenge` table (hashed tokens & HMAC codes only)
CREATE TABLE IF NOT EXISTS `user_2fa_challenge` (
  `challenge_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `purpose` ENUM('login','enable') NOT NULL,
  `challenge_token_hash` CHAR(64) NOT NULL,
  `code_hash` CHAR(64) NOT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `resend_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `last_sent_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`challenge_id`),
  UNIQUE KEY `uq_2fa_challenge_token` (`challenge_token_hash`),
  KEY `idx_2fa_user_purpose` (`user_id`, `purpose`),
  KEY `idx_2fa_expires_at` (`expires_at`),
  CONSTRAINT `fk_2fa_challenge_user` FOREIGN KEY (`user_id`)
    REFERENCES `user` (`user_id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
