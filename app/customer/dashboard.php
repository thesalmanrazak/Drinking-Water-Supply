<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/profile-images.php';

$required_role = 'customer';
require_once __DIR__ . '/../../includes/role-check.php';

// Get the logged-in user first
$user = current_user();

$userId = (int)$user['id'];
$supplierId = (int)$user['supplier_id'];

// Load complete customer account details
$stmt = $pdo->prepare("
    SELECT name, email, phone, profile_image
    FROM users
    WHERE id = ? AND role = 'customer'
    LIMIT 1
");
$stmt->execute([$userId]);

$userDetails = $stmt->fetch();

if (!$userDetails) {
    exit('Customer account could not be found.');
}

$user = array_merge($user, $userDetails);
$_SESSION['user_phone'] = $userDetails['phone'];

// Load customer record
$stmt = $pdo->prepare("
    SELECT *
    FROM customers
    WHERE user_id = ? AND supplier_id = ?
    LIMIT 1
");
$stmt->execute([$userId, $supplierId]);

$customer = $stmt->fetch();

if (!$customer) {
    exit('Customer account could not be found.');
}

$customerId = (int)$customer['id'];
$tab = $_GET['tab'] ?? 'home';

$allowedTabs = ['home', 'order', 'history', 'bottles', 'account', 'settings'];

if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'home';
}

$message = '';
$error = '';

/* ---------------------------
   HANDLE CUSTOMER ACTIONS
---------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    try {

        if ($action === 'upload_profile_image') {
            profile_image_upload($pdo, $userId, 'customer', $supplierId, $_FILES['profile_image'] ?? []);
            redirect('/app/customer/dashboard.php?tab=settings');
        }

        /* PLACE ORDER */
        if ($action === 'place_order') {
            $addressId = (int)($_POST['address_id'] ?? 0);
            $paymentMethod = $_POST['payment_method'] ?? 'cash';
            $notes = trim($_POST['notes'] ?? '');

            $validMethods = ['cash', 'easypaisa', 'jazzcash', 'bank_transfer'];

            if (!in_array($paymentMethod, $validMethods, true)) {
                throw new Exception('Please select a valid payment method.');
            }

            $stmt = $pdo->prepare(
                "SELECT * FROM addresses
                 WHERE id = ? AND customer_id = ? LIMIT 1"
            );
            $stmt->execute([$addressId, $customerId]);
            $address = $stmt->fetch();

            if (!$address) {
                throw new Exception('Please select a valid delivery address.');
            }

            $productIds = $_POST['product_id'] ?? [];
            $quantities = $_POST['quantity'] ?? [];
            $empties = $_POST['empty_bottles'] ?? [];

            if (!is_array($productIds) || count($productIds) === 0) {
                throw new Exception('Please add at least one product.');
            }

            $items = [];
            $subtotal = 0;
            $depositTotal = 0;

            foreach ($productIds as $i => $rawId) {
                $productId = (int)$rawId;
                $qty = (int)($quantities[$i] ?? 0);
                $empty = (int)($empties[$i] ?? 0);

                if ($productId <= 0 || $qty < 1 || $qty > 100) {
                    throw new Exception('Please check your product quantities.');
                }

                if ($empty < 0 || $empty > $qty) {
                    throw new Exception('Returned empty bottles cannot exceed the ordered quantity for a product.');
                }

                $stmt = $pdo->prepare(
                    "SELECT id, name, size_liters, price, bottle_deposit
                     FROM products
                     WHERE id = ? AND supplier_id = ? AND is_active = 1
                     LIMIT 1"
                );
                $stmt->execute([$productId, $supplierId]);
                $product = $stmt->fetch();

                if (!$product) {
                    throw new Exception('One of the selected products is unavailable.');
                }

                $price = (float)$product['price'];
                $deposit = (float)$product['bottle_deposit'];

                $heldStmt = $pdo->prepare("SELECT COALESCE(SUM(balance_change), 0) FROM customer_bottle_transactions WHERE customer_id = ? AND product_id = ?");
                $heldStmt->execute([$customerId, $productId]);
                $customerHeld = max(0, (int)$heldStmt->fetchColumn());

                $lineTotal = $price * $qty;
                if ($empty > $customerHeld) {
                    throw new Exception('You have only ' . $customerHeld . ' reusable bottle(s) of this size recorded. Please reduce the empty return quantity.');
                }

                // Returned empties reduce the customer's existing bottle pool before new bottles are issued.
                // Deposit is charged only for the net additional bottles beyond that remaining pool.
                $remainingHeldAfterReturn = max(0, $customerHeld - $empty);
                $depositDue = max(0, $qty - $remainingHeldAfterReturn) * $deposit;

                $items[] = [
                    'product' => $product,
                    'quantity' => $qty,
                    'empty' => $empty,
                    'line_total' => $lineTotal,
                    'deposit_due' => $depositDue
                ];

                $subtotal += $lineTotal;
                $depositTotal += $depositDue;
            }

            if (!$items) {
                throw new Exception('Your order is empty.');
            }

            $deliveryFee = 0;
            $grandTotal = $subtotal + $depositTotal + $deliveryFee;

            $addressText = trim(
                $address['title'] . ' - ' .
                $address['address'] . ', ' .
                $address['area'] . ', ' .
                $address['city']
            );

            $orderNumber = 'WS-' . date('Ymd') . '-' .
                strtoupper(bin2hex(random_bytes(3)));

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO orders
                (supplier_id, customer_id, user_id, order_number,
                 address_id, delivery_address, subtotal, bottle_deposit,
                 delivery_fee, total, payment_method, payment_status,
                 order_status, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', ?)"
            );

            $stmt->execute([
                $supplierId,
                $customerId,
                $userId,
                $orderNumber,
                $addressId,
                $addressText,
                $subtotal,
                $depositTotal,
                $deliveryFee,
                $grandTotal,
                $paymentMethod,
                $notes
            ]);

            $orderId = (int)$pdo->lastInsertId();

            $itemStmt = $pdo->prepare(
                "INSERT INTO order_items
                (order_id, product_id, product_name, size_liters,
                 quantity, empty_bottles_returned, unit_price,
                 bottle_deposit, line_total)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            foreach ($items as $item) {
                $p = $item['product'];

                $itemStmt->execute([
                    $orderId,
                    $p['id'],
                    $p['name'],
                    $p['size_liters'],
                    $item['quantity'],
                    $item['empty'],
                    $p['price'],
                    $p['bottle_deposit'],
                    $item['line_total']
                ]);
            }

            $paymentStmt = $pdo->prepare(
                "INSERT INTO payments
                (supplier_id, customer_id, order_id, amount, payment_method, status)
                VALUES (?, ?, ?, ?, ?, 'pending')"
            );

            $paymentStmt->execute([
                $supplierId,
                $customerId,
                $orderId,
                $grandTotal,
                $paymentMethod
            ]);

            $pdo->commit();

            $_SESSION['customer_flash'] =
                'Your order ' . $orderNumber . ' has been placed successfully.';

            redirect('/app/customer/dashboard.php?tab=history');
        }

        /* ADD ADDRESS */
        if ($action === 'add_address') {
            $title = trim($_POST['title'] ?? '');
            $addressText = trim($_POST['address'] ?? '');
            $area = trim($_POST['area'] ?? '');
            $city = trim($_POST['city'] ?? '');

            if ($title === '' || $addressText === '' || $city === '') {
                throw new Exception('Please complete the required address fields.');
            }

            $stmt = $pdo->prepare(
                "INSERT INTO addresses
                (customer_id, title, address, area, city, is_default)
                VALUES (?, ?, ?, ?, ?, 0)"
            );
            $stmt->execute([
                $customerId, $title, $addressText, $area, $city
            ]);

            redirect('/app/customer/dashboard.php?tab=settings');
        }

        /* UPDATE PROFILE */
        if ($action === 'update_profile') {
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');

            if ($name === '') {
                throw new Exception('Please enter your name.');
            }

            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Please enter a valid email address.');
            }

            $stmt = $pdo->prepare(
                "UPDATE users SET name = ?, email = ? WHERE id = ? AND role = 'customer'"
            );
            $stmt->execute([$name, $email ?: null, $userId]);

            $_SESSION['user_name'] = $name;
            redirect('/app/customer/dashboard.php?tab=settings');
        }

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e instanceof PDOException
            ? 'The request could not be saved. Please check your information and try again.'
            : $e->getMessage();
    }
}

