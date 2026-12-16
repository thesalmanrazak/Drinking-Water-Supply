
<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/profile-images.php';

$required_role = 'owner';
require_once __DIR__ . '/../../includes/role-check.php';

$user = current_user();

$supplier_id = (int)($user['supplier_id'] ?? 0);
$owner_id = (int)($user['id'] ?? 0);

$ownerProfileStmt = $pdo->prepare("SELECT profile_image FROM users WHERE id = ? AND supplier_id = ? AND role = 'owner' LIMIT 1");
$ownerProfileStmt->execute([$owner_id, $supplier_id]);
$user['profile_image'] = $ownerProfileStmt->fetchColumn() ?: null;

if ($supplier_id <= 0) {
    exit('Your owner account is not connected to a supplier.');
}

$tab = $_GET['tab'] ?? 'overview';

$allowed_tabs = [
    'overview',
    'orders',
    'customers',
    'riders',
    'products',
    'payments',
    'inventory',
    'settings'
];

if (!in_array($tab, $allowed_tabs, true)) {
    $tab = 'overview';
}

$notice = $_GET['success'] ?? '';
$error = '';

/*
|--------------------------------------------------------------------------
| HELPER FUNCTIONS
|--------------------------------------------------------------------------
*/

function owner_h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function owner_money($value) {
    return 'Rs. ' . number_format((float)$value, 2);
}

function owner_date($value) {
    if (!$value) {
        return '—';
    }

    return date('d M Y, h:i A', strtotime($value));
}

function owner_badge($status) {
    $status = strtolower((string)$status);

    $success = [
        'active', 'approved', 'paid', 'verified', 'delivered'
    ];

    $warning = [
        'pending', 'partial', 'confirmed', 'assigned', 'out_for_delivery'
    ];

    if (in_array($status, $success, true)) {
        return 'success';
    }

    if (in_array($status, $warning, true)) {
        return 'warning';
    }

    return 'danger';
}

function owner_url($tab = 'overview') {
    return BASE_URL . '/app/owner/dashboard.php?tab=' . urlencode($tab);
}

