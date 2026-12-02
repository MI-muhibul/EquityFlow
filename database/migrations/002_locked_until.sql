-- =============================================================================
-- Migration 002: Timed Account Lockout & Email+IP Login Attempt Tracking
-- =============================================================================

ALTER TABLE `users`
    ADD COLUMN `locked_until` DATETIME NULL AFTER `locked`;

CREATE TABLE IF NOT EXISTS `login_attempts` (
    `email` VARCHAR(191) NOT NULL,
    `ip` VARCHAR(45) NOT NULL,
    `failed_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until` DATETIME NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`email`, `ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
