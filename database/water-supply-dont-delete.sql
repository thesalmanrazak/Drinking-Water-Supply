-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3307
-- Generation Time: Dec 16, 2026 at 08:36 AM
-- Server version: 11.4.9-MariaDB
-- PHP Version: 8.3.28

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `water-supply`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

DROP TABLE IF EXISTS `activity_logs`;
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED DEFAULT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_activity_supplier` (`supplier_id`),
  KEY `idx_activity_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `addresses`
--

DROP TABLE IF EXISTS `addresses`;
CREATE TABLE IF NOT EXISTS `addresses` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id` bigint(20) UNSIGNED NOT NULL,
  `title` varchar(80) DEFAULT 'Home',
  `address` text NOT NULL,
  `city` varchar(100) DEFAULT NULL,
  `area` varchar(100) DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `is_default` tinyint(1) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `customer_id` (`customer_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `addresses`
--

INSERT INTO `addresses` (`id`, `customer_id`, `title`, `address`, `city`, `area`, `latitude`, `longitude`, `is_default`, `created_at`) VALUES
(1, 1, 'Home', 'Flat no 4.2, 3C, Street 2', 'Karachi', 'Badar Commercial', NULL, NULL, 0, '2026-12-16 06:14:45'),
(2, 1, 'Shop', 'Shop No.1, Street 10', 'Karachi', 'Badar Commercial', NULL, NULL, 0, '2026-12-16 06:15:18');

-- --------------------------------------------------------

--
-- Table structure for table `app_settings`
--

DROP TABLE IF EXISTS `app_settings`;
CREATE TABLE IF NOT EXISTS `app_settings` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED DEFAULT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_setting` (`supplier_id`,`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `customers`
--

DROP TABLE IF EXISTS `customers`;
CREATE TABLE IF NOT EXISTS `customers` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `customer_code` varchar(40) DEFAULT NULL,
  `credit_allowed` tinyint(1) DEFAULT 1,
  `notes` text DEFAULT NULL,
  `approved_by` bigint(20) UNSIGNED DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_customer_user` (`user_id`),
  UNIQUE KEY `unique_customer_code` (`supplier_id`,`customer_code`),
  KEY `approved_by` (`approved_by`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `customers`
--

INSERT INTO `customers` (`id`, `supplier_id`, `user_id`, `customer_code`, `credit_allowed`, `notes`, `approved_by`, `approved_at`, `created_at`) VALUES
(1, 1, 4, 'CUS-00004', 1, NULL, 2, '2026-12-16 10:53:07', '2026-12-16 05:52:09');

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

DROP TABLE IF EXISTS `orders`;
CREATE TABLE IF NOT EXISTS `orders` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED NOT NULL,
  `customer_id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `rider_id` bigint(20) UNSIGNED DEFAULT NULL,
  `assigned_at` datetime DEFAULT NULL,
  `order_number` varchar(40) NOT NULL,
  `address_id` bigint(20) UNSIGNED DEFAULT NULL,
  `delivery_address` text NOT NULL,
  `subtotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `bottle_deposit` decimal(12,2) NOT NULL DEFAULT 0.00,
  `delivery_fee` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` varchar(30) NOT NULL,
  `payment_status` enum('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  `order_status` enum('pending','confirmed','assigned','out_for_delivery','delivered','cancelled') NOT NULL DEFAULT 'pending',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_number` (`order_number`),
  KEY `idx_customer_orders` (`customer_id`,`created_at`),
  KEY `idx_supplier_orders` (`supplier_id`,`order_status`),
  KEY `idx_orders_rider_status` (`rider_id`,`order_status`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`id`, `supplier_id`, `customer_id`, `user_id`, `rider_id`, `assigned_at`, `order_number`, `address_id`, `delivery_address`, `subtotal`, `bottle_deposit`, `delivery_fee`, `total`, `payment_method`, `payment_status`, `order_status`, `notes`, `created_at`, `updated_at`) VALUES
(1, 1, 1, 4, 3, '2026-12-16 11:56:19', 'WS-20261216-531912', 1, 'Home - Flat no 4.2, 3C, Street 2, Badar Commercial, Karachi', 850.00, 0.00, 0.00, 850.00, 'easypaisa', 'pending', 'delivered', 'Time per daydo', '2026-12-16 06:16:11', '2026-12-16 07:08:29'),
(2, 1, 1, 4, 3, '2026-12-16 12:35:41', 'WS-20261216-22129F', 2, 'Shop - Shop No.1, Street 10, Badar Commercial, Karachi', 300.00, 100.00, 0.00, 400.00, 'cash', 'pending', 'out_for_delivery', 'cash on delivery at shop, 2bottle 1 empty', '2026-12-16 07:35:24', '2026-12-16 07:36:51'),
(3, 1, 1, 4, 3, '2026-12-16 13:09:44', 'WS-20261216-5AE93D', 1, 'Home - Flat no 4.2, 3C, Street 2, Badar Commercial, Karachi', 900.00, 300.00, 0.00, 1200.00, 'cash', 'pending', 'out_for_delivery', 'dasdfds', '2026-12-16 08:09:32', '2026-12-16 08:10:46'),
(4, 1, 1, 4, 3, '2026-12-16 13:27:36', 'WS-20261216-B74FE2', 1, 'Home - Flat no 4.2, 3C, Street 2, Badar Commercial, Karachi', 400.00, 250.00, 0.00, 650.00, 'cash', 'paid', 'delivered', '2 19ltr, 1 11ltr', '2026-12-16 08:26:42', '2026-12-16 08:32:00');

-- --------------------------------------------------------

--
-- Table structure for table `order_items`
--

DROP TABLE IF EXISTS `order_items`;
CREATE TABLE IF NOT EXISTS `order_items` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) UNSIGNED NOT NULL,
  `product_id` bigint(20) UNSIGNED NOT NULL,
  `product_name` varchar(150) NOT NULL,
  `size_liters` decimal(8,2) NOT NULL DEFAULT 0.00,
  `quantity` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `empty_bottles_returned` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `unit_price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `bottle_deposit` decimal(12,2) NOT NULL DEFAULT 0.00,
  `line_total` decimal(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_order_items_order` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `order_items`
