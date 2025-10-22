--
-- File: database.sql
-- Purpose: Defines the database schema for the NovaXRides platform.
-- UPDATED: Added/Modified vehicles, pricing_config, user_queries, trips, ride_requests, users tables.
--

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

--
-- Table structure for table `users`
--
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `role` enum('rider','driver','promover','staff','admin') NOT NULL DEFAULT 'rider',
  `verification_status` enum('not_verified','pending','verified','rejected') NOT NULL DEFAULT 'not_verified',
  `rating` decimal(3,2) NOT NULL DEFAULT 5.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Add default staff/admin user
-- Password is 'staffpassword'
--
INSERT INTO `users` (`id`, `name`, `email`, `password_hash`, `role`, `verification_status`, `rating`) VALUES
(1, 'Staff User', 'staff@novaxrides.com', '$2y$10$f/gQ.gR4NOWE8jflmF..zuFj915Clq7QYpWe6dGvF5.B.fG.Wz.cK', 'admin', 'verified', 5.00);

-- --------------------------------------------------------

--
-- Table structure for table `vehicles`
--
DROP TABLE IF EXISTS `vehicles`;
CREATE TABLE `vehicles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `make` varchar(100) NOT NULL,
  `model` varchar(100) NOT NULL,
  `year` year(4) NOT NULL,
  `variant` varchar(100) DEFAULT NULL,
  `fuel_type` enum('petrol','diesel','electric','hybrid') NOT NULL,
  `consumption_l_per_100km` decimal(5,2) NOT NULL,
  `consumption_source` enum('manual','api') NOT NULL DEFAULT 'manual',
  `registration_number` varchar(50) NOT NULL,
  `photos` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'JSON array of photo paths',
  `verification_status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `vehicles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- Table structure for table `verifications`
--
DROP TABLE IF EXISTS `verifications`;
CREATE TABLE `verifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `document_type` enum('id','license','car_papers') NOT NULL,
  `file_path` varchar(255) NOT NULL COMMENT 'Path to the stored file',
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `reviewer_notes` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `verifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `trips` (Driver's Posted Routes)
--
DROP TABLE IF EXISTS `trips`;
CREATE TABLE `trips` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `driver_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `origin` varchar(255) NOT NULL,
  `destination` varchar(255) NOT NULL,
  `origin_coords` point DEFAULT NULL,
  `destination_coords` point DEFAULT NULL,
  `departure_time` datetime NOT NULL,
  `available_seats` int(11) NOT NULL,
  `status` enum('scheduled','completed','cancelled') NOT NULL DEFAULT 'scheduled',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `distance_km` decimal(10,2) DEFAULT NULL,
  `trip_time_min` int(11) DEFAULT NULL,
  `fuel_price_per_l` decimal(10,2) DEFAULT NULL,
  `toll_cost` decimal(10,2) DEFAULT NULL,
  `bus_fare_cap` decimal(10,2) DEFAULT NULL,
  `fuel_cost` decimal(10,2) DEFAULT NULL COMMENT 'Calculated fuel cost for whole trip',
  `variable_cost` decimal(10,2) DEFAULT NULL COMMENT 'Calculated wear cost for whole trip',
  `driver_time_cost` decimal(10,2) DEFAULT NULL COMMENT 'Calculated time cost for whole trip',
  `total_before_platform` decimal(10,2) DEFAULT NULL COMMENT 'Driver recover cost + time cost',
  `base_price` decimal(10,2) DEFAULT NULL COMMENT 'Calculated base price per passenger (driver payout)',
  `platform_fee` decimal(10,2) DEFAULT NULL COMMENT 'Calculated platform fee per passenger',
  `total_trip_price` decimal(10,2) DEFAULT NULL COMMENT 'Calculated final price per passenger',
  `driver_receive` decimal(10,2) DEFAULT NULL COMMENT 'Driver payout per passenger (= base_price)',
  PRIMARY KEY (`id`),
  KEY `driver_id` (`driver_id`),
  KEY `vehicle_id` (`vehicle_id`),
  SPATIAL KEY `origin_coords` (`origin_coords`),
  SPATIAL KEY `destination_coords` (`destination_coords`),
  CONSTRAINT `trips_ibfk_1` FOREIGN KEY (`driver_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `trips_ibfk_2` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ride_requests` (Passenger's Requests)
--
DROP TABLE IF EXISTS `ride_requests`;
CREATE TABLE `ride_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rider_id` int(11) NOT NULL,
  `driver_id` int(11) DEFAULT NULL COMMENT 'Assigned driver',
  `trip_id` int(11) DEFAULT NULL COMMENT 'Matched driver trip/route',
  `origin` varchar(255) NOT NULL,
  `destination` varchar(255) NOT NULL,
  `origin_coords` point NOT NULL,
  `destination_coords` point NOT NULL,
  `departure_time` datetime NOT NULL,
  `seats` int(11) NOT NULL DEFAULT 1,
  `status` enum('pending','confirmed','declined','paid','completed','cancelled') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `base_price` decimal(10,2) DEFAULT NULL COMMENT 'Driver payout (pre-calculated when confirmed)',
  `platform_fee` decimal(10,2) DEFAULT NULL COMMENT 'Platform fee (pre-calculated when confirmed)',
  `total_price` decimal(10,2) DEFAULT NULL COMMENT 'Total passenger price (pre-calculated when confirmed)',
  `cost_breakdown_log` text DEFAULT NULL COMMENT 'JSON blob of the full calculation for audit',
  PRIMARY KEY (`id`),
  KEY `rider_id` (`rider_id`),
  KEY `driver_id` (`driver_id`),
  KEY `trip_id` (`trip_id`),
  SPATIAL KEY `origin_coords` (`origin_coords`),
  CONSTRAINT `ride_requests_ibfk_1` FOREIGN KEY (`rider_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ride_requests_ibfk_2` FOREIGN KEY (`driver_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ride_requests_ibfk_3` FOREIGN KEY (`trip_id`) REFERENCES `trips` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- Table structure for table `bookings` (Final paid record)
--
DROP TABLE IF EXISTS `bookings`;
CREATE TABLE `bookings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ride_request_id` int(11) NOT NULL,
  `rider_id` int(11) NOT NULL,
  `driver_id` int(11) NOT NULL,
  `total_price` decimal(10,2) NOT NULL,
  `status` enum('confirmed','completed','cancelled') NOT NULL DEFAULT 'confirmed',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ride_request_id` (`ride_request_id`),
  KEY `rider_id` (`rider_id`),
  KEY `driver_id` (`driver_id`),
  CONSTRAINT `bookings_ibfk_1` FOREIGN KEY (`ride_request_id`) REFERENCES `ride_requests` (`id`),
  CONSTRAINT `bookings_ibfk_2` FOREIGN KEY (`rider_id`) REFERENCES `users` (`id`),
  CONSTRAINT `bookings_ibfk_3` FOREIGN KEY (`driver_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- Table structure for table `promover_bookings`
--
DROP TABLE IF EXISTS `promover_bookings`;
CREATE TABLE `promover_bookings` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `client_id` int(11) NOT NULL,
    `origin` varchar(255) NOT NULL,
    `destination` varchar(255) NOT NULL,
    `moving_date` datetime NOT NULL,
    `vehicle_type` enum('van','truck') NOT NULL,
    `needs_loading_help` tinyint(1) NOT NULL DEFAULT 0,
    `item_list` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'JSON array of items',
    `total_price` decimal(10,2) NOT NULL,
    `status` enum('confirmed','completed','cancelled') NOT NULL DEFAULT 'confirmed',
    `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`),
    KEY `client_id` (`client_id`),
    CONSTRAINT `promover_bookings_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `promover_bookings_chk_1` CHECK (json_valid(`item_list`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- Table structure for table `payments`
--
DROP TABLE IF EXISTS `payments`;
CREATE TABLE `payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL COMMENT 'User who made the payment (rider/client)',
  `booking_id` int(11) DEFAULT NULL COMMENT 'FK to bookings table for rides',
  `promover_booking_id` int(11) DEFAULT NULL COMMENT 'FK to promover_bookings table for moves',
  `amount` decimal(10,2) NOT NULL COMMENT 'Total amount paid by user',
  `service_fee` decimal(10,2) NOT NULL COMMENT 'Amount captured by platform',
  `driver_payout` decimal(10,2) NOT NULL COMMENT 'Amount sent to driver/mover',
  `paygate_transaction_id` varchar(255) NOT NULL,
  `status` enum('succeeded','failed','refunded') NOT NULL,
  `payment_date` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `paygate_transaction_id` (`paygate_transaction_id`),
  KEY `user_id` (`user_id`),
  KEY `booking_id` (`booking_id`),
  KEY `promover_booking_id` (`promover_booking_id`),
  CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `payments_ibfk_2` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_ibfk_3` FOREIGN KEY (`promover_booking_id`) REFERENCES `promover_bookings` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- Table structure for table `ratings`
--
DROP TABLE IF EXISTS `ratings`;
CREATE TABLE `ratings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `booking_id` int(11) DEFAULT NULL,
  `promover_booking_id` int(11) DEFAULT NULL,
  `reviewer_id` int(11) NOT NULL,
  `reviewed_id` int(11) NOT NULL,
  `rating` tinyint(1) NOT NULL COMMENT '1-5',
  `comment` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `booking_id` (`booking_id`),
  KEY `promover_booking_id` (`promover_booking_id`),
  KEY `reviewer_id` (`reviewer_id`),
  KEY `reviewed_id` (`reviewed_id`),
  CONSTRAINT `ratings_ibfk_1` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ratings_ibfk_2` FOREIGN KEY (`promover_booking_id`) REFERENCES `promover_bookings` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ratings_ibfk_3` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ratings_ibfk_4` FOREIGN KEY (`reviewed_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pricing_config`
--
DROP TABLE IF EXISTS `pricing_config`;
CREATE TABLE `pricing_config` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `key_name` varchar(100) NOT NULL,
  `key_value` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `key_name` (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Insert default pricing config
--
INSERT INTO `pricing_config` (`key_name`, `key_value`, `description`) VALUES
('fuel_price_per_l', '23.50', 'Current average fuel price in R (ZAR)'),
('variable_cost_per_km', '1.50', 'Wear and tear rate in R (ZAR) per km'),
('driver_time_rate_per_hour', '75.00', 'Optional driver time compensation in R (ZAR) per hour'),
('base_trip_fee', '5.00', 'Fixed platform fee in R (ZAR) added to calculation'),
('platform_fee_pct', '0.10', 'Percentage (0.0 to 1.0) applied to base price for platform fee');

-- --------------------------------------------------------

--
-- Table structure for table `user_queries`
--
DROP TABLE IF EXISTS `user_queries`;
CREATE TABLE `user_queries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `status` enum('open','in_progress','closed') NOT NULL DEFAULT 'open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `closed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `user_queries_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


COMMIT;