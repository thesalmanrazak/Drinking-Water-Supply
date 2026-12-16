-- Drinking Water Supply: additive test data
-- Run this file ONLY on your existing water-supply database.
-- This script does NOT drop tables, delete orders, or reset existing stock.
-- Demo rider login password for all six accounts: Disco9211#
-- Login username is the phone number.

SET NAMES utf8mb4;
START TRANSACTION;

SET @supplier_id := (
    SELECT id
    FROM suppliers
    WHERE status = 'active'
    ORDER BY id
    LIMIT 1
);

-- ------------------------------------------------------------
-- 1. Create six additional active test riders (idempotent).
-- Existing accounts, including Mangsi, are left unchanged.
-- ------------------------------------------------------------

INSERT INTO users
    (supplier_id, name, email, phone, password, role, status, created_at)
SELECT
    @supplier_id,
    rider.name,
    NULL,
    rider.phone,
    '$2y$12$FWrgQWFzRNQ5DbhyipZY2.rmj33fv94A1gsR4zINAEkAA2gWzoVc6',
    'rider',
    'active',
    NOW()
FROM (
    SELECT 'Test Rider 01' AS name, '+923005555555' AS phone
    UNION ALL SELECT 'Test Rider 02', '+923006666666'
    UNION ALL SELECT 'Test Rider 03', '+923007777777'
    UNION ALL SELECT 'Test Rider 04', '+923008888888'
    UNION ALL SELECT 'Test Rider 05', '+923009999999'
    UNION ALL SELECT 'Test Rider 06', '+923001010101'
) AS rider
WHERE @supplier_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1
      FROM users existing
      WHERE existing.phone = rider.phone
  );

-- ------------------------------------------------------------
-- 2. Ensure the test bottle products exist.
-- Existing 11L and 19L products/prices are not overwritten.
-- 30L is added as a new dummy product if it does not exist.
-- ------------------------------------------------------------

INSERT INTO products
    (supplier_id, name, size_liters, price, bottle_deposit, is_active)
SELECT
    @supplier_id,
    product.name,
    product.size_liters,
    product.price,
    product.bottle_deposit,
    1
FROM (
    SELECT '11 Liter Water Bottle' AS name, 11.00 AS size_liters, 100.00 AS price, 50.00 AS bottle_deposit
    UNION ALL SELECT '19 Liter Water Bottle', 19.00, 150.00, 100.00
    UNION ALL SELECT '30 Liter Water Bottle', 30.00, 200.00, 150.00
) AS product
WHERE @supplier_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1
      FROM products existing
      WHERE existing.supplier_id = @supplier_id
        AND existing.size_liters = product.size_liters
  );

-- ------------------------------------------------------------
-- 3. Add test stock.
-- Existing inventory is topped up ONCE by a clearly logged
-- adjustment, so there is enough stock to issue to Mangsi.
-- New inventory rows are initialized with 100/100 for 30L.
-- The marker prevents duplicate top-ups on subsequent runs.
-- ------------------------------------------------------------

INSERT INTO supplier_inventory
    (supplier_id, product_id, full_bottles, empty_bottles)
SELECT
    @supplier_id, p.id, 0, 0
FROM products p
WHERE p.supplier_id = @supplier_id
  AND p.size_liters IN (11.00, 19.00, 30.00)
  AND NOT EXISTS (
      SELECT 1 FROM supplier_inventory si
      WHERE si.supplier_id = @supplier_id
        AND si.product_id = p.id
  );

-- One-time test stock top-up: +50 full and +50 empty for 11L/19L.
-- 30L gets +100 full and +100 empty.
UPDATE supplier_inventory si
JOIN products p
  ON p.id = si.product_id
 AND p.supplier_id = si.supplier_id
SET
    si.full_bottles = si.full_bottles +
        CASE WHEN p.size_liters = 30.00 THEN 100 ELSE 50 END,
    si.empty_bottles = si.empty_bottles +
        CASE WHEN p.size_liters = 30.00 THEN 100 ELSE 50 END
