-- Customer running balance and account ledger
-- Safe to run once on the existing Water Supply database.

ALTER TABLE orders
    MODIFY payment_status ENUM('pending','partial','paid','failed','refunded')
    NOT NULL DEFAULT 'pending';

CREATE TABLE IF NOT EXISTS customer_account_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    supplier_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    order_id BIGINT UNSIGNED DEFAULT NULL,
    entry_type ENUM('charge','payment','credit_adjustment','debit_adjustment') NOT NULL,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    payment_method VARCHAR(30) DEFAULT NULL,
    reference_no VARCHAR(100) DEFAULT NULL,
    notes VARCHAR(255) DEFAULT NULL,
    received_by BIGINT UNSIGNED DEFAULT NULL,
    transaction_key VARCHAR(100) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY unique_account_transaction_key (transaction_key),
    KEY idx_account_customer_date (supplier_id, customer_id, created_at),
    KEY idx_account_order (order_id),
    KEY idx_account_type (entry_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill order charges. Cancelled orders are excluded.
INSERT IGNORE INTO customer_account_transactions
    (supplier_id, customer_id, order_id, entry_type, amount, notes, transaction_key, created_at)
SELECT supplier_id, customer_id, id, 'charge', total,
       CONCAT('Opening balance from order ', order_number),
       CONCAT('order:', id), created_at
FROM orders
WHERE order_status <> 'cancelled' AND total > 0;

-- Backfill payments already verified as received.
INSERT IGNORE INTO customer_account_transactions
    (supplier_id, customer_id, order_id, entry_type, amount, payment_method,
     reference_no, notes, transaction_key, created_at)
SELECT supplier_id, customer_id, order_id, 'payment', amount, payment_method,
       reference_no, 'Opening balance payment backfill',
       CONCAT('payment:', id), COALESCE(paid_at, created_at)
FROM payments p
WHERE p.status = 'verified' AND p.amount > 0
  AND NOT EXISTS (
      SELECT 1
      FROM customer_account_transactions existing_tx
      WHERE existing_tx.supplier_id = p.supplier_id
        AND existing_tx.customer_id = p.customer_id
        AND existing_tx.order_id = p.order_id
        AND existing_tx.entry_type = 'payment'
        AND existing_tx.amount = p.amount
  );

-- Set order payment status from the verified amount allocated to each order.
UPDATE orders o
LEFT JOIN (
    SELECT order_id,
           SUM(CASE WHEN entry_type IN ('payment','credit_adjustment') THEN amount
                    WHEN entry_type IN ('charge','debit_adjustment') THEN -amount
                    ELSE 0 END) AS net_paid
    FROM customer_account_transactions
    WHERE order_id IS NOT NULL
    GROUP BY order_id
) a ON a.order_id = o.id
SET o.payment_status = CASE
    WHEN COALESCE(a.net_paid, 0) >= o.total THEN 'paid'
    WHEN COALESCE(a.net_paid, 0) > 0 THEN 'partial'
    ELSE 'pending'
END
WHERE o.order_status <> 'cancelled';
