<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/profile-images.php';

$required_role = 'rider';
require_once __DIR__ . '/../../includes/role-check.php';

$user = current_user();

$rider_id = (int)$user['id'];
$supplier_id = (int)$user['supplier_id'];

$tab = $_GET['tab'] ?? 'overview';

$allowed_tabs = ['overview', 'deliveries', 'completed', 'bottles', 'profile'];

if (!in_array($tab, $allowed_tabs, true)) {
    $tab = 'overview';
}

$notice = $_GET['success'] ?? '';
$error = '';

/* -------------------------------------------------
   HELPERS
------------------------------------------------- */

function rider_url($tab = 'overview') {
    return app_url('app/rider/dashboard.php?tab=' . urlencode($tab));
}

function rider_money($amount) {
    return 'Rs. ' . number_format((float)$amount, 2);
}

function rider_status_class($status) {
    $classes = [
        'pending' => 'warning',
        'confirmed' => 'info',
        'assigned' => 'purple',
        'out_for_delivery' => 'orange',
        'delivered' => 'success',
        'cancelled' => 'danger',
    ];

    return $classes[$status] ?? 'default';
}

/* -------------------------------------------------
   POST ACTIONS
------------------------------------------------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = $_POST['action'] ?? '';

    try {

        if ($action === 'upload_profile_image') {
            profile_image_upload($pdo, $rider_id, 'rider', $supplier_id, $_FILES['profile_image'] ?? []);
            redirect('app/rider/dashboard.php?tab=profile&success=' . urlencode('Profile picture updated successfully.'));
        }

        /* START DELIVERY */

        if ($action === 'start_delivery') {

            $order_id = (int)($_POST['order_id'] ?? 0);

            $stmt = $pdo->prepare("
                UPDATE orders
                SET order_status = 'out_for_delivery'
                WHERE id = ?
                  AND rider_id = ?
                  AND supplier_id = ?
                  AND order_status = 'assigned'
            ");

            $stmt->execute([
                $order_id,
                $rider_id,
                $supplier_id
            ]);

            if ($stmt->rowCount() < 1) {
                throw new Exception('This delivery could not be started.');
            }

            redirect(
                'app/rider/dashboard.php?tab=deliveries&success=' .
                urlencode('Delivery started successfully.')
            );
        }

        /* COMPLETE DELIVERY */

        
        if ($action === 'deliver_order') {

            $order_id = (int)($_POST['order_id'] ?? 0);
            $cash_collected = isset($_POST['cash_collected']);

            $pdo->beginTransaction();

            /* Lock and validate the order */

            $stmt = $pdo->prepare("
                SELECT o.id, o.customer_id, o.order_number, o.total, o.payment_method, o.payment_status,
                       c.credit_allowed
                FROM orders o
                INNER JOIN customers c ON c.id = o.customer_id
                WHERE o.id = ?
                AND o.rider_id = ?
                AND o.supplier_id = ?
                AND o.order_status IN ('assigned', 'out_for_delivery')
                FOR UPDATE
            ");

            $stmt->execute([
                $order_id,
                $rider_id,
                $supplier_id
            ]);

            $order = $stmt->fetch();

            if (!$order) {
                throw new Exception(
                    'This order is not assigned to you or cannot be delivered.'
                );
            }

            /* Validate cash collection */

            if (
                $order['payment_method'] === 'cash' &&
                $order['payment_status'] !== 'paid' &&
                (int)$order['credit_allowed'] !== 1 &&
                !$cash_collected
            ) {
                throw new Exception(
                    'Please confirm cash collection before completing this order.'
                );
            }

            /* Load order items */

            $itemStmt = $pdo->prepare("
                SELECT id, product_id, product_name, quantity
                FROM order_items
                WHERE order_id = ?
                ORDER BY id ASC
            ");

            $itemStmt->execute([$order_id]);

            $items = $itemStmt->fetchAll();

            if (!$items) {
                throw new Exception('No products were found in this order.');
            }

            $returned = $_POST['empty_bottles'] ?? [];

            /* Prepare inventory queries */

            $stockStmt = $pdo->prepare("
                SELECT id, full_bottles, empty_bottles
                FROM rider_inventory
                WHERE supplier_id = ?
                AND rider_id = ?
                AND product_id = ?
                FOR UPDATE
            ");

            $updateStock = $pdo->prepare("
                UPDATE rider_inventory
                SET full_bottles = full_bottles - ?,
                    empty_bottles = empty_bottles + ?
                WHERE id = ?
            ");

            $movementStmt = $pdo->prepare("
                INSERT INTO stock_movements (
                    supplier_id,
                    product_id,
                    movement_type,
                    rider_id,
                    order_id,
                    from_location,
                    to_location,
                    full_quantity,
                    empty_quantity,
                    notes,
                    created_by
                ) VALUES (
                    ?, ?, 'delivery', ?, ?, 'rider', 'rider',
                    ?, ?, ?, ?
                )
            ");

            $updateItem = $pdo->prepare("
                UPDATE order_items
                SET empty_bottles_returned = ?
                WHERE id = ?
                AND order_id = ?
            ");

            /* Process each delivered product */

            foreach ($items as $item) {

                $item_id = (int)$item['id'];
                $product_id = (int)$item['product_id'];
                $quantity = (int)$item['quantity'];

                $empty_count = isset($returned[$item_id])
                    ? filter_var($returned[$item_id], FILTER_VALIDATE_INT)
                    : 0;

                if (
                    $empty_count === false ||
                    $empty_count < 0 ||
                    $empty_count > $quantity
                ) {
                    throw new Exception(
                        'Returned empty bottles cannot exceed the delivered quantity.'
                    );
                }

                /* Lock this rider's stock for the product */

                $stockStmt->execute([
                    $supplier_id,
                    $rider_id,
                    $product_id
                ]);

                $stock = $stockStmt->fetch();

                if (!$stock) {
                    throw new Exception(
                        'No rider inventory was found for ' .
                        $item['product_name'] .
                        '. Please ask the owner to issue bottles first.'
                    );
                }

                if ((int)$stock['full_bottles'] < $quantity) {
                    throw new Exception(
                        'Insufficient full bottle stock for ' .
                        $item['product_name'] .
                        '. Available: ' . (int)$stock['full_bottles'] .
                        ', required: ' . $quantity . '.'
                    );
                }

                /* Update rider full and empty bottle balances */

                $updateStock->execute([
                    $quantity,
                    $empty_count,
                    (int)$stock['id']
                ]);

                /* Record stock movement */

                $movementStmt->execute([
                    $supplier_id,
                    $product_id,
                    $rider_id,
                    $order_id,
                    -$quantity,
                    $empty_count,
                    'Delivered through order ' . $order['order_number'],
                    $rider_id
                ]);

                /* Save returned bottles against the order item */

                $updateItem->execute([
                    $empty_count,
                    $item_id,
                    $order_id
                ]);

                // Keep a customer-owned bottle ledger: bottles delivered minus empties collected.
                $heldStmt = $pdo->prepare("
                    SELECT COALESCE(SUM(balance_change), 0)
                    FROM customer_bottle_transactions
                    WHERE supplier_id = ? AND customer_id = ? AND product_id = ?
                ");
                $heldStmt->execute([
                    $supplier_id,
                    (int)$order['customer_id'],
                    $product_id
                ]);
                $customerHeld = max(0, (int)$heldStmt->fetchColumn());

                if ($empty_count > $customerHeld) {
                    throw new Exception(
                        'Customer has only ' . $customerHeld .
                        ' reusable bottle(s) recorded for ' . $item['product_name'] . '.'
                    );
                }

                $ledgerStmt = $pdo->prepare("\n                    INSERT INTO customer_bottle_transactions\n                    (supplier_id, customer_id, product_id, order_id, order_item_id, rider_id, delivered_quantity, empty_returned, balance_change, notes)\n                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)\n                    ON DUPLICATE KEY UPDATE\n                        delivered_quantity = VALUES(delivered_quantity),\n                        empty_returned = VALUES(empty_returned),\n                        balance_change = VALUES(balance_change),\n                        notes = VALUES(notes)\n                ");
                $ledgerStmt->execute([
                    $supplier_id,
                    (int)$order['customer_id'],
                    $product_id,
                    $order_id,
                    $item_id,
                    $rider_id,
                    $quantity,
                    $empty_count,
                    $quantity - $empty_count,
                    'Delivery recorded through order ' . $order['order_number']
                ]);
            }

            /* Mark order delivered */

            $updateOrder = $pdo->prepare("
                UPDATE orders
                SET order_status = 'delivered',
                    payment_status = CASE
                        WHEN payment_method = 'cash' AND ? = 1
                        THEN 'paid'
                        ELSE payment_status
                    END
                WHERE id = ?
                AND rider_id = ?
                AND supplier_id = ?
                AND order_status IN ('assigned', 'out_for_delivery')
            ");

            $updateOrder->execute([
                $cash_collected ? 1 : 0,
                $order_id,
                $rider_id,
                $supplier_id
            ]);

            if ($updateOrder->rowCount() !== 1) {
                throw new Exception(
                    'The order status could not be updated.'
                );
            }

            /* Add the delivered order to the customer's running account balance. */

            $accountCharge = $pdo->prepare("
                INSERT INTO customer_account_transactions
                (supplier_id, customer_id, order_id, entry_type, amount, notes, transaction_key)
                VALUES (?, ?, ?, 'charge', ?, ?, ?)
                ON DUPLICATE KEY UPDATE transaction_key = VALUES(transaction_key)
            ");
            $accountCharge->execute([
                $supplier_id,
                (int)$order['customer_id'],
                $order_id,
                (float)$order['total'],
                'Delivered order ' . $order['order_number'],
                'order:' . $order_id
            ]);

            /* Mark cash payment as verified */

            if (
                $order['payment_method'] === 'cash' &&
                $cash_collected &&
                $order['payment_status'] !== 'paid'
            ) {

                $alreadyPaidStmt = $pdo->prepare("
                    SELECT COALESCE(SUM(amount), 0)
                    FROM customer_account_transactions
                    WHERE supplier_id = ? AND customer_id = ? AND order_id = ?
                      AND entry_type IN ('payment','credit_adjustment')
                ");
                $alreadyPaidStmt->execute([$supplier_id, (int)$order['customer_id'], $order_id]);
                $alreadyPaid = (float)$alreadyPaidStmt->fetchColumn();
                $cashAmount = max(0, (float)$order['total'] - $alreadyPaid);

                if ($cashAmount > 0) {
                    $accountPayment = $pdo->prepare("
                        INSERT INTO customer_account_transactions
                        (supplier_id, customer_id, order_id, entry_type, amount,
                         payment_method, notes, received_by, transaction_key)
                        VALUES (?, ?, ?, 'payment', ?, 'cash', ?, ?, ?)
                        ON DUPLICATE KEY UPDATE transaction_key = VALUES(transaction_key)
                    ");
                    $accountPayment->execute([
                        $supplier_id,
                        (int)$order['customer_id'],
                        $order_id,
                        $cashAmount,
                        'Cash collected by rider ' . $rider_id,
                        $rider_id,
                        'order-cash:' . $order_id
                    ]);
                }

                $paymentStmt = $pdo->prepare("
                    UPDATE payments
                    SET status = 'verified',
                        paid_at = NOW()
                    WHERE order_id = ?
                    AND supplier_id = ?
                    AND payment_method = 'cash'
                    AND status = 'pending'
                ");

                $paymentStmt->execute([
                    $order_id,
                    $supplier_id
                ]);
            }

            $pdo->commit();

            redirect(
                'app/rider/dashboard.php?tab=completed&success=' .
                urlencode('Order delivered and bottle inventory updated successfully.')
            );
        }


        /* COLLECT EMPTY BOTTLES FROM A CUSTOMER */

        if ($action === 'collect_customer_empties') {

            $customer_id = (int)($_POST['customer_id'] ?? 0);
            $product_id = (int)($_POST['product_id'] ?? 0);
            $quantity = (int)($_POST['quantity'] ?? 0);
            $notes = trim($_POST['notes'] ?? '');

            if ($customer_id < 1 || $product_id < 1 || $quantity < 1) {
                throw new Exception('Select a customer, bottle size and a valid return quantity.');
            }

            $pdo->beginTransaction();

            $customerStmt = $pdo->prepare("
                SELECT c.id, u.name
                FROM customers c
                INNER JOIN users u ON u.id = c.user_id
                WHERE c.id = ? AND c.supplier_id = ?
                AND u.supplier_id = ? AND u.role = 'customer'
                AND u.status = 'active'
                LIMIT 1
                FOR UPDATE
            ");
            $customerStmt->execute([$customer_id, $supplier_id, $supplier_id]);
            $customerRecord = $customerStmt->fetch();

            if (!$customerRecord) {
                throw new Exception('Customer account was not found.');
            }

            $productStmt = $pdo->prepare("
                SELECT id, name FROM products
                WHERE id = ? AND supplier_id = ? AND is_active = 1
                LIMIT 1
            ");
            $productStmt->execute([$product_id, $supplier_id]);
            $productRecord = $productStmt->fetch();

            if (!$productRecord) {
                throw new Exception('Bottle product was not found.');
            }

            $ledgerRows = $pdo->prepare("
                SELECT balance_change
                FROM customer_bottle_transactions
                WHERE supplier_id = ? AND customer_id = ? AND product_id = ?
                FOR UPDATE
            ");
            $ledgerRows->execute([$supplier_id, $customer_id, $product_id]);
            $held = 0;
            foreach ($ledgerRows->fetchAll() as $ledgerRow) {
                $held += (int)$ledgerRow['balance_change'];
            }
            $held = max(0, $held);

            if ($quantity > $held) {
                throw new Exception('Customer has only ' . $held . ' bottle(s) of this size recorded. Return quantity cannot exceed this balance.');
            }

            $riderStockStmt = $pdo->prepare("
                INSERT INTO rider_inventory
                    (supplier_id, rider_id, product_id, full_bottles, empty_bottles)
                VALUES (?, ?, ?, 0, ?)
                ON DUPLICATE KEY UPDATE
                    empty_bottles = empty_bottles + VALUES(empty_bottles)
            ");
            $riderStockStmt->execute([$supplier_id, $rider_id, $product_id, $quantity]);

            $ledgerInsert = $pdo->prepare("
                INSERT INTO customer_bottle_transactions
                    (supplier_id, customer_id, product_id, order_id, order_item_id,
                     rider_id, delivered_quantity, empty_returned, balance_change, notes)
                VALUES (?, ?, ?, NULL, NULL, ?, 0, ?, ?, ?)
            ");
            $ledgerInsert->execute([
                $supplier_id,
                $customer_id,
                $product_id,
                $rider_id,
                $quantity,
                -$quantity,
                $notes !== '' ? $notes : 'Empty bottles collected by rider ' . $user['name']
            ]);

            $movement = $pdo->prepare("
                INSERT INTO stock_movements
                    (supplier_id, product_id, movement_type, rider_id,
                     from_location, to_location, full_quantity, empty_quantity,
                     notes, created_by)
                VALUES (?, ?, 'customer_return', ?, 'customer', 'rider', 0, ?, ?, ?)
            ");
            $movement->execute([
                $supplier_id,
                $product_id,
                $rider_id,
                $quantity,
                'Collected from ' . $customerRecord['name'] . ($notes !== '' ? ' — ' . $notes : ''),
                $rider_id
            ]);

            $pdo->commit();

            redirect(
                'app/rider/dashboard.php?tab=bottles&success=' .
                urlencode($quantity . ' empty bottle(s) collected from ' . $customerRecord['name'] . '.')
            );
        }


        /* UPDATE PROFILE */

        if ($action === 'update_profile') {

            $name = trim($_POST['name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $email = trim($_POST['email'] ?? '');

            if ($name === '' || $phone === '') {
                throw new Exception('Name and phone are required.');
            }

            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Please enter a valid email address.');
            }

            $stmt = $pdo->prepare("
                UPDATE users
                SET name = ?, phone = ?, email = ?
                WHERE id = ?
                  AND supplier_id = ?
                  AND role = 'rider'
            ");

            $stmt->execute([
                $name,
                $phone,
                $email !== '' ? $email : null,
                $rider_id,
                $supplier_id
            ]);

            $_SESSION['user_name'] = $name;

            // Also save a selected image submitted with the Save Profile form.
            $upload = $_FILES['profile_image'] ?? [];
            $hasSelectedImage = isset($upload['error']) && $upload['error'] !== UPLOAD_ERR_NO_FILE;
            if ($hasSelectedImage) {
                profile_image_upload($pdo, $rider_id, 'rider', $supplier_id, $upload);
            }

            $successMessage = $hasSelectedImage
                ? 'Profile and picture updated successfully.'
                : 'Profile updated successfully.';

            redirect(
                'app/rider/dashboard.php?tab=profile&success=' .
                urlencode($successMessage)
            );
        }

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $e->getMessage();
    }
}

/* -------------------------------------------------
   RIDER INFORMATION
------------------------------------------------- */

$userStmt = $pdo->prepare("
    SELECT id, name, email, phone, profile_image
    FROM users
    WHERE id = ?
      AND supplier_id = ?
      AND role = 'rider'
    LIMIT 1
");

$userStmt->execute([$rider_id, $supplier_id]);

$rider = $userStmt->fetch();

if (!$rider) {
    exit('Rider account not found.');
}

/* -------------------------------------------------
   DASHBOARD COUNTS
------------------------------------------------- */

$countStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_deliveries,
        SUM(order_status IN ('assigned', 'out_for_delivery')) AS active_deliveries,
        SUM(order_status = 'delivered') AS completed_deliveries
    FROM orders
    WHERE rider_id = ?
      AND supplier_id = ?
");

$countStmt->execute([$rider_id, $supplier_id]);

$counts = $countStmt->fetch();

$active_count = (int)($counts['active_deliveries'] ?? 0);
$completed_count = (int)($counts['completed_deliveries'] ?? 0);
$total_count = (int)($counts['total_deliveries'] ?? 0);

/* -------------------------------------------------
   FETCH ORDERS
------------------------------------------------- */

$orderSql = "
    SELECT
        o.*,
        c.user_id AS customer_user_id,
        c.credit_allowed,
        u.name AS customer_name,
        u.phone AS customer_phone,
        u.email AS customer_email
    FROM orders o
    LEFT JOIN customers c ON c.id = o.customer_id
    LEFT JOIN users u ON u.id = c.user_id
    WHERE o.rider_id = ?
      AND o.supplier_id = ?
";

if ($tab === 'completed') {
    $orderSql .= " AND o.order_status = 'delivered'";
} elseif ($tab === 'deliveries') {
    $orderSql .= " AND o.order_status IN ('assigned', 'out_for_delivery')";
} else {
    $orderSql .= " AND o.order_status IN ('assigned', 'out_for_delivery')";
}

$orderSql .= " ORDER BY o.created_at DESC";

$orderStmt = $pdo->prepare($orderSql);

$orderStmt->execute([
    $rider_id,
    $supplier_id
]);

$orders = $orderStmt->fetchAll();

/* CUSTOMER AND PRODUCT DATA FOR BOTTLE RETURNS */
$customerStmt = $pdo->prepare("
    SELECT c.id, u.name, u.phone
    FROM customers c
    INNER JOIN users u ON u.id = c.user_id
    WHERE c.supplier_id = ? AND u.supplier_id = ?
      AND u.role = 'customer' AND u.status = 'active'
    ORDER BY u.name ASC
");
$customerStmt->execute([$supplier_id, $supplier_id]);
$riderCustomers = $customerStmt->fetchAll();

$productStmt = $pdo->prepare("
    SELECT id, name, size_liters
    FROM products
    WHERE supplier_id = ? AND is_active = 1
    ORDER BY size_liters ASC
");
$productStmt->execute([$supplier_id]);
$riderProducts = $productStmt->fetchAll();

$riderStockStmt = $pdo->prepare("
    SELECT ri.full_bottles, ri.empty_bottles, p.name, p.size_liters
    FROM rider_inventory ri
    INNER JOIN products p ON p.id = ri.product_id
    WHERE ri.supplier_id = ? AND ri.rider_id = ?
    ORDER BY p.size_liters ASC
");
$riderStockStmt->execute([$supplier_id, $rider_id]);
$riderBottleStock = $riderStockStmt->fetchAll();

$riderMovementStmt = $pdo->prepare("
    SELECT sm.*, p.name AS product_name, p.size_liters
    FROM stock_movements sm
    INNER JOIN products p ON p.id = sm.product_id
    WHERE sm.supplier_id = ? AND sm.rider_id = ?
    ORDER BY sm.id DESC
    LIMIT 30
");
$riderMovementStmt->execute([$supplier_id, $rider_id]);
$riderBottleMovements = $riderMovementStmt->fetchAll();

/* -------------------------------------------------
   ORDER ITEMS
------------------------------------------------- */

$itemStmt = $pdo->prepare("
    SELECT *
    FROM order_items
    WHERE order_id = ?
    ORDER BY id ASC
");

/* -------------------------------------------------
   CURRENT TIME
------------------------------------------------- */

date_default_timezone_set('Asia/Karachi');

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Rider Dashboard | Water Supply</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f5f7fb;
    color: #202938;
}

a {
    text-decoration: none;
    color: inherit;
}

button, input {
    font: inherit;
}

.layout {
    display: flex;
    min-height: 100vh;
}

/* SIDEBAR */

.sidebar {
    width: 250px;
    background: #172554;
    color: #fff;
    padding: 25px 17px;
    display: flex;
    flex-direction: column;
    flex-shrink: 0;
}

.brand {
    font-size: 20px;
    font-weight: 800;
    padding: 8px 12px 32px;
}

.brand span {
    color: #60a5fa;
}

.sidebar-label {
    font-size: 10px;
    text-transform: uppercase;
    color: #94a3b8;
    letter-spacing: 1.5px;
    padding: 12px;
}

.nav-link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px 14px;
    margin-bottom: 5px;
    border-radius: 9px;
    color: #cbd5e1;
    font-size: 14px;
    transition: .2s;
}

.nav-link:hover,
.nav-link.active {
    background: #2563eb;
    color: #fff;
}

.nav-icon {
    width: 23px;
    text-align: center;
    font-size: 17px;
}

.nav-count {
    margin-left: auto;
    background: #fff;
    color: #172554;
    padding: 3px 7px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

.sidebar-bottom {
    margin-top: auto;
    border-top: 1px solid #334155;
    padding-top: 18px;
}

.rider-mini {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px;
    margin-bottom: 10px;
}

.avatar img { width:100%; height:100%; object-fit:cover; border-radius:50%; display:block; }
.account-profile-image { width:104px; height:104px; object-fit:cover; border-radius:50%; display:block; margin:0 0 18px; }

.avatar {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: #3b82f6;
    display: grid;
    place-items: center;
    font-weight: 700;
}

.rider-mini strong {
    display: block;
    font-size: 13px;
}

.rider-mini small {
    display: block;
    font-size: 11px;
    color: #94a3b8;
    margin-top: 4px;
}

/* MAIN */

.main {
    flex: 1;
    min-width: 0;
}

.topbar {
    background: #fff;
    border-bottom: 1px solid #e5e7eb;
    padding: 18px 30px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
}

.topbar h2 {
    font-size: 20px;
}

.topbar p {
    color: #64748b;
    font-size: 12px;
    margin-top: 5px;
}

.top-right {
    display: flex;
    align-items: center;
    gap: 15px;
    font-size: 13px;
    color: #64748b;
}

.content {
    padding: 28px;
    max-width: 1500px;
    margin: auto;
}

.welcome {
    margin-bottom: 25px;
}

.welcome h1 {
    font-size: 25px;
    margin-bottom: 7px;
}

.welcome p {
    color: #64748b;
    font-size: 14px;
}

/* STATS */

.stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 28px;
}

.stat-card {
    background: #fff;
    padding: 22px;
    border-radius: 13px;
    border: 1px solid #e8edf4;
}

.stat-card small {
    color: #64748b;
    font-size: 13px;
}

.stat-card h2 {
    font-size: 27px;
    margin-top: 12px;
}

.stat-icon {
    float: right;
    width: 39px;
    height: 39px;
    border-radius: 10px;
    display: grid;
    place-items: center;
    background: #eff6ff;
    color: #2563eb;
    font-size: 19px;
}

/* SECTION */

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 17px;
}

.section-heading h2 {
    font-size: 18px;
}

.section-heading p {
    color: #64748b;
    font-size: 12px;
    margin-top: 5px;
}

.order-card {
    background: #fff;
    border: 1px solid #e5eaf1;
    border-radius: 13px;
    margin-bottom: 18px;
    overflow: hidden;
}

.order-head {
    padding: 18px 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    border-bottom: 1px solid #edf0f5;
}

.order-number {
    font-weight: 700;
    font-size: 15px;
}

.order-date {
    color: #64748b;
    font-size: 12px;
    margin-top: 5px;
}

.badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 30px;
    font-size: 11px;
    font-weight: 700;
    text-transform: capitalize;
}

.badge.warning { background: #fef3c7; color: #92400e; }
.badge.info { background: #dbeafe; color: #1d4ed8; }
.badge.purple { background: #ede9fe; color: #6d28d9; }
.badge.orange { background: #ffedd5; color: #c2410c; }
.badge.success { background: #dcfce7; color: #15803d; }
.badge.danger { background: #fee2e2; color: #b91c1c; }

.order-body {
    padding: 20px;
}

.order-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 22px;
}

.info-label {
    font-size: 11px;
    color: #94a3b8;
    text-transform: uppercase;
    letter-spacing: .5px;
    margin-bottom: 7px;
}

.info-value {
    font-size: 14px;
    line-height: 1.7;
}

.info-value strong {
    font-weight: 700;
}

.customer-phone {
    color: #2563eb;
    font-weight: 600;
}

.map-link {
    display: inline-block;
    color: #2563eb;
    font-size: 12px;
    margin-top: 7px;
    font-weight: 700;
}

.items-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
}

.items-table th,
.items-table td {
    text-align: left;
    padding: 11px 9px;
    border-bottom: 1px solid #edf0f5;
    font-size: 12px;
}

.items-table th {
    color: #64748b;
    background: #f8fafc;
    font-weight: 600;
}

.items-table input {
    width: 75px;
    padding: 8px;
    border: 1px solid #dbe2ea;
    border-radius: 6px;
}

.order-total {
    text-align: right;
    padding-top: 15px;
    font-size: 14px;
    font-weight: 700;
}

.order-actions {
    padding: 16px 20px;
    background: #f8fafc;
    border-top: 1px solid #edf0f5;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.btn {
    border: none;
    border-radius: 7px;
    padding: 11px 17px;
    cursor: pointer;
    font-weight: 700;
    font-size: 12px;
    display: inline-block;
}

.btn-primary {
    background: #2563eb;
    color: #fff;
}

.btn-success {
    background: #16a34a;
    color: #fff;
}

.btn-light {
    background: #e8eef7;
    color: #334155;
}

.btn:hover {
    opacity: .88;
}

.cash-check {
    display: flex;
    align-items: center;
    gap: 9px;
    font-size: 12px;
    color: #334155;
}

.cash-check input {
    width: 16px;
    height: 16px;
}

.alert {
    padding: 13px 16px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 13px;
}

.alert.success {
    background: #dcfce7;
    color: #166534;
}

.alert.error {
    background: #fee2e2;
    color: #991b1b;
}

.empty-state {
    text-align: center;
    padding: 65px 20px;
    background: #fff;
    border: 1px solid #e5eaf1;
    border-radius: 13px;
}

.empty-state .empty-icon {
    font-size: 40px;
    margin-bottom: 14px;
}

.empty-state h3 {
    font-size: 17px;
    margin-bottom: 8px;
}

.empty-state p {
    color: #64748b;
    font-size: 13px;
}

/* PROFILE */

.profile-card {
    background: #fff;
    border: 1px solid #e5eaf1;
    border-radius: 13px;
    padding: 25px;
    max-width: 600px;
}

.form-group {
    margin-bottom: 18px;
}

.form-group label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 8px;
}

.form-group input {
    width: 100%;
    padding: 12px;
    border: 1px solid #dbe2ea;
    border-radius: 7px;
    outline: none;
}

.form-group input:focus {
    border-color: #2563eb;
}

/* MOBILE */

.mobile-menu {
    display: none;
    border: none;
    background: #eff6ff;
    color: #1d4ed8;
    border-radius: 7px;
    padding: 8px 11px;
    cursor: pointer;
}

@media(max-width: 900px) {
    .sidebar {
        width: 215px;
    }

    .content {
        padding: 20px;
    }
}

@media(max-width: 700px) {
    .layout {
        display: block;
    }

    .sidebar {
        position: fixed;
        left: -260px;
        top: 0;
        bottom: 0;
        z-index: 100;
        width: 250px;
        transition: .25s;
    }

    .sidebar.open {
        left: 0;
    }

    .mobile-menu {
        display: inline-block;
    }

    .topbar {
        padding: 15px;
    }

    .topbar h2 {
        font-size: 16px;
    }

    .top-right {
        display: none;
    }

    .content {
        padding: 18px 13px;
    }

    .stats {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .stat-card {
        padding: 16px;
    }

    .stat-card h2 {
        font-size: 22px;
    }

    .order-grid {
        grid-template-columns: 1fr;
        gap: 17px;
    }

    .items-table {
        min-width: 450px;
    }

    .table-scroll {
        overflow-x: auto;
    }

    .order-head,
    .order-body,
    .order-actions {
        padding: 15px;
    }
}

@media(max-width: 380px) {
    .stats {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>

<div class="layout">

    <!-- SIDEBAR -->

    <aside class="sidebar" id="sidebar">

        <div class="brand">
            WATER<span>SUPPLY</span>
        </div>

        <div class="sidebar-label">Rider Workspace</div>

        <a href="<?= e(rider_url('overview')) ?>"
           class="nav-link <?= $tab === 'overview' ? 'active' : '' ?>">
            <span class="nav-icon">⌂</span>
            Dashboard
        </a>

        <a href="<?= e(rider_url('deliveries')) ?>"
           class="nav-link <?= $tab === 'deliveries' ? 'active' : '' ?>">
            <span class="nav-icon">🚚</span>
            My Deliveries
            <?php if ($active_count > 0): ?>
                <span class="nav-count"><?= $active_count ?></span>
            <?php endif; ?>
        </a>

        <a href="<?= e(rider_url('completed')) ?>"
           class="nav-link <?= $tab === 'completed' ? 'active' : '' ?>">
            <span class="nav-icon">✓</span>
            Completed
        </a>

        <a href="<?= e(rider_url('bottles')) ?>"
           class="nav-link <?= $tab === 'bottles' ? 'active' : '' ?>">
            <span class="nav-icon">♧</span>
            Bottle Stock & Returns
        </a>

        <div class="sidebar-label">Account</div>

        <a href="<?= e(rider_url('profile')) ?>"
           class="nav-link <?= $tab === 'profile' ? 'active' : '' ?>">
            <span class="nav-icon">⚙</span>
            My Profile
        </a>

        <div class="sidebar-bottom">

            <div class="rider-mini">
                <div class="avatar">
                    <?php if (!empty($rider['profile_image'])): ?>
                        <a href="<?= e(profile_image_url($rider['profile_image'], $rider_id)) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open profile image in a new tab" style="display:inline-block; width: 50px; height: 50px;"><img src="<?= e(profile_image_url($rider['profile_image'], $rider_id)) ?>" alt="Your profile picture"></a>
                    <?php else: ?>
                        <?= e(strtoupper(substr($rider['name'], 0, 1))) ?>
                    <?php endif; ?>
                </div>

                <div>
                    <strong><?= e($rider['name']) ?></strong>
                    <small>Delivery Rider</small>
                </div>
            </div>

            <a href="<?= e(app_url('auth/logout.php')) ?>" class="nav-link">
                <span class="nav-icon">↪</span>
                Logout
            </a>

        </div>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="main">

        <header class="topbar">

            <div style="display:flex;align-items:center;gap:12px;">
                <button class="mobile-menu" onclick="toggleSidebar()">☰</button>

                <div>
                    <h2>
                        <?php
                        $titles = [
                            'overview' => 'Dashboard',
                            'deliveries' => 'My Deliveries',
                            'completed' => 'Completed Orders',
                            'bottles' => 'Bottle Stock & Returns',
                            'profile' => 'My Profile'
                        ];
                        echo e($titles[$tab]);
                        ?>
                    </h2>

                    <p>Water Supply Delivery Management</p>
                </div>
            </div>

            <div class="top-right">
                <span><?= date('l, d M Y') ?></span>
                <strong><?= e($rider['name']) ?></strong>
            </div>

        </header>

        <div class="content">

            <?php if ($notice): ?>
                <div class="alert success">
                    ✓ <?= e($notice) ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <!-- OVERVIEW -->

            <?php if ($tab === 'overview'): ?>

                <div class="welcome">
                    <h1>Hello, <?= e($rider['name']) ?> 👋</h1>
                    <p>Here is your delivery activity and today's work.</p>
                </div>

                <div class="stats">

                    <div class="stat-card">
                        <span class="stat-icon">🚚</span>
                        <small>Active Deliveries</small>
                        <h2><?= $active_count ?></h2>
                    </div>

                    <div class="stat-card">
                        <span class="stat-icon">✓</span>
                        <small>Completed Orders</small>
                        <h2><?= $completed_count ?></h2>
                    </div>

                    <div class="stat-card">
                        <span class="stat-icon">📦</span>
                        <small>Total Assigned Orders</small>
                        <h2><?= $total_count ?></h2>
                    </div>

                </div>

                <div class="section-heading">
                    <div>
                        <h2>Current Deliveries</h2>
                        <p>Orders assigned to you by the owner.</p>
                    </div>

                    <a class="btn btn-light" href="<?= e(rider_url('deliveries')) ?>">
                        View All
                    </a>
                </div>

            <?php elseif ($tab === 'deliveries'): ?>

                <div class="welcome">
                    <h1>My Deliveries</h1>
                    <p>Manage your assigned orders and update their delivery status.</p>
                </div>

            <?php elseif ($tab === 'completed'): ?>

                <div class="welcome">
                    <h1>Completed Orders</h1>
                    <p>Your successfully delivered orders.</p>
                </div>

            <?php elseif ($tab === 'bottles'): ?>

                <div class="welcome">
                    <h1>Bottle Stock & Returns</h1>
                    <p>Collect empty reusable bottles from customers. Your empty stock increases immediately; the owner updates supplier stock when you hand them over.</p>
                </div>

                <div class="stats">
                    <?php
                    $riderFullTotal = 0;
                    $riderEmptyTotal = 0;
                    foreach ($riderBottleStock as $stockRow) {
                        $riderFullTotal += (int)$stockRow['full_bottles'];
                        $riderEmptyTotal += (int)$stockRow['empty_bottles'];
                    }
                    ?>
                    <div class="stat-card"><small>Full Bottles</small><h2><?= $riderFullTotal ?></h2></div>
                    <div class="stat-card"><small>Empty Bottles Collected</small><h2><?= $riderEmptyTotal ?></h2></div>
                    <div class="stat-card"><small>Available Bottle Sizes</small><h2><?= count($riderProducts) ?></h2></div>
                </div>

                <section class="profile-card" style="max-width:760px;margin-bottom:24px;">
                    <h2 style="margin-bottom:18px;">Collect Empty Bottles</h2>
                    <?php if (!$riderCustomers || !$riderProducts): ?>
                        <p>No active customers or bottle products are available.</p>
                    <?php else: ?>
                    <form method="POST" action="<?= e(rider_url('bottles')) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="collect_customer_empties">
                        <div class="form-group">
                            <label>Customer</label>
                            <select name="customer_id" required style="width:100%;padding:12px;border:1px solid #dbe2ea;border-radius:7px;">
                                <option value="">Choose customer</option>
                                <?php foreach ($riderCustomers as $customerOption): ?>
                                    <option value="<?= (int)$customerOption['id'] ?>"><?= e($customerOption['name']) ?> · <?= e($customerOption['phone']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Bottle Product</label>
                            <select name="product_id" required style="width:100%;padding:12px;border:1px solid #dbe2ea;border-radius:7px;">
                                <option value="">Choose bottle size</option>
                                <?php foreach ($riderProducts as $productOption): ?>
                                    <option value="<?= (int)$productOption['id'] ?>"><?= e($productOption['name']) ?> · <?= e($productOption['size_liters']) ?> L</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Empty Bottles Collected</label>
                            <input type="number" name="quantity" min="1" max="100" step="1" required>
                        </div>
                        <div class="form-group">
                            <label>Notes (optional)</label>
                            <input type="text" name="notes" maxlength="200" placeholder="Optional collection note">
                        </div>
                        <button class="btn btn-primary" type="submit">Record Empty Bottle Return</button>
                    </form>
                    <?php endif; ?>
                </section>

                <div class="section-heading"><div><h2>My Bottle Stock</h2><p>Full and empty bottles currently assigned to you.</p></div></div>
                <?php if (!$riderBottleStock): ?>
                    <div class="empty-state">No bottle stock has been issued to you yet.</div>
                <?php else: ?>
                    <section class="order-card">
                        <div class="order-body">
                            <div class="table-scroll">
                                <table class="items-table">
                                    <thead><tr><th>Product</th><th>Size</th><th>Full</th><th>Empty</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($riderBottleStock as $stockRow): ?>
                                        <tr><td><?= e($stockRow['name']) ?></td><td><?= e($stockRow['size_liters']) ?> L</td><td><?= (int)$stockRow['full_bottles'] ?></td><td><?= (int)$stockRow['empty_bottles'] ?></td></tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                <?php endif; ?>

                <div class="section-heading"><div><h2>Bottle Movement History</h2><p>Recent deliveries, customer collections and supplier handovers.</p></div></div>
                <section class="order-card">
                    <div class="order-body">
                        <?php if (!$riderBottleMovements): ?>
                            <p>No bottle movements recorded yet.</p>
                        <?php else: ?>
                            <div class="table-scroll">
                                <table class="items-table">
                                    <thead><tr><th>Date</th><th>Product</th><th>Movement</th><th>Full</th><th>Empty</th><th>Notes</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($riderBottleMovements as $movement): ?>
                                        <tr>
                                            <td><?= e(date('d M Y, h:i A', strtotime($movement['created_at']))) ?></td>
                                            <td><?= e($movement['product_name']) ?> · <?= e($movement['size_liters']) ?> L</td>
                                            <td><?= e(ucwords(str_replace('_', ' ', $movement['movement_type']))) ?></td>
                                            <td><?= (int)$movement['full_quantity'] ?></td>
                                            <td><?= (int)$movement['empty_quantity'] ?></td>
                                            <td><?= e($movement['notes'] ?? '—') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

            <?php elseif ($tab === 'profile'): ?>

                <div class="welcome">
                    <h1>My Profile</h1>
                    <p>Manage your rider account information.</p>
                </div>

                <div class="profile-card">

                    <h3>Profile picture</h3>
                    <p>Only you and Master Admin can view this picture.</p>
                    <?php if (!empty($rider['profile_image'])): ?>
                        <a href="<?= e(profile_image_url($rider['profile_image'], $rider_id)) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open profile image in a new tab" style="display:inline-block;"><img class="account-profile-image" src="<?= e(profile_image_url($rider['profile_image'], $rider_id)) ?>" alt="Your profile picture"></a>
                    <?php endif; ?>
                    <form method="POST" enctype="multipart/form-data" action="<?= e(rider_url('profile')) ?>">

                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="update_profile">

                        <div class="form-group">
                            <label>Choose image (JPG, PNG or WebP · max 5 MB)</label>
                            <input type="file" name="profile_image" accept="image/jpeg,image/png,image/webp">
                        </div>

                        <div class="form-group">
                            <label>Full Name</label>
                            <input type="text" name="name" value="<?= e($rider['name']) ?>" required>
                        </div>

                        <div class="form-group">
                            <label>Phone Number</label>
                            <input type="text" name="phone" value="<?= e($rider['phone']) ?>" required>
                        </div>

                        <div class="form-group">
                            <label>Email Address</label>
                            <input type="email" name="email" value="<?= e($rider['email']) ?>">
                        </div>

                        <button class="btn btn-primary" type="submit">
                            Save Profile
                        </button>

                    </form>

                </div>

            <?php endif; ?>


            <!-- ORDER LIST -->

            <?php if (in_array($tab, ['overview', 'deliveries', 'completed'], true)): ?>

                <?php if ($tab === 'overview' && empty($orders)): ?>

                    <div class="empty-state">
                        <div class="empty-icon">🚚</div>
                        <h3>No active deliveries</h3>
                        <p>New orders assigned by the owner will appear here.</p>
                    </div>

                <?php elseif (empty($orders)): ?>

                    <div class="empty-state">
                        <div class="empty-icon">📦</div>
                        <h3>No orders found</h3>
                        <p>There are no orders in this section right now.</p>
                    </div>

                <?php else: ?>

                    <?php foreach ($orders as $order): ?>

                        <?php

                        $itemStmt->execute([(int)$order['id']]);
                        $orderItems = $itemStmt->fetchAll();

                        $is_completed = $order['order_status'] === 'delivered';

                        $map_address = trim($order['delivery_address']);

                        ?>

                        <section class="order-card">

                            <div class="order-head">

                                <div>
                                    <div class="order-number">
                                        <?= e($order['order_number']) ?>
                                    </div>

                                    <div class="order-date">
                                        <?= date('d M Y, h:i A', strtotime($order['created_at'])) ?>
                                    </div>
                                </div>

                                <span class="badge <?= e(rider_status_class($order['order_status'])) ?>">
                                    <?= e(str_replace('_', ' ', $order['order_status'])) ?>
                                </span>

                            </div>

                            <div class="order-body">

                                <div class="order-grid">

                                    <div>
                                        <div class="info-label">Customer</div>

                                        <div class="info-value">
                                            <strong><?= e($order['customer_name'] ?? 'Customer') ?></strong>
                                            <br>

                                            <a class="customer-phone"
                                               href="tel:<?= e($order['customer_phone'] ?? '') ?>">
                                                <?= e($order['customer_phone'] ?? 'No phone') ?>
                                            </a>
                                        </div>
                                    </div>

                                    <div>
                                        <div class="info-label">Delivery Address</div>

                                        <div class="info-value">
                                            <?= nl2br(e($map_address)) ?>

                                            <br>

                                            <a class="map-link"
                                               target="_blank"
                                               rel="noopener"
                                               href="https://www.google.com/maps/search/?api=1&query=<?= urlencode($map_address) ?>">
                                                Open in Google Maps ↗
                                            </a>
                                        </div>
                                    </div>

                                </div>

                                <div class="table-scroll">

                                    <table class="items-table">

                                        <thead>
                                            <tr>
                                                <th>Product</th>
                                                <th>Quantity</th>
                                                <th>Empty Bottles</th>
                                                <th>Price</th>
                                            </tr>
                                        </thead>

                                        <tbody>

                                            <?php foreach ($orderItems as $item): ?>

                                                <tr>

                                                    <td>
                                                        <?= e($item['product_name']) ?>
                                                        <br>
                                                        <small><?= e($item['size_liters']) ?> L</small>
                                                    </td>

                                                    <td><?= (int)$item['quantity'] ?></td>

                                                    <td>
                                                        <?php if (!$is_completed): ?>
                                                            <input
                                                                type="number"
                                                                name="empty_bottles[<?= (int)$item['id'] ?>]"
                                                                form="deliver-form-<?= (int)$order['id'] ?>"
                                                                min="0"
                                                                max="<?= (int)$item['quantity'] ?>"
                                                                value="<?= (int)$item['empty_bottles_returned'] ?>"
                                                                class="empty-input"
                                                            >
                                                        <?php else: ?>
                                                            <?= (int)$item['empty_bottles_returned'] ?>
                                                        <?php endif; ?>
                                                    </td>

                                                    <td>
                                                        <?= rider_money($item['line_total']) ?>
                                                    </td>

                                                </tr>

                                            <?php endforeach; ?>

                                        </tbody>

                                    </table>

                                </div>

                                <div class="order-total">
                                    Order Total: <?= rider_money($order['total']) ?>
                                    <div style="margin-top:5px;font-size:12px;font-weight:500;color:#64748b;">
                                        Bottle Deposit Included: <?= rider_money($order['bottle_deposit'] ?? 0) ?>
                                    </div>
                                </div>

                                <div style="margin-top:12px;font-size:12px;color:#64748b;">
                                    Payment:
                                    <strong><?= e(ucfirst(str_replace('_', ' ', $order['payment_method']))) ?></strong>
                                    &nbsp; | &nbsp;
                                    Status:
                                    <strong><?= e(ucfirst($order['payment_status'])) ?></strong>
                                </div>

                                <?php if (!empty($order['notes'])): ?>
                                    <div style="margin-top:12px;font-size:12px;">
                                        <strong>Customer Notes:</strong>
                                        <?= nl2br(e($order['notes'])) ?>
                                    </div>
                                <?php endif; ?>

                            </div>

                            <div class="order-actions">

                                <?php if ($is_completed): ?>

                                    <span style="color:#15803d;font-size:12px;font-weight:700;">
                                        ✓ Delivery completed
                                    </span>

                                <?php else: ?>

                                    <?php if ($order['order_status'] === 'assigned'): ?>

                                        <form method="POST"
                                              action="<?= e(rider_url('deliveries')) ?>">

                                            <input type="hidden" name="csrf_token"
                                                   value="<?= e(csrf_token()) ?>">

                                            <input type="hidden" name="action"
                                                   value="start_delivery">

                                            <input type="hidden" name="order_id"
                                                   value="<?= (int)$order['id'] ?>">

                                            <button type="submit" class="btn btn-primary">
                                                Start Delivery
                                            </button>

                                        </form>

                                    <?php endif; ?>


                                    <form method="POST"
                                          id="deliver-form-<?= (int)$order['id'] ?>"
                                          action="<?= e(rider_url('deliveries')) ?>"
                                          onsubmit="return confirmDelivery(this)">

                                        <input type="hidden" name="csrf_token"
                                               value="<?= e(csrf_token()) ?>">

                                        <input type="hidden" name="action"
                                               value="deliver_order">

                                        <input type="hidden" name="order_id"
                                               value="<?= (int)$order['id'] ?>">

                                        <?php if (
                                            $order['payment_method'] === 'cash' &&
                                            $order['payment_status'] !== 'paid'
                                        ): ?>

                                            <label class="cash-check">
                                                <input type="checkbox"
                                                       name="cash_collected"
                                                       value="1"
                                                       <?= (int)($order['credit_allowed'] ?? 0) === 1 ? '' : 'required' ?>>
                                                Cash collected from customer
                                                <?php if ((int)($order['credit_allowed'] ?? 0) === 1): ?>
                                                    <small style="display:block;color:#64748b;">Leave unchecked to add this order to the customer's running balance.</small>
                                                <?php endif; ?>
                                            </label>

                                        <?php endif; ?>

                                        <button type="submit" class="btn btn-success">
                                            Mark Delivered
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </div>

                        </section>

                    <?php endforeach; ?>

                <?php endif; ?>

            <?php endif; ?>

        </div>

    </main>

</div>

<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('open');
}

function confirmDelivery(form) {

    const inputs = form.querySelectorAll('.empty-input');

    for (const input of inputs) {

        const value = parseInt(input.value || 0, 10);
        const max = parseInt(input.max, 10);

        if (value < 0 || value > max) {
            alert('Returned empty bottles cannot exceed delivered quantity.');
            return false;
        }
    }

    return confirm(
        'Are you sure you want to mark this order as delivered?'
    );
}
</script>

</body>
</html>
