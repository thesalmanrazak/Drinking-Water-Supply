-- Customer bottle ownership ledger and backfill of completed deliveries.
-- Run once in phpMyAdmin after fetching the application update.
CREATE TABLE IF NOT EXISTS customer_bottle_transactions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  supplier_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED DEFAULT NULL,
  order_item_id BIGINT UNSIGNED DEFAULT NULL,
  rider_id BIGINT UNSIGNED DEFAULT NULL,
  delivered_quantity INT NOT NULL DEFAULT 0,
  empty_returned INT NOT NULL DEFAULT 0,
  balance_change INT NOT NULL DEFAULT 0,
  notes VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY unique_customer_order_item (order_item_id),
  KEY idx_customer_bottle_balance (customer_id, product_id),
  KEY idx_customer_bottle_supplier (supplier_id, customer_id),
  KEY idx_customer_bottle_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill already-delivered order items once. This makes existing customer
-- holdings visible immediately without manually entering them.
INSERT IGNORE INTO customer_bottle_transactions
(supplier_id, customer_id, product_id, order_id, order_item_id, rider_id,
 delivered_quantity, empty_returned, balance_change, notes, created_at)
SELECT o.supplier_id, o.customer_id, oi.product_id, o.id, oi.id, o.rider_id,
       oi.quantity, oi.empty_bottles_returned,
       oi.quantity - oi.empty_bottles_returned,
       CONCAT('Historical delivery backfill: ', o.order_number),
       COALESCE(o.updated_at, o.created_at)
FROM orders o
JOIN order_items oi ON oi.order_id = o.id
WHERE o.order_status = 'delivered';
