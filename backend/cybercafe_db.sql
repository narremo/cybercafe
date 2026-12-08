-- ==========================================
-- Cyber Cafe Management System Database Schema
-- Target Engine: MySQL / MariaDB (XAMPP Compatible)
-- ==========================================

CREATE DATABASE IF NOT EXISTS `cybercafe_db` 
CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;

USE `cybercafe_db`;

-- This setup script is safe to re-run: it never drops existing tables or data.

-- ------------------------------------------
-- 1. ADMINS TABLE
-- Stores Administrator user accounts
-- ------------------------------------------
CREATE TABLE IF NOT EXISTS `admins` (
    `admin_id` INT AUTO_INCREMENT PRIMARY KEY,
    `full_name` VARCHAR(100) NOT NULL,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `email` VARCHAR(100),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------
-- 2. ATTENDANTS TABLE
-- Stores Staff Attendant accounts registered by Admin
-- ------------------------------------------
CREATE TABLE IF NOT EXISTS `attendants` (
    `attendant_id` INT AUTO_INCREMENT PRIMARY KEY,
    `created_by_admin_id` INT NOT NULL,
    `full_name` VARCHAR(100) NOT NULL,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `phone_number` VARCHAR(20),
    `shift` ENUM('Morning', 'Afternoon', 'Evening', 'Night') DEFAULT 'Morning',
    `status` ENUM('Active', 'Inactive', 'Suspended') DEFAULT 'Active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`created_by_admin_id`) REFERENCES `admins`(`admin_id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------
-- 3. CUSTOMERS TABLE
-- Stores Customer accounts registered by Attendants or Self-Service
-- ------------------------------------------
CREATE TABLE IF NOT EXISTS `customers` (
    `customer_id` INT AUTO_INCREMENT PRIMARY KEY,
    `registered_by_attendant_id` INT NULL,
    `full_name` VARCHAR(100) NOT NULL,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `phone_number` VARCHAR(20),
    `pin_hash` VARCHAR(255) NOT NULL,
    `wallet_balance` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `status` ENUM('Active', 'Blocked', 'Inactive') DEFAULT 'Active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`registered_by_attendant_id`) REFERENCES `attendants`(`attendant_id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------
-- 4. PC_TERMINALS TABLE
-- Hardware status for Cafe Computers
-- ------------------------------------------
CREATE TABLE IF NOT EXISTS `pc_terminals` (
    `terminal_id` INT AUTO_INCREMENT PRIMARY KEY,
    `terminal_name` VARCHAR(50) NOT NULL UNIQUE,
    `ip_address` VARCHAR(45) NULL,
    `hourly_rate` DECIMAL(8, 2) NOT NULL DEFAULT 60.00, -- Rate in Ksh
    `status` ENUM('Available', 'In-Use', 'Out-of-Service', 'Paused', 'Locked', 'Maintenance') DEFAULT 'Available',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

ALTER TABLE `pc_terminals`
    MODIFY `status` ENUM('Available', 'In-Use', 'Out-of-Service', 'Paused', 'Locked', 'Maintenance') DEFAULT 'Available';

-- ------------------------------------------
-- 5. PC_SESSIONS TABLE
-- Active and Past PC Usage Sessions
-- ------------------------------------------
CREATE TABLE IF NOT EXISTS `pc_sessions` (
    `session_id` INT AUTO_INCREMENT PRIMARY KEY,
    `terminal_id` INT NOT NULL,
    `customer_id` INT NOT NULL,
    `attendant_id` INT NULL,
    `start_time` DATETIME NOT NULL,
    `end_time` DATETIME NULL,
    `allocated_minutes` INT NOT NULL,
    `used_minutes` INT DEFAULT 0,
    `session_cost` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `payment_type` ENUM('Prepaid Wallet', 'Cash', 'M-Pesa') DEFAULT 'Prepaid Wallet',
    `session_status` ENUM('Active', 'Paused', 'Completed', 'Terminated') DEFAULT 'Active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`terminal_id`) REFERENCES `pc_terminals`(`terminal_id`) ON DELETE CASCADE,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`customer_id`) ON DELETE CASCADE,
    FOREIGN KEY (`attendant_id`) REFERENCES `attendants`(`attendant_id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------
-- 6. PRINT_ORDERS TABLE
-- Printing & Scanning Service Requests
-- ------------------------------------------
CREATE TABLE IF NOT EXISTS `print_orders` (
    `print_id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT NOT NULL,
    `terminal_id` INT NOT NULL,
    `document_name` VARCHAR(255) NOT NULL,
    `page_count` INT NOT NULL DEFAULT 1,
    `copies` INT NOT NULL DEFAULT 1,
    `color_type` ENUM('Black & White', 'Color') DEFAULT 'Black & White',
    `total_cost` DECIMAL(10, 2) NOT NULL,
    `order_status` ENUM('Pending', 'Printing', 'Completed', 'Cancelled') DEFAULT 'Pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`customer_id`) ON DELETE CASCADE,
    FOREIGN KEY (`terminal_id`) REFERENCES `pc_terminals`(`terminal_id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------
-- 7. TRANSACTIONS TABLE
-- Financial Ledger for Top-ups, Time Billing, and Services
-- ------------------------------------------
CREATE TABLE IF NOT EXISTS `transactions` (
    `transaction_id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT NOT NULL,
    `attendant_id` INT NULL,
    `transaction_type` ENUM('Top-Up', 'PC Session', 'Print Service', 'Refund') NOT NULL,
    `amount` DECIMAL(10, 2) NOT NULL,
    `payment_method` ENUM('Cash', 'M-Pesa', 'Card', 'Wallet Deduction') DEFAULT 'Cash',
    `reference_code` VARCHAR(100) NULL,
    `notes` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`customer_id`) ON DELETE CASCADE,
    FOREIGN KEY (`attendant_id`) REFERENCES `attendants`(`attendant_id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------
-- 8. SERVICES TABLE
-- Prices for printing and other cafe services
-- ------------------------------------------
CREATE TABLE IF NOT EXISTS `services` (
    `service_id` INT AUTO_INCREMENT PRIMARY KEY,
    `service_name` VARCHAR(100) NOT NULL UNIQUE,
    `unit_name` VARCHAR(30) NOT NULL DEFAULT 'service',
    `unit_price` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `status` ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------
-- 9. SERVICE_SALES TABLE
-- Payments received for document and other services
-- ------------------------------------------
CREATE TABLE IF NOT EXISTS `service_sales` (
    `sale_id` INT AUTO_INCREMENT PRIMARY KEY,
    `service_id` INT NOT NULL,
    `customer_id` INT NULL,
    `attendant_id` INT NULL,
    `quantity` INT NOT NULL,
    `unit_price` DECIMAL(10, 2) NOT NULL,
    `total_amount` DECIMAL(10, 2) NOT NULL,
    `payment_method` ENUM('Cash', 'M-Pesa') NOT NULL,
    `reference_code` VARCHAR(100) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`service_id`) REFERENCES `services`(`service_id`),
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`customer_id`) ON DELETE SET NULL,
    FOREIGN KEY (`attendant_id`) REFERENCES `attendants`(`attendant_id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ==========================================
-- INDEX OPTIMIZATIONS FOR FAST SEARCHES
-- ==========================================
SET @index_exists = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'customers' AND index_name = 'idx_customer_username'
);
SET @index_statement = IF(@index_exists = 0,
    'CREATE INDEX `idx_customer_username` ON `customers`(`username`)', 'SELECT 1');
PREPARE index_statement FROM @index_statement;
EXECUTE index_statement;
DEALLOCATE PREPARE index_statement;

SET @index_exists = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'attendants' AND index_name = 'idx_attendant_username'
);
SET @index_statement = IF(@index_exists = 0,
    'CREATE INDEX `idx_attendant_username` ON `attendants`(`username`)', 'SELECT 1');
PREPARE index_statement FROM @index_statement;
EXECUTE index_statement;
DEALLOCATE PREPARE index_statement;

SET @index_exists = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'pc_terminals' AND index_name = 'idx_pc_status'
);
SET @index_statement = IF(@index_exists = 0,
    'CREATE INDEX `idx_pc_status` ON `pc_terminals`(`status`)', 'SELECT 1');
PREPARE index_statement FROM @index_statement;
EXECUTE index_statement;
DEALLOCATE PREPARE index_statement;

SET @index_exists = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'pc_sessions' AND index_name = 'idx_sessions_status'
);
SET @index_statement = IF(@index_exists = 0,
    'CREATE INDEX `idx_sessions_status` ON `pc_sessions`(`session_status`)', 'SELECT 1');
PREPARE index_statement FROM @index_statement;
EXECUTE index_statement;
DEALLOCATE PREPARE index_statement;

SET @index_exists = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'transactions' AND index_name = 'idx_transactions_date'
);
SET @index_statement = IF(@index_exists = 0,
    'CREATE INDEX `idx_transactions_date` ON `transactions`(`created_at`)', 'SELECT 1');
PREPARE index_statement FROM @index_statement;
EXECUTE index_statement;
DEALLOCATE PREPARE index_statement;

-- ==========================================
-- DEFAULT INITIAL SEED DATA
-- ==========================================

-- Sample accounts are inserted only when absent; change their passwords before deployment.
INSERT IGNORE INTO `admins` (`admin_id`, `full_name`, `username`, `password_hash`, `email`) VALUES
(1, 'System Administrator', 'admin', '$2y$10$e0MYzXyjpJS7Pd0RVvHwHe11aR9/J/z88/O8e.G1Z/.vL7eW2jKGm', 'admin@primetech.co.ke');

-- 2. Default Attendant (Username: john_attendant / Password: 1234)
INSERT IGNORE INTO `attendants` (`attendant_id`, `created_by_admin_id`, `full_name`, `username`, `password_hash`, `phone_number`, `shift`) VALUES
(1, 1, 'John Attendant', 'john_attendant', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '+254712345678', 'Morning');

-- 3. Default Customer (Username: alex_customer / PIN: 1234) with Ksh 500 wallet balance
INSERT IGNORE INTO `customers` (`customer_id`, `registered_by_attendant_id`, `full_name`, `username`, `phone_number`, `pin_hash`, `wallet_balance`) VALUES
(1, 1, 'Alex Customer', 'alex_customer', '+254722987654', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 500.00);

-- 4. Initial PC Terminals (PC-01 to PC-08)
INSERT IGNORE INTO `pc_terminals` (`terminal_name`, `ip_address`, `hourly_rate`, `status`) VALUES
('PC-01', '192.168.1.101', 60.00, 'Available'),
('PC-02', '192.168.1.102', 60.00, 'Available'),
('PC-03', '192.168.1.103', 60.00, 'Available'),
('PC-04', '192.168.1.104', 60.00, 'Available'),
('PC-05', '192.168.1.105', 60.00, 'Available'),
('PC-06', '192.168.1.106', 60.00, 'Available'),
('PC-07', '192.168.1.107', 60.00, 'Maintenance'),
('PC-08', '192.168.1.108', 60.00, 'Available');

-- Service rates with known existing print prices; configure the other rates in the admin portal.
INSERT INTO `services` (`service_name`, `unit_name`, `unit_price`)
SELECT 'Printing (Black & White)', 'page', 10.00
WHERE NOT EXISTS (SELECT 1 FROM `services` WHERE `service_name` = 'Printing (Black & White)');
INSERT INTO `services` (`service_name`, `unit_name`, `unit_price`)
SELECT 'Printing (Color)', 'page', 25.00
WHERE NOT EXISTS (SELECT 1 FROM `services` WHERE `service_name` = 'Printing (Color)');
INSERT INTO `services` (`service_name`, `unit_name`, `unit_price`)
SELECT 'Photocopying', 'page', 0.00
WHERE NOT EXISTS (SELECT 1 FROM `services` WHERE `service_name` = 'Photocopying');
INSERT INTO `services` (`service_name`, `unit_name`, `unit_price`)
SELECT 'Scanning', 'page', 0.00
WHERE NOT EXISTS (SELECT 1 FROM `services` WHERE `service_name` = 'Scanning');
INSERT INTO `services` (`service_name`, `unit_name`, `unit_price`)
SELECT 'Typing', 'page', 0.00
WHERE NOT EXISTS (SELECT 1 FROM `services` WHERE `service_name` = 'Typing');
INSERT INTO `services` (`service_name`, `unit_name`, `unit_price`)
SELECT 'Other Document Service', 'service', 0.00
WHERE NOT EXISTS (SELECT 1 FROM `services` WHERE `service_name` = 'Other Document Service');

-- 5. Initial Wallet Top-Up Ledger Entry
INSERT INTO `transactions` (`customer_id`, `attendant_id`, `transaction_type`, `amount`, `payment_method`, `notes`)
SELECT 1, 1, 'Top-Up', 500.00, 'Cash', 'Initial account registration deposit'
WHERE NOT EXISTS (
    SELECT 1 FROM `transactions`
    WHERE `customer_id` = 1 AND `notes` = 'Initial account registration deposit'
);

-- ==========================================
-- ANALYTICS & REPORTING VIEWS
-- ==========================================

CREATE OR REPLACE VIEW `v_active_terminals` AS
SELECT 
    t.`terminal_id`,
    t.`terminal_name`,
    t.`hourly_rate`,
    CASE WHEN t.`status` IN ('Maintenance', 'Paused', 'Locked') THEN 'Out-of-Service'
        ELSE t.`status` END AS `terminal_status`,
    s.`session_id`,
    c.`full_name` AS `customer_name`,
    c.`username` AS `customer_username`,
    s.`start_time`,
    s.`allocated_minutes`
FROM `pc_terminals` t
LEFT JOIN `pc_sessions` s ON t.`terminal_id` = s.`terminal_id` AND s.`session_status` = 'Active'
LEFT JOIN `customers` c ON s.`customer_id` = c.`customer_id`;