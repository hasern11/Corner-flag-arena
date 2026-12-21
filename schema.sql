CREATE DATABASE IF NOT EXISTS `corner_flag_arena` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `corner_flag_arena`;

-- Create users table
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `profile_photo` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Create bookings table
CREATE TABLE IF NOT EXISTS `bookings` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `booking_date` DATE NOT NULL,
    `time_slot` VARCHAR(20) NOT NULL,
    `payment_proof` VARCHAR(255) NOT NULL,
    `status` ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `unique_booking` (`booking_date`, `time_slot`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Create admins table
CREATE TABLE IF NOT EXISTS `admins` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed default admin (username: admin, password: admin123) if not already exists
INSERT INTO `admins` (`id`, `username`, `password_hash`)
VALUES (1, 'admin', '$2y$10$wR/p6r7lJv9/xHk5GekOJu.c/U6j9vUo756uN6U.vK88t.7bW.o.q')
ON DUPLICATE KEY UPDATE `username`=`username`;

-- Seed Corner Flag Arena admin account if not already exists (preserves later password changes)
INSERT INTO `admins` (`username`, `password_hash`)
VALUES ('cornerflag', '$2y$10$W7Sc5kEs82KSQajTEtHRa.gz8SBfbhOYKKrP9n9STG3UgdfvSG4ia')
ON DUPLICATE KEY UPDATE `username`=`username`;

-- Create rate_limits table
CREATE TABLE IF NOT EXISTS `rate_limits` (
    `ip_address` VARCHAR(45) NOT NULL,
    `action_key` VARCHAR(50) NOT NULL,
    `attempts` INT NOT NULL DEFAULT 0,
    `lockout_until` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`ip_address`, `action_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Create settings table
CREATE TABLE IF NOT EXISTS `settings` (
    `setting_key` VARCHAR(100) PRIMARY KEY,
    `value` TEXT NOT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `settings` (`setting_key`, `value`) VALUES
('booking_price', '15000'),
('price_2PM-3PM', '15000'),
('price_3PM-4PM', '15000'),
('price_4PM-5PM', '15000'),
('price_5PM-6PM', '15000'),
('price_6PM-7PM', '15000'),
('price_7PM-8PM', '15000'),
('price_8PM-9PM', '20000'),
('price_9PM-10PM', '15000'),
('price_10PM-11PM', '15000')
ON DUPLICATE KEY UPDATE `setting_key`=`setting_key`;

-- Create management_officials table
CREATE TABLE IF NOT EXISTS `management_officials` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `rank_order` INT NOT NULL,
    `rank_label` VARCHAR(80) NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `nickname` VARCHAR(60) DEFAULT NULL,
    `position_title` VARCHAR(150) NOT NULL,
    `responsibilities` TEXT NOT NULL,
    `photo_path` VARCHAR(255) DEFAULT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `unique_rank_order` (`rank_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed official management team (idempotent: preserves admin edits/photos if already seeded)
INSERT INTO `management_officials` (`rank_order`, `rank_label`, `full_name`, `nickname`, `position_title`, `responsibilities`, `photo_path`) VALUES
(1, 'FOUNDER AND CHAIRMAN', 'Alaji Abubakar Magaji', 'AA MAGAJI', 'Founder and Chairman, Corner Flag Arena.', "Provides the overall vision and leadership of Corner Flag Arena.\nMakes major organizational decisions.\nOversees the general development of the arena.\nEstablishes the organization’s standards and policies.\nProvides strategic direction to the management team.", 'uploads/officials/founder_aa_magaji.jpg'),
(2, 'GENERAL MANAGER', 'Umar Auwal Ismail', 'NASARA', 'General Manager, Corner Flag Arena.', "Oversees daily arena administration.\nSupervises the Assistant Manager and other management officials.\nCoordinates daily activities and operations.\nEnsures that staff follow arena policies.\nHandles important administrative matters.\nReports major developments to the Founder.", 'uploads/officials/manager_umar_nasara.jpg'),
(3, 'ASSISTANT GENERAL MANAGER', 'Abdulbasit Abdallah', 'BASI', 'Assistant General Manager, Corner Flag Arena.', "Assists the General Manager.\nSupervises daily operations when the General Manager is unavailable.\nMonitors staff discipline and attendance.\nEnsures that management instructions are implemented.\nCoordinates communication between management and staff.\nReports operational problems to the General Manager.", 'uploads/officials/asst_gm_abdulbasit_basi.jpg'),
(4, 'HEAD OF OPERATIONS', 'Dayyabu Abubakar', 'COACH', 'Head of Operations, Corner Flag Arena.', "Oversees the practical daily operations of the entire arena.\nOrganizes and coordinates arena workers.\nAssigns duties to staff members.\nEnsures that arena activities run smoothly.\nGives instructions to arena attendants and workers.\nMonitors staff performance and compliance with instructions.\nReports operational challenges to the management team.", 'uploads/officials/head_of_ops_dayyabu_coach.jpg'),
(5, 'FACILITY SUPERVISOR', 'Hassan Ahmad', NULL, 'Facility Supervisor, Corner Flag Arena.', "Takes direct responsibility for the cleanliness and condition of arena facilities.\nMonitors the cleanliness of the football pitch and surrounding environment.\nEnsures that toilets, changing rooms and seating areas are clean.\nEnsures rubbish is properly disposed of.\nChecks that arena equipment is properly arranged.\nIdentifies maintenance problems and reports them.\nEnsures that arena attendants maintain cleanliness throughout the day.\nConducts regular facility inspections.", 'uploads/officials/supervisor_hassan_ahmad.jpg')
ON DUPLICATE KEY UPDATE `rank_order`=`rank_order`;

-- Create staff_members table
CREATE TABLE IF NOT EXISTS `staff_members` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `full_name` VARCHAR(120) NOT NULL,
    `role_title` VARCHAR(100) NOT NULL DEFAULT 'Arena Attendant',
    `phone` VARCHAR(30) DEFAULT NULL,
    `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Create staff_rules table
CREATE TABLE IF NOT EXISTS `staff_rules` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `section_code` VARCHAR(10) NOT NULL,
    `section_title` VARCHAR(100) NOT NULL,
    `rules_text` TEXT NOT NULL,
    `sort_order` INT NOT NULL DEFAULT 1,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `unique_section_code` (`section_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed official staff rules and regulations
INSERT INTO `staff_rules` (`section_code`, `section_title`, `rules_text`, `sort_order`) VALUES
('A', 'CLEANLINESS', "Every staff member must help maintain a clean environment.\nNo rubbish should be thrown on the pitch or around the arena.\nAll waste must be placed in designated dustbins.\nToilets and changing rooms must remain clean.\nEquipment must be returned to its proper location.\nAll maintenance problems must be reported.", 1),
('B', 'DISCIPLINE', "Staff must respect the management hierarchy.\nEvery assigned responsibility must be taken seriously.\nFighting, insults and unnecessary arguments are prohibited.\nStaff must follow legitimate instructions from their supervisors.\nNo staff member should abandon an assigned duty without permission.", 2),
('C', 'ATTENDANCE AND PUNCTUALITY', "Staff must arrive at their agreed working times.\nAbsence must be communicated to management.\nStaff must remain at their assigned duty stations.\nEvery worker must complete their assigned responsibilities.", 3),
('D', 'CUSTOMER RELATIONS', "Treat every player and visitor respectfully.\nCommunicate politely with customers.\nHandle complaints professionally.\nProtect the reputation of Corner Flag Arena.", 4),
('E', 'PROPERTY PROTECTION', "Handle all arena equipment carefully.\nDo not remove arena property without authorization.\nReport damaged or missing equipment.\nProtect the football pitch and all surrounding facilities.", 5),
('F', 'ACCOUNTABILITY', "Every worker is accountable for their assigned duties.\nSupervisors must monitor compliance.\nViolations must be reported through management.\nAppropriate disciplinary measures may be taken according to established policies.", 6)
ON DUPLICATE KEY UPDATE `section_code`=`section_code`;

-- Create daily_inspections table (date-keyed for historical audit trail)
CREATE TABLE IF NOT EXISTS `daily_inspections` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `inspection_date` DATE NOT NULL,
    `item_key` VARCHAR(50) NOT NULL,
    `item_order` INT NOT NULL,
    `item_label` VARCHAR(150) NOT NULL,
    `status` ENUM('Completed', 'Pending', 'Needs Attention') NOT NULL DEFAULT 'Pending',
    `notes` VARCHAR(255) DEFAULT NULL,
    `updated_by` VARCHAR(50) DEFAULT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `unique_daily_item` (`inspection_date`, `item_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Create staff_duties table
CREATE TABLE IF NOT EXISTS `staff_duties` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `duty_title` VARCHAR(180) NOT NULL,
    `staff_member_id` INT DEFAULT NULL,
    `assigned_to_name` VARCHAR(120) NOT NULL,
    `supervised_by` VARCHAR(120) NOT NULL DEFAULT 'Dayyabu Abubakar (COACH)',
    `due_date` DATE NOT NULL,
    `status` ENUM('Pending', 'Completed', 'Needs Attention') NOT NULL DEFAULT 'Pending',
    `operational_notes` TEXT DEFAULT NULL,
    `performance_rating` VARCHAR(40) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`staff_member_id`) REFERENCES `staff_members`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Create admin_notifications table (alerts admin when a new booking is submitted)
CREATE TABLE IF NOT EXISTS `admin_notifications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT DEFAULT NULL,
    `title` VARCHAR(120) NOT NULL,
    `message` VARCHAR(255) NOT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


