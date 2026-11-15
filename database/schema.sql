-- ==============================================================================
-- Multi-Category Discovery (MCD / MCDCE) Platform Database Schema
-- Strict 3-tier architecture with referential integrity and foreign keys
-- ==============================================================================

CREATE DATABASE IF NOT EXISTS `mcd_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `mcd_db`;

-- 1. Category Table
CREATE TABLE IF NOT EXISTS `Category` (
    `category_id` INT AUTO_INCREMENT PRIMARY KEY,
    `category_name` VARCHAR(50) NOT NULL UNIQUE,
    `description` VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. User Table
CREATE TABLE IF NOT EXISTS `User` (
    `user_id` INT AUTO_INCREMENT PRIMARY KEY,
    `email` VARCHAR(191) NOT NULL UNIQUE,
    `display_name` VARCHAR(100) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('Admin', 'User') NOT NULL DEFAULT 'User',
    `facebook_id` VARCHAR(100) NULL UNIQUE,
    `avatar_url` VARCHAR(500) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Content Table
CREATE TABLE IF NOT EXISTS `Content` (
    `content_id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `category_id` INT NOT NULL,
    `genre` VARCHAR(100) NOT NULL,
    `summary` TEXT NOT NULL,
    `rating` DECIMAL(3, 1) DEFAULT 0.0,
    `release_date` DATE NOT NULL,
    `seasons_volumes` VARCHAR(100) NULL,
    `cover_image_url` TEXT NOT NULL,
    `banner_image_url` TEXT NULL,
    `developer_author` VARCHAR(150) NULL,
    `publisher_studio` VARCHAR(150) NULL,
    `is_trending` TINYINT(1) DEFAULT 0,
    `is_featured` TINYINT(1) DEFAULT 0,
    `franchise_key` VARCHAR(100) NULL,               -- AI-resolved shared IP slug (e.g. 'resident-evil')
    `created_by` INT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_content_franchise_key` (`franchise_key`),
    CONSTRAINT `fk_content_category` FOREIGN KEY (`category_id`) REFERENCES `Category` (`category_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_content_user` FOREIGN KEY (`created_by`) REFERENCES `User` (`user_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Suggestion Table
CREATE TABLE IF NOT EXISTS `Suggestion` (
    `suggestion_id` INT AUTO_INCREMENT PRIMARY KEY,
    `submitter_id` INT NOT NULL,
    `reviewer_id` INT NULL,
    `content_id` INT NULL,
    `title` VARCHAR(255) NOT NULL,
    `category_id` INT NOT NULL,
    `genre` VARCHAR(100) NOT NULL,
    `summary` TEXT NOT NULL,
    `rating` DECIMAL(3, 1) DEFAULT 9.0,
    `release_date` DATE NOT NULL,
    `seasons_volumes` VARCHAR(100) NULL,
    `developer_author` VARCHAR(150) NULL,
    `publisher_studio` VARCHAR(150) NULL,
    `cover_image_url` TEXT NULL,
    `status` ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    `submitted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `reviewed_at` TIMESTAMP NULL,
    `rejection_reason` TEXT NULL,
    CONSTRAINT `fk_suggestion_submitter` FOREIGN KEY (`submitter_id`) REFERENCES `User` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_suggestion_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `User` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_suggestion_content` FOREIGN KEY (`content_id`) REFERENCES `Content` (`content_id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_suggestion_category` FOREIGN KEY (`category_id`) REFERENCES `Category` (`category_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Content_Relations Table (Cross-Category Relations)
CREATE TABLE IF NOT EXISTS `Content_Relations` (
    `relation_id` INT AUTO_INCREMENT PRIMARY KEY,
    `content_id_a` INT NOT NULL,
    `content_id_b` INT NOT NULL,
    `relation_type` VARCHAR(50) DEFAULT 'Adapted From',
    CONSTRAINT `fk_rel_content_a` FOREIGN KEY (`content_id_a`) REFERENCES `Content` (`content_id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_rel_content_b` FOREIGN KEY (`content_id_b`) REFERENCES `Content` (`content_id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `uq_relation_pair` UNIQUE (`content_id_a`, `content_id_b`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. User_Library Table (Saved / Bookmarked Media)
CREATE TABLE IF NOT EXISTS `User_Library` (
    `library_id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `content_id` INT NOT NULL,
    `saved_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_library_user` FOREIGN KEY (`user_id`) REFERENCES `User` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_library_content` FOREIGN KEY (`content_id`) REFERENCES `Content` (`content_id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `uq_user_content_library` UNIQUE (`user_id`, `content_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==============================================================================
-- SEED DATA (Clean initial state - Categories and Admin user only)
-- ==============================================================================

-- Categories
INSERT INTO `Category` (`category_id`, `category_name`, `description`) VALUES
(1, 'Video Game', 'Interactive electronic games across PC, console, and mobile platforms.'),
(2, 'Movie', 'Feature-length cinematic films and cinema releases.'),
(3, 'Novel', 'Literary fiction, light novels, and serialized web fiction.'),
(4, 'Anime', 'Japanese animated productions and theatrical anime films.'),
(5, 'Manga', 'Japanese comics, manhwa, and illustrated serials.')
ON DUPLICATE KEY UPDATE `category_name` = VALUES(`category_name`);

-- Default Administrator Account
-- Email: Dev@gmail.com
-- Password: password_hash of 123456 (or direct 123456 plain text)
INSERT INTO `User` (`user_id`, `email`, `display_name`, `password_hash`, `role`, `created_at`) VALUES
(1, 'Dev@gmail.com', 'Admin', '$2y$10$w09ZkGZJ8vN16Uqy7PzSve52hT1t091hF32v3x6yUvY95H8k0xTxe', 'Admin', '2026-01-01 00:00:00')
ON DUPLICATE KEY UPDATE `email` = VALUES(`email`), `role` = VALUES(`role`), `display_name` = VALUES(`display_name`);