--

INSERT INTO `order_items` (`id`, `order_id`, `product_id`, `product_name`, `size_liters`, `quantity`, `empty_bottles_returned`, `unit_price`, `bottle_deposit`, `line_total`) VALUES
(1, 1, 2, '19 Liter Water Bottle', 19.00, 5, 2, 150.00, 100.00, 750.00),
(2, 1, 1, '11 Liter Water Bottle', 11.00, 1, 1, 100.00, 50.00, 100.00),
(3, 2, 2, '19 Liter Water Bottle', 19.00, 2, 1, 150.00, 100.00, 300.00),
(4, 3, 2, '19 Liter Water Bottle', 19.00, 6, 3, 150.00, 100.00, 900.00),
(5, 4, 2, '19 Liter Water Bottle', 19.00, 2, 0, 150.00, 100.00, 300.00),
(6, 4, 1, '11 Liter Water Bottle', 11.00, 1, 0, 100.00, 50.00, 100.00);

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

DROP TABLE IF EXISTS `payments`;
CREATE TABLE IF NOT EXISTS `payments` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED NOT NULL,
  `customer_id` bigint(20) UNSIGNED NOT NULL,
  `order_id` bigint(20) UNSIGNED NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` varchar(30) NOT NULL,
  `reference_no` varchar(100) DEFAULT NULL,
  `status` enum('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `paid_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_customer_payments` (`customer_id`,`created_at`),
  KEY `idx_payment_order` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`id`, `supplier_id`, `customer_id`, `order_id`, `amount`, `payment_method`, `reference_no`, `status`, `paid_at`, `created_at`) VALUES
(1, 1, 1, 1, 850.00, 'easypaisa', NULL, 'pending', NULL, '2026-12-16 06:16:11'),
(2, 1, 1, 2, 400.00, 'cash', NULL, 'pending', NULL, '2026-12-16 07:35:24'),
(3, 1, 1, 3, 1200.00, 'cash', NULL, 'pending', NULL, '2026-12-16 08:09:32'),
(4, 1, 1, 4, 650.00, 'cash', NULL, 'verified', '2026-12-16 13:32:00', '2026-12-16 08:26:42');

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

DROP TABLE IF EXISTS `products`;
CREATE TABLE IF NOT EXISTS `products` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `size_liters` decimal(8,2) NOT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `bottle_deposit` decimal(12,2) NOT NULL DEFAULT 0.00,
  `is_active` tinyint(1) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_product_size` (`supplier_id`,`size_liters`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `supplier_id`, `name`, `size_liters`, `price`, `bottle_deposit`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 1, '11 Liter Water Bottle', 11.00, 100.00, 50.00, 1, '2026-12-16 06:05:56', '2026-12-16 06:05:56'),