WHERE si.supplier_id = @supplier_id
  AND p.size_liters IN (11.00, 19.00, 30.00)
  AND NOT EXISTS (
      SELECT 1
      FROM stock_movements sm
      WHERE sm.supplier_id = si.supplier_id
        AND sm.product_id = si.product_id
        AND sm.movement_type = 'adjustment'
        AND sm.notes = 'TEST SEED TOP-UP 2026-12-16'
  );

-- Record the one-time additions in the stock ledger.
INSERT INTO stock_movements
    (supplier_id, product_id, movement_type,
     from_location, to_location,
     full_quantity, empty_quantity, notes, created_by)
SELECT
    si.supplier_id,
    si.product_id,
    'adjustment',
    'supplier',
    'supplier',
    CASE WHEN p.size_liters = 30.00 THEN 100 ELSE 50 END,
    CASE WHEN p.size_liters = 30.00 THEN 100 ELSE 50 END,
    'TEST SEED TOP-UP 2026-12-16',
    NULL
FROM supplier_inventory si
JOIN products p
  ON p.id = si.product_id
 AND p.supplier_id = si.supplier_id
WHERE si.supplier_id = @supplier_id
  AND p.size_liters IN (11.00, 19.00, 30.00)
  AND NOT EXISTS (
      SELECT 1
      FROM stock_movements sm
      WHERE sm.supplier_id = si.supplier_id
        AND sm.product_id = si.product_id
        AND sm.movement_type = 'adjustment'
        AND sm.notes = 'TEST SEED TOP-UP 2026-12-16'
  );

-- ------------------------------------------------------------
-- 4. Add opening stock only if a product has no opening entry.
-- ------------------------------------------------------------

INSERT INTO supplier_inventory
    (supplier_id, product_id, full_bottles, empty_bottles)
SELECT
    @supplier_id,
    p.id,
    CASE WHEN p.size_liters = 30.00 THEN 100 ELSE 50 END,
    CASE WHEN p.size_liters = 30.00 THEN 100 ELSE 50 END
FROM products p
WHERE p.supplier_id = @supplier_id
  AND p.size_liters IN (11.00, 19.00, 30.00)
  AND NOT EXISTS (
      SELECT 1
      FROM supplier_inventory si
      WHERE si.supplier_id = @supplier_id
        AND si.product_id = p.id
  );

-- Log an opening movement for any seeded stock that does not
-- already have an opening movement. This makes reruns safe.
INSERT INTO stock_movements
    (supplier_id, product_id, movement_type,
     from_location, to_location,
     full_quantity, empty_quantity, notes, created_by)
SELECT
    si.supplier_id,
    si.product_id,
    'opening',
    NULL,
    'supplier',
    si.full_bottles,
    si.empty_bottles,
    'Test data opening stock',
    NULL
FROM supplier_inventory si
JOIN products p
  ON p.id = si.product_id
 AND p.supplier_id = si.supplier_id
WHERE si.supplier_id = @supplier_id
  AND p.size_liters IN (11.00, 19.00, 30.00)
  AND NOT EXISTS (
      SELECT 1
      FROM stock_movements sm
      WHERE sm.supplier_id = si.supplier_id
        AND sm.product_id = si.product_id
        AND sm.movement_type = 'opening'
  );

COMMIT;

-- ------------------------------------------------------------
-- 5. Verification results
-- ------------------------------------------------------------

SELECT id, name, phone, role, status
FROM users
WHERE supplier_id = @supplier_id
  AND role = 'rider'
ORDER BY id;

SELECT
    p.id AS product_id,
    p.name,
    p.size_liters,
    p.price,
    si.full_bottles AS supplier_full,
    si.empty_bottles AS supplier_empty
FROM products p
LEFT JOIN supplier_inventory si
  ON si.product_id = p.id
 AND si.supplier_id = p.supplier_id
WHERE p.supplier_id = @supplier_id
  AND p.size_liters IN (11.00, 19.00, 30.00)
ORDER BY p.size_liters;
