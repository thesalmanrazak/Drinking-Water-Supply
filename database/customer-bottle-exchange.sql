-- Bottle exchange support: allow a rider to record customer-to-rider empty returns.
-- Run once in phpMyAdmin after fetching the application update.
ALTER TABLE stock_movements
  MODIFY movement_type ENUM(
    'opening',
    'issue_to_rider',
    'delivery',
    'customer_return',
    'return_to_supplier',
    'adjustment'
  ) NOT NULL,
  MODIFY from_location ENUM('supplier', 'rider', 'customer') DEFAULT NULL,
  MODIFY to_location ENUM('supplier', 'rider', 'customer') DEFAULT NULL;
