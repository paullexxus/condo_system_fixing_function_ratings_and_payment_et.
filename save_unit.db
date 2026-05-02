-- phpMyAdmin SQL Dump
-- Generation Time: 2026-05-01
-- Server version: 10.4.x-MariaDB
-- PHP Version: 8.x

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

-- --------------------------------------------------------
-- Table structure for table `save_units`
-- --------------------------------------------------------

CREATE TABLE IF NOT EXISTS `save_units` (
  `save_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `unit_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`save_id`),
  UNIQUE KEY `user_unit` (`user_id`,`unit_id`),
  KEY `unit_id` (`unit_id`),
  CONSTRAINT `save_units_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `save_units_ibfk_2` FOREIGN KEY (`unit_id`) REFERENCES `units` (`unit_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `save_units`
--

-- INSERT INTO `save_units` (`user_id`, `unit_id`, `created_at`) VALUES
-- (1, 1, '2026-05-01 00:00:00');

-- --------------------------------------------------------
-- Table structure for table `share_logs`
-- --------------------------------------------------------

CREATE TABLE IF NOT EXISTS `share_logs` (
  `share_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `unit_id` int(11) NOT NULL,
  `platform` varchar(50) DEFAULT 'unknown',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`share_id`),
  KEY `user_id` (`user_id`),
  KEY `unit_id` (`unit_id`),
  CONSTRAINT `share_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `share_logs_ibfk_2` FOREIGN KEY (`unit_id`) REFERENCES `units` (`unit_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `share_logs`
--

-- INSERT INTO `share_logs` (`user_id`, `unit_id`, `platform`, `created_at`) VALUES
-- (1, 1, 'clipboard', '2026-05-01 00:00:00');

COMMIT;
