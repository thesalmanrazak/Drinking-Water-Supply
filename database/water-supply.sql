-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3307
-- Generation Time: Dec 16, 2026 at 01:33 PM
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
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `addresses`
--

INSERT INTO `addresses` (`id`, `customer_id`, `title`, `address`, `city`, `area`, `latitude`, `longitude`, `is_default`, `created_at`) VALUES
(3, 2, 'Badar Comm. Street 8', 'Badar Comm. Street 8', 'Karachi', 'Badar Commercial', NULL, NULL, 0, '2026-12-16 09:03:09');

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
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `customers`
--

INSERT INTO `customers` (`id`, `supplier_id`, `user_id`, `customer_code`, `credit_allowed`, `notes`, `approved_by`, `approved_at`, `created_at`) VALUES
(2, 2, 13, 'CUS-00013', 1, NULL, 12, '2026-12-16 14:01:41', '2026-12-16 08:52:57');

-- --------------------------------------------------------

--
-- Table structure for table `customer_account_transactions`
--

DROP TABLE IF EXISTS `customer_account_transactions`;
CREATE TABLE IF NOT EXISTS `customer_account_transactions` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED NOT NULL,
  `customer_id` bigint(20) UNSIGNED NOT NULL,
  `order_id` bigint(20) UNSIGNED DEFAULT NULL,
  `entry_type` enum('charge','payment','credit_adjustment','debit_adjustment') NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` varchar(30) DEFAULT NULL,
  `reference_no` varchar(100) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `received_by` bigint(20) UNSIGNED DEFAULT NULL,
  `transaction_key` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_account_transaction_key` (`transaction_key`),
  KEY `idx_account_customer_date` (`supplier_id`,`customer_id`,`created_at`),
  KEY `idx_account_order` (`order_id`),
  KEY `idx_account_type` (`entry_type`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `customer_account_transactions`
--

INSERT INTO `customer_account_transactions` (`id`, `supplier_id`, `customer_id`, `order_id`, `entry_type`, `amount`, `payment_method`, `reference_no`, `notes`, `received_by`, `transaction_key`, `created_at`) VALUES
(1, 2, 2, 5, 'charge', 1300.00, NULL, NULL, 'Opening balance from order WS-20261216-51A139', NULL, 'order:5', '2026-12-16 09:21:16'),
(2, 2, 2, 6, 'charge', 300.00, NULL, NULL, 'Opening balance from order WS-20261216-5520EC', NULL, 'order:6', '2026-12-16 09:56:27'),
(3, 2, 2, 7, 'charge', 950.00, NULL, NULL, 'Opening balance from order WS-20261216-73A4D7', NULL, 'order:7', '2026-12-16 10:16:55'),
(4, 2, 2, 5, 'payment', 1300.00, 'cash', NULL, 'Opening balance payment backfill', NULL, 'payment:5', '2026-12-16 09:34:40'),
(5, 2, 2, 6, 'payment', 300.00, 'cash', NULL, 'Opening balance payment backfill', NULL, 'payment:6', '2026-12-16 09:58:56'),
(6, 2, 2, 7, 'payment', 950.00, 'cash', NULL, 'Opening balance payment backfill', NULL, 'payment:7', '2026-12-16 11:01:18'),
(7, 2, 2, 8, 'charge', 150.00, NULL, NULL, 'Delivered order WS-20261216-37BFC4', NULL, 'order:8', '2026-12-16 11:59:41'),
(8, 2, 2, 8, 'payment', 50.00, 'cash', NULL, 'First partial payment', 12, NULL, '2026-12-16 12:02:18'),
(9, 2, 2, 8, 'payment', 100.00, 'cash', NULL, 'Final payment', 12, NULL, '2026-12-16 12:03:22');

-- --------------------------------------------------------

--
-- Table structure for table `customer_bottle_transactions`
--

DROP TABLE IF EXISTS `customer_bottle_transactions`;
CREATE TABLE IF NOT EXISTS `customer_bottle_transactions` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED NOT NULL,
  `customer_id` bigint(20) UNSIGNED NOT NULL,
  `product_id` bigint(20) UNSIGNED NOT NULL,
  `order_id` bigint(20) UNSIGNED DEFAULT NULL,
  `order_item_id` bigint(20) UNSIGNED DEFAULT NULL,
  `rider_id` bigint(20) UNSIGNED DEFAULT NULL,
  `delivered_quantity` int(11) NOT NULL DEFAULT 0,
  `empty_returned` int(11) NOT NULL DEFAULT 0,
  `balance_change` int(11) NOT NULL DEFAULT 0,
  `notes` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_customer_order_item` (`order_item_id`),
  KEY `idx_customer_bottle_balance` (`customer_id`,`product_id`),
  KEY `idx_customer_bottle_supplier` (`supplier_id`,`customer_id`),
  KEY `idx_customer_bottle_order` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `customer_bottle_transactions`
--

INSERT INTO `customer_bottle_transactions` (`id`, `supplier_id`, `customer_id`, `product_id`, `order_id`, `order_item_id`, `rider_id`, `delivered_quantity`, `empty_returned`, `balance_change`, `notes`, `created_at`) VALUES
(1, 2, 2, 4, 5, 7, 14, 2, 0, 2, 'Historical delivery backfill: WS-20261216-51A139', '2026-12-16 09:34:40'),
(2, 2, 2, 4, 6, 8, 14, 2, 0, 2, 'Delivery recorded through order WS-20261216-5520EC', '2026-12-16 09:58:56'),
(3, 2, 2, 4, 7, 9, 14, 3, 2, 1, 'Delivery recorded through order WS-20261216-73A4D7', '2026-12-16 11:01:18'),
(4, 2, 2, 4, NULL, NULL, 14, 0, 2, -2, 'collection of 3 bottles from customer which was due', '2026-12-16 11:05:41'),
(5, 2, 2, 4, 8, 10, 14, 1, 0, 1, 'Delivery recorded through order WS-20261216-37BFC4', '2026-12-16 11:59:41');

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
  `payment_status` enum('pending','partial','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  `order_status` enum('pending','confirmed','assigned','out_for_delivery','delivered','cancelled') NOT NULL DEFAULT 'pending',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_number` (`order_number`),
  KEY `idx_customer_orders` (`customer_id`,`created_at`),
  KEY `idx_supplier_orders` (`supplier_id`,`order_status`),
  KEY `idx_orders_rider_status` (`rider_id`,`order_status`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`id`, `supplier_id`, `customer_id`, `user_id`, `rider_id`, `assigned_at`, `order_number`, `address_id`, `delivery_address`, `subtotal`, `bottle_deposit`, `delivery_fee`, `total`, `payment_method`, `payment_status`, `order_status`, `notes`, `created_at`, `updated_at`) VALUES
(5, 2, 2, 13, 14, '2026-12-16 14:26:38', 'WS-20261216-51A139', 3, 'Badar Comm. Street 8 - Badar Comm. Street 8, Badar Commercial, Karachi', 300.00, 1000.00, 0.00, 1300.00, 'cash', 'paid', 'delivered', 'first order by Abdul Muhayming 2 bottles of 11ltr', '2026-12-16 09:21:16', '2026-12-16 09:34:40'),
(6, 2, 2, 13, 14, '2026-12-16 14:57:58', 'WS-20261216-5520EC', 3, 'Badar Comm. Street 8 - Badar Comm. Street 8, Badar Commercial, Karachi', 300.00, 0.00, 0.00, 300.00, 'cash', 'paid', 'delivered', '', '2026-12-16 09:56:27', '2026-12-16 09:58:56'),
(7, 2, 2, 13, 14, '2026-12-16 15:56:22', 'WS-20261216-73A4D7', 3, 'Badar Comm. Street 8 - Badar Comm. Street 8, Badar Commercial, Karachi', 450.00, 500.00, 0.00, 950.00, 'cash', 'paid', 'delivered', 'checking return empty bottles', '2026-12-16 10:16:55', '2026-12-16 11:01:18'),
(8, 2, 2, 13, 14, '2026-12-16 16:57:05', 'WS-20261216-37BFC4', 3, 'Badar Comm. Street 8 - Badar Comm. Street 8, Badar Commercial, Karachi', 150.00, 0.00, 0.00, 150.00, 'cash', 'paid', 'delivered', '', '2026-12-16 11:55:46', '2026-12-16 12:03:22');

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
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `order_items`
--

INSERT INTO `order_items` (`id`, `order_id`, `product_id`, `product_name`, `size_liters`, `quantity`, `empty_bottles_returned`, `unit_price`, `bottle_deposit`, `line_total`) VALUES
(7, 5, 4, '11 Liter Water Bottle', 11.00, 2, 0, 150.00, 500.00, 300.00),
(8, 6, 4, '11 Liter Water Bottle', 11.00, 2, 0, 150.00, 500.00, 300.00),
(9, 7, 4, '11 Liter Water Bottle', 11.00, 3, 2, 150.00, 500.00, 450.00),
(10, 8, 4, '11 Liter Water Bottle', 11.00, 1, 0, 150.00, 500.00, 150.00);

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
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`id`, `supplier_id`, `customer_id`, `order_id`, `amount`, `payment_method`, `reference_no`, `status`, `paid_at`, `created_at`) VALUES
(5, 2, 2, 5, 1300.00, 'cash', NULL, 'verified', '2026-12-16 14:34:40', '2026-12-16 09:21:16'),
(6, 2, 2, 6, 300.00, 'cash', NULL, 'verified', '2026-12-16 14:58:56', '2026-12-16 09:56:27'),
(7, 2, 2, 7, 950.00, 'cash', NULL, 'verified', '2026-12-16 16:01:18', '2026-12-16 10:16:55'),
(9, 2, 2, 8, 50.00, 'cash', NULL, 'verified', '2026-12-16 17:02:18', '2026-12-16 12:02:18'),
(10, 2, 2, 8, 100.00, 'cash', NULL, 'verified', '2026-12-16 17:03:22', '2026-12-16 12:03:22');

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
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `supplier_id`, `name`, `size_liters`, `price`, `bottle_deposit`, `is_active`, `created_at`, `updated_at`) VALUES
(4, 2, '11 Liter Water Bottle', 11.00, 150.00, 500.00, 1, '2026-12-16 09:05:16', '2026-12-16 09:05:16'),
(5, 2, '19 Liter Water Bottle', 19.00, 200.00, 500.00, 1, '2026-12-16 09:05:42', '2026-12-16 09:05:42'),
(6, 2, '30 Liter Water Bottle', 30.00, 300.00, 600.00, 1, '2026-12-16 09:06:14', '2026-12-16 09:06:14'),
(7, 2, '50 Liter Water Bottle', 50.00, 700.00, 700.00, 1, '2026-12-16 09:06:32', '2026-12-16 09:06:32');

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
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `rider_inventory`
--