(2, 1, '19 Liter Water Bottle', 19.00, 150.00, 100.00, 1, '2026-12-16 06:05:56', '2026-12-16 06:05:56'),
(3, 1, '30 Liter Water Bottle', 30.00, 200.00, 150.00, 1, '2026-12-16 08:20:57', '2026-12-16 08:20:57');

-- --------------------------------------------------------

--
-- Table structure for table `rider_cash_collections`
--

DROP TABLE IF EXISTS `rider_cash_collections`;
CREATE TABLE IF NOT EXISTS `rider_cash_collections` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED NOT NULL,
  `rider_id` bigint(20) UNSIGNED NOT NULL,
  `order_id` bigint(20) UNSIGNED NOT NULL,
  `payment_id` bigint(20) UNSIGNED NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `collected_at` datetime NOT NULL,
  `handover_id` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_cash_order` (`order_id`),
  UNIQUE KEY `unique_cash_payment` (`payment_id`),
  KEY `idx_rider_collections` (`rider_id`,`supplier_id`),
  KEY `idx_cash_handover` (`handover_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rider_cash_handovers`
--

DROP TABLE IF EXISTS `rider_cash_handovers`;
CREATE TABLE IF NOT EXISTS `rider_cash_handovers` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED NOT NULL,
  `rider_id` bigint(20) UNSIGNED NOT NULL,
  `handover_number` varchar(40) NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` enum('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `notes` text DEFAULT NULL,
  `handed_over_at` datetime NOT NULL,
  `verified_by` bigint(20) UNSIGNED DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `handover_number` (`handover_number`),
  KEY `idx_handover_rider` (`rider_id`,`supplier_id`),
  KEY `idx_handover_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rider_cash_handover_items`
--

DROP TABLE IF EXISTS `rider_cash_handover_items`;
CREATE TABLE IF NOT EXISTS `rider_cash_handover_items` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `handover_id` bigint(20) UNSIGNED NOT NULL,
  `collection_id` bigint(20) UNSIGNED NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_handover_collection` (`collection_id`),
  KEY `idx_handover_items` (`handover_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rider_inventory`
--

DROP TABLE IF EXISTS `rider_inventory`;
CREATE TABLE IF NOT EXISTS `rider_inventory` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED NOT NULL,
  `rider_id` bigint(20) UNSIGNED NOT NULL,
  `product_id` bigint(20) UNSIGNED NOT NULL,
  `full_bottles` int(11) NOT NULL DEFAULT 0,
  `empty_bottles` int(11) NOT NULL DEFAULT 0,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_rider_product` (`supplier_id`,`rider_id`,`product_id`),
  KEY `idx_rider_inventory` (`rider_id`,`supplier_id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `rider_inventory`
--

INSERT INTO `rider_inventory` (`id`, `supplier_id`, `rider_id`, `product_id`, `full_bottles`, `empty_bottles`, `updated_at`) VALUES
(1, 1, 3, 2, 4, 0, '2026-12-16 08:32:00'),
(3, 1, 3, 1, 0, 0, '2026-12-16 08:32:00');

-- --------------------------------------------------------

--
-- Table structure for table `stock_movements`
--

DROP TABLE IF EXISTS `stock_movements`;
CREATE TABLE IF NOT EXISTS `stock_movements` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED NOT NULL,
  `product_id` bigint(20) UNSIGNED NOT NULL,
  `movement_type` enum('opening','issue_to_rider','delivery','return_to_supplier','adjustment') NOT NULL,
  `rider_id` bigint(20) UNSIGNED DEFAULT NULL,
  `order_id` bigint(20) UNSIGNED DEFAULT NULL,
  `from_location` enum('supplier','rider') DEFAULT NULL,
  `to_location` enum('supplier','rider') DEFAULT NULL,
  `full_quantity` int(11) NOT NULL DEFAULT 0,
  `empty_quantity` int(11) NOT NULL DEFAULT 0,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_stock_supplier` (`supplier_id`,`created_at`),
  KEY `idx_stock_rider` (`rider_id`,`created_at`),
  KEY `idx_stock_order` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `stock_movements`
--

INSERT INTO `stock_movements` (`id`, `supplier_id`, `product_id`, `movement_type`, `rider_id`, `order_id`, `from_location`, `to_location`, `full_quantity`, `empty_quantity`, `notes`, `created_by`, `created_at`) VALUES
(1, 1, 1, 'opening', NULL, NULL, NULL, 'supplier', 10, 10, 'Initial supplier stock', 2, '2026-12-16 07:29:08'),
(2, 1, 2, 'opening', NULL, NULL, NULL, 'supplier', 6, 6, 'Initial supplier stock', 2, '2026-12-16 07:29:18'),
(3, 1, 2, 'issue_to_rider', 3, NULL, 'supplier', 'rider', 5, 0, 'Full bottles issued to rider', 2, '2026-12-16 07:54:48'),
(4, 1, 1, 'adjustment', NULL, NULL, 'supplier', 'supplier', 50, 50, 'TEST SEED TOP-UP 2026-12-16', NULL, '2026-12-16 08:20:57'),
(5, 1, 2, 'adjustment', NULL, NULL, 'supplier', 'supplier', 50, 50, 'TEST SEED TOP-UP 2026-12-16', NULL, '2026-12-16 08:20:57'),
(6, 1, 3, 'adjustment', NULL, NULL, 'supplier', 'supplier', 100, 100, 'TEST SEED TOP-UP 2026-12-16', NULL, '2026-12-16 08:20:57'),
(7, 1, 3, 'opening', NULL, NULL, NULL, 'supplier', 0, 0, 'Test data baseline; quantities added by test adjustment', NULL, '2026-12-16 08:20:58'),
(8, 1, 2, 'issue_to_rider', 3, NULL, 'supplier', 'rider', 1, 0, 'Full bottles issued to rider', 2, '2026-12-16 08:24:47'),
(10, 1, 1, 'issue_to_rider', 3, NULL, 'supplier', 'rider', 1, 0, 'Full bottles issued to rider', 2, '2026-12-16 08:31:41'),
(11, 1, 2, 'delivery', 3, 4, 'rider', 'rider', -2, 0, 'Delivered through order WS-20261216-B74FE2', 3, '2026-12-16 08:32:00'),
(12, 1, 1, 'delivery', 3, 4, 'rider', 'rider', -1, 0, 'Delivered through order WS-20261216-B74FE2', 3, '2026-12-16 08:32:00');

-- --------------------------------------------------------

--
-- Table structure for table `suppliers`
--

DROP TABLE IF EXISTS `suppliers`;
CREATE TABLE IF NOT EXISTS `suppliers` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_name` varchar(150) NOT NULL,
  `owner_name` varchar(150) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `status` enum('active','suspended') DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `suppliers`
--

INSERT INTO `suppliers` (`id`, `business_name`, `owner_name`, `phone`, `email`, `address`, `logo`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Water Wala', 'Ahmed Bhai', '+923000000000', 'ahmed.bhai@gmail.com', NULL, NULL, 'active', '2026-12-16 05:41:03', '2026-12-16 05:41:03');

-- --------------------------------------------------------

--
-- Table structure for table `supplier_inventory`
--

DROP TABLE IF EXISTS `supplier_inventory`;
CREATE TABLE IF NOT EXISTS `supplier_inventory` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED NOT NULL,
  `product_id` bigint(20) UNSIGNED NOT NULL,
  `full_bottles` int(11) NOT NULL DEFAULT 0,
  `empty_bottles` int(11) NOT NULL DEFAULT 0,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_supplier_product` (`supplier_id`,`product_id`),
  KEY `idx_supplier_inventory` (`supplier_id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `supplier_inventory`
--

INSERT INTO `supplier_inventory` (`id`, `supplier_id`, `product_id`, `full_bottles`, `empty_bottles`, `updated_at`) VALUES
(1, 1, 1, 59, 60, '2026-12-16 08:31:41'),
(2, 1, 2, 50, 56, '2026-12-16 08:24:47'),
(3, 1, 3, 100, 100, '2026-12-16 08:20:57');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
CREATE TABLE IF NOT EXISTS `users` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `phone` varchar(30) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('customer','owner','rider','master_admin') NOT NULL DEFAULT 'customer',
  `status` enum('pending','active','rejected','suspended') NOT NULL DEFAULT 'pending',
  `profile_image` varchar(255) DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_phone` (`phone`),
  UNIQUE KEY `unique_email` (`email`),
  KEY `idx_supplier_role` (`supplier_id`,`role`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `supplier_id`, `name`, `email`, `phone`, `password`, `role`, `status`, `profile_image`, `last_login`, `created_at`, `updated_at`) VALUES
(1, NULL, 'Salman Razak', 'razak.salman@gmail.com', '+923002253790', '$2y$10$PbFLHesa8YSNErwzPhdpkunk3K72hC5wGiuxEacP9CChwlfQ7sHru', 'master_admin', 'active', NULL, NULL, '2026-12-16 05:38:39', '2026-12-16 05:38:39'),
(2, 1, 'Ahmed Bhai', 'ahmed.bhai@gmail.com', '+923000000000', '$2y$10$I/kDYXt8rULjDetQdHXyz.T9x/Q9ykmUCHlGPENUET.22E/0dEaoO', 'owner', 'active', NULL, '2026-12-16 11:13:40', '2026-12-16 05:41:03', '2026-12-16 06:13:40'),
(3, 1, 'Mangsi', NULL, '+923001111111', '$2y$10$av0t0IZuSTqZvnOkkHWgEugWXlrZeW0ZEoEHxSpjCgiMGcXnqK9tm', 'rider', 'active', NULL, '2026-12-16 12:02:31', '2026-12-16 05:50:54', '2026-12-16 07:02:31'),
(4, 1, 'Abdul Muhaymin', 'muhaymin.abdul@gmail.com', '+923002222222', '$2y$10$nKa7k241nX6nRFYhM9tJoOy7jeGbVq3GVccS4YZNDBnFN/oHJDD3q', 'customer', 'active', NULL, '2026-12-16 11:06:40', '2026-12-16 05:52:09', '2026-12-16 06:06:40'),
(5, 1, 'Test Rider 01', NULL, '+923005555555', '$2y$12$FWrgQWFzRNQ5DbhyipZY2.rmj33fv94A1gsR4zINAEkAA2gWzoVc6', 'rider', 'active', NULL, NULL, '2026-12-16 08:20:57', '2026-12-16 08:20:57'),
(6, 1, 'Test Rider 02', NULL, '+923006666666', '$2y$12$FWrgQWFzRNQ5DbhyipZY2.rmj33fv94A1gsR4zINAEkAA2gWzoVc6', 'rider', 'active', NULL, NULL, '2026-12-16 08:20:57', '2026-12-16 08:20:57'),
(7, 1, 'Test Rider 03', NULL, '+923007777777', '$2y$12$FWrgQWFzRNQ5DbhyipZY2.rmj33fv94A1gsR4zINAEkAA2gWzoVc6', 'rider', 'active', NULL, NULL, '2026-12-16 08:20:57', '2026-12-16 08:20:57'),
(8, 1, 'Test Rider 04', NULL, '+923008888888', '$2y$12$FWrgQWFzRNQ5DbhyipZY2.rmj33fv94A1gsR4zINAEkAA2gWzoVc6', 'rider', 'active', NULL, NULL, '2026-12-16 08:20:57', '2026-12-16 08:20:57'),
(9, 1, 'Test Rider 05', NULL, '+923009999999', '$2y$12$FWrgQWFzRNQ5DbhyipZY2.rmj33fv94A1gsR4zINAEkAA2gWzoVc6', 'rider', 'active', NULL, NULL, '2026-12-16 08:20:57', '2026-12-16 08:20:57'),
(10, 1, 'Test Rider 06', NULL, '+923001010101', '$2y$12$FWrgQWFzRNQ5DbhyipZY2.rmj33fv94A1gsR4zINAEkAA2gWzoVc6', 'rider', 'active', NULL, NULL, '2026-12-16 08:20:57', '2026-12-16 08:20:57');

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `activity_logs_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`),
  ADD CONSTRAINT `activity_logs_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `addresses`
--
ALTER TABLE `addresses`
  ADD CONSTRAINT `addresses_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `app_settings`
--
ALTER TABLE `app_settings`
  ADD CONSTRAINT `app_settings_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`);

--
-- Constraints for table `customers`
--
ALTER TABLE `customers`
  ADD CONSTRAINT `customers_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`),
  ADD CONSTRAINT `customers_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `customers_ibfk_3` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `products`
--
ALTER TABLE `products`
  ADD CONSTRAINT `products_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`);

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
