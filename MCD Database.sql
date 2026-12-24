-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Generation Time: Dec 24, 2026 at 11:37 AM
-- Server version: 9.1.0
-- PHP Version: 8.3.14

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `mcd_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `user`
--

DROP TABLE IF EXISTS `user`;
CREATE TABLE IF NOT EXISTS `user` (
  `user_id` int NOT NULL AUTO_INCREMENT,
  `email` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `display_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('Admin','User') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'User',
  `facebook_id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `avatar_url` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `facebook_id` (`facebook_id`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `user`
--

INSERT INTO `user` (`user_id`, `email`, `display_name`, `password_hash`, `role`, `facebook_id`, `avatar_url`, `created_at`) VALUES
(1, 'Dev@gmail.com', 'Admin', '$2y$10$ErEbRtboMNZZWILuPPqlze6u6Dt8qmAwZrsMLTm7KJZgko8OMiULm', 'Admin', NULL, NULL, '2025-12-31 16:00:00'),
(3, 'a@gmail.com', 'A', '$2y$10$QPYLGU2Zc81yjC0tFjIlf.BlCmB4FOvADAlhJIsblsRDIi/e3Vege', 'User', NULL, NULL, '2026-09-17 05:39:08'),
(5, 'fb_12209367@facebook.user', 'Abdullah Alsakkaf', '$2y$10$jILUFkW6W6IEABM5fwZn4ufEmxm35mBbrQcbA3ajz8vuD5mxk7Kky', 'User', '122093672973511456', NULL, '2026-10-05 13:41:37'),
(6, 'fb_12210605@facebook.user', 'Abo Abed', '$2y$10$8qnBso7WUoCMM4Xa9y8VFOApFLmZSKSvIxhLtHFQU28es2qtzo5Ge', 'User', '122106053169492160', NULL, '2026-10-05 14:07:44'),
(7, 'fb_12210857@facebook.user', 'Abdullah Alsakkaf', '$2y$10$/7Q8T.cMyiD6/7JvTpevr.vAU4N9NSwkX/HBLPVyGDW5oJIE15ZZi', 'User', '122108578347511456', NULL, '2026-10-25 10:59:34'),
(8, 'fb_12211511@facebook.user', 'Abo Abed', '$2y$10$S5KPFQIKJwaRQVpBfzPMr.3fANq4hIyy556r.HrwcamhtrJ4UjMeC', 'User', '122115117411492160', NULL, '2026-10-25 11:03:58'),
(10, 'ad@gmail.com', 'Abdullah', '$2y$10$n5qBSSwvjDDC9tgQa227IubV0tFUQ1YhHPkHenmk44ZCOPM3DYal2', 'User', NULL, NULL, '2026-12-22 03:18:28'),
(11, 'h@gmail.com', 'hh', '$2y$10$iPMCI/KyECpgazSFENeeTeiuWBXUeg.rafcfAuvdXrfI5soH/b6.u', 'User', NULL, NULL, '2026-12-22 03:55:53');
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
