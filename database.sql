-- RentEase Database Schema & Sample Seed Data
-- Import this file into MySQL / phpMyAdmin to set up the complete database.

CREATE DATABASE IF NOT EXISTS `rent_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `rent_db`;

-- 1. Users Table (Tenant, Owner, Admin)
CREATE TABLE IF NOT EXISTS `Users` (
    `user_id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) UNIQUE NOT NULL,
    `phone` VARCHAR(20),
    `role` ENUM('tenant', 'owner', 'admin') NOT NULL DEFAULT 'tenant',
    `password` VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- 2. Properties Table
CREATE TABLE IF NOT EXISTS `Properties` (
    `property_id` INT AUTO_INCREMENT PRIMARY KEY,
    `owner_id` INT NOT NULL,
    `title` VARCHAR(150) NOT NULL,
    `address` VARCHAR(255) NOT NULL,
    `rent` DECIMAL(10, 2) NOT NULL,
    `status` ENUM('available', 'rented') DEFAULT 'available',
    FOREIGN KEY (`owner_id`) REFERENCES `Users`(`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. Rentals Table
CREATE TABLE IF NOT EXISTS `Rentals` (
    `rental_id` INT AUTO_INCREMENT PRIMARY KEY,
    `property_id` INT NOT NULL,
    `tenant_id` INT NOT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE DEFAULT NULL,
    `rent_amount` DECIMAL(10, 2) NOT NULL,
    `status` ENUM('active', 'completed', 'cancelled') DEFAULT 'active',
    FOREIGN KEY (`property_id`) REFERENCES `Properties`(`property_id`) ON DELETE CASCADE,
    FOREIGN KEY (`tenant_id`) REFERENCES `Users`(`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. Payments Table
CREATE TABLE IF NOT EXISTS `Payments` (
    `payment_id` INT AUTO_INCREMENT PRIMARY KEY,
    `rental_id` INT NOT NULL,
    `amount` DECIMAL(10, 2) NOT NULL,
    `payment_date` DATE NOT NULL,
    `method` ENUM('cash', 'bank', 'online') DEFAULT 'cash',
    FOREIGN KEY (`rental_id`) REFERENCES `Rentals`(`rental_id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 5. Maintenance Requests Table
CREATE TABLE IF NOT EXISTS `MaintenanceRequests` (
    `request_id` INT AUTO_INCREMENT PRIMARY KEY,
    `rental_id` INT NOT NULL,
    `description` TEXT NOT NULL,
    `request_date` DATE DEFAULT CURRENT_DATE,
    `status` ENUM('pending', 'in_progress', 'resolved') DEFAULT 'pending',
    FOREIGN KEY (`rental_id`) REFERENCES `Rentals`(`rental_id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 6. Reviews Table
CREATE TABLE IF NOT EXISTS `Reviews` (
    `review_id` INT AUTO_INCREMENT PRIMARY KEY,
    `property_id` INT NOT NULL,
    `tenant_id` INT NOT NULL,
    `rating` INT NOT NULL CHECK (`rating` BETWEEN 1 AND 5),
    `comment` TEXT,
    `review_date` DATE DEFAULT CURRENT_DATE,
    FOREIGN KEY (`property_id`) REFERENCES `Properties`(`property_id`) ON DELETE CASCADE,
    FOREIGN KEY (`tenant_id`) REFERENCES `Users`(`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Sample Seed Data (Password for all demo accounts: 123456)
INSERT IGNORE INTO `Users` (`user_id`, `name`, `email`, `phone`, `role`, `password`) VALUES
(1, 'System Admin', 'admin@rentease.com', '01700000001', 'admin', '$2y$10$yBdDdtaheKU3kN6I.NU9fOY/l/Tfc7sMMHAFbbH62slzhaHxOBitO'),
(2, 'Rahim Uddin', 'rahim@rentease.com', '01711112222', 'owner', '$2y$10$yBdDdtaheKU3kN6I.NU9fOY/l/Tfc7sMMHAFbbH62slzhaHxOBitO'),
(3, 'Karim Hasan', 'karim@rentease.com', '01811113333', 'owner', '$2y$10$yBdDdtaheKU3kN6I.NU9fOY/l/Tfc7sMMHAFbbH62slzhaHxOBitO'),
(4, 'Nusrat Jahan', 'nusrat@rentease.com', '01911114444', 'tenant', '$2y$10$yBdDdtaheKU3kN6I.NU9fOY/l/Tfc7sMMHAFbbH62slzhaHxOBitO'),
(5, 'Tanvir Ahmed', 'tanvir@rentease.com', '01611115555', 'tenant', '$2y$10$yBdDdtaheKU3kN6I.NU9fOY/l/Tfc7sMMHAFbbH62slzhaHxOBitO');

INSERT IGNORE INTO `Properties` (`property_id`, `owner_id`, `title`, `address`, `rent`, `status`) VALUES
(1, 2, 'Lakeview 3BHK Apartment', 'House 14, Road 7, Dhanmondi, Dhaka', 28000.00, 'rented'),
(2, 2, 'Cozy Studio Flat', 'Block C, Bashundhara R/A, Dhaka', 15000.00, 'available'),
(3, 3, 'Green Park Family Suite', 'Sector 11, Uttara, Dhaka', 24000.00, 'rented'),
(4, 3, 'Modern Loft Near Metro', 'Mirpur 10, Dhaka', 18500.00, 'available');

INSERT IGNORE INTO `Rentals` (`rental_id`, `property_id`, `tenant_id`, `start_date`, `end_date`, `rent_amount`, `status`) VALUES
(1, 1, 4, '2026-01-01', '2026-12-31', 28000.00, 'active'),
(2, 3, 5, '2026-03-01', NULL, 24000.00, 'active');

INSERT IGNORE INTO `Payments` (`payment_id`, `rental_id`, `amount`, `payment_date`, `method`) VALUES
(1, 1, 28000.00, '2026-01-05', 'bank'),
(2, 1, 28000.00, '2026-02-05', 'online'),
(3, 2, 24000.00, '2026-03-04', 'cash');

INSERT IGNORE INTO `MaintenanceRequests` (`request_id`, `rental_id`, `description`, `request_date`, `status`) VALUES
(1, 1, 'Kitchen sink faucet is dripping and needs washer replacement.', '2026-02-12', 'resolved'),
(2, 2, 'Bedroom AC cooling is weak, needs servicing.', '2026-03-10', 'pending');

INSERT IGNORE INTO `Reviews` (`review_id`, `property_id`, `tenant_id`, `rating`, `comment`, `review_date`) VALUES
(1, 1, 4, 5, 'Spacious rooms, great natural light, and responsive landlord.', '2026-02-20'),
(2, 3, 5, 4, 'Quiet neighborhood and close to schools.', '2026-03-15');