if (!empty($_SESSION['customer_flash'])) {
    $message = $_SESSION['customer_flash'];
    unset($_SESSION['customer_flash']);
}

/* ---------------------------
   LOAD CUSTOMER DATA
---------------------------- */
$stmt = $pdo->prepare(
    "SELECT * FROM addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC"
);
$stmt->execute([$customerId]);
$addresses = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT * FROM products WHERE supplier_id = ? AND is_active = 1 ORDER BY size_liters ASC"
);
$stmt->execute([$supplierId]);
$products = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM orders WHERE customer_id = ?"
);
$stmt->execute([$customerId]);
$totalOrders = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM orders
     WHERE customer_id = ? AND order_status NOT IN ('delivered','cancelled')"
);
$stmt->execute([$customerId]);
$activeOrders = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(CASE
        WHEN entry_type IN ('charge','debit_adjustment') THEN amount
        WHEN entry_type IN ('payment','credit_adjustment') THEN -amount
        ELSE 0 END), 0)
    FROM customer_account_transactions
    WHERE supplier_id = ? AND customer_id = ?
");
$stmt->execute([$supplierId, $customerId]);
$pendingAmount = max(0, (float)$stmt->fetchColumn());

$stmt = $pdo->prepare(
    "SELECT * FROM orders WHERE customer_id = ?
     ORDER BY id DESC LIMIT 8"
);
$stmt->execute([$customerId]);
$recentOrders = $stmt->fetchAll();