INSERT INTO `rider_inventory` (`id`, `supplier_id`, `rider_id`, `product_id`, `full_bottles`, `empty_bottles`, `updated_at`) VALUES
(4, 2, 14, 4, 0, 0, '2026-12-16 11:59:41');

-- --------------------------------------------------------

--
-- Table structure for table `stock_movements`
--

DROP TABLE IF EXISTS `stock_movements`;
CREATE TABLE IF NOT EXISTS `stock_movements` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint(20) UNSIGNED NOT NULL,
  `product_id` bigint(20) UNSIGNED NOT NULL,
  `movement_type` enum('opening','issue_to_rider','delivery','customer_return','return_to_supplier','adjustment') NOT NULL,
  `rider_id` bigint(20) UNSIGNED DEFAULT NULL,
  `order_id` bigint(20) UNSIGNED DEFAULT NULL,
  `from_location` enum('supplier','rider','customer') DEFAULT NULL,
  `to_location` enum('supplier','rider','customer') DEFAULT NULL,
  `full_quantity` int(11) NOT NULL DEFAULT 0,
  `empty_quantity` int(11) NOT NULL DEFAULT 0,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_stock_supplier` (`supplier_id`,`created_at`),
  KEY `idx_stock_rider` (`rider_id`,`created_at`),
  KEY `idx_stock_order` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=27 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `stock_movements`
--

INSERT INTO `stock_movements` (`id`, `supplier_id`, `product_id`, `movement_type`, `rider_id`, `order_id`, `from_location`, `to_location`, `full_quantity`, `empty_quantity`, `notes`, `created_by`, `created_at`) VALUES
(13, 2, 4, 'opening', NULL, NULL, NULL, 'supplier', 10, 10, 'Initial supplier stock', 12, '2026-12-16 09:08:14'),
(14, 2, 5, 'opening', NULL, NULL, NULL, 'supplier', 10, 10, 'Initial supplier stock', 12, '2026-12-16 09:08:19'),
(15, 2, 6, 'opening', NULL, NULL, NULL, 'supplier', 10, 10, 'Initial supplier stock', 12, '2026-12-16 09:08:23'),
(16, 2, 7, 'opening', NULL, NULL, NULL, 'supplier', 10, 10, 'Initial supplier stock', 12, '2026-12-16 09:08:27'),
(17, 2, 4, 'issue_to_rider', 14, NULL, 'supplier', 'rider', 2, 0, 'Full bottles issued to rider', 12, '2026-12-16 09:27:43'),
(18, 2, 4, 'delivery', 14, 5, 'rider', 'rider', -2, 0, 'Delivered through order WS-20261216-51A139', 14, '2026-12-16 09:34:40'),
(19, 2, 4, 'issue_to_rider', 14, NULL, 'supplier', 'rider', 2, 0, 'Full bottles issued to rider', 12, '2026-12-16 09:58:09'),
(20, 2, 4, 'delivery', 14, 6, 'rider', 'rider', -2, 0, 'Delivered through order WS-20261216-5520EC', 14, '2026-12-16 09:58:56'),
(21, 2, 4, 'issue_to_rider', 14, NULL, 'supplier', 'rider', 3, 0, 'Full bottles issued to rider', 12, '2026-12-16 11:01:12'),
(22, 2, 4, 'delivery', 14, 7, 'rider', 'rider', -3, 2, 'Delivered through order WS-20261216-73A4D7', 14, '2026-12-16 11:01:18'),
(23, 2, 4, 'customer_return', 14, NULL, 'customer', 'rider', 0, 2, 'Collected from Abdul Muhaymin — collection of 3 bottles from customer which was due', 14, '2026-12-16 11:05:41'),
(24, 2, 4, 'return_to_supplier', 14, NULL, 'rider', 'supplier', 0, 4, 'Empty bottles received from rider', 12, '2026-12-16 11:10:13'),
(25, 2, 4, 'issue_to_rider', 14, NULL, 'supplier', 'rider', 1, 0, 'Full bottles issued to rider', 12, '2026-12-16 11:54:18'),
(26, 2, 4, 'delivery', 14, 8, 'rider', 'rider', -1, 0, 'Delivered through order WS-20261216-37BFC4', 14, '2026-12-16 11:59:41');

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
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `suppliers`
--

INSERT INTO `suppliers` (`id`, `business_name`, `owner_name`, `phone`, `email`, `address`, `logo`, `status`, `created_at`, `updated_at`) VALUES
(2, 'Ahmed Water Wala', 'Ahmed Bhai', '+923000000000', 'ahmed.bhai@gmail.com', NULL, NULL, 'active', '2026-12-16 08:48:40', '2026-12-16 08:48:40');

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
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `supplier_inventory`
--

INSERT INTO `supplier_inventory` (`id`, `supplier_id`, `product_id`, `full_bottles`, `empty_bottles`, `updated_at`) VALUES
(4, 2, 4, 2, 14, '2026-12-16 11:54:18'),
(5, 2, 5, 10, 10, '2026-12-16 09:08:19'),
(6, 2, 6, 10, 10, '2026-12-16 09:08:23'),
(7, 2, 7, 10, 10, '2026-12-16 09:08:27');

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
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `supplier_id`, `name`, `email`, `phone`, `password`, `role`, `status`, `profile_image`, `last_login`, `created_at`, `updated_at`) VALUES
(1, NULL, 'Salman Razak', 'razak.salman@gmail.com', '+923002253790', '$2y$10$PbFLHesa8YSNErwzPhdpkunk3K72hC5wGiuxEacP9CChwlfQ7sHru', 'master_admin', 'active', NULL, NULL, '2026-12-16 05:38:39', '2026-12-16 05:38:39'),
(12, 2, 'Ahmed Bhai', 'ahmed.bhai@gmail.com', '+923000000000', '$2y$10$q4zy0pRuvUWhIyAqBH8yguBrxYogU8waLWnl0zgYlTVK/tTpiPYnq', 'owner', 'active', 'uploads/profiles/owner/0e0d3e9e9cc86c5339bc1a621c220abfd95f.jpg', '2026-12-16 13:58:01', '2026-12-16 08:48:40', '2026-12-16 13:03:40'),
(13, 2, 'Abdul Muhaymin', 'muhaymin.abdul@gmail.com', '+923152253790', '$2y$10$X2ksZglk5kmpYFR06loojOvd4zEW0/4WILoSDn3ERel/eUgIqGczO', 'customer', 'active', 'uploads/profiles/customer/49707c0259331f4b1472fd7f558593437b8e.jpg', '2026-12-16 14:02:21', '2026-12-16 08:52:57', '2026-12-16 12:56:57'),
(14, 2, 'Mangsi', 'mangsi@gmail.com', '+923001111111', '$2y$10$aqG3k/unx5TfB4Z706MyGunpMbC4CiLPVUAg1/jhO4SGSK9nMjhcK', 'rider', 'active', NULL, '2026-12-16 14:29:54', '2026-12-16 09:26:32', '2026-12-16 09:29:54');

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
