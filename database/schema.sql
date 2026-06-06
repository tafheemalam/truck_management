-- ============================================================
-- TruckTracker - Complete Database Schema v1.0
-- Default Super Admin: superadmin@trucktracker.com / Admin@123
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET FOREIGN_KEY_CHECKS = 0;
SET time_zone = "+00:00";

CREATE DATABASE IF NOT EXISTS `trucktracker`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE `trucktracker`;

-- ------------------------------------------------------------
-- pricing_tiers
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pricing_tiers` (
  `id`              INT NOT NULL AUTO_INCREMENT,
  `name`            VARCHAR(100) NOT NULL,
  `description`     TEXT DEFAULT NULL,
  `price_monthly`   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `price_yearly`    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `max_users`       INT NOT NULL DEFAULT 5     COMMENT '-1 = unlimited',
  `max_shipments`   INT NOT NULL DEFAULT 1000  COMMENT '-1 = unlimited',
  `features`        TEXT DEFAULT NULL,
  `status`          ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- companies
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `companies` (
  `id`              INT NOT NULL AUTO_INCREMENT,
  `name`            VARCHAR(255) NOT NULL,
  `email`           VARCHAR(255) NOT NULL,
  `phone`           VARCHAR(50)  DEFAULT NULL,
  `address`         TEXT DEFAULT NULL,
  `status`          ENUM('pending','trial','active','suspended','cancelled') NOT NULL DEFAULT 'pending',
  `trial_start`     DATE DEFAULT NULL,
  `trial_end`       DATE DEFAULT NULL,
  `approved_by`     INT DEFAULT NULL,
  `approved_at`     DATETIME DEFAULT NULL,
  `terminated_by`   INT DEFAULT NULL,
  `terminated_at`   DATETIME DEFAULT NULL,
  `pricing_tier_id` INT DEFAULT NULL,
  `notes`           TEXT DEFAULT NULL,
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- roles
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `roles` (
  `id`          INT NOT NULL AUTO_INCREMENT,
  `company_id`  INT DEFAULT NULL COMMENT 'NULL = system role',
  `name`        VARCHAR(100) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `level`       TINYINT NOT NULL DEFAULT 3 COMMENT '1=superadmin 2=admin 3=user',
  `is_system`   TINYINT(1) NOT NULL DEFAULT 0,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- menus
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `menus` (
  `id`         INT NOT NULL AUTO_INCREMENT,
  `menu_key`   VARCHAR(50) NOT NULL,
  `name`       VARCHAR(100) NOT NULL,
  `parent_id`  INT DEFAULT NULL,
  `icon`       VARCHAR(50) DEFAULT NULL,
  `url`        VARCHAR(255) DEFAULT NULL,
  `sort_order` INT DEFAULT 0,
  `min_level`  TINYINT DEFAULT 3,
  PRIMARY KEY (`id`),
  UNIQUE KEY `menu_key` (`menu_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- role_menus
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `role_menus` (
  `id`         INT NOT NULL AUTO_INCREMENT,
  `role_id`    INT NOT NULL,
  `menu_id`    INT NOT NULL,
  `can_view`   TINYINT(1) NOT NULL DEFAULT 0,
  `can_add`    TINYINT(1) NOT NULL DEFAULT 0,
  `can_edit`   TINYINT(1) NOT NULL DEFAULT 0,
  `can_delete` TINYINT(1) NOT NULL DEFAULT 0,
  `can_export` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `role_menu` (`role_id`,`menu_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- users
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id`           INT NOT NULL AUTO_INCREMENT,
  `company_id`   INT DEFAULT NULL COMMENT 'NULL = super admin',
  `role_id`      INT NOT NULL,
  `first_name`   VARCHAR(100) NOT NULL,
  `last_name`    VARCHAR(100) NOT NULL,
  `email`        VARCHAR(255) NOT NULL,
  `password`     VARCHAR(255) NOT NULL,
  `phone`        VARCHAR(50)  DEFAULT NULL,
  `status`       ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
  `last_login`   DATETIME DEFAULT NULL,
  `created_by`   INT DEFAULT NULL,
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- user_permissions  (per-user overrides on top of role permissions)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_permissions` (
  `id`         INT NOT NULL AUTO_INCREMENT,
  `user_id`    INT NOT NULL,
  `menu_id`    INT NOT NULL,
  `can_view`   TINYINT(1) DEFAULT NULL,
  `can_add`    TINYINT(1) DEFAULT NULL,
  `can_edit`   TINYINT(1) DEFAULT NULL,
  `can_delete` TINYINT(1) DEFAULT NULL,
  `can_export` TINYINT(1) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_menu` (`user_id`,`menu_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- signups  (company registration requests)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `signups` (
  `id`           INT NOT NULL AUTO_INCREMENT,
  `company_name` VARCHAR(255) NOT NULL,
  `contact_name` VARCHAR(255) NOT NULL,
  `email`        VARCHAR(255) NOT NULL,
  `phone`        VARCHAR(50)  DEFAULT NULL,
  `address`      TEXT DEFAULT NULL,
  `message`      TEXT DEFAULT NULL,
  `status`       ENUM('pending','approved_trial','approved_active','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by`  INT DEFAULT NULL,
  `reviewed_at`  DATETIME DEFAULT NULL,
  `review_notes` TEXT DEFAULT NULL,
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- discounts
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `discounts` (
  `id`             INT NOT NULL AUTO_INCREMENT,
  `code`           VARCHAR(50) NOT NULL,
  `description`    TEXT DEFAULT NULL,
  `discount_type`  ENUM('percentage','fixed') NOT NULL DEFAULT 'percentage',
  `discount_value` DECIMAL(10,2) NOT NULL,
  `valid_from`     DATE DEFAULT NULL,
  `valid_to`       DATE DEFAULT NULL,
  `max_uses`       INT DEFAULT NULL,
  `current_uses`   INT NOT NULL DEFAULT 0,
  `status`         ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- shipments
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `shipments` (
  `id`                INT NOT NULL AUTO_INCREMENT,
  `company_id`        INT NOT NULL,
  `order_no`          VARCHAR(100) DEFAULT NULL,
  `driver_name`       VARCHAR(255) NOT NULL,
  `broker_name`       VARCHAR(255) NOT NULL,
  `load_no`           VARCHAR(100) NOT NULL,
  `truck_no`          VARCHAR(50)  NOT NULL,
  `trailer_no`        VARCHAR(50)  DEFAULT NULL,
  `weight`            DECIMAL(10,2) DEFAULT NULL,
  `pickup_date`       DATE DEFAULT NULL,
  `delivery_date`     DATE DEFAULT NULL,
  `pickup_location`   VARCHAR(500) DEFAULT NULL,
  `delivery_location` VARCHAR(500) DEFAULT NULL,
  `detention`         DECIMAL(10,2) DEFAULT 0.00,
  `total_pay`         DECIMAL(10,2) DEFAULT NULL,
  `total_miles`       DECIMAL(10,2) DEFAULT NULL,
  `summary`           VARCHAR(500) DEFAULT NULL,
  `description`       TEXT DEFAULT NULL,
  `status`            VARCHAR(50) NOT NULL DEFAULT 'Open',
  `created_by`        INT DEFAULT NULL,
  `assigned_to`       INT DEFAULT NULL,
  `created_at`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- shipment_status_history
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `shipment_status_history` (
  `id`           INT NOT NULL AUTO_INCREMENT,
  `shipment_id`  INT NOT NULL,
  `old_status`   VARCHAR(50) DEFAULT NULL,
  `new_status`   VARCHAR(50) NOT NULL,
  `changed_by`   INT DEFAULT NULL,
  `notes`        TEXT DEFAULT NULL,
  `changed_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- activity_log
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `activity_log` (
  `id`          INT NOT NULL AUTO_INCREMENT,
  `user_id`     INT DEFAULT NULL,
  `company_id`  INT DEFAULT NULL,
  `action`      VARCHAR(100) NOT NULL,
  `entity_type` VARCHAR(50)  DEFAULT NULL,
  `entity_id`   INT DEFAULT NULL,
  `details`     TEXT DEFAULT NULL,
  `ip_address`  VARCHAR(45)  DEFAULT NULL,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- SEED DATA
-- ============================================================

-- Pricing tiers
INSERT IGNORE INTO `pricing_tiers` (`name`,`description`,`price_monthly`,`price_yearly`,`max_users`,`max_shipments`,`features`,`status`) VALUES
('Starter',      'Perfect for small operations',   29.99,  299.99,   3,   500, 'Basic reporting,CSV export,Email support',                            'active'),
('Professional', 'For growing businesses',         79.99,  799.99,  10,  5000, 'Advanced reporting,Excel & PDF export,Priority support',              'active'),
('Enterprise',   'Unlimited scale',               199.99, 1999.99,  -1,    -1, 'All features,Unlimited users,Custom reports,Dedicated support',       'active');

-- System roles  (company_id NULL = system-level)
INSERT IGNORE INTO `roles` (`company_id`,`name`,`description`,`level`,`is_system`) VALUES
(NULL, 'Super Admin', 'System super administrator with full access',         1, 1),
(NULL, 'Admin',       'Company administrator with full company access',      2, 1),
(NULL, 'Dispatcher',  'Can create and manage shipments',                     3, 1),
(NULL, 'Viewer',      'Read-only access to shipments',                       3, 1),
(NULL, 'Client',      'Client view and download access only',                3, 1);

-- Menus
INSERT IGNORE INTO `menus` (`menu_key`,`name`,`parent_id`,`icon`,`url`,`sort_order`,`min_level`) VALUES
('dashboard',      'Dashboard',          NULL, 'bi-house-fill',       'dashboard.php',                    1, 3),
('shipments',      'Shipments',          NULL, 'bi-truck',            'shipments.php',                    2, 3),
('reports',        'Reports',            NULL, 'bi-bar-chart-fill',   'reports.php',                      3, 3),
('users',          'Users',              NULL, 'bi-people-fill',      'users.php',                        4, 2),
('roles',          'Roles & Permissions',NULL, 'bi-shield-fill',      'roles.php',                        5, 2),
('sa_dashboard',   'SA Dashboard',       NULL, 'bi-speedometer2',     'superadmin/index.php',             6, 1),
('sa_companies',   'Companies',          NULL, 'bi-building',         'superadmin/companies.php',         7, 1),
('sa_signups',     'Signups',            NULL, 'bi-person-plus-fill', 'superadmin/signups.php',           8, 1),
('sa_pricing',     'Pricing Tiers',      NULL, 'bi-tags-fill',        'superadmin/pricing_tiers.php',     9, 1),
('sa_discounts',   'Discounts',          NULL, 'bi-percent',          'superadmin/discounts.php',        10, 1);

-- Default role_menus for Admin (role_id=2): all menus with full access
INSERT IGNORE INTO `role_menus` (`role_id`,`menu_id`,`can_view`,`can_add`,`can_edit`,`can_delete`,`can_export`) VALUES
(2,1,1,0,0,0,0),(2,2,1,1,1,1,1),(2,3,1,0,0,0,1),(2,4,1,1,1,1,0),(2,5,1,1,1,1,0);

-- Default role_menus for Dispatcher (role_id=3): shipments full + reports view
INSERT IGNORE INTO `role_menus` (`role_id`,`menu_id`,`can_view`,`can_add`,`can_edit`,`can_delete`,`can_export`) VALUES
(3,1,1,0,0,0,0),(3,2,1,1,1,0,0),(3,3,1,0,0,0,1);

-- Default role_menus for Viewer (role_id=4): view only
INSERT IGNORE INTO `role_menus` (`role_id`,`menu_id`,`can_view`,`can_add`,`can_edit`,`can_delete`,`can_export`) VALUES
(4,1,1,0,0,0,0),(4,2,1,0,0,0,0),(4,3,1,0,0,0,0);

-- Default role_menus for Client (role_id=5): view + export
INSERT IGNORE INTO `role_menus` (`role_id`,`menu_id`,`can_view`,`can_add`,`can_edit`,`can_delete`,`can_export`) VALUES
(5,1,1,0,0,0,0),(5,2,1,0,0,0,1),(5,3,1,0,0,0,1);

-- Super admin user  (password set by _seed_admin.php via start.bat)
-- Run start.bat – it calls _seed_admin.php automatically.

-- ============================================================
-- SAFE MIGRATIONS  (idempotent – run on every start)
-- ============================================================

-- Add suspension_reason to companies (for when SA inactivates a company)
ALTER TABLE `companies`
  ADD COLUMN IF NOT EXISTS `suspension_reason` TEXT DEFAULT NULL AFTER `notes`;

-- Add is_seen to signups (for SA notification bell)
ALTER TABLE `signups`
  ADD COLUMN IF NOT EXISTS `is_seen`             TINYINT(1)   NOT NULL DEFAULT 0      AFTER `created_at`,
  ADD COLUMN IF NOT EXISTS `selected_plan_id`    INT          DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `payment_type`        ENUM('trial','paid') NOT NULL DEFAULT 'trial',
  ADD COLUMN IF NOT EXISTS `payment_status`      ENUM('pending','completed','failed') NOT NULL DEFAULT 'pending',
  ADD COLUMN IF NOT EXISTS `payment_intent_id`   VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `payment_amount`      DECIMAL(10,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `email_sent_at`       DATETIME     DEFAULT NULL;

-- Update SA menu names and icons
UPDATE `menus` SET `name`='Dashboard',              `icon`='bi-speedometer2'    WHERE `menu_key`='sa_dashboard';
UPDATE `menus` SET `name`='Subscription Requests',  `icon`='bi-bell-fill'       WHERE `menu_key`='sa_signups';
UPDATE `menus` SET `name`='Packages',               `icon`='bi-tags-fill'       WHERE `menu_key`='sa_pricing';
UPDATE `menus` SET `name`='Discount Tokens',        `icon`='bi-percent'         WHERE `menu_key`='sa_discounts';
UPDATE `menus` SET `name`='Companies',              `icon`='bi-building-fill'   WHERE `menu_key`='sa_companies';