// Customer bottle balances and movement history.
$stmt = $pdo->prepare("\n    SELECT p.id AS product_id, p.name, p.size_liters,\n           COALESCE(SUM(t.balance_change), 0) AS bottles_held,\n           COALESCE(SUM(t.delivered_quantity), 0) AS bottles_delivered,\n           COALESCE(SUM(t.empty_returned), 0) AS empty_returned\n    FROM products p\n    LEFT JOIN customer_bottle_transactions t\n      ON t.product_id = p.id AND t.customer_id = ?\n    WHERE p.supplier_id = ?\n    GROUP BY p.id, p.name, p.size_liters\n    ORDER BY p.size_liters ASC\n");
$stmt->execute([$customerId, $supplierId]);
$customerBottleBalances = $stmt->fetchAll();

$stmt = $pdo->prepare("\n    SELECT t.*, p.name AS product_name, p.size_liters, o.order_number, u.name AS rider_name\n    FROM customer_bottle_transactions t\n    JOIN products p ON p.id = t.product_id\n    LEFT JOIN orders o ON o.id = t.order_id\n    LEFT JOIN users u ON u.id = t.rider_id\n    WHERE t.customer_id = ? AND t.supplier_id = ?\n    ORDER BY t.id DESC LIMIT 30\n");
$stmt->execute([$customerId, $supplierId]);
$customerBottleMovements = $stmt->fetchAll();

$stmt = $pdo->prepare("\n    SELECT order_number, bottle_deposit, order_status, payment_status, created_at\n    FROM orders WHERE customer_id = ? AND bottle_deposit > 0\n    ORDER BY id DESC LIMIT 20\n");
$stmt->execute([$customerId]);
$customerDepositHistory = $stmt->fetchAll();