/*
|--------------------------------------------------------------------------
| HANDLE POST REQUESTS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // This function exits automatically if the token is invalid.
    // Do not use it inside an if condition.
    verify_csrf();

    $action = $_POST['action'] ?? '';

    try {

        switch ($action) {

            case 'upload_profile_image':
                profile_image_upload($pdo, $owner_id, 'owner', $supplier_id, $_FILES['profile_image'] ?? []);
                redirect('app/owner/dashboard.php?tab=settings&success=' . urlencode('Profile picture updated successfully.'));
                break;

            /*
            |--------------------------------------------------------------------------
            | CONFIRM OR CANCEL ORDER
            |--------------------------------------------------------------------------
            */

            case 'order_status':

                $order_id = (int)($_POST['order_id'] ?? 0);
                $new_status = $_POST['order_status'] ?? '';

                if (!in_array($new_status, ['confirmed', 'cancelled'], true)) {
                    throw new Exception('Invalid order status.');
                }

                $stmt = $pdo->prepare("
                    UPDATE orders
                    SET order_status = ?
                    WHERE id = ?
                      AND supplier_id = ?
                      AND order_status = 'pending'
                ");

                $stmt->execute([
                    $new_status,
                    $order_id,
                    $supplier_id
                ]);

                if ($stmt->rowCount() > 0) {
                    $notice = $new_status === 'confirmed'
                        ? 'Order confirmed successfully.'
                        : 'Order cancelled successfully.';
                } else {
                    throw new Exception('Order could not be updated.');
                }

                break;


            /*
            |--------------------------------------------------------------------------
            | ASSIGN RIDER
            |--------------------------------------------------------------------------
            */

            case 'assign_rider':

                $order_id = (int)($_POST['order_id'] ?? 0);
                $rider_id = (int)($_POST['rider_id'] ?? 0);

                $checkRider = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE id = ?
                      AND supplier_id = ?
                      AND role = 'rider'
                      AND status = 'active'
                    LIMIT 1
                ");

                $checkRider->execute([
                    $rider_id,
                    $supplier_id
                ]);

                if (!$checkRider->fetch()) {
                    throw new Exception('Please select an active rider.');
                }

                $checkOrder = $pdo->prepare("
                    SELECT id
                    FROM orders
                    WHERE id = ?
                      AND supplier_id = ?
                      AND order_status IN ('confirmed', 'assigned')
                    LIMIT 1
                ");

                $checkOrder->execute([
                    $order_id,
                    $supplier_id
                ]);

                if (!$checkOrder->fetch()) {
                    throw new Exception('This order cannot be assigned.');
                }

                $stmt = $pdo->prepare("
                    UPDATE orders
                    SET rider_id = ?,
                        assigned_at = NOW(),
                        order_status = 'assigned'
                    WHERE id = ?
                      AND supplier_id = ?
                ");

                $stmt->execute([
                    $rider_id,
                    $order_id,
                    $supplier_id
                ]);

                $notice = 'Rider assigned successfully.';

                redirect('app/owner/dashboard.php?tab=orders&success=' . urlencode($notice));

                break;


            /*
            |--------------------------------------------------------------------------
            | APPROVE CUSTOMER
            |--------------------------------------------------------------------------
            */

            case 'approve_customer':

                $customer_id = (int)($_POST['customer_id'] ?? 0);

                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    SELECT c.id, c.user_id
                    FROM customers c
                    INNER JOIN users u ON u.id = c.user_id
                    WHERE c.id = ?
                      AND c.supplier_id = ?
                      AND u.supplier_id = ?
                      AND u.role = 'customer'
                      AND u.status = 'pending'
                    FOR UPDATE
                ");

                $stmt->execute([
                    $customer_id,
                    $supplier_id,
                    $supplier_id
                ]);

                $customer = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$customer) {
                    throw new Exception('Customer could not be approved.');
                }

                $updateUser = $pdo->prepare("
                    UPDATE users
                    SET status = 'active'
                    WHERE id = ?
                      AND supplier_id = ?
                      AND role = 'customer'
                ");

                $updateUser->execute([
                    $customer['user_id'],
                    $supplier_id
                ]);

                $updateCustomer = $pdo->prepare("
                    UPDATE customers
                    SET approved_by = ?,
                        approved_at = NOW()
                    WHERE id = ?
                      AND supplier_id = ?
                ");

                $updateCustomer->execute([
                    $owner_id,
                    $customer_id,
                    $supplier_id
                ]);

                $pdo->commit();

                $notice = 'Customer approved successfully.';

                break;


            /*
            |--------------------------------------------------------------------------
            | CUSTOMER CREDIT PERMISSION
            |--------------------------------------------------------------------------
            */

            case 'toggle_customer_credit':

                $customer_id = (int)($_POST['customer_id'] ?? 0);
                $credit_allowed = (int)($_POST['credit_allowed'] ?? 0) === 1 ? 1 : 0;

                $stmt = $pdo->prepare("
                    UPDATE customers
                    SET credit_allowed = ?
                    WHERE id = ? AND supplier_id = ?
                ");
                $stmt->execute([$credit_allowed, $customer_id, $supplier_id]);

                if ($stmt->rowCount() < 1) {
                    $check = $pdo->prepare("SELECT id FROM customers WHERE id = ? AND supplier_id = ?");
                    $check->execute([$customer_id, $supplier_id]);
                    if (!$check->fetch()) {
                        throw new Exception('Customer account was not found.');
                    }
                }

                redirect('app/owner/dashboard.php?tab=customers&customer_id=' . $customer_id . '&success=' . urlencode('Customer credit setting updated.'));
                break;


            /*
            |--------------------------------------------------------------------------
            | RECORD CUSTOMER PAYMENT
            |--------------------------------------------------------------------------
            */

            case 'record_customer_payment':

                $customer_id = (int)($_POST['customer_id'] ?? 0);
                $order_id = (int)($_POST['order_id'] ?? 0);
                $amount = round((float)($_POST['amount'] ?? 0), 2);
                $method = trim($_POST['payment_method'] ?? 'cash');
                $reference = trim($_POST['reference_no'] ?? '');
                $notes = trim($_POST['notes'] ?? '');

                if ($customer_id < 1 || $order_id < 1 || $amount <= 0) {
                    throw new Exception('Select an outstanding order and enter a valid payment amount.');
                }
                if (!in_array($method, ['cash','easypaisa','jazzcash','bank_transfer'], true)) {
                    throw new Exception('Select a valid payment method.');
                }

                $pdo->beginTransaction();

                $lockOrder = $pdo->prepare("
                    SELECT id, total FROM orders
                    WHERE id = ? AND customer_id = ? AND supplier_id = ?
                      AND order_status <> 'cancelled'
                    FOR UPDATE
                ");
                $lockOrder->execute([$order_id, $customer_id, $supplier_id]);
                $accountOrder = $lockOrder->fetch(PDO::FETCH_ASSOC);
                if (!$accountOrder) {
                    throw new Exception('The selected customer order was not found.');
                }

                $paidStmt = $pdo->prepare("
                    SELECT COALESCE(SUM(amount),0)
                    FROM customer_account_transactions
                    WHERE supplier_id = ? AND customer_id = ? AND order_id = ?
                      AND entry_type IN ('payment','credit_adjustment')
                ");
                $paidStmt->execute([$supplier_id, $customer_id, $order_id]);
                $alreadyPaid = (float)$paidStmt->fetchColumn();
                $remaining = max(0, (float)$accountOrder['total'] - $alreadyPaid);

                if ($amount > $remaining + 0.009) {
                    throw new Exception('Payment exceeds this order outstanding amount of ' . owner_money($remaining) . '.');
                }

                $accountPayment = $pdo->prepare("
                    INSERT INTO customer_account_transactions
                    (supplier_id, customer_id, order_id, entry_type, amount,
                     payment_method, reference_no, notes, received_by)
                    VALUES (?, ?, ?, 'payment', ?, ?, ?, ?, ?)
                ");
                $accountPayment->execute([
                    $supplier_id, $customer_id, $order_id, $amount,
                    $method, $reference ?: null, $notes ?: 'Payment received by owner',
                    $owner_id
                ]);

                $paymentRecord = $pdo->prepare("
                    INSERT INTO payments
                    (supplier_id, customer_id, order_id, amount, payment_method,
                     reference_no, status, paid_at)
                    VALUES (?, ?, ?, ?, ?, ?, 'verified', NOW())
                ");
                $paymentRecord->execute([
                    $supplier_id, $customer_id, $order_id, $amount,
                    $method, $reference ?: null
                ]);

                $newPaid = $alreadyPaid + $amount;
                $newStatus = $newPaid >= (float)$accountOrder['total'] - 0.009
                    ? 'paid'
                    : 'partial';

                $updateOrder = $pdo->prepare("
                    UPDATE orders SET payment_status = ?
                    WHERE id = ? AND supplier_id = ? AND customer_id = ?
                ");
                $updateOrder->execute([$newStatus, $order_id, $supplier_id, $customer_id]);

                // Keep the original cash-on-delivery placeholder aligned with the remaining due.
                $remainingAfterPayment = max(0, (float)$accountOrder['total'] - $newPaid);
                if ($remainingAfterPayment <= 0.009) {
                    $clearCashDue = $pdo->prepare("
                        DELETE FROM payments
                        WHERE order_id = ? AND supplier_id = ?
                          AND status = 'pending'
                    ");
                    $clearCashDue->execute([$order_id, $supplier_id]);
                } else {
                    $updateCashDue = $pdo->prepare("
                        UPDATE payments
                        SET amount = ?
                        WHERE order_id = ? AND supplier_id = ?
                          AND status = 'pending'
                    ");
                    $updateCashDue->execute([$remainingAfterPayment, $order_id, $supplier_id]);
                }

                $pdo->commit();

                redirect('app/owner/dashboard.php?tab=customers&customer_id=' . $customer_id . '&success=' . urlencode('Customer payment recorded successfully.'));
                break;


            /*
            |--------------------------------------------------------------------------
            | REJECT CUSTOMER
            |--------------------------------------------------------------------------
            */

            case 'reject_customer':

                $customer_id = (int)($_POST['customer_id'] ?? 0);

                $stmt = $pdo->prepare("
                    UPDATE users u
                    INNER JOIN customers c ON c.user_id = u.id
                    SET u.status = 'rejected'
                    WHERE c.id = ?
                      AND c.supplier_id = ?
                      AND u.supplier_id = ?
                      AND u.role = 'customer'
                      AND u.status = 'pending'
                ");

                $stmt->execute([
                    $customer_id,
                    $supplier_id,
                    $supplier_id
                ]);

                if ($stmt->rowCount() > 0) {
                    $notice = 'Customer registration rejected.';
                } else {
                    throw new Exception('Customer could not be rejected.');
                }

                break;


            /*
            |--------------------------------------------------------------------------
            | CREATE RIDER
            |--------------------------------------------------------------------------
            */

            case 'create_rider':

                $name = trim($_POST['name'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $email = strtolower(trim($_POST['email'] ?? ''));
                $password = $_POST['password'] ?? '';

                if ($name === '' || $phone === '') {
                    throw new Exception('Name and phone are required.');
                }

                if (strlen($password) < 8) {
                    throw new Exception('Password must contain at least 8 characters.');
                }

                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new Exception('Please enter a valid email address.');
                }

                $check = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE phone = ?
                       OR (? <> '' AND email = ?)
                    LIMIT 1
                ");

                $check->execute([
                    $phone,
                    $email,
                    $email
                ]);

                if ($check->fetch()) {
                    throw new Exception('Phone number or email is already registered.');
                }

                $stmt = $pdo->prepare("
                    INSERT INTO users
                        (supplier_id, name, email, phone, password, role, status, created_at)
                    VALUES
                        (?, ?, ?, ?, ?, 'rider', 'active', NOW())
                ");

                $stmt->execute([
                    $supplier_id,
                    $name,
                    $email !== '' ? $email : null,
                    $phone,
                    password_hash($password, PASSWORD_DEFAULT)
                ]);

                $notice = 'Rider account created successfully.';

                break;


            /*
            |--------------------------------------------------------------------------
            | ADD PRODUCT
            |--------------------------------------------------------------------------
            */

            case 'save_product':

                $name = trim($_POST['product_name'] ?? '');
                $size = (float)($_POST['size_liters'] ?? 0);
                $price = (float)($_POST['price'] ?? 0);
                $deposit = (float)($_POST['bottle_deposit'] ?? 0);

                if ($name === '' || $size <= 0 || $price < 0 || $deposit < 0) {
                    throw new Exception('Please enter valid product information.');
                }

                $stmt = $pdo->prepare("
                    INSERT INTO products
                        (supplier_id, name, size_liters, price, bottle_deposit, is_active)
                    VALUES
                        (?, ?, ?, ?, ?, 1)
                ");

                $stmt->execute([
                    $supplier_id,
                    $name,
                    $size,
                    $price,
                    $deposit
                ]);

                $notice = 'Product added successfully.';

                break;


            /*
            |--------------------------------------------------------------------------
            | ACTIVATE / DEACTIVATE PRODUCT
            |--------------------------------------------------------------------------
            */

            case 'toggle_product':

                $product_id = (int)($_POST['product_id'] ?? 0);

                $stmt = $pdo->prepare("
                    UPDATE products
                    SET is_active = IF(is_active = 1, 0, 1)
                    WHERE id = ?
                      AND supplier_id = ?
                ");

                $stmt->execute([
                    $product_id,
                    $supplier_id
                ]);

                if ($stmt->rowCount() > 0) {
                    $notice = 'Product availability updated.';
                } else {
                    throw new Exception('Product could not be updated.');
                }

                break;


            /*
            |--------------------------------------------------------------------------
            | VERIFY PAYMENT
            |--------------------------------------------------------------------------
            */

            case 'verify_payment':

                $payment_id = (int)($_POST['payment_id'] ?? 0);

                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    SELECT id, order_id, customer_id, amount, payment_method, reference_no
                    FROM payments
                    WHERE id = ?
                      AND supplier_id = ?
                      AND status = 'pending'
                    FOR UPDATE
                ");

                $stmt->execute([
                    $payment_id,
                    $supplier_id
                ]);

                $payment = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$payment) {
                    throw new Exception('Payment not found or already processed.');
                }

                $updatePayment = $pdo->prepare("
                    UPDATE payments
                    SET status = 'verified',
                        paid_at = NOW()
                    WHERE id = ?
                      AND supplier_id = ?
                ");

                $updatePayment->execute([
                    $payment_id,
                    $supplier_id
                ]);

                $accountReceipt = $pdo->prepare("
                    INSERT INTO customer_account_transactions
                    (supplier_id, customer_id, order_id, entry_type, amount,
                     payment_method, reference_no, notes, received_by, transaction_key)
                    VALUES (?, ?, ?, 'payment', ?, ?, ?, 'Payment verified by owner', ?, ?)
                    ON DUPLICATE KEY UPDATE transaction_key = VALUES(transaction_key)
                ");
                $accountReceipt->execute([
                    $supplier_id,
                    (int)$payment['customer_id'],
                    (int)$payment['order_id'],
                    (float)$payment['amount'],
                    $payment['payment_method'],
                    $payment['reference_no'],
                    $owner_id,
                    'payment:' . (int)$payment['id']
                ]);

                $orderTotalStmt = $pdo->prepare("
                    SELECT total FROM orders
                    WHERE id = ? AND supplier_id = ?
                    LIMIT 1
                ");
                $orderTotalStmt->execute([$payment['order_id'], $supplier_id]);
                $orderTotal = (float)$orderTotalStmt->fetchColumn();

                $orderPaidStmt = $pdo->prepare("
                    SELECT COALESCE(SUM(amount), 0)
                    FROM customer_account_transactions
                    WHERE supplier_id = ? AND customer_id = ? AND order_id = ?
                      AND entry_type IN ('payment','credit_adjustment')
                ");
                $orderPaidStmt->execute([
                    $supplier_id,
                    (int)$payment['customer_id'],
                    (int)$payment['order_id']
                ]);
                $orderPaid = (float)$orderPaidStmt->fetchColumn();
                $newPaymentStatus = $orderPaid >= $orderTotal - 0.009
                    ? 'paid'
                    : ($orderPaid > 0 ? 'partial' : 'pending');

                $updateOrder = $pdo->prepare("
                    UPDATE orders
                    SET payment_status = ?
                    WHERE id = ? AND supplier_id = ?
                ");
                $updateOrder->execute([
                    $newPaymentStatus,
                    $payment['order_id'],
                    $supplier_id
                ]);

                $pdo->commit();

                $notice = 'Payment verified successfully.';

                break;


            /*
            |--------------------------------------------------------------------------
            | REJECT PAYMENT
            |--------------------------------------------------------------------------
            */

            case 'reject_payment':

                $payment_id = (int)($_POST['payment_id'] ?? 0);

                $stmt = $pdo->prepare("
                    UPDATE payments
                    SET status = 'rejected'
                    WHERE id = ?
                      AND supplier_id = ?
                      AND status = 'pending'
                ");

                $stmt->execute([
                    $payment_id,
                    $supplier_id
                ]);

                if ($stmt->rowCount() > 0) {
                    $notice = 'Payment rejected.';
                } else {
                    throw new Exception('Payment could not be rejected.');
                }

                break;


            default:
                throw new Exception('Unknown request.');

            
            
            /* =========================================
            INVENTORY: OPENING STOCK
            ========================================= */

            case 'set_opening_stock':

                $product_id = (int)($_POST['product_id'] ?? 0);
                $full = (int)($_POST['full_bottles'] ?? 0);
                $empty = (int)($_POST['empty_bottles'] ?? 0);

                if ($product_id < 1 || $full < 0 || $empty < 0) {
                    throw new Exception('Please enter valid stock quantities.');
                }

                $pdo->beginTransaction();

                $productStmt = $pdo->prepare("
                    SELECT id FROM products
                    WHERE id = ? AND supplier_id = ?
                    LIMIT 1
                ");
                $productStmt->execute([$product_id, $supplier_id]);

                if (!$productStmt->fetch()) {
                    throw new Exception('Invalid product.');
                }

                $stockStmt = $pdo->prepare("
                    SELECT id FROM supplier_inventory
                    WHERE supplier_id = ? AND product_id = ?
                    FOR UPDATE
                ");
                $stockStmt->execute([$supplier_id, $product_id]);

                if ($stockStmt->fetch()) {
                    throw new Exception('Opening stock has already been recorded for this product. Use Stock Adjustment instead.');
                }

                $insert = $pdo->prepare("
                    INSERT INTO supplier_inventory
                    (supplier_id, product_id, full_bottles, empty_bottles)
                    VALUES (?, ?, ?, ?)
                ");
                $insert->execute([
                    $supplier_id,
                    $product_id,
                    $full,
                    $empty
                ]);

                $movement = $pdo->prepare("
                    INSERT INTO stock_movements
                    (supplier_id, product_id, movement_type,
                    from_location, to_location,
                    full_quantity, empty_quantity,
                    notes, created_by)
                    VALUES (?, ?, 'opening', NULL, 'supplier', ?, ?, ?, ?)
                ");

                $movement->execute([
                    $supplier_id,
                    $product_id,
                    $full,
                    $empty,
                    'Initial supplier stock',
                    $owner_id
                ]);

                $pdo->commit();

                redirect('app/owner/dashboard.php?tab=inventory&success=' .
                    urlencode('Opening stock saved successfully.'));

                break;


            /* =========================================
            INVENTORY: STOCK ADJUSTMENT
            ========================================= */

            case 'adjust_supplier_stock':

                $product_id = (int)($_POST['product_id'] ?? 0);
                $full_delta = (int)($_POST['full_delta'] ?? 0);
                $empty_delta = (int)($_POST['empty_delta'] ?? 0);
                $notes = trim($_POST['notes'] ?? '');

                if ($product_id < 1 || ($full_delta === 0 && $empty_delta === 0)) {
                    throw new Exception('Enter a stock adjustment.');
                }

                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    SELECT id, full_bottles, empty_bottles
                    FROM supplier_inventory
                    WHERE supplier_id = ? AND product_id = ?
                    FOR UPDATE
                ");
                $stmt->execute([$supplier_id, $product_id]);

                $stock = $stmt->fetch();

                if (!$stock) {
                    throw new Exception('Set opening stock before making adjustments.');
                }

                $new_full = (int)$stock['full_bottles'] + $full_delta;
                $new_empty = (int)$stock['empty_bottles'] + $empty_delta;

                if ($new_full < 0 || $new_empty < 0) {
                    throw new Exception('Adjustment cannot make stock negative.');
                }

                $update = $pdo->prepare("
                    UPDATE supplier_inventory
                    SET full_bottles = ?, empty_bottles = ?
                    WHERE id = ?
                ");
                $update->execute([
                    $new_full,
                    $new_empty,
                    $stock['id']
                ]);

                $movement = $pdo->prepare("
                    INSERT INTO stock_movements
                    (supplier_id, product_id, movement_type,
                    from_location, to_location,
                    full_quantity, empty_quantity,
                    notes, created_by)
                    VALUES (?, ?, 'adjustment', 'supplier', 'supplier', ?, ?, ?, ?)
                ");

                $movement->execute([
                    $supplier_id,
                    $product_id,
                    $full_delta,
                    $empty_delta,
                    $notes ?: 'Supplier stock adjustment',
                    $owner_id
                ]);

                $pdo->commit();

                redirect('app/owner/dashboard.php?tab=inventory&success=' .
                    urlencode('Stock adjustment saved successfully.'));

                break;


            /* =========================================
            INVENTORY: ISSUE FULL BOTTLES TO RIDER
            ========================================= */

            case 'issue_bottles':

                $product_id = (int)($_POST['product_id'] ?? 0);
                $rider_id = (int)($_POST['rider_id'] ?? 0);
                $quantity = (int)($_POST['quantity'] ?? 0);

                if ($product_id < 1 || $rider_id < 1 || $quantity < 1) {
                    throw new Exception('Please select a rider, product and valid quantity.');
                }

                $pdo->beginTransaction();

                $riderStmt = $pdo->prepare("
                    SELECT id FROM users
                    WHERE id = ?
                    AND supplier_id = ?
                    AND role = 'rider'
                    AND status = 'active'
                    LIMIT 1
                ");
                $riderStmt->execute([$rider_id, $supplier_id]);

                if (!$riderStmt->fetch()) {
                    throw new Exception('Please select an active rider.');
                }

                $stockStmt = $pdo->prepare("
                    SELECT id, full_bottles
                    FROM supplier_inventory
                    WHERE supplier_id = ? AND product_id = ?
                    FOR UPDATE
                ");
                $stockStmt->execute([$supplier_id, $product_id]);

                $stock = $stockStmt->fetch();

                if (!$stock || (int)$stock['full_bottles'] < $quantity) {
                    throw new Exception('Not enough full bottles in supplier stock.');
                }

                $update = $pdo->prepare("
                    UPDATE supplier_inventory
                    SET full_bottles = full_bottles - ?
                    WHERE id = ?
                ");
                $update->execute([$quantity, $stock['id']]);

                $riderStock = $pdo->prepare("
                    INSERT INTO rider_inventory
                    (supplier_id, rider_id, product_id, full_bottles, empty_bottles)
                    VALUES (?, ?, ?, ?, 0)
                    ON DUPLICATE KEY UPDATE
                    full_bottles = full_bottles + VALUES(full_bottles)
                ");
                $riderStock->execute([
                    $supplier_id,
                    $rider_id,
                    $product_id,
                    $quantity
                ]);

                $movement = $pdo->prepare("
                    INSERT INTO stock_movements
                    (supplier_id, product_id, movement_type,
                    rider_id, from_location, to_location,
                    full_quantity, empty_quantity,
                    notes, created_by)
                    VALUES (?, ?, 'issue_to_rider', ?, 'supplier', 'rider', ?, 0, ?, ?)
                ");
                $movement->execute([
                    $supplier_id,
                    $product_id,
                    $rider_id,
                    $quantity,
                    'Full bottles issued to rider',
                    $owner_id
                ]);

                $pdo->commit();

                redirect('app/owner/dashboard.php?tab=inventory&success=' .
                    urlencode('Bottles issued to rider successfully.'));

                break;


            /* =========================================
            INVENTORY: RECEIVE EMPTY BOTTLES
            ========================================= */

            case 'receive_empties':

                $product_id = (int)($_POST['product_id'] ?? 0);
                $rider_id = (int)($_POST['rider_id'] ?? 0);
                $quantity = (int)($_POST['quantity'] ?? 0);

                if ($product_id < 1 || $rider_id < 1 || $quantity < 1) {
                    throw new Exception('Please select a rider, product and valid quantity.');
                }

                $pdo->beginTransaction();

                $stockStmt = $pdo->prepare("
                    SELECT id, empty_bottles
                    FROM rider_inventory
                    WHERE supplier_id = ?
                    AND rider_id = ?
                    AND product_id = ?
                    FOR UPDATE
                ");
                $stockStmt->execute([
                    $supplier_id,
                    $rider_id,
                    $product_id
                ]);

                $stock = $stockStmt->fetch();

                if (!$stock || (int)$stock['empty_bottles'] < $quantity) {
                    throw new Exception('The rider does not have enough empty bottles to return.');
                }

                $update = $pdo->prepare("
                    UPDATE rider_inventory
                    SET empty_bottles = empty_bottles - ?
                    WHERE id = ?
                ");
                $update->execute([$quantity, $stock['id']]);

                $supplierStock = $pdo->prepare("
                    INSERT INTO supplier_inventory
                    (supplier_id, product_id, full_bottles, empty_bottles)
                    VALUES (?, ?, 0, ?)
                    ON DUPLICATE KEY UPDATE
                    empty_bottles = empty_bottles + VALUES(empty_bottles)
                ");
                $supplierStock->execute([
                    $supplier_id,
                    $product_id,
                    $quantity
                ]);

                $movement = $pdo->prepare("
                    INSERT INTO stock_movements
                    (supplier_id, product_id, movement_type,
                    rider_id, from_location, to_location,
                    full_quantity, empty_quantity,
                    notes, created_by)
                    VALUES (?, ?, 'return_to_supplier', ?, 'rider', 'supplier', 0, ?, ?, ?)
                ");
                $movement->execute([
                    $supplier_id,
                    $product_id,
                    $rider_id,
                    $quantity,
                    'Empty bottles received from rider',
                    $owner_id
                ]);

                $pdo->commit();

                redirect('app/owner/dashboard.php?tab=inventory&success=' .
                    urlencode('Empty bottles received successfully.'));

                break;

        }

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $e instanceof PDOException
            ? 'A database error occurred. Please check the database structure and try again.'
            : $e->getMessage();
    }

    if ($notice !== '') {
        redirect(
            'app/owner/dashboard.php?tab=' .
            urlencode($tab) .
            '&success=' .
            urlencode($notice)
        );
    }
}

/*
|--------------------------------------------------------------------------
| DASHBOARD STATISTICS
|--------------------------------------------------------------------------
*/

// Total orders
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM orders
    WHERE supplier_id = ?
");
$stmt->execute([$supplier_id]);
$total_orders = (int)$stmt->fetchColumn();

// Pending orders
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM orders
    WHERE supplier_id = ?
      AND order_status = 'pending'
");
$stmt->execute([$supplier_id]);
$pending_orders = (int)$stmt->fetchColumn();

// Approved customers
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM customers c
    INNER JOIN users u ON u.id = c.user_id
    WHERE c.supplier_id = ?
      AND u.supplier_id = ?
      AND u.role = 'customer'
      AND u.status = 'active'
");
$stmt->execute([$supplier_id, $supplier_id]);
$total_customers = (int)$stmt->fetchColumn();

// Pending customers
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM customers c
    INNER JOIN users u ON u.id = c.user_id
    WHERE c.supplier_id = ?
      AND u.supplier_id = ?
      AND u.role = 'customer'
      AND u.status = 'pending'
");
$stmt->execute([$supplier_id, $supplier_id]);
$pending_customers = (int)$stmt->fetchColumn();

// Active riders
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM users
    WHERE supplier_id = ?
      AND role = 'rider'
      AND status = 'active'
");
$stmt->execute([$supplier_id]);
$total_riders = (int)$stmt->fetchColumn();

// Received payments
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM payments
    WHERE supplier_id = ?
      AND status = 'verified'
");
$stmt->execute([$supplier_id]);
$total_received = (float)$stmt->fetchColumn();

// Pending payments
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM payments
    WHERE supplier_id = ?
      AND status = 'pending'
");
$stmt->execute([$supplier_id]);
$pending_payments = (int)$stmt->fetchColumn();

// Outstanding order amount
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(total), 0)
    FROM orders
    WHERE supplier_id = ?
      AND payment_status = 'pending'
      AND order_status <> 'cancelled'
");
$stmt->execute([$supplier_id]);
$outstanding_amount = (float)$stmt->fetchColumn();


/*
|--------------------------------------------------------------------------
| LOAD RECENT ORDERS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        o.*,
        u.name AS customer_name,
        u.phone AS customer_phone,
        r.name AS rider_name
    FROM orders o
    LEFT JOIN customers c ON c.id = o.customer_id
    LEFT JOIN users u ON u.id = c.user_id
    LEFT JOIN users r ON r.id = o.rider_id
    WHERE o.supplier_id = ?
    ORDER BY o.created_at DESC
    LIMIT 10
");

$stmt->execute([$supplier_id]);
$recent_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| LOAD ALL ORDERS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        o.*,
        u.name AS customer_name,
        u.phone AS customer_phone,
        r.name AS rider_name
    FROM orders o
    LEFT JOIN customers c ON c.id = o.customer_id
    LEFT JOIN users u ON u.id = c.user_id
    LEFT JOIN users r ON r.id = o.rider_id
    WHERE o.supplier_id = ?
    ORDER BY o.created_at DESC
    LIMIT 200
");

$stmt->execute([$supplier_id]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| LOAD ORDER ITEMS
|--------------------------------------------------------------------------
*/

$order_items = [];

$order_ids = array_map(
    'intval',
    array_column($orders, 'id')
);

if (!empty($order_ids)) {

    $placeholders = implode(
        ',',
        array_fill(0, count($order_ids), '?')
    );

    $stmt = $pdo->prepare("
        SELECT *
        FROM order_items
        WHERE order_id IN ($placeholders)
        ORDER BY id ASC
    ");

    $stmt->execute($order_ids);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $order_items[$item['order_id']][] = $item;
    }
}


/* INVENTORY DATA */

$inventoryProductsStmt = $pdo->prepare("
    SELECT
        p.id,
        p.name,
        p.size_liters,
        si.id AS inventory_id,
        COALESCE(si.full_bottles, 0) AS full_bottles,
        COALESCE(si.empty_bottles, 0) AS empty_bottles
    FROM products p
    LEFT JOIN supplier_inventory si
        ON si.product_id = p.id
       AND si.supplier_id = p.supplier_id
    WHERE p.supplier_id = ?
      AND p.is_active = 1
    ORDER BY p.size_liters ASC
");

$inventoryProductsStmt->execute([$supplier_id]);
$inventoryProducts = $inventoryProductsStmt->fetchAll();


$inventoryRidersStmt = $pdo->prepare("
    SELECT id, name, phone
    FROM users
    WHERE supplier_id = ?
      AND role = 'rider'
      AND status = 'active'
    ORDER BY name ASC
");

$inventoryRidersStmt->execute([$supplier_id]);
$inventoryRiders = $inventoryRidersStmt->fetchAll();


$riderStockStmt = $pdo->prepare("
    SELECT
        ri.rider_id,
        u.name AS rider_name,
        p.name AS product_name,
        p.size_liters,
        ri.full_bottles,
        ri.empty_bottles
    FROM rider_inventory ri
    INNER JOIN users u ON u.id = ri.rider_id
    INNER JOIN products p ON p.id = ri.product_id
    WHERE ri.supplier_id = ?
    ORDER BY u.name, p.size_liters
");

$riderStockStmt->execute([$supplier_id]);
$riderStockRows = $riderStockStmt->fetchAll();


$movementStmt = $pdo->prepare("
    SELECT
        sm.*,
        p.name AS product_name,
        u.name AS rider_name
    FROM stock_movements sm
    INNER JOIN products p ON p.id = sm.product_id
    LEFT JOIN users u ON u.id = sm.rider_id
    WHERE sm.supplier_id = ?
    ORDER BY sm.id DESC
    LIMIT 30
");

$movementStmt->execute([$supplier_id]);
$stockMovements = $movementStmt->fetchAll();

/* CUSTOMER BOTTLE OWNERSHIP SUMMARY */
$customerBottleStmt = $pdo->prepare("
    SELECT
        u.name AS customer_name,
        u.phone AS customer_phone,
        p.name AS product_name,
        p.size_liters,
        COALESCE(SUM(t.delivered_quantity), 0) AS delivered_quantity,
        COALESCE(SUM(t.empty_returned), 0) AS empty_returned,
        GREATEST(0, COALESCE(SUM(t.balance_change), 0)) AS bottles_held
    FROM customer_bottle_transactions t
    INNER JOIN customers c ON c.id = t.customer_id
    INNER JOIN users u ON u.id = c.user_id
    INNER JOIN products p ON p.id = t.product_id
    WHERE t.supplier_id = ?
    GROUP BY c.id, u.name, u.phone, p.id, p.name, p.size_liters
    ORDER BY u.name ASC, p.size_liters ASC
");
$customerBottleStmt->execute([$supplier_id]);
$customerBottleRows = $customerBottleStmt->fetchAll();


/*
|--------------------------------------------------------------------------
| LOAD CUSTOMERS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        c.*,
        u.name,
        u.email,
        u.phone,
        u.status AS account_status,
        u.created_at AS registered_at,
        c.credit_allowed,
        COALESCE((
            SELECT SUM(CASE
                WHEN atx.entry_type IN ('charge','debit_adjustment') THEN atx.amount
                WHEN atx.entry_type IN ('payment','credit_adjustment') THEN -atx.amount
                ELSE 0 END)
            FROM customer_account_transactions atx
            WHERE atx.supplier_id = c.supplier_id AND atx.customer_id = c.id
        ), 0) AS outstanding_balance
    FROM customers c
    INNER JOIN users u ON u.id = c.user_id
    WHERE c.supplier_id = ?
      AND u.supplier_id = ?
      AND u.role = 'customer'
    ORDER BY c.id DESC
    LIMIT 200
");

$stmt->execute([$supplier_id, $supplier_id]);
$customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$selected_customer_id = (int)($_GET['customer_id'] ?? 0);
$selectedCustomer = null;
$customerAccountTransactions = [];
$customerAccountOrders = [];
$customerAccountBalance = 0.0;

if ($selected_customer_id > 0) {
    $detailStmt = $pdo->prepare("
        SELECT c.id, c.credit_allowed, u.name, u.phone, u.email, u.status
        FROM customers c
        INNER JOIN users u ON u.id = c.user_id
        WHERE c.id = ? AND c.supplier_id = ? AND u.supplier_id = ?
          AND u.role = 'customer'
        LIMIT 1
    ");
    $detailStmt->execute([$selected_customer_id, $supplier_id, $supplier_id]);
    $selectedCustomer = $detailStmt->fetch(PDO::FETCH_ASSOC);

    if ($selectedCustomer) {
        $balanceStmt = $pdo->prepare("
            SELECT COALESCE(SUM(CASE
                WHEN entry_type IN ('charge','debit_adjustment') THEN amount
                WHEN entry_type IN ('payment','credit_adjustment') THEN -amount
                ELSE 0 END), 0)
            FROM customer_account_transactions
            WHERE supplier_id = ? AND customer_id = ?
        ");
        $balanceStmt->execute([$supplier_id, $selected_customer_id]);
        $customerAccountBalance = (float)$balanceStmt->fetchColumn();

        $txStmt = $pdo->prepare("
            SELECT t.*, o.order_number, u.name AS received_by_name
            FROM customer_account_transactions t
            LEFT JOIN orders o ON o.id = t.order_id
            LEFT JOIN users u ON u.id = t.received_by
            WHERE t.supplier_id = ? AND t.customer_id = ?
            ORDER BY t.id DESC LIMIT 100
        ");
        $txStmt->execute([$supplier_id, $selected_customer_id]);
        $customerAccountTransactions = $txStmt->fetchAll(PDO::FETCH_ASSOC);

        $orderStmt = $pdo->prepare("
            SELECT o.id, o.order_number, o.total, o.payment_status, o.order_status,
                   COALESCE(SUM(CASE WHEN t.entry_type IN ('payment','credit_adjustment')
                                     THEN t.amount ELSE 0 END), 0) AS amount_paid
            FROM orders o
            LEFT JOIN customer_account_transactions t
              ON t.order_id = o.id AND t.supplier_id = o.supplier_id
            WHERE o.supplier_id = ? AND o.customer_id = ?
              AND o.order_status = 'delivered'
            GROUP BY o.id
            HAVING o.total - amount_paid > 0.009
            ORDER BY o.id ASC
        ");
        $orderStmt->execute([$supplier_id, $selected_customer_id]);
        $customerAccountOrders = $orderStmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $selected_customer_id = 0;
    }
}


/*
|--------------------------------------------------------------------------
| LOAD RIDERS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT id, name, email, phone, status, created_at
    FROM users
    WHERE supplier_id = ?
      AND role = 'rider'
    ORDER BY id DESC
");

$stmt->execute([$supplier_id]);
$riders = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| LOAD PRODUCTS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT *
    FROM products
    WHERE supplier_id = ?
    ORDER BY id DESC
");

$stmt->execute([$supplier_id]);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| LOAD PAYMENTS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        p.*,
        o.order_number,
        u.name AS customer_name,
        u.phone AS customer_phone
    FROM payments p
    LEFT JOIN orders o ON o.id = p.order_id
    LEFT JOIN customers c ON c.id = p.customer_id
    LEFT JOIN users u ON u.id = c.user_id
    WHERE p.supplier_id = ?
    ORDER BY p.created_at DESC
    LIMIT 200
");

$stmt->execute([$supplier_id]);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$notice = $notice ?: ($_GET['success'] ?? '');

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Owner Dashboard | <?= owner_h(APP_NAME) ?></title>

<style>
:root {
    --primary: #087f8c;
    --primary-dark: #066773;
    --primary-light: #e8f6f6;
    --sidebar: #102c35;
    --sidebar-hover: #1b424c;
    --background: #f4f7f8;
    --surface: #ffffff;
    --text: #24343a;
    --muted: #7b8b91;
    --border: #e6ecee;
    --green: #16865b;
    --green-bg: #e9f7ef;
    --orange: #c57b19;
    --orange-bg: #fff5e5;
    --red: #c74646;
    --red-bg: #fff0f0;
    --blue: #3676bd;
    --blue-bg: #edf4ff;
    --sidebar-width: 250px;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: var(--background);
    color: var(--text);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 14px;
}

button,
input,
select {
    font: inherit;
}

a {
    color: inherit;
    text-decoration: none;
}

.owner-layout {
    min-height: 100vh;
}

/* SIDEBAR */

.owner-sidebar {
    position: fixed;
    z-index: 100;
    left: 0;
    top: 0;
    bottom: 0;
    width: var(--sidebar-width);
    background: var(--sidebar);
    color: #fff;
    display: flex;
    flex-direction: column;
    transition: transform .25s ease;
}

.sidebar-brand {
    height: 76px;
    padding: 20px 22px;
    display: flex;
    align-items: center;
    gap: 12px;
    border-bottom: 1px solid rgba(255,255,255,.09);
}

.brand-icon {
    width: 38px;
    height: 38px;
    display: grid;
    place-items: center;
    border-radius: 11px;
    background: var(--primary);
    color: white;
    font-size: 19px;
    font-weight: 700;
}

.brand-text strong {
    display: block;
    font-size: 16px;
}

.brand-text small {
    display: block;
    margin-top: 4px;
    color: #9bb2b9;
    font-size: 11px;
}

.sidebar-section {
    padding: 24px 14px 8px;
    color: #829da5;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1.2px;
    text-transform: uppercase;
}

.sidebar-nav {
    padding: 0 12px;
}

.sidebar-link {
    min-height: 45px;
    padding: 0 13px;
    margin-bottom: 5px;
    display: flex;
    align-items: center;
    gap: 13px;
    border-radius: 8px;
    color: #c5d5d9;
    font-size: 13px;
    transition: .2s;
}

.sidebar-link:hover {
    color: #fff;
    background: var(--sidebar-hover);
}

.sidebar-link.active {
    background: var(--primary);
    color: #fff;
    font-weight: 700;
}

.sidebar-icon {
    width: 20px;
    text-align: center;
    font-size: 17px;
}

.sidebar-bottom {
    margin-top: auto;
    padding: 15px 12px;
    border-top: 1px solid rgba(255,255,255,.09);
}

.sidebar-profile {
    padding: 12px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.profile-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: #23616c;
    font-weight: 700;
}

.profile-avatar img { width:100%; height:100%; object-fit:cover; border-radius:50%; display:block; }

.account-profile-image { width:104px; height:104px; object-fit:cover; border-radius:50%; display:block; margin:0 0 18px; }

.profile-details {
    min-width: 0;
}

.profile-details strong {
    display: block;
    font-size: 12px;
}

.profile-details small {
    display: block;
    margin-top: 3px;
    color: #9bb2b9;
    font-size: 11px;
}

/* MAIN */

.owner-main {
    min-height: 100vh;
    margin-left: var(--sidebar-width);
}

.owner-topbar {
    height: 76px;
    padding: 0 30px;
    background: #fff;
    border-bottom: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    position: sticky;
    top: 0;
    z-index: 50;
}

.topbar-left {
    display: flex;
    align-items: center;
    gap: 15px;
}

.topbar-title {
    font-size: 17px;
    font-weight: 700;
}

.topbar-subtitle {
    margin-top: 4px;
    color: var(--muted);
    font-size: 11px;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 15px;
}

.topbar-date {
    color: var(--muted);
    font-size: 12px;
}

.topbar-user {
    display: flex;
    align-items: center;
    gap: 9px;
}

.topbar-user .profile-avatar {
    background: var(--primary-light);
    color: var(--primary);
}

.topbar-user strong {
    font-size: 12px;
}

.menu-toggle {
    display: none;
    width: 38px;
    height: 38px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: white;
    cursor: pointer;
    font-size: 20px;
}

.owner-content {
    padding: 28px 30px 45px;
    max-width: 1600px;
    margin: auto;
}

.page-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 24px;
}

.page-heading h1 {
    margin: 0;
    font-size: 23px;
}

.page-heading p {
    margin: 7px 0 0;
    color: var(--muted);
    line-height: 1.5;
}

.muted {
    color: var(--muted);
}

/* STAT CARDS */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 25px;
}

.stat-card {
    min-height: 125px;
    padding: 20px;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: #fff;
}

.stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.stat-label {
    color: var(--muted);
    font-size: 12px;
}

.stat-icon {
    width: 35px;
    height: 35px;
    display: grid;
    place-items: center;
    border-radius: 9px;
    background: var(--primary-light);
    color: var(--primary);
    font-size: 17px;
}

.stat-value {
    margin-top: 15px;
    display: block;
    font-size: 25px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.stat-foot {
    margin-top: 6px;
    color: var(--muted);
    font-size: 11px;
}

/* PANELS */

.panel {
    padding: 22px;
    margin-bottom: 20px;
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 12px;
}

.panel-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 18px;
}

.panel-heading h2 {
    margin: 0;
    font-size: 16px;
}

.panel-heading p {
    margin: 5px 0 0;
    color: var(--muted);
    font-size: 12px;
}

.view-all {
    color: var(--primary);
    font-weight: 700;
    font-size: 12px;
}

/* TABLES */

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    white-space: nowrap;
}

th {
    padding: 12px 13px;
    text-align: left;
    background: #f7f9fa;
    color: #75858b;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .5px;
    font-weight: 700;
}

td {
    padding: 14px 13px;
    border-bottom: 1px solid var(--border);
    font-size: 12px;
    vertical-align: middle;
}

tbody tr:last-child td {
    border-bottom: 0;
}

/* STATUS */

.badge {
    display: inline-flex;
    align-items: center;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    text-transform: capitalize;
}

.badge.success {
    color: var(--green);
    background: var(--green-bg);
}

.badge.warning {
    color: var(--orange);
    background: var(--orange-bg);
}

.badge.danger {
    color: var(--red);
    background: var(--red-bg);
}

/* BUTTONS */

.btn {
    min-height: 36px;
    padding: 8px 13px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 0;
    border-radius: 7px;
    cursor: pointer;
    font-size: 11px;
    font-weight: 700;
    transition: .2s;
}

.btn-primary {
    background: var(--primary);
    color: white;
}

.btn-primary:hover {
    background: var(--primary-dark);
}

.btn-danger {
    background: var(--red-bg);
    color: var(--red);
}

.btn-light {
    background: #f0f4f5;
    color: var(--text);
}

.btn-small {
    min-height: 30px;
    padding: 6px 9px;
}

.action-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
}

/* FORMS */

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 15px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.form-group label {
    font-size: 12px;
    font-weight: 700;
}

.form-group input,
.form-group select,
.inline-form select {
    width: 100%;
    min-height: 41px;
    padding: 9px 11px;
    border: 1px solid #dce5e7;
    border-radius: 7px;
    background: #fff;
    outline: none;
}

.form-group input:focus,
.form-group select:focus,
.inline-form select:focus {
    border-color: var(--primary);
}

.form-actions {
    grid-column: 1 / -1;
    margin-top: 5px;
}

.inline-form {
    display: inline-flex;
    gap: 7px;
    align-items: center;
}

.inline-form select {
    min-width: 145px;
    min-height: 34px;
}

/* ORDER CARDS */

.order-card {
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 19px;
    margin-bottom: 15px;
    background: #fff;
}

.order-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 17px;
}

.order-header h3 {
    margin: 0;
    font-size: 15px;
}

.order-header small {
    display: block;
    margin-top: 5px;
    color: var(--muted);
}

.detail-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 16px;
}

.detail-item small {
    display: block;
    margin-bottom: 5px;
    color: var(--muted);
    font-size: 10px;
}

.detail-item strong {
    font-size: 12px;
    overflow-wrap: anywhere;
}

.address-box {
    padding: 12px;
    margin: 12px 0;
    border-radius: 8px;
    background: #f7f9fa;
    line-height: 1.6;
    font-size: 12px;
}

.order-actions {
    margin-top: 15px;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}

/* ALERTS */

.alert {
    padding: 13px 16px;
    margin-bottom: 20px;
    border-radius: 8px;
    font-size: 12px;
    line-height: 1.5;
}

.alert-success {
    color: var(--green);
    background: var(--green-bg);
}

.alert-danger {
    color: var(--red);
    background: var(--red-bg);
}

/* EMPTY */

.empty-state {
    padding: 35px 20px;
    text-align: center;
    color: var(--muted);
    background: #fff;
    border: 1px dashed #dce5e7;
    border-radius: 10px;
}

/* FOOTER */

.owner-footer {
    padding: 18px 30px;
    border-top: 1px solid var(--border);
    color: var(--muted);
    font-size: 11px;
}

/* MOBILE */

.sidebar-overlay {
    display: none;
}

@media (max-width: 1100px) {
    .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 760px) {
    .owner-sidebar {
        transform: translateX(-100%);
    }

    .owner-sidebar.open {
        transform: translateX(0);
    }

    .owner-main {
        margin-left: 0;
    }

    .menu-toggle {
        display: block;
    }

    .owner-topbar {
        height: 65px;
        padding: 0 15px;
    }

    .topbar-date,
    .topbar-user strong {
        display: none;
    }

    .owner-content {
        padding: 22px 15px 35px;
    }

    .stats-grid {
        gap: 10px;
    }

    .stat-card {
        min-height: 110px;
        padding: 14px;
    }

    .stat-value {
        font-size: 21px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .detail-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .panel {
        padding: 16px;
    }

    .sidebar-overlay.show {
        display: block;
        position: fixed;
        inset: 0;
        z-index: 90;
        background: rgba(0,0,0,.45);
    }
}

@media (max-width: 420px) {
    .stats-grid {
        grid-template-columns: 1fr 1fr;
    }

    .detail-grid {
        grid-template-columns: 1fr 1fr;
    }

    .page-heading h1 {
        font-size: 20px;
    }
}
</style>
</head>

<body>

<div class="owner-layout">

    <!-- SIDEBAR -->
    <aside class="owner-sidebar" id="ownerSidebar">

        <div class="sidebar-brand">
            <div class="brand-icon">W</div>
            <div class="brand-text">
                <strong>Water Supply</strong>
                <small>Management System</small>
            </div>
        </div>

        <div class="sidebar-section">Main Menu</div>

        <nav class="sidebar-nav">

            <a href="<?= owner_url('overview') ?>"
               class="sidebar-link <?= $tab === 'overview' ? 'active' : '' ?>">
                <span class="sidebar-icon">▦</span>
                <span>Dashboard</span>
            </a>

            <a href="<?= owner_url('orders') ?>"
               class="sidebar-link <?= $tab === 'orders' ? 'active' : '' ?>">
                <span class="sidebar-icon">▤</span>
                <span>Orders</span>
            </a>

            <a href="<?= owner_url('customers') ?>"
               class="sidebar-link <?= $tab === 'customers' ? 'active' : '' ?>">
                <span class="sidebar-icon">♙</span>
                <span>Customers</span>
            </a>

            <a href="<?= owner_url('riders') ?>"
               class="sidebar-link <?= $tab === 'riders' ? 'active' : '' ?>">
                <span class="sidebar-icon">♧</span>
                <span>Delivery Team</span>
            </a>

            <a href="<?= owner_url('inventory') ?>"
            class="sidebar-link <?= $tab === 'inventory' ? 'active' : '' ?>">
                <span class="sidebar-icon">📦</span>
                <span>Inventory</span>
            </a>

            <a href="<?= owner_url('products') ?>"
               class="sidebar-link <?= $tab === 'products' ? 'active' : '' ?>">
                <span class="sidebar-icon">▣</span>
                <span>Products</span>
            </a>

            <a href="<?= owner_url('payments') ?>"
               class="sidebar-link <?= $tab === 'payments' ? 'active' : '' ?>">
                <span class="sidebar-icon">＄</span>
                <span>Payments</span>
            </a>

        </nav>

        <div class="sidebar-section">Account</div>

        <nav class="sidebar-nav">
            <a href="<?= owner_url('settings') ?>" class="sidebar-link <?= $tab === 'settings' ? 'active' : '' ?>">
                <span class="sidebar-icon">⚙</span>
                <span>Profile Settings</span>
            </a>
            <a href="<?= e(app_url('auth/logout.php')) ?>" class="sidebar-link">
                <span class="sidebar-icon">⇥</span>
                <span>Logout</span>
            </a>
        </nav>

        <div class="sidebar-bottom">
            <div class="sidebar-profile">
                <div class="profile-avatar" style="width: 50px; height: 50px;">
                    <?php if (!empty($user['profile_image'])): ?>
                        <a href="<?= e(profile_image_url($user['profile_image'], $owner_id)) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open profile image in a new tab" style="display:inline-block; width: 50px; height: 50px;"><img src="<?= e(profile_image_url($user['profile_image'], $owner_id)) ?>" alt="Your profile picture"></a>
                    <?php else: ?>
                        <?= strtoupper(substr($user['name'] ?? 'O', 0, 1)) ?>
                    <?php endif; ?>
                </div>
                <div class="profile-details">
                    <strong><?= owner_h($user['name'] ?? 'Owner') ?></strong>
                    <small>Supplier Owner</small>
                </div>
            </div>
        </div>

    </aside>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- MAIN AREA -->
    <div class="owner-main">

        <!-- TOPBAR -->
        <header class="owner-topbar">

            <div class="topbar-left">

                <button class="menu-toggle" id="menuToggle" type="button">
                    ☰
                </button>

                <div>
                    <div class="topbar-title">
                        <?= owner_h(ucfirst($tab === 'riders' ? 'Delivery Team' : $tab)) ?>
                    </div>
                    <div class="topbar-subtitle">
                        Welcome back, <?= owner_h($user['name'] ?? 'Owner') ?>
                    </div>
                </div>

            </div>

            <div class="topbar-right">

                <div class="topbar-date">
                    <?= date('D, d M Y') ?>
                </div>

                <div class="topbar-user">
                    <div class="profile-avatar" style="width: 50px; height: 50px;">
                        <?php if (!empty($user['profile_image'])): ?>
                            <a href="<?= e(profile_image_url($user['profile_image'], $owner_id)) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open profile image in a new tab" style="display:inline-block; width: 50px; height: 50px;"><img src="<?= e(profile_image_url($user['profile_image'], $owner_id)) ?>" alt="Your profile picture"></a>
                        <?php else: ?>
                            <?= strtoupper(substr($user['name'] ?? 'O', 0, 1)) ?>
                        <?php endif; ?>
                    </div>
                    <strong><?= owner_h($user['name'] ?? 'Owner') ?></strong>
                </div>

            </div>

        </header>


        <!-- CONTENT -->
        <main class="owner-content">

            <?php if ($notice): ?>
                <div class="alert alert-success">
                    <?= owner_h($notice) ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <?= owner_h($error) ?>
                </div>
            <?php endif; ?>


            <?php if ($tab === 'overview'): ?>

                <div class="page-heading">
                    <div>
                        <h1>Dashboard Overview</h1>
                        <p>Monitor your water supply business and daily operations.</p>
                    </div>
                </div>

                <div class="stats-grid">

                    <div class="stat-card">
                        <div class="stat-top">
                            <span class="stat-label">Total Orders</span>
                            <span class="stat-icon">▤</span>
                        </div>
                        <strong class="stat-value"><?= $total_orders ?></strong>
                        <div class="stat-foot">All registered orders</div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-top">
                            <span class="stat-label">Pending Orders</span>
                            <span class="stat-icon">◷</span>
                        </div>
                        <strong class="stat-value"><?= $pending_orders ?></strong>
                        <div class="stat-foot">Awaiting confirmation</div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-top">
                            <span class="stat-label">Customers</span>
                            <span class="stat-icon">♙</span>
                        </div>
                        <strong class="stat-value"><?= $total_customers ?></strong>
                        <div class="stat-foot">Approved customers</div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-top">
                            <span class="stat-label">Pending Approvals</span>
                            <span class="stat-icon">◷</span>
                        </div>
                        <strong class="stat-value"><?= $pending_customers ?></strong>
                        <div class="stat-foot">Customer registrations</div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-top">
                            <span class="stat-label">Active Riders</span>
                            <span class="stat-icon">♧</span>
                        </div>
                        <strong class="stat-value"><?= $total_riders ?></strong>
                        <div class="stat-foot">Delivery team members</div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-top">
                            <span class="stat-label">Received Payments</span>
                            <span class="stat-icon">＄</span>
                        </div>
                        <strong class="stat-value"><?= owner_money($total_received) ?></strong>
                        <div class="stat-foot">Verified payment records</div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-top">
                            <span class="stat-label">Pending Payments</span>
                            <span class="stat-icon">◷</span>
                        </div>
                        <strong class="stat-value"><?= $pending_payments ?></strong>
                        <div class="stat-foot">Awaiting verification</div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-top">
                            <span class="stat-label">Outstanding Amount</span>
                            <span class="stat-icon">₨</span>
                        </div>
                        <strong class="stat-value"><?= owner_money($outstanding_amount) ?></strong>
                        <div class="stat-foot">Orders with pending payment status</div>
                    </div>

                </div>


                <section class="panel">

                    <div class="panel-heading">
                        <div>
                            <h2>Recent Orders</h2>
                            <p>Latest customer orders</p>
                        </div>

                        <a class="view-all" href="<?= owner_url('orders') ?>">
                            View All Orders →
                        </a>
                    </div>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Order Number</th>
                                    <th>Customer</th>
                                    <th>Amount</th>
                                    <th>Bottle Deposit</th>
                                    <th>Payment</th>
                                    <th>Order Status</th>
                                    <th>Date</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php if (!$recent_orders): ?>

                                <tr>
                                    <td colspan="7">No orders found.</td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($recent_orders as $order): ?>

                                    <tr>
                                        <td><strong><?= owner_h($order['order_number']) ?></strong></td>
                                        <td><?= owner_h($order['customer_name'] ?? 'Customer') ?></td>
                                        <td><?= owner_money($order['total']) ?></td>
                                        <td><?= owner_money($order['bottle_deposit'] ?? 0) ?></td>
                                        <td>
                                            <span class="badge <?= owner_badge($order['payment_status']) ?>">
                                                <?= owner_h($order['payment_status']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge <?= owner_badge($order['order_status']) ?>">
                                                <?= owner_h(str_replace('_', ' ', $order['order_status'])) ?>
                                            </span>
                                        </td>
                                        <td><?= owner_date($order['created_at']) ?></td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                            </tbody>
                        </table>
                    </div>

                </section>


            <?php elseif ($tab === 'orders'): ?>

                <div class="page-heading">
                    <div>
                        <h1>Orders Management</h1>
                        <p>Confirm customer orders and assign riders for delivery.</p>
                    </div>
                </div>

                <?php if (!$orders): ?>

                    <div class="empty-state">No orders available.</div>

                <?php else: ?>

                    <?php foreach ($orders as $order): ?>

                        <section class="order-card">

                            <div class="order-header">
                                <div>
                                    <h3><?= owner_h($order['order_number']) ?></h3>
                                    <small><?= owner_date($order['created_at']) ?></small>
                                </div>

                                <span class="badge <?= owner_badge($order['order_status']) ?>">
                                    <?= owner_h(str_replace('_', ' ', $order['order_status'])) ?>
                                </span>
                            </div>

                            <div class="detail-grid">

                                <div class="detail-item">
                                    <small>Customer</small>
                                    <strong><?= owner_h($order['customer_name'] ?? 'Customer') ?></strong>
                                </div>

                                <div class="detail-item">
                                    <small>Phone</small>
                                    <strong><?= owner_h($order['customer_phone'] ?? '—') ?></strong>
                                </div>

                                <div class="detail-item">
                                    <small>Order Total</small>
                                    <strong><?= owner_money($order['total']) ?></strong>
                                </div>

                                <div class="detail-item">
                                    <small>Payment Method</small>
                                    <strong><?= owner_h(str_replace('_', ' ', $order['payment_method'])) ?></strong>
                                </div>

                                <div class="detail-item">
                                    <small>Payment Status</small>
                                    <strong>
                                        <span class="badge <?= owner_badge($order['payment_status']) ?>">
                                            <?= owner_h($order['payment_status']) ?>
                                        </span>
                                    </strong>
                                </div>

                                <div class="detail-item">
                                    <small>Assigned Rider</small>
                                    <strong><?= owner_h($order['rider_name'] ?? 'Not assigned') ?></strong>
                                </div>

                            </div>

                            <div class="address-box">
                                <strong>Delivery Address</strong><br>
                                <?= nl2br(owner_h($order['delivery_address'])) ?>
                            </div>

                            <?php if (!empty($order_items[$order['id']])): ?>

                                <div class="table-wrap">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>Product</th>
                                                <th>Size</th>
                                                <th>Quantity</th>
                                                <th>Empty Bottles Returned</th>
                                                <th>Line Total</th>
                                            </tr>
                                        </thead>

                                        <tbody>

                                        <?php foreach ($order_items[$order['id']] as $item): ?>

                                            <tr>
                                                <td><?= owner_h($item['product_name']) ?></td>
                                                <td><?= owner_h($item['size_liters']) ?> L</td>
                                                <td><?= (int)$item['quantity'] ?></td>
                                                <td><?= (int)$item['empty_bottles_returned'] ?></td>
                                                <td><?= owner_money($item['line_total']) ?></td>
                                            </tr>

                                        <?php endforeach; ?>

                                        </tbody>
                                    </table>
                                </div>

                            <?php endif; ?>


                            <div class="order-actions">

                                <?php if ($order['order_status'] === 'pending'): ?>

                                    <form method="POST" action="<?= e(app_url('app/owner/dashboard.php?tab=orders')) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="order_status">
                                        <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                                        <input type="hidden" name="order_status" value="confirmed">

                                        <button class="btn btn-primary" type="submit">
                                            Confirm Order
                                        </button>
                                    </form>

                                    <form method="post" onsubmit="return confirm('Cancel this order?')">
                                        <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="order_status">
                                        <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                                        <input type="hidden" name="order_status" value="cancelled">

                                        <button class="btn btn-danger" type="submit">
                                            Cancel Order
                                        </button>
                                    </form>

                                <?php endif; ?>


                                <?php if (in_array($order['order_status'], ['confirmed', 'assigned'], true)): ?>

                                    <form method="post" class="inline-form">

                                        <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="assign_rider">
                                        <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">

                                        <select name="rider_id" required>
                                            <option value="">Select Rider</option>

                                            <?php foreach ($riders as $rider): ?>

                                                <?php if ($rider['status'] === 'active'): ?>

                                                    <option
                                                        value="<?= (int)$rider['id'] ?>"
                                                        <?= (int)$order['rider_id'] === (int)$rider['id'] ? 'selected' : '' ?>
                                                    >
                                                        <?= owner_h($rider['name']) ?>
                                                    </option>

                                                <?php endif; ?>

                                            <?php endforeach; ?>

                                        </select>

                                        <button class="btn btn-primary" type="submit">
                                            Assign Rider
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </div>

                        </section>

                    <?php endforeach; ?>

                <?php endif; ?>


            <?php elseif ($tab === 'customers'): ?>

                <?php if ($selectedCustomer): ?>

                    <div class="page-heading">
                        <div>
                            <h1><?= owner_h($selectedCustomer['name']) ?> — Account</h1>
                            <p><?= owner_h($selectedCustomer['phone']) ?> · Individual customer balance and payment record.</p>
                        </div>
                        <a class="btn btn-secondary" href="<?= owner_url('customers') ?>">← All Customers</a>
                    </div>

                    <div class="stats-grid">
                        <div class="stat-card"><div class="stat-label">Outstanding Balance</div><strong class="stat-value"><?= owner_money(max(0, $customerAccountBalance)) ?></strong><div class="stat-foot">Charges less verified receipts</div></div>
                        <div class="stat-card"><div class="stat-label">Account Credit</div><strong class="stat-value"><?= owner_money(max(0, -$customerAccountBalance)) ?></strong><div class="stat-foot">Customer credit / overpayment</div></div>
                        <div class="stat-card"><div class="stat-label">Credit Permission</div><strong class="stat-value" style="font-size:20px;"><?= (int)$selectedCustomer['credit_allowed'] === 1 ? 'Enabled' : 'Disabled' ?></strong><div class="stat-foot">Controls delivery without immediate cash collection</div></div>
                    </div>

                    <section class="panel">
                        <div class="panel-heading"><div><h2>Running Balance Permission</h2><p>Allow this customer to receive deliveries on account.</p></div></div>
                        <form method="post" class="action-row">
                            <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="toggle_customer_credit">
                            <input type="hidden" name="customer_id" value="<?= (int)$selectedCustomer['id'] ?>">
                            <select name="credit_allowed" required>
                                <option value="1" <?= (int)$selectedCustomer['credit_allowed'] === 1 ? 'selected' : '' ?>>Credit Allowed</option>
                                <option value="0" <?= (int)$selectedCustomer['credit_allowed'] === 0 ? 'selected' : '' ?>>Credit Disabled — collect payment on delivery</option>
                            </select>
                            <button class="btn btn-primary" type="submit">Save Setting</button>
                        </form>
                    </section>

                    <section class="panel">
                        <div class="panel-heading"><div><h2>Record Customer Payment</h2><p>Record a full or partial payment against one outstanding order.</p></div></div>
                        <?php if ($customerAccountOrders): ?>
                            <form method="post" class="form-grid">
                                <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                                <input type="hidden" name="action" value="record_customer_payment">
                                <input type="hidden" name="customer_id" value="<?= (int)$selectedCustomer['id'] ?>">
                                <div class="form-group">
                                    <label>Outstanding Order</label>
                                    <select name="order_id" required>
                                        <option value="">Choose order</option>
                                        <?php foreach ($customerAccountOrders as $accountOrder): ?>
                                            <option value="<?= (int)$accountOrder['id'] ?>"><?= owner_h($accountOrder['order_number']) ?> · Due <?= owner_money((float)$accountOrder['total'] - (float)$accountOrder['amount_paid']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group"><label>Amount Received (Rs.)</label><input type="number" name="amount" min="0.01" step="0.01" required></div>
                                <div class="form-group">
                                    <label>Payment Method</label>
                                    <select name="payment_method" required>
                                        <option value="cash">Cash</option><option value="easypaisa">EasyPaisa</option><option value="jazzcash">JazzCash</option><option value="bank_transfer">Bank Transfer</option>
                                    </select>
                                </div>
                                <div class="form-group"><label>Reference No. (Optional)</label><input type="text" name="reference_no" maxlength="100"></div>
                                <div class="form-group"><label>Notes (Optional)</label><input type="text" name="notes" maxlength="255"></div>
                                <div class="form-group"><button class="btn btn-primary" type="submit">Record Payment</button></div>
                            </form>
                        <?php else: ?>
                            <p>No outstanding orders. This customer has no payment due.</p>
                        <?php endif; ?>
                    </section>

                    <section class="panel">
                        <div class="panel-heading"><div><h2>Account Transaction History</h2><p>Order charges and payments recorded for this customer.</p></div></div>
                        <div class="table-wrap">
                            <table><thead><tr><th>Date</th><th>Type</th><th>Order</th><th>Method</th><th>Debit / Credit</th><th>Notes</th></tr></thead><tbody>
                            <?php if (!$customerAccountTransactions): ?><tr><td colspan="6">No account transactions found.</td></tr><?php else: ?>
                                <?php foreach ($customerAccountTransactions as $tx): ?>
                                    <tr>
                                        <td><?= owner_date($tx['created_at']) ?></td>
                                        <td><?= owner_h(ucwords(str_replace('_',' ',$tx['entry_type']))) ?></td>
                                        <td><?= owner_h($tx['order_number'] ?? '—') ?></td>
                                        <td><?= owner_h($tx['payment_method'] ? str_replace('_',' ',$tx['payment_method']) : '—') ?></td>
                                        <td><strong><?= in_array($tx['entry_type'], ['charge','debit_adjustment'], true) ? '− ' : '+ ' ?><?= owner_money($tx['amount']) ?></strong></td>
                                        <td><?= owner_h($tx['notes'] ?? '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody></table>
                        </div>
                    </section>

                <?php else: ?>

                <div class="page-heading">
                    <div>
                        <h1>Customers</h1>
                        <p>Review registrations and manage each customer's account and running balance.</p>
                    </div>
                </div>

                <section class="panel">

                    <div class="table-wrap">

                        <table>
                            <thead>
                                <tr>
                                    <th>Customer</th>
                                    <th>Phone</th>
                                    <th>Email</th>
                                    <th>Registration Date</th>
                                    <th>Credit</th>
                                    <th>Outstanding</th>
                                    <th>Status</th>
                                    <th>Account</th>
                                    <th>Action</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php if (!$customers): ?>

                                <tr>
                                    <td colspan="9">No customers found.</td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($customers as $customer): ?>

                                    <tr>

                                        <td><strong><?= owner_h($customer['name']) ?></strong></td>
                                        <td><?= owner_h($customer['phone']) ?></td>
                                        <td><?= owner_h($customer['email'] ?? '—') ?></td>
                                        <td><?= owner_date($customer['registered_at']) ?></td>
                                        <td><?= (int)$customer['credit_allowed'] === 1 ? 'Allowed' : 'Disabled' ?></td>
                                        <td><strong><?= owner_money(max(0, (float)$customer['outstanding_balance'])) ?></strong></td>
                                        <td>
                                            <span class="badge <?= owner_badge($customer['account_status']) ?>">
                                                <?= owner_h($customer['account_status']) ?>
                                            </span>
                                        </td>

                                        <td><a class="btn btn-primary btn-small" href="<?= owner_url('customers') ?>&customer_id=<?= (int)$customer['id'] ?>">View Account</a></td>

                                        <td>

                                            <?php if ($customer['account_status'] === 'pending'): ?>

                                                <div class="action-row">

                                                    <form method="post">
                                                        <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="approve_customer">
                                                        <input type="hidden" name="customer_id" value="<?= (int)$customer['id'] ?>">

                                                        <button class="btn btn-primary btn-small" type="submit">
                                                            Approve
                                                        </button>
                                                    </form>

                                                    <form method="post" onsubmit="return confirm('Reject this customer registration?')">
                                                        <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="reject_customer">
                                                        <input type="hidden" name="customer_id" value="<?= (int)$customer['id'] ?>">

                                                        <button class="btn btn-danger btn-small" type="submit">
                                                            Reject
                                                        </button>
                                                    </form>

                                                </div>

                                            <?php else: ?>

                                                —

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                            </tbody>
                        </table>

                    </div>

                </section>

                <?php endif; ?>


            <?php elseif ($tab === 'riders'): ?>

                <div class="page-heading">
                    <div>
                        <h1>Delivery Team</h1>
                        <p>Create and manage your delivery riders.</p>
                    </div>
                </div>

                <section class="panel">

                    <div class="panel-heading">
                        <div>
                            <h2>Add New Rider</h2>
                            <p>Create login credentials for your delivery staff.</p>
                        </div>
                    </div>

                    <form method="post" class="form-grid">

                        <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="create_rider">

                        <div class="form-group">
                            <label>Full Name</label>
                            <input type="text" name="name" required>
                        </div>

                        <div class="form-group">
                            <label>Phone Number</label>
                            <input type="text" name="phone" required>
                        </div>

                        <div class="form-group">
                            <label>Email Address (Optional)</label>
                            <input type="email" name="email">
                        </div>

                        <div class="form-group">
                            <label>Password</label>
                            <input type="password" name="password" minlength="8" required>
                        </div>

                        <div class="form-actions">
                            <button class="btn btn-primary" type="submit">
                                Create Rider Account
                            </button>
                        </div>

                    </form>

                </section>


                <section class="panel">

                    <div class="panel-heading">
                        <h2>Rider List</h2>
                        <span class="badge success"><?= count($riders) ?> Riders</span>
                    </div>

                    <div class="table-wrap">
                        <table>

                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Phone</th>
                                    <th>Email</th>
                                    <th>Status</th>
                                    <th>Joined</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php if (!$riders): ?>

                                <tr><td colspan="5">No riders created yet.</td></tr>

                            <?php else: ?>

                                <?php foreach ($riders as $rider): ?>

                                    <tr>
                                        <td><strong><?= owner_h($rider['name']) ?></strong></td>
                                        <td><?= owner_h($rider['phone']) ?></td>
                                        <td><?= owner_h($rider['email'] ?? '—') ?></td>
                                        <td>
                                            <span class="badge <?= owner_badge($rider['status']) ?>">
                                                <?= owner_h($rider['status']) ?>
                                            </span>
                                        </td>
                                        <td><?= owner_date($rider['created_at']) ?></td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                            </tbody>

                        </table>
                    </div>

                </section>


            <?php elseif ($tab === 'products'): ?>

                <div class="page-heading">
                    <div>
                        <h1>Products</h1>
                        <p>Manage water bottle sizes, selling prices and bottle deposits.</p>
                    </div>
                </div>

                <section class="panel">

                    <div class="panel-heading">
                        <h2>Add New Product</h2>
                    </div>

                    <form method="post" class="form-grid">

                        <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="save_product">

                        <div class="form-group">
                            <label>Product Name</label>
                            <input type="text" name="product_name" placeholder="19 Liter Water Bottle" required>
                        </div>

                        <div class="form-group">
                            <label>Size (Liters)</label>
                            <input type="number" name="size_liters" min="0.1" step="0.1" required>
                        </div>

                        <div class="form-group">
                            <label>Selling Price (Rs.)</label>
                            <input type="number" name="price" min="0" step="0.01" required>
                        </div>

                        <div class="form-group">
                            <label>Empty Bottle Deposit (Rs.)</label>
                            <input type="number" name="bottle_deposit" min="0" step="0.01" value="0" required>
                        </div>

                        <div class="form-actions">
                            <button class="btn btn-primary" type="submit">
                                Add Product
                            </button>
                        </div>

                    </form>

                </section>


                <section class="panel">

                    <div class="panel-heading">
                        <h2>Product List</h2>
                    </div>

                    <div class="table-wrap">

                        <table>
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Size</th>
                                    <th>Price</th>
                                    <th>Bottle Deposit</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php if (!$products): ?>

                                <tr><td colspan="6">No products added yet.</td></tr>

                            <?php else: ?>

                                <?php foreach ($products as $product): ?>

                                    <tr>

                                        <td><strong><?= owner_h($product['name']) ?></strong></td>
                                        <td><?= owner_h($product['size_liters']) ?> L</td>
                                        <td><?= owner_money($product['price']) ?></td>
                                        <td><?= owner_money($product['bottle_deposit']) ?></td>

                                        <td>
                                            <span class="badge <?= (int)$product['is_active'] ? 'success' : 'danger' ?>">
                                                <?= (int)$product['is_active'] ? 'Active' : 'Inactive' ?>
                                            </span>
                                        </td>

                                        <td>

                                            <form method="post">

                                                <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="toggle_product">
                                                <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">

                                                <button class="btn btn-light btn-small" type="submit">
                                                    <?= (int)$product['is_active'] ? 'Deactivate' : 'Activate' ?>
                                                </button>

                                            </form>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                            </tbody>
                        </table>

                    </div>

                </section>


            <?php elseif ($tab === 'payments'): ?>

                <div class="page-heading">
                    <div>
                        <h1>Payments</h1>
                        <p>Review customer payment submissions and verify received payments.</p>
                    </div>
                </div>

                <div class="stats-grid">

                    <div class="stat-card">
                        <div class="stat-top">
                            <span class="stat-label">Verified Payments</span>
                            <span class="stat-icon">✓</span>
                        </div>
                        <strong class="stat-value"><?= owner_money($total_received) ?></strong>
                        <div class="stat-foot">Total verified payment records</div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-top">
                            <span class="stat-label">Awaiting Verification</span>
                            <span class="stat-icon">◷</span>
                        </div>
                        <strong class="stat-value"><?= $pending_payments ?></strong>
                        <div class="stat-foot">Pending payment submissions</div>
                    </div>

                </div>


                <section class="panel">

                    <div class="table-wrap">

                        <table>
                            <thead>
                                <tr>
                                    <th>Order</th>
                                    <th>Customer</th>
                                    <th>Amount</th>
                                    <th>Method</th>
                                    <th>Reference</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php if (!$payments): ?>

                                <tr><td colspan="7">No payment records found.</td></tr>

                            <?php else: ?>

                                <?php foreach ($payments as $payment): ?>

                                    <tr>

                                        <td><?= owner_h($payment['order_number'] ?? ('#' . $payment['order_id'])) ?></td>

                                        <td><?= owner_h($payment['customer_name'] ?? 'Customer') ?></td>

                                        <td><strong><?= owner_money($payment['amount']) ?></strong></td>

                                        <td><?= owner_h(str_replace('_', ' ', $payment['payment_method'])) ?></td>

                                        <td><?= owner_h($payment['reference_no'] ?? '—') ?></td>

                                        <td>
                                            <span class="badge <?= owner_badge($payment['status']) ?>">
                                                <?= owner_h($payment['status']) ?>
                                            </span>
                                        </td>

                                        <td>

                                            <?php if ($payment['status'] === 'pending'): ?>

                                                <div class="action-row">

                                                    <form method="post">
                                                        <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="verify_payment">
                                                        <input type="hidden" name="payment_id" value="<?= (int)$payment['id'] ?>">

                                                        <button class="btn btn-primary btn-small" type="submit">
                                                            Verify
                                                        </button>
                                                    </form>

                                                    <form method="post" onsubmit="return confirm('Reject this payment?')">
                                                        <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="reject_payment">
                                                        <input type="hidden" name="payment_id" value="<?= (int)$payment['id'] ?>">

                                                        <button class="btn btn-danger btn-small" type="submit">
                                                            Reject
                                                        </button>
                                                    </form>

                                                </div>

                                            <?php else: ?>

                                                —

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                            </tbody>
                        </table>

                    </div>

                </section>


            <?php elseif ($tab === 'settings'): ?>

                <div class="page-heading">
                    <div>
                        <h1>Profile Settings</h1>
                        <p>Update your owner profile picture.</p>
                    </div>
                </div>

                <section class="panel">
                    <div class="panel-heading">
                        <div><h2>Profile picture</h2><p>Only you and Master Admin can view this picture.</p></div>
                    </div>
                    <?php if (!empty($user['profile_image'])): ?>
                        <a href="<?= e(profile_image_url($user['profile_image'], $owner_id)) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open profile image in a new tab" style="display:inline-block;"><img class="account-profile-image" src="<?= e(profile_image_url($user['profile_image'], $owner_id)) ?>" alt="Your profile picture"></a>
                    <?php endif; ?>
                    <form method="POST" enctype="multipart/form-data" class="compact-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="upload_profile_image">
                        <div class="field">
                            <label>Choose image (JPG, PNG or WebP · max 5 MB)</label>
                            <input type="file" name="profile_image" accept="image/jpeg,image/png,image/webp" required>
                        </div>
                        <button type="submit" class="primary-btn">Upload profile picture</button>
                    </form>
                </section>


            <?php elseif ($tab === 'inventory'): ?>

                <div class="page-heading">
                    <div>
                        <h1>Bottle Inventory</h1>
                        <p>Manage supplier stock, rider bottle transfers and empty bottle returns.</p>
                    </div>
                </div>

                <!-- SUPPLIER STOCK -->
                <section class="panel">

                    <div class="panel-heading">
                        <div>
                            <h2>Supplier Stock</h2>
                            <p>Current full and empty bottle quantities at your supplier location.</p>
                        </div>
                        <span class="badge success"><?= count($inventoryProducts) ?> Products</span>
                    </div>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Size</th>
                                    <th>Full Bottles</th>
                                    <th>Empty Bottles</th>
                                    <th>Stock Action</th>
                                </tr>
                            </thead>
                            <tbody>

                            <?php if (!$inventoryProducts): ?>
                                <tr><td colspan="5">No active products found. Add products first.</td></tr>
                            <?php else: ?>

                                <?php foreach ($inventoryProducts as $product): ?>
                                    <tr>
                                        <td><strong><?= owner_h($product['name']) ?></strong></td>
                                        <td><?= owner_h($product['size_liters']) ?> L</td>
                                        <td>
                                            <strong><?= (int)$product['full_bottles'] ?></strong>
                                        </td>
                                        <td>
                                            <strong><?= (int)$product['empty_bottles'] ?></strong>
                                        </td>
                                        <td>
                                            <?php if (empty($product['inventory_id'])): ?>

                                                <form method="post" class="inline-form">
                                                    <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="set_opening_stock">
                                                    <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">

                                                    <input type="number" name="full_bottles" min="0" value="0" required placeholder="Full" style="width:75px">
                                                    <input type="number" name="empty_bottles" min="0" value="0" required placeholder="Empty" style="width:75px">

                                                    <button class="btn btn-primary btn-small" type="submit">
                                                        Set Opening
                                                    </button>
                                                </form>

                                            <?php else: ?>

                                                <form method="post" class="inline-form">
                                                    <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="adjust_supplier_stock">
                                                    <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">

                                                    <input type="number" name="full_delta" step="1" value="0" required style="width:75px" title="Full bottle adjustment">
                                                    <input type="number" name="empty_delta" step="1" value="0" required style="width:75px" title="Empty bottle adjustment">
                                                    <input type="text" name="notes" placeholder="Reason" style="width:110px">

                                                    <button class="btn btn-light btn-small" type="submit">
                                                        Adjust
                                                    </button>
                                                </form>

                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>

                            <?php endif; ?>

                            </tbody>
                        </table>
                    </div>

                    <p class="muted" style="font-size:11px;margin:15px 0 0">
                        For adjustments, use positive numbers to add stock and negative numbers to reduce stock.
                    </p>

                </section>


                <!-- ISSUE FULL BOTTLES -->
                <section class="panel">

                    <div class="panel-heading">
                        <div>
                            <h2>Issue Bottles to Rider</h2>
                            <p>Transfer full bottles from supplier stock to a delivery rider.</p>
                        </div>
                    </div>

                    <?php if (!$inventoryRiders || !$inventoryProducts): ?>

                        <div class="empty-state">
                            Add an active rider and product before issuing bottles.
                        </div>

                    <?php else: ?>

                        <form method="post" class="form-grid">

                            <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="issue_bottles">

                            <div class="form-group">
                                <label>Select Rider</label>
                                <select name="rider_id" required>
                                    <option value="">Choose Rider</option>
                                    <?php foreach ($inventoryRiders as $rider): ?>
                                        <option value="<?= (int)$rider['id'] ?>">
                                            <?= owner_h($rider['name']) ?> — <?= owner_h($rider['phone']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label>Select Bottle Product</label>
                                <select name="product_id" required>
                                    <option value="">Choose Product</option>
                                    <?php foreach ($inventoryProducts as $product): ?>
                                        <?php if (!empty($product['inventory_id']) && (int)$product['full_bottles'] > 0): ?>
                                            <option value="<?= (int)$product['id'] ?>">
                                                <?= owner_h($product['name']) ?>
                                                — Available: <?= (int)$product['full_bottles'] ?>
                                            </option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label>Quantity of Full Bottles</label>
                                <input type="number" name="quantity" min="1" step="1" required>
                            </div>

                            <div class="form-actions">
                                <button class="btn btn-primary" type="submit">
                                    Issue Bottles to Rider
                                </button>
                            </div>

                        </form>

                    <?php endif; ?>

                </section>


                <!-- RECEIVE EMPTY BOTTLES -->
                <section class="panel">

                    <div class="panel-heading">
                        <div>
                            <h2>Receive Empty Bottles</h2>
                            <p>Record empty bottles physically returned by a rider to the supplier.</p>
                        </div>
                    </div>

                    <?php if (!$inventoryRiders || !$inventoryProducts): ?>

                        <div class="empty-state">
                            No riders or products available.
                        </div>

                    <?php else: ?>

                        <form method="post" class="form-grid">

                            <input type="hidden" name="csrf_token" value="<?= owner_h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="receive_empties">

                            <div class="form-group">
                                <label>Select Rider</label>
                                <select name="rider_id" required>
                                    <option value="">Choose Rider</option>
                                    <?php foreach ($inventoryRiders as $rider): ?>
                                        <option value="<?= (int)$rider['id'] ?>">
                                            <?= owner_h($rider['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label>Select Bottle Product</label>
                                <select name="product_id" required>
                                    <option value="">Choose Product</option>
                                    <?php foreach ($inventoryProducts as $product): ?>
                                        <option value="<?= (int)$product['id'] ?>">
                                            <?= owner_h($product['name']) ?>
                                            — <?= owner_h($product['size_liters']) ?> L
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label>Empty Bottles Received</label>
                                <input type="number" name="quantity" min="1" step="1" required>
                            </div>

                            <div class="form-actions">
                                <button class="btn btn-primary" type="submit">
                                    Receive Empty Bottles
                                </button>
                            </div>

                        </form>

                    <?php endif; ?>

                </section>


                <!-- RIDER STOCK -->
                <section class="panel">

                    <div class="panel-heading">
                        <div>
                            <h2>Rider Bottle Stock</h2>
                            <p>Full and empty bottles currently recorded against each rider.</p>
                        </div>
                    </div>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Rider</th>
                                    <th>Product</th>
                                    <th>Size</th>
                                    <th>Full Bottles</th>
                                    <th>Empty Bottles</th>
                                </tr>
                            </thead>
                            <tbody>

                            <?php if (!$riderStockRows): ?>

                                <tr><td colspan="5">No rider stock recorded yet.</td></tr>

                            <?php else: ?>

                                <?php foreach ($riderStockRows as $stock): ?>
                                    <tr>
                                        <td><strong><?= owner_h($stock['rider_name']) ?></strong></td>
                                        <td><?= owner_h($stock['product_name']) ?></td>
                                        <td><?= owner_h($stock['size_liters']) ?> L</td>
                                        <td><?= (int)$stock['full_bottles'] ?></td>
                                        <td><?= (int)$stock['empty_bottles'] ?></td>
                                    </tr>
                                <?php endforeach; ?>

                            <?php endif; ?>

                            </tbody>
                        </table>
                    </div>

                </section>


                <!-- CUSTOMER BOTTLE LEDGER -->
                <section class="panel">
                    <div class="panel-heading">
                        <div>
                            <h2>Customer Bottle Ledger</h2>
                            <p>Reusable bottles currently held by customers, including deliveries and empty returns.</p>
                        </div>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Customer</th>
                                    <th>Phone</th>
                                    <th>Product</th>
                                    <th>Size</th>
                                    <th>Delivered</th>
                                    <th>Empty Returned</th>
                                    <th>Currently Held</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (!$customerBottleRows): ?>
                                <tr><td colspan="7">No customer bottle movements recorded yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($customerBottleRows as $bottleRow): ?>
                                    <tr>
                                        <td><strong><?= owner_h($bottleRow['customer_name']) ?></strong></td>
                                        <td><?= owner_h($bottleRow['customer_phone']) ?></td>
                                        <td><?= owner_h($bottleRow['product_name']) ?></td>
                                        <td><?= owner_h($bottleRow['size_liters']) ?> L</td>
                                        <td><?= (int)$bottleRow['delivered_quantity'] ?></td>
                                        <td><?= (int)$bottleRow['empty_returned'] ?></td>
                                        <td><strong><?= (int)$bottleRow['bottles_held'] ?></strong></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>


                <!-- STOCK MOVEMENT HISTORY -->
                <section class="panel">

                    <div class="panel-heading">
                        <div>
                            <h2>Stock Movement History</h2>
                            <p>Latest 30 inventory transactions.</p>
                        </div>
                    </div>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Product</th>
                                    <th>Movement</th>
                                    <th>Rider</th>
                                    <th>Full Qty</th>
                                    <th>Empty Qty</th>
                                    <th>Notes</th>
                                </tr>
                            </thead>
                            <tbody>

                            <?php if (!$stockMovements): ?>

                                <tr><td colspan="7">No stock movements recorded yet.</td></tr>

                            <?php else: ?>

                                <?php foreach ($stockMovements as $movement): ?>
                                    <tr>
                                        <td><?= owner_date($movement['created_at']) ?></td>
                                        <td><?= owner_h($movement['product_name']) ?></td>
                                        <td>
                                            <span class="badge <?= $movement['movement_type'] === 'adjustment' ? 'warning' : 'success' ?>">
                                                <?= owner_h(str_replace('_', ' ', $movement['movement_type'])) ?>
                                            </span>
                                        </td>
                                        <td><?= owner_h($movement['rider_name'] ?? '—') ?></td>
                                        <td><?= (int)$movement['full_quantity'] ?></td>
                                        <td><?= (int)$movement['empty_quantity'] ?></td>
                                        <td><?= owner_h($movement['notes'] ?? '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>

                            <?php endif; ?>

                            </tbody>
                        </table>
                    </div>

                </section>


            <?php endif; ?>

        </main>

        <footer class="owner-footer">
            <?= owner_h(APP_NAME) ?> · Owner Management Panel
        </footer>

    </div>

</div>

<script>
(function () {

    const sidebar = document.getElementById('ownerSidebar');
    const toggle = document.getElementById('menuToggle');
    const overlay = document.getElementById('sidebarOverlay');

    function openSidebar() {
        sidebar.classList.add('open');
        overlay.classList.add('show');
    }

    function closeSidebar() {
        sidebar.classList.remove('open');
        overlay.classList.remove('show');
    }

    if (toggle) {
        toggle.addEventListener('click', function () {
            if (sidebar.classList.contains('open')) {
                closeSidebar();
            } else {
                openSidebar();
            }
        });
    }

    if (overlay) {
        overlay.addEventListener('click', closeSidebar);
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeSidebar();
        }
    });

})();
</script>

</body>
</html>
