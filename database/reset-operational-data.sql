-- Drinking Water Supply: clean operational data reset
-- Run ONLY after exporting a full backup of the water-supply database.
-- Preserves the existing master_admin user account(s).
-- Removes suppliers, owners, riders, customers, orders, payments,
-- products, inventory, stock history, and supplier-specific settings.
-- Does NOT drop or recreate tables and does NOT change application code.

SET NAMES utf8mb4;
START TRANSACTION;

-- Remove operational records first, before their related accounts.
DELETE FROM rider_cash_handover_items;
DELETE FROM rider_cash_collections;
DELETE FROM rider_cash_handovers;

DELETE FROM order_items;
DELETE FROM payments;
DELETE FROM orders;

DELETE FROM addresses;
DELETE FROM customers;

DELETE FROM stock_movements;
DELETE FROM rider_inventory;
DELETE FROM supplier_inventory;
DELETE FROM products;

DELETE FROM app_settings;
DELETE FROM activity_logs;

-- Keep Master Admin login(s); remove all supplier owner, rider,
-- and customer accounts. Supplier records are removed afterward.
DELETE FROM users
WHERE role <> 'master_admin';

DELETE FROM suppliers;

COMMIT;

-- Verification: the first result should show only Master Admin account(s).
SELECT id, name, phone, role, status, supplier_id
FROM users
ORDER BY id;

-- These counts should all be zero.
SELECT 'suppliers' AS table_name, COUNT(*) AS remaining_rows FROM suppliers
UNION ALL SELECT 'customers', COUNT(*) FROM customers
UNION ALL SELECT 'orders', COUNT(*) FROM orders
UNION ALL SELECT 'products', COUNT(*) FROM products
UNION ALL SELECT 'supplier_inventory', COUNT(*) FROM supplier_inventory
UNION ALL SELECT 'rider_inventory', COUNT(*) FROM rider_inventory
UNION ALL SELECT 'stock_movements', COUNT(*) FROM stock_movements
UNION ALL SELECT 'payments', COUNT(*) FROM payments
UNION ALL SELECT 'addresses', COUNT(*) FROM addresses
UNION ALL SELECT 'app_settings', COUNT(*) FROM app_settings
UNION ALL SELECT 'activity_logs', COUNT(*) FROM activity_logs;