$stmt = $pdo->prepare("
    SELECT t.*, o.order_number
    FROM customer_account_transactions t
    LEFT JOIN orders o ON o.id = t.order_id
    WHERE t.supplier_id = ? AND t.customer_id = ?
    ORDER BY t.id DESC LIMIT 100
");
$stmt->execute([$supplierId, $customerId]);
$accountTransactions = $stmt->fetchAll();

$accountStmt = $pdo->prepare("
    SELECT
        COALESCE(SUM(CASE WHEN entry_type IN ('charge','debit_adjustment') THEN amount ELSE 0 END),0) AS total_charged,
        COALESCE(SUM(CASE WHEN entry_type IN ('payment','credit_adjustment') THEN amount ELSE 0 END),0) AS total_paid
    FROM customer_account_transactions
    WHERE supplier_id = ? AND customer_id = ?
");
$accountStmt->execute([$supplierId, $customerId]);
$accountSummary = $accountStmt->fetch();

$firstName = explode(' ', trim($user['name']))[0] ?? $user['name'];
$today = date('l, d F Y');
$now = date('h:i A');

function customer_status_class($status) {
    return match ($status) {
        'delivered', 'paid', 'verified' => 'success',
        'cancelled', 'rejected', 'failed' => 'danger',
        'out_for_delivery' => 'info',
        default => 'warning'
    };
}

function customer_status_label($status) {
    return ucwords(str_replace('_', ' ', $status));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer App | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(app_url('assets/css/customer-app.css')) ?>">
</head>
<body>

<div class="customer-app">

    <header class="app-header">
        <div class="brand-mark">W</div>
        <div class="header-brand">
            <strong>Water Supply</strong>
            <span>Customer Portal</span>
        </div>
        <a href="<?= e(app_url('auth/logout.php')) ?>" class="logout-btn" title="Logout">
            <span>↗</span>
        </a>
    </header>

    <main class="app-main">

        <div class="welcome-row">
            <div>
                <span class="muted"><?= e($today) ?> · <?= e($now) ?></span>
                <h1>Hello, <?= e($firstName) ?>!</h1>
                <p>Your water delivery, made simple.</p>
            </div>
            <div class="profile-avatar">
                <?php if (!empty($user['profile_image'])): ?>
                    <a href="<?= e(profile_image_url($user['profile_image'], $userId)) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open profile image in a new tab" style="display:inline-block;"><img src="<?= e(profile_image_url($user['profile_image'], $userId)) ?>" alt="Your profile picture"></a>
                <?php else: ?>
                    <?= e(strtoupper(substr($firstName, 0, 1))) ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert success-alert"><?= e($message) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error-alert"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($tab === 'home'): ?>

            <section class="balance-card">
                <div>
                    <span>Outstanding amount</span>
                    <h2><?= e(format_money($pendingAmount)) ?></h2>
                    <small>Current account balance</small>
                </div>
                <div class="balance-icon">₨</div>
            </section>

            <div class="stats-grid">
                <div class="stat-card">
                    <span>Active orders</span>
                    <strong><?= $activeOrders ?></strong>
                    <small>In progress</small>
                </div>
                <div class="stat-card">
                    <span>Total orders</span>
                    <strong><?= $totalOrders ?></strong>
                    <small>All time</small>
                </div>
            </div>

            <div class="section-heading">
                <div>
                    <h2>Quick order</h2>
                    <p>Choose your water bottle size.</p>
                </div>
                <a href="?tab=order" class="text-link">View all</a>
            </div>

            <div class="product-grid">
                <?php foreach (array_slice($products, 0, 4) as $product): ?>
                    <a class="product-card" href="?tab=order">
                        <div class="bottle-icon">♧</div>
                        <strong><?= e($product['name']) ?></strong>
                        <span><?= e($product['size_liters']) ?> Liters</span>
                        <b><?= e(format_money($product['price'])) ?></b>
                    </a>
                <?php endforeach; ?>

                <?php if (!$products): ?>
                    <div class="empty-state">No water products are available right now.</div>
                <?php endif; ?>
            </div>

            <div class="section-heading">
                <div>
                    <h2>Recent orders</h2>
                    <p>Track your latest deliveries.</p>
                </div>
                <a href="?tab=history" class="text-link">See history</a>
            </div>

            <div class="order-list">
                <?php foreach (array_slice($recentOrders, 0, 4) as $order): ?>
                    <div class="order-card">
                        <div class="order-top">
                            <strong><?= e($order['order_number']) ?></strong>
                            <span class="status <?= customer_status_class($order['order_status']) ?>">
                                <?= e(customer_status_label($order['order_status'])) ?>
                            </span>
                        </div>
                        <div class="order-bottom">
                            <span><?= e(date('d M Y', strtotime($order['created_at']))) ?></span>
                            <strong><?= e(format_money($order['total'])) ?></strong>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php if (!$recentOrders): ?>
                    <div class="empty-state">
                        <div class="empty-icon">📦</div>
                        <strong>No orders yet</strong>
                        <p>Your orders will appear here.</p>
                        <a href="?tab=order" class="primary-btn">Place your first order</a>
                    </div>
                <?php endif; ?>
            </div>

        <?php elseif ($tab === 'order'): ?>

            <div class="page-heading">
                <span class="eyebrow">ORDER WATER</span>
                <h1>Place an order</h1>
                <p>Select your bottle sizes, quantities and delivery details.</p>
            </div>

            <?php if (!$addresses): ?>
                <div class="alert error-alert">
                    Add a delivery address in Settings before placing an order.
                    <a href="?tab=settings">Add address</a>
                </div>
            <?php endif; ?>

            <?php if (!$products): ?>
                <div class="empty-state">No active products are available. Please contact the supplier.</div>
            <?php else: ?>

            <form method="POST" class="app-form" id="orderForm">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="place_order">

                <div class="form-section">
                    <div class="section-heading">
                        <div>
                            <h2>Choose products</h2>
                            <p>You can add multiple bottle sizes.</p>
                        </div>
                    </div>

                    <div id="orderItems">
                        <div class="order-item-row">
                            <div class="field">
                                <label>Water bottle</label>
                                <select name="product_id[]" class="product-select" required>
                                    <?php foreach ($products as $product): ?>
                                        <option
                                            value="<?= (int)$product['id'] ?>"
                                            data-price="<?= e($product['price']) ?>"
                                            data-deposit="<?= e($product['bottle_deposit']) ?>"
                                            data-size="<?= e($product['size_liters']) ?>"
                                        >
                                            <?= e($product['name']) ?> · <?= e($product['size_liters']) ?>L
                                            · <?= e(format_money($product['price'])) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="two-fields">
                                <div class="field">
                                    <label>Quantity</label>
                                    <input type="number" name="quantity[]" class="qty-input"
                                           min="1" max="100" value="1" required>
                                </div>
                                <div class="field">
                                    <label>Empty bottles returned (same size)</label>
                                    <input type="number" name="empty_bottles[]" class="empty-input"
                                           min="0" max="1" value="0" required>
                                </div>
                            </div>

                            <button type="button" class="remove-item" aria-label="Remove item">×</button>
                        </div>
                    </div>

                    <button type="button" class="secondary-btn add-item-btn" id="addItem">
                        + Add another bottle size
                    </button>
                </div>

                <div class="form-section">
                    <h2>Delivery address</h2>
                    <div class="field">
                        <label>Select address</label>
                        <select name="address_id" required <?= !$addresses ? 'disabled' : '' ?>>
                            <option value="">Choose delivery address</option>
                            <?php foreach ($addresses as $address): ?>
                                <option value="<?= (int)$address['id'] ?>">
                                    <?= e($address['title']) ?> —
                                    <?= e($address['address']) ?>,
                                    <?= e($address['city']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-section">
                    <h2>Payment method</h2>
                    <div class="payment-options">
                        <label class="payment-option">
                            <input type="radio" name="payment_method" value="cash" checked>
                            <span class="payment-symbol">₨</span>
                            <span><strong>Cash on delivery</strong><small>Pay when your order arrives</small></span>
                        </label>
                        <label class="payment-option">
                            <input type="radio" name="payment_method" value="easypaisa">
                            <span class="payment-symbol">E</span>
                            <span><strong>EasyPaisa</strong><small>Payment confirmation required</small></span>
                        </label>
                        <label class="payment-option">
                            <input type="radio" name="payment_method" value="jazzcash">
                            <span class="payment-symbol">J</span>
                            <span><strong>JazzCash</strong><small>Payment confirmation required</small></span>
                        </label>
                        <label class="payment-option">
                            <input type="radio" name="payment_method" value="bank_transfer">
                            <span class="payment-symbol">B</span>
                            <span><strong>Bank transfer</strong><small>Payment confirmation required</small></span>
                        </label>
                    </div>
                </div>

                <div class="form-section">
                    <h2>Delivery instructions</h2>
                    <textarea name="notes" rows="3"
                              placeholder="Optional instructions for the delivery team..."></textarea>
                </div>

                <div class="checkout-note">
                    <strong>Bottle deposit information</strong>
                    <p>Enter how many empty bottles of this same size you will return. Your existing bottle balance is reduced by those returns first; a deposit is added only if the new delivery exceeds the bottles you still hold.</p>
                </div>

                <button type="submit" class="primary-btn full-btn" <?= !$addresses ? 'disabled' : '' ?>>
                    Place order →
                </button>
            </form>
            <?php endif; ?>

        <?php elseif ($tab === 'history'): ?>

            <div class="page-heading">
                <span class="eyebrow">YOUR ACTIVITY</span>
                <h1>Order history</h1>
                <p>All your orders and payment records in one place.</p>
            </div>

            <h2 class="subheading">Orders</h2>
            <div class="order-list">
                <?php foreach ($recentOrders as $order): ?>
                    <div class="order-card">
                        <div class="order-top">
                            <strong><?= e($order['order_number']) ?></strong>
                            <span class="status <?= customer_status_class($order['order_status']) ?>">
                                <?= e(customer_status_label($order['order_status'])) ?>
                            </span>
                        </div>
                        <p class="order-address"><?= e($order['delivery_address']) ?></p>
                        <div class="order-bottom">
                            <span><?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></span>
                            <strong><?= e(format_money($order['total'])) ?></strong>
                        </div>
                        <div class="order-meta">
                            Payment: <?= e(customer_status_label($order['payment_status'])) ?>
                            · <?= e(customer_status_label($order['payment_method'])) ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php if (!$recentOrders): ?>
                    <div class="empty-state">You haven't placed any orders yet.</div>
                <?php endif; ?>
            </div>

            <h2 class="subheading payment-title">Payment history</h2>
            <div class="payment-list">
                <?php foreach ($payments as $payment): ?>
                    <div class="payment-row">
                        <div>
                            <strong><?= e($payment['order_number'] ?? 'Order payment') ?></strong>
                            <small><?= e(date('d M Y', strtotime($payment['created_at']))) ?> ·
                                <?= e(customer_status_label($payment['payment_method'])) ?></small>
                        </div>
                        <div class="payment-amount">
                            <strong><?= e(format_money($payment['amount'])) ?></strong>
                            <span class="status <?= customer_status_class($payment['status']) ?>">
                                <?= e(customer_status_label($payment['status'])) ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php if (!$payments): ?>
                    <div class="empty-state">No payment records yet.</div>
                <?php endif; ?>
            </div>

        <?php elseif ($tab === 'account'): ?>

            <div class="page-heading">
                <span class="eyebrow">YOUR ACCOUNT</span>
                <h1>Running Balance</h1>
                <p>Your order charges, payments and remaining amount due.</p>
            </div>

            <div class="stats-grid">
                <div class="stat-card"><span>Total charged</span><strong><?= e(format_money($accountSummary['total_charged'] ?? 0)) ?></strong><small>Orders placed</small></div>
                <div class="stat-card"><span>Total paid</span><strong><?= e(format_money($accountSummary['total_paid'] ?? 0)) ?></strong><small>Payments received</small></div>
                <div class="stat-card"><span>Outstanding</span><strong><?= e(format_money($pendingAmount)) ?></strong><small>Remaining balance</small></div>
            </div>

            <div class="section-heading"><div><h2>Account statement</h2><p>Latest charges and payment receipts.</p></div></div>
            <div class="order-list">
                <?php foreach ($accountTransactions as $tx): ?>
                    <div class="order-card">
                        <div class="order-top">
                            <strong><?= e(ucwords(str_replace('_', ' ', $tx['entry_type']))) ?></strong>
                            <span class="status <?= in_array($tx['entry_type'], ['payment','credit_adjustment'], true) ? 'success' : 'warning' ?>">
                                <?= in_array($tx['entry_type'], ['payment','credit_adjustment'], true) ? 'Credit' : 'Debit' ?>
                            </span>
                        </div>
                        <div class="order-bottom">
                            <span><?= e(date('d M Y, h:i A', strtotime($tx['created_at']))) ?><?php if (!empty($tx['order_number'])): ?> · <?= e($tx['order_number']) ?><?php endif; ?></span>
                            <strong><?= in_array($tx['entry_type'], ['payment','credit_adjustment'], true) ? '+' : '−' ?><?= e(format_money($tx['amount'])) ?></strong>
                        </div>
                        <div class="order-meta">
                            <?= e($tx['payment_method'] ? customer_status_label($tx['payment_method']) : ($tx['notes'] ?? 'Account transaction')) ?>
                            <?php if (!empty($tx['reference_no'])): ?> · Ref: <?= e($tx['reference_no']) ?><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$accountTransactions): ?><div class="empty-state">No account transactions yet.</div><?php endif; ?>
            </div>

        <?php elseif ($tab === 'bottles'): ?>

            <div class="page-heading">
                <span class="eyebrow">YOUR REUSABLE BOTTLES</span>
                <h1>Bottle Record</h1>
                <p>Track bottles currently with you, empty returns and deposits paid.</p>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <span>Total bottles held</span>
                    <strong><?= (int)array_sum(array_map(static fn($row) => (int)$row['bottles_held'], $customerBottleBalances)) ?></strong>
                    <small>Across all sizes</small>
                </div>
                <div class="stat-card">
                    <span>Total empty returns</span>
                    <strong><?= (int)array_sum(array_map(static fn($row) => (int)$row['empty_returned'], $customerBottleBalances)) ?></strong>
                    <small>Recorded by riders</small>
                </div>
            </div>

            <div class="section-heading"><div><h2>My bottle balance</h2><p>Current reusable bottles in your possession.</p></div></div>
            <div class="settings-card">
                <?php foreach ($customerBottleBalances as $bottle): ?>
                    <div class="address-row">
                        <div class="address-icon">♧</div>
                        <div><strong><?= e($bottle['name']) ?></strong><small><?= e($bottle['size_liters']) ?> L · Delivered <?= (int)$bottle['bottles_delivered'] ?> · Empty returns <?= (int)$bottle['empty_returned'] ?></small></div>
                        <strong><?= (int)$bottle['bottles_held'] ?> held</strong>
                    </div>
                <?php endforeach; ?>
                <?php if (!$customerBottleBalances): ?><p class="muted">No bottle sizes are currently available.</p><?php endif; ?>
            </div>

            <div class="section-heading"><div><h2>Bottle movement history</h2><p>Deliveries and empty bottles collected by riders.</p></div></div>
            <div class="order-list">
                <?php foreach ($customerBottleMovements as $movement): ?>
                    <div class="order-card">
                        <div class="order-top"><strong><?= e($movement['product_name']) ?> · <?= e($movement['size_liters']) ?> L</strong><span class="status success">Recorded</span></div>
                        <div class="order-bottom"><span><?= e(date('d M Y, h:i A', strtotime($movement['created_at']))) ?></span><strong><?= (int)$movement['balance_change'] >= 0 ? '+' : '' ?><?= (int)$movement['balance_change'] ?> bottles</strong></div>
                        <div class="order-meta">Delivered: <?= (int)$movement['delivered_quantity'] ?> · Empty returned: <?= (int)$movement['empty_returned'] ?><?php if (!empty($movement['order_number'])): ?> · Order <?= e($movement['order_number']) ?><?php endif; ?><?php if (!empty($movement['rider_name'])): ?> · Rider <?= e($movement['rider_name']) ?><?php endif; ?></div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$customerBottleMovements): ?><div class="empty-state">Your bottle movements will appear here after your first delivery.</div><?php endif; ?>
            </div>

            <div class="section-heading"><div><h2>Bottle deposit history</h2><p>One-time deposits charged for additional bottles.</p></div></div>
            <div class="order-list">
                <?php foreach ($customerDepositHistory as $depositRecord): ?>
                    <div class="order-card">
                        <div class="order-top"><strong><?= e($depositRecord['order_number']) ?></strong><span class="status <?= customer_status_class($depositRecord['payment_status']) ?>"><?= e(customer_status_label($depositRecord['payment_status'])) ?></span></div>
                        <div class="order-bottom"><span><?= e(date('d M Y, h:i A', strtotime($depositRecord['created_at']))) ?></span><strong><?= e(format_money($depositRecord['bottle_deposit'])) ?></strong></div>
                        <div class="order-meta">Order status: <?= e(customer_status_label($depositRecord['order_status'])) ?></div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$customerDepositHistory): ?><div class="empty-state">No bottle deposits have been charged.</div><?php endif; ?>
            </div>

        <?php elseif ($tab === 'settings'): ?>

            <div class="page-heading">
                <span class="eyebrow">YOUR ACCOUNT</span>
                <h1>Settings</h1>
                <p>Manage your personal details and delivery addresses.</p>
            </div>

            <div class="settings-card">
                <h2>Profile picture</h2>
                <p class="muted">Only you and Master Admin can view this picture.</p>
                <?php if (!empty($user['profile_image'])): ?>
                    <a href="<?= e(profile_image_url($user['profile_image'], $userId)) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open profile image in a new tab" style="display:inline-block;"><img class="account-profile-image" src="<?= e(profile_image_url($user['profile_image'], $userId)) ?>" alt="Your profile picture"></a>
                <?php endif; ?>
                <form method="POST" enctype="multipart/form-data" class="app-form compact-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="upload_profile_image">
                    <div class="field">
                        <label>Choose image (JPG, PNG or WebP · max 5 MB)</label>
                        <input type="file" name="profile_image" accept="image/jpeg,image/png,image/webp" required>
                    </div>
                    <button type="submit" class="primary-btn">Upload profile picture</button>
                </form>
            </div>

            <div class="settings-card">
                <h2>Profile information</h2>
                <form method="POST" class="app-form compact-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="field">
                        <label>Full name</label>
                        <input type="text" name="name" value="<?= e($user['name']) ?>" required>
                    </div>
                    <div class="field">
                        <label>Phone number</label>
                        <input type="text" value="<?= e($_SESSION['user_phone'] ?? '') ?>" disabled>
                        <small>Contact the supplier if you need to change your phone number.</small>
                    </div>
                    <div class="field">
                        <label>Email address</label>
                        <input type="email" name="email" value="<?= e($user['email'] ?? '') ?>"
                               placeholder="name@example.com">
                    </div>
                    <button type="submit" class="primary-btn">Save profile</button>
                </form>
            </div>

            <div class="settings-card">
                <div class="section-heading">
                    <div>
                        <h2>Delivery addresses</h2>
                        <p>Your saved delivery locations.</p>
                    </div>
                </div>

                <?php foreach ($addresses as $address): ?>
                    <div class="address-row">
                        <div class="address-icon">⌖</div>
                        <div>
                            <strong><?= e($address['title']) ?></strong>
                            <p><?= e($address['address']) ?>, <?= e($address['area']) ?>, <?= e($address['city']) ?></p>
                            <?php if (!empty($address['is_default'])): ?>
                                <span class="default-label">Default address</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php if (!$addresses): ?>
                    <p class="muted">You haven't added a delivery address.</p>
                <?php endif; ?>

                <form method="POST" class="app-form compact-form address-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="add_address">

                    <h3>Add a new address</h3>
                    <div class="field">
                        <label>Address title</label>
                        <input type="text" name="title" placeholder="Home, Office, Shop" required>
                    </div>
                    <div class="field">
                        <label>Street / House address</label>
                        <textarea name="address" rows="2" required></textarea>
                    </div>
                    <div class="field">
                        <label>Area</label>
                        <input type="text" name="area" placeholder="Area / Sector">
                    </div>
                    <div class="field">
                        <label>City</label>
                        <input type="text" name="city" placeholder="City" required>
                    </div>
                    <button type="submit" class="secondary-btn">+ Save address</button>
                </form>
            </div>

            <div class="settings-card account-card">
                <h2>Account</h2>
                <p>Logged in as <?= e($user['name']) ?>.</p>
                <a href="<?= e(app_url('auth/logout.php')) ?>" class="logout-full-btn">Log out</a>
            </div>

        <?php endif; ?>

    </main>

    <nav class="bottom-nav">
        <a href="?tab=home" class="<?= $tab === 'home' ? 'active' : '' ?>">
            <span class="nav-icon">⌂</span><small>Home</small>
        </a>
        <a href="?tab=order" class="<?= $tab === 'order' ? 'active' : '' ?>">
            <span class="nav-icon">＋</span><small>Order</small>
        </a>
        <a href="?tab=history" class="<?= $tab === 'history' ? 'active' : '' ?>">
            <span class="nav-icon">◷</span><small>History</small>
        </a>
        <a href="?tab=bottles" class="<?= $tab === 'bottles' ? 'active' : '' ?>">
            <span class="nav-icon">♧</span><small>Bottles</small>
        </a>
        <a href="?tab=account" class="<?= $tab === 'account' ? 'active' : '' ?>">
            <span class="nav-icon">₨</span><small>Account</small>
        </a>
        <a href="?tab=settings" class="<?= $tab === 'settings' ? 'active' : '' ?>">
            <span class="nav-icon">⚙</span><small>Settings</small>
        </a>
    </nav>

</div>

<script src="<?= e(app_url('assets/js/customer-app.js')) ?>"></script>
</body>
</html>
