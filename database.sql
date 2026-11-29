
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+08:00";

CREATE DATABASE IF NOT EXISTS `it306_copat`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE `it306_copat`;

DROP TABLE IF EXISTS `alert_levels`;
DROP TABLE IF EXISTS `flood_reports`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `areas`;

CREATE TABLE `areas` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL COMMENT 'Barangay or zone name (e.g., Sambulawan)',
  `purok` VARCHAR(100) NOT NULL COMMENT 'Specific purok or sitio',
  `description` TEXT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_area_purok` (`name`, `purok`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('resident', 'barangay_responder', 'mdrrmo_staff') NOT NULL DEFAULT 'resident',
  `jurisdiction_area_id` INT UNSIGNED NULL COMMENT 'Assigned area for barangay_responder jurisdiction checks',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_jurisdiction` (`jurisdiction_area_id`),
  CONSTRAINT `fk_users_jurisdiction_area`
    FOREIGN KEY (`jurisdiction_area_id`) REFERENCES `areas` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `flood_reports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `area_id` INT UNSIGNED NOT NULL,
  `depth_level` ENUM('ankle', 'knee', 'waist', 'chest', 'roof') NOT NULL,
  `photo_url` VARCHAR(255) NULL,
  `map_pin` VARCHAR(100) NOT NULL COMMENT 'Latitude,Longitude coordinates',
  `status` ENUM('pending', 'verified', 'rejected', 'resolved') NOT NULL DEFAULT 'pending',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_reports_user` (`user_id`),
  KEY `idx_reports_area` (`area_id`),
  KEY `idx_reports_status` (`status`),
  CONSTRAINT `fk_reports_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_reports_area`
    FOREIGN KEY (`area_id`) REFERENCES `areas` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `alert_levels` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `area_id` INT UNSIGNED NOT NULL,
  `level` ENUM('normal', 'yellow_advisory', 'orange_warning', 'red_evacuation') NOT NULL DEFAULT 'normal',
  `message` TEXT NOT NULL,
  `posted_by` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_alerts_area` (`area_id`),
  KEY `idx_alerts_posted_by` (`posted_by`),
  CONSTRAINT `fk_alerts_area`
    FOREIGN KEY (`area_id`) REFERENCES `areas` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_alerts_posted_by`
    FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `areas` (`id`, `name`, `purok`, `description`) VALUES
(1, 'Sambulawan', 'Purok 1 - Riverside', 'Low-lying residential zone directly beside the creek; prone to flash flooding.'),
(2, 'Sambulawan', 'Purok 2 - Lower Highway', 'Main access road junction near the elementary school; experiences knee-deep runoff.'),
(3, 'Kauswagan', 'Purok 4 - Coastal', 'Separate barangay jurisdiction used to test responder access boundaries.');

INSERT INTO `users` (`id`, `full_name`, `email`, `password_hash`, `role`, `jurisdiction_area_id`) VALUES
(1, 'Juan Dela Cruz', 'juan.resident@bahaalert.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'resident', NULL),
(2, 'Maria Santos', 'maria.resident@bahaalert.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'resident', NULL),
(3, 'Kagawad Pedro Reyes', 'pedro.responder@bahaalert.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'barangay_responder', 1),
(4, 'Engr. Ana Gomez', 'ana.mdrrmo@bahaalert.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mdrrmo_staff', NULL);

INSERT INTO `flood_reports` (`id`, `user_id`, `area_id`, `depth_level`, `photo_url`, `map_pin`, `status`, `created_at`) VALUES
(1, 1, 1, 'waist', 'uploads/reports/sambulawan_p1_waist.jpg', '8.508210,124.641120', 'verified', '2026-11-28 08:15:00'),
(2, 2, 1, 'knee', 'uploads/reports/sambulawan_p1_knee.jpg', '8.508450,124.641390', 'pending', '2026-11-28 08:30:00'),
(3, 1, 2, 'roof', 'uploads/reports/fake_report.jpg', '8.509100,124.642000', 'rejected', '2026-11-28 08:45:00'),
(4, 2, 3, 'ankle', 'uploads/reports/kauswagan_p4_ankle.jpg', '8.498120,124.638900', 'pending', '2026-11-28 09:00:00');

INSERT INTO `alert_levels` (`id`, `area_id`, `level`, `message`, `posted_by`, `created_at`) VALUES
(1, 1, 'orange_warning', 'Water levels rising rapidly in Sambulawan Purok 1. Prepare for pre-emptive evacuation.', 4, '2026-11-28 08:20:00'),
(2, 2, 'red_evacuation', 'UNAUTHORIZED TEST ALERT: Posted by a resident accont; backend RBAC must reject this.', 1, '2026-11-28 08:50:00');

COMMIT;