-- =============================================================================
-- MCDCE (The Obsidian Library) Database Snapshot - Version 1.0
-- Generated: 2026-09-12 08:20:49
-- =============================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- Structure for table `Category`
DROP TABLE IF EXISTS `Category`;
CREATE TABLE `category` (
  `category_id` int NOT NULL AUTO_INCREMENT,
  `category_name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`category_id`),
  UNIQUE KEY `category_name` (`category_name`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `Category`
INSERT INTO `Category` (`category_id`, `category_name`, `description`) VALUES ('1', 'Video Game', 'Interactive electronic games across PC, console, and mobile platforms.');
INSERT INTO `Category` (`category_id`, `category_name`, `description`) VALUES ('2', 'Movie', 'Feature-length cinematic films and cinema releases.');
INSERT INTO `Category` (`category_id`, `category_name`, `description`) VALUES ('3', 'Novel', 'Literary fiction, light novels, and serialized web fiction.');
INSERT INTO `Category` (`category_id`, `category_name`, `description`) VALUES ('4', 'Anime', 'Japanese animated productions and theatrical anime films.');
INSERT INTO `Category` (`category_id`, `category_name`, `description`) VALUES ('5', 'Manga', 'Japanese comics, manhwa, and illustrated serials.');

-- Structure for table `User`
DROP TABLE IF EXISTS `User`;
CREATE TABLE `user` (
  `user_id` int NOT NULL AUTO_INCREMENT,
  `email` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `display_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('Admin','User') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'User',
  `facebook_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `avatar_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `facebook_id` (`facebook_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `User`
INSERT INTO `User` (`user_id`, `email`, `display_name`, `password_hash`, `role`, `facebook_id`, `avatar_url`, `created_at`) VALUES ('1', 'Dev@gmail.com', 'Archivist Prime', '$2y$10$ErEbRtboMNZZWILuPPqlze6u6Dt8qmAwZrsMLTm7KJZgko8OMiULm', 'Admin', NULL, NULL, '2026-01-01 00:00:00');

-- Structure for table `Content`
DROP TABLE IF EXISTS `Content`;
CREATE TABLE `content` (
  `content_id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category_id` int NOT NULL,
  `genre` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `summary` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `rating` decimal(3,1) DEFAULT '0.0',
  `release_date` date NOT NULL,
  `seasons_volumes` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cover_image_url` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `banner_image_url` text COLLATE utf8mb4_unicode_ci,
  `developer_author` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `publisher_studio` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_trending` tinyint(1) DEFAULT '0',
  `is_featured` tinyint(1) DEFAULT '0',
  `created_by` int NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`content_id`),
  KEY `fk_content_category` (`category_id`),
  KEY `fk_content_user` (`created_by`),
  CONSTRAINT `fk_content_category` FOREIGN KEY (`category_id`) REFERENCES `category` (`category_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_content_user` FOREIGN KEY (`created_by`) REFERENCES `user` (`user_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Structure for table `Suggestion`
DROP TABLE IF EXISTS `Suggestion`;
CREATE TABLE `suggestion` (
  `suggestion_id` int NOT NULL AUTO_INCREMENT,
  `submitter_id` int NOT NULL,
  `reviewer_id` int DEFAULT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category_id` int NOT NULL,
  `genre` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `summary` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `release_date` date NOT NULL,
  `seasons_volumes` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cover_image_url` text COLLATE utf8mb4_unicode_ci,
  `status` enum('Pending','Approved','Rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `submitted_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text COLLATE utf8mb4_unicode_ci,
  `developer_author` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `publisher_studio` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rating` decimal(3,1) DEFAULT '9.0',
  PRIMARY KEY (`suggestion_id`),
  KEY `fk_suggestion_submitter` (`submitter_id`),
  KEY `fk_suggestion_reviewer` (`reviewer_id`),
  KEY `fk_suggestion_category` (`category_id`),
  CONSTRAINT `fk_suggestion_category` FOREIGN KEY (`category_id`) REFERENCES `category` (`category_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_suggestion_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `user` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_suggestion_submitter` FOREIGN KEY (`submitter_id`) REFERENCES `user` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Structure for table `Content_Relations`
DROP TABLE IF EXISTS `Content_Relations`;
CREATE TABLE `content_relations` (
  `relation_id` int NOT NULL AUTO_INCREMENT,
  `content_id_a` int NOT NULL,
  `content_id_b` int NOT NULL,
  `relation_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'Adapted From',
  PRIMARY KEY (`relation_id`),
  UNIQUE KEY `uq_relation_pair` (`content_id_a`,`content_id_b`),
  KEY `fk_rel_content_b` (`content_id_b`),
  CONSTRAINT `fk_rel_content_a` FOREIGN KEY (`content_id_a`) REFERENCES `content` (`content_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_rel_content_b` FOREIGN KEY (`content_id_b`) REFERENCES `content` (`content_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Structure for table `User_Library`
DROP TABLE IF EXISTS `User_Library`;
CREATE TABLE `user_library` (
  `library_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `content_id` int NOT NULL,
  `saved_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`library_id`),
  UNIQUE KEY `uq_user_content_library` (`user_id`,`content_id`),
  KEY `fk_library_content` (`content_id`),
  CONSTRAINT `fk_library_content` FOREIGN KEY (`content_id`) REFERENCES `content` (`content_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_library_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
