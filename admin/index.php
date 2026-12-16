<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/profile-images.php';

require_role('master_admin');

$user = current_user();

/*
 * MASTER ADMIN IS STRICTLY READ-ONLY.
 * This page intentionally contains no POST handlers, INSERT, UPDATE or DELETE
 * statements. It reports the operational data created by Owners, Riders and
 * Customers. All links below are GET-only record views and filters.
 */

function ma_all($sql, $params = []) {
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}
function ma_one($sql, $params = []) {
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch() ?: null;
}
function ma_money($value) {
    return 'Rs. ' . number_format((float)$value, 2);
}
function ma_date($value) {
    return $value ? date('d M Y, h:i A', strtotime($value)) : '—';
}
function ma_status($value) {
    $v = strtolower((string)$value);
    $class = in_array($v, ['delivered','paid','verified','active'], true) ? 'good' :
        (in_array($v, ['pending','assigned','partial','out_for_delivery'], true) ? 'warn' :
        (in_array($v, ['cancelled','failed','rejected','suspended'], true) ? 'bad' : 'neutral'));
    return '<span class="status ' . $class . '">' . e(ucwords(str_replace('_', ' ', $value))) . '</span>';
}
function ma_link($label, $tab, $extra = []) {
    $args = array_merge(['tab' => $tab], $extra);
    return '<a href="?' . e(http_build_query($args)) . '">' . e($label) . '</a>';
}

$tab = $_GET['tab'] ?? 'overview';
$allowedTabs = ['overview','suppliers','customers','riders','orders','payments','accounts','inventory','activity'];
if (!in_array($tab, $allowedTabs, true)) $tab = 'overview';
$search = trim($_GET['q'] ?? '');
$detailType = $_GET['view'] ?? '';
$detailId = (int)($_GET['id'] ?? 0);

$stats = ma_one("
    SELECT
      (SELECT COUNT(*) FROM suppliers) AS suppliers,
      (SELECT COUNT(*) FROM users WHERE role='owner') AS owners,
      (SELECT COUNT(*) FROM customers) AS customers,
      (SELECT COUNT(*) FROM users WHERE role='rider') AS riders,
      (SELECT COUNT(*) FROM orders) AS orders_total,
      (SELECT COUNT(*) FROM orders WHERE order_status='delivered') AS delivered,
      (SELECT COUNT(*) FROM orders WHERE order_status IN ('pending','confirmed','assigned','out_for_delivery')) AS active_orders,
      (SELECT COALESCE(SUM(total),0) FROM orders WHERE order_status='delivered') AS delivered_value,
      (SELECT COALESCE(SUM(CASE WHEN entry_type IN ('charge','debit_adjustment') THEN amount ELSE -amount END),0)
         FROM customer_account_transactions) AS outstanding,
      (SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='verified') AS verified_payments
");

$rows = [];
$title = '';
$detail = null;

if ($detailType === 'customer' && $detailId > 0) {
    $detail = ma_one("
      SELECT c.id customer_id,c.customer_code,c.credit_allowed,c.notes customer_notes,c.approved_at,
             u.id user_id,u.name,u.phone,u.email,u.status,u.profile_image,u.created_at,
             s.id supplier_id,s.business_name,s.owner_name
      FROM customers c
      JOIN users u ON u.id=c.user_id
      LEFT JOIN suppliers s ON s.id=c.supplier_id
      WHERE c.id=?
    ", [$detailId]);
    if ($detail) {
        $title = 'Customer record';
        $detail['account'] = ma_one("
          SELECT
            COALESCE(SUM(CASE WHEN entry_type IN ('charge','debit_adjustment') THEN amount ELSE 0 END),0) charged,
            COALESCE(SUM(CASE WHEN entry_type IN ('payment','credit_adjustment') THEN amount ELSE 0 END),0) credited,
            COALESCE(SUM(CASE WHEN entry_type IN ('charge','debit_adjustment') THEN amount ELSE -amount END),0) outstanding
          FROM customer_account_transactions WHERE customer_id=?
        ", [$detailId]);
        $detail['addresses'] = ma_all("SELECT * FROM addresses WHERE customer_id=? ORDER BY is_default DESC,id DESC", [$detailId]);
        $detail['orders'] = ma_all("
          SELECT o.*,r.name rider_name
          FROM orders o LEFT JOIN users r ON r.id=o.rider_id
          WHERE o.customer_id=? ORDER BY o.created_at DESC LIMIT 100
        ", [$detailId]);
        $detail['transactions'] = ma_all("
          SELECT t.*,o.order_number FROM customer_account_transactions t
          LEFT JOIN orders o ON o.id=t.order_id
          WHERE t.customer_id=? ORDER BY t.created_at DESC,t.id DESC LIMIT 150
        ", [$detailId]);
        $detail['bottles'] = ma_all("
          SELECT p.name,p.size_liters,SUM(t.delivered_quantity) delivered,
                 SUM(t.empty_returned) returned,SUM(t.balance_change) held
          FROM customer_bottle_transactions t JOIN products p ON p.id=t.product_id
          WHERE t.customer_id=? GROUP BY p.id,p.name,p.size_liters ORDER BY p.size_liters
        ", [$detailId]);
    }
} elseif ($detailType === 'rider' && $detailId > 0) {
    $detail = ma_one("
      SELECT u.id,u.name,u.phone,u.email,u.status,u.profile_image,u.created_at,s.business_name,s.id supplier_id
      FROM users u LEFT JOIN suppliers s ON s.id=u.supplier_id
      WHERE u.id=? AND u.role='rider'
    ", [$detailId]);
    if ($detail) {
        $title = 'Rider record';
        $detail['inventory'] = ma_all("
          SELECT p.name,p.size_liters,ri.full_bottles,ri.empty_bottles
          FROM rider_inventory ri JOIN products p ON p.id=ri.product_id
          WHERE ri.rider_id=? ORDER BY p.size_liters
        ", [$detailId]);
        $detail['orders'] = ma_all("
          SELECT o.*,cuser.name customer_name
          FROM orders o JOIN customers c ON c.id=o.customer_id
          JOIN users cuser ON cuser.id=c.user_id
          WHERE o.rider_id=? ORDER BY o.created_at DESC LIMIT 100
        ", [$detailId]);
        $detail['collections'] = ma_all("
          SELECT rc.*,o.order_number,cuser.name customer_name
          FROM rider_cash_collections rc JOIN orders o ON o.id=rc.order_id
          JOIN customers c ON c.id=o.customer_id JOIN users cuser ON cuser.id=c.user_id
          WHERE rc.rider_id=? ORDER BY rc.collected_at DESC LIMIT 100
        ", [$detailId]);
        $detail['handovers'] = ma_all("
          SELECT * FROM rider_cash_handovers WHERE rider_id=? ORDER BY handed_over_at DESC LIMIT 100
        ", [$detailId]);
        $detail['movements'] = ma_all("
          SELECT sm.*,p.name product_name,o.order_number
          FROM stock_movements sm JOIN products p ON p.id=sm.product_id
          LEFT JOIN orders o ON o.id=sm.order_id
          WHERE sm.rider_id=? ORDER BY sm.created_at DESC LIMIT 100
        ", [$detailId]);
    }
} elseif ($detailType === 'supplier' && $detailId > 0) {
    $detail = ma_one("SELECT * FROM suppliers WHERE id=?", [$detailId]);
    if ($detail) {
        $title = 'Supplier / Owner record';
        $detail['owner'] = ma_one("SELECT id,name,phone,email,status,created_at,last_login,profile_image FROM users WHERE supplier_id=? AND role='owner' LIMIT 1", [$detailId]);
        $detail['customers'] = ma_all("
          SELECT c.id customer_id,u.name,u.phone,u.status,c.credit_allowed,
                 COALESCE(a.balance,0) outstanding
          FROM customers c JOIN users u ON u.id=c.user_id
          LEFT JOIN (
            SELECT customer_id,SUM(CASE WHEN entry_type IN ('charge','debit_adjustment') THEN amount ELSE -amount END) balance
            FROM customer_account_transactions GROUP BY customer_id
          ) a ON a.customer_id=c.id
          WHERE c.supplier_id=? ORDER BY u.name
        ", [$detailId]);
        $detail['riders'] = ma_all("SELECT id,name,phone,status FROM users WHERE supplier_id=? AND role='rider' ORDER BY name", [$detailId]);
        $detail['orders'] = ma_all("
          SELECT o.order_number,o.order_status,o.payment_status,o.total,o.created_at,
                 cu.name customer_name,ru.name rider_name
          FROM orders o JOIN customers c ON c.id=o.customer_id JOIN users cu ON cu.id=c.user_id
          LEFT JOIN users ru ON ru.id=o.rider_id
          WHERE o.supplier_id=? ORDER BY o.created_at DESC LIMIT 100
        ", [$detailId]);
    }
}

$like = '%' . $search . '%';
if (!$detail) {
    switch ($tab) {
      case 'suppliers':
        $rows = ma_all("SELECT s.*,owner.id owner_user_id,owner.profile_image owner_profile_image,
          (SELECT COUNT(*) FROM customers c WHERE c.supplier_id=s.id) customer_count,
          (SELECT COUNT(*) FROM users r WHERE r.supplier_id=s.id AND r.role='rider') rider_count,
          (SELECT COUNT(*) FROM orders o WHERE o.supplier_id=s.id) order_count
          FROM suppliers s
          LEFT JOIN users owner ON owner.supplier_id=s.id AND owner.role='owner'
          WHERE (?='' OR s.business_name LIKE ? OR s.owner_name LIKE ? OR s.phone LIKE ?)
          ORDER BY s.created_at DESC LIMIT 200", [$search,$like,$like,$like]);
        break;
      case 'customers':
        $rows = ma_all("SELECT c.id customer_id,c.customer_code,c.credit_allowed,c.created_at,
          u.id user_id,u.name,u.phone,u.email,u.status,u.profile_image,s.business_name,
          COALESCE(a.charged,0) charged,COALESCE(a.paid,0) paid,COALESCE(a.balance,0) outstanding
          FROM customers c JOIN users u ON u.id=c.user_id LEFT JOIN suppliers s ON s.id=c.supplier_id
          LEFT JOIN (SELECT customer_id,
            SUM(CASE WHEN entry_type IN ('charge','debit_adjustment') THEN amount ELSE 0 END) charged,
            SUM(CASE WHEN entry_type IN ('payment','credit_adjustment') THEN amount ELSE 0 END) paid,
            SUM(CASE WHEN entry_type IN ('charge','debit_adjustment') THEN amount ELSE -amount END) balance
            FROM customer_account_transactions GROUP BY customer_id) a ON a.customer_id=c.id
          WHERE (?='' OR u.name LIKE ? OR u.phone LIKE ? OR s.business_name LIKE ?)
          ORDER BY u.name LIMIT 300", [$search,$like,$like,$like]);
        break;
      case 'riders':
        $rows = ma_all("SELECT u.id,u.name,u.phone,u.email,u.status,u.profile_image,u.created_at,s.business_name,
          (SELECT COUNT(*) FROM orders o WHERE o.rider_id=u.id) order_count,
          (SELECT COUNT(*) FROM orders o WHERE o.rider_id=u.id AND o.order_status='delivered') delivered_count,
          (SELECT COALESCE(SUM(rc.amount),0) FROM rider_cash_collections rc WHERE rc.rider_id=u.id) cash_collected
          FROM users u LEFT JOIN suppliers s ON s.id=u.supplier_id
          WHERE u.role='rider' AND (?='' OR u.name LIKE ? OR u.phone LIKE ? OR s.business_name LIKE ?)
          ORDER BY u.name LIMIT 300", [$search,$like,$like,$like]);
        break;
      case 'orders':
        $rows = ma_all("SELECT o.*,s.business_name,cu.name customer_name,cu.phone customer_phone,ru.name rider_name
          FROM orders o LEFT JOIN suppliers s ON s.id=o.supplier_id
          JOIN customers c ON c.id=o.customer_id JOIN users cu ON cu.id=c.user_id
          LEFT JOIN users ru ON ru.id=o.rider_id
          WHERE (?='' OR o.order_number LIKE ? OR cu.name LIKE ? OR cu.phone LIKE ? OR ru.name LIKE ?)
          ORDER BY o.created_at DESC LIMIT 300", [$search,$like,$like,$like,$like]);
        break;
      case 'payments':
        $rows = ma_all("SELECT p.*,o.order_number,cu.name customer_name,cu.phone customer_phone,
          s.business_name,ru.name rider_name
          FROM payments p LEFT JOIN orders o ON o.id=p.order_id
          LEFT JOIN customers c ON c.id=p.customer_id LEFT JOIN users cu ON cu.id=c.user_id
          LEFT JOIN suppliers s ON s.id=p.supplier_id LEFT JOIN users ru ON ru.id=o.rider_id
          WHERE (?='' OR o.order_number LIKE ? OR cu.name LIKE ? OR cu.phone LIKE ? OR p.reference_no LIKE ?)
          ORDER BY p.created_at DESC LIMIT 300", [$search,$like,$like,$like,$like]);
        break;
      case 'accounts':
        $rows = ma_all("SELECT t.*,o.order_number,cu.name customer_name,cu.phone customer_phone,s.business_name
          FROM customer_account_transactions t
          LEFT JOIN orders o ON o.id=t.order_id
          LEFT JOIN customers c ON c.id=t.customer_id LEFT JOIN users cu ON cu.id=c.user_id
          LEFT JOIN suppliers s ON s.id=t.supplier_id
          WHERE (?='' OR cu.name LIKE ? OR cu.phone LIKE ? OR o.order_number LIKE ? OR t.reference_no LIKE ?)
          ORDER BY t.created_at DESC,t.id DESC LIMIT 500", [$search,$like,$like,$like,$like]);
        break;
      case 'inventory':
        $rows = ma_all("SELECT sm.*,p.name product_name,p.size_liters,s.business_name,u.name rider_name,o.order_number
          FROM stock_movements sm JOIN products p ON p.id=sm.product_id
          LEFT JOIN suppliers s ON s.id=sm.supplier_id LEFT JOIN users u ON u.id=sm.rider_id
          LEFT JOIN orders o ON o.id=sm.order_id
          WHERE (?='' OR p.name LIKE ? OR s.business_name LIKE ? OR u.name LIKE ? OR sm.notes LIKE ?)
          ORDER BY sm.created_at DESC LIMIT 500", [$search,$like,$like,$like,$like]);
        break;
      case 'activity':
        // Build a live event stream from operational records as well as optional manual activity logs.
        // This works even where older workflows did not explicitly write to activity_logs.
        $rows = ma_all("SELECT * FROM (
          SELECT o.created_at event_at,s.business_name,
            'Order' event_type,o.order_number reference,
            CONCAT('Order placed · ',o.order_status,' · ',o.payment_status,' · ',FORMAT(o.total,2),' · Customer: ',cu.name,
              CASE WHEN ru.name IS NULL THEN '' ELSE CONCAT(' · Rider: ',ru.name) END) description
          FROM orders o LEFT JOIN suppliers s ON s.id=o.supplier_id
          JOIN customers c ON c.id=o.customer_id JOIN users cu ON cu.id=c.user_id
          LEFT JOIN users ru ON ru.id=o.rider_id
          UNION ALL
          SELECT COALESCE(p.paid_at,p.created_at),s.business_name,
            'Payment',COALESCE(o.order_number,CONCAT('Payment #',p.id)),
            CONCAT('Payment ',p.status,' · ',p.payment_method,' · ',FORMAT(p.amount,2),' · Customer: ',cu.name)
          FROM payments p LEFT JOIN suppliers s ON s.id=p.supplier_id
          LEFT JOIN orders o ON o.id=p.order_id LEFT JOIN customers c ON c.id=p.customer_id
          LEFT JOIN users cu ON cu.id=c.user_id
          UNION ALL
          SELECT t.created_at,s.business_name,'Account ledger',
            COALESCE(o.order_number,CONCAT('Ledger #',t.id)),
            CONCAT(t.entry_type,' · ',FORMAT(t.amount,2),' · Customer: ',cu.name,
              CASE WHEN t.payment_method IS NULL THEN '' ELSE CONCAT(' · ',t.payment_method) END)
          FROM customer_account_transactions t LEFT JOIN suppliers s ON s.id=t.supplier_id
          LEFT JOIN orders o ON o.id=t.order_id LEFT JOIN customers c ON c.id=t.customer_id
          LEFT JOIN users cu ON cu.id=c.user_id
          UNION ALL
          SELECT sm.created_at,s.business_name,'Bottle inventory',
            COALESCE(o.order_number,CONCAT('Stock movement #',sm.id)),
            CONCAT(sm.movement_type,' · ',p.name,' · Full: ',sm.full_quantity,' · Empty: ',sm.empty_quantity,
              CASE WHEN ru.name IS NULL THEN '' ELSE CONCAT(' · Rider: ',ru.name) END)
          FROM stock_movements sm JOIN products p ON p.id=sm.product_id
          LEFT JOIN suppliers s ON s.id=sm.supplier_id LEFT JOIN orders o ON o.id=sm.order_id
          LEFT JOIN users ru ON ru.id=sm.rider_id
          UNION ALL
          SELECT al.created_at,s.business_name,'System log',al.action,
            CONCAT(COALESCE(al.description,''),' · User: ',COALESCE(u.name,'System'))
          FROM activity_logs al LEFT JOIN suppliers s ON s.id=al.supplier_id
          LEFT JOIN users u ON u.id=al.user_id
        ) live_events
        WHERE (?='' OR business_name LIKE ? OR event_type LIKE ? OR reference LIKE ? OR description LIKE ?)
        ORDER BY event_at DESC LIMIT 500", [$search,$like,$like,$like,$like]);
        break;
    }
}

$nav = [
 'overview'=>'Overview','suppliers'=>'Suppliers & Owners','customers'=>'Customers',
 'riders'=>'Riders','orders'=>'Orders','payments'=>'Payments',
 'accounts'=>'Account Ledger','inventory'=>'Bottle Inventory','activity'=>'Activity Log'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Master Admin · Water Supply Oversight</title>
<style>
:root{--ink:#182638;--muted:#718096;--line:#e5eaf0;--paper:#f5f7fa;--nav:#14283f;--blue:#2563a6;--green:#16794a;--amber:#946200;--red:#b42318}
*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font:14px/1.5 Arial,sans-serif}
a{color:var(--blue);text-decoration:none}a:hover{text-decoration:underline}
.top{background:var(--nav);color:#fff;padding:18px 24px;display:flex;align-items:center;justify-content:space-between;gap:15px;flex-wrap:wrap}
.brand{font-size:19px;font-weight:700}.top small{color:#c5d1df}.top a{color:#fff}
.shell{max-width:1440px;margin:0 auto;padding:22px;display:grid;grid-template-columns:220px minmax(0,1fr);gap:22px}
.side{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px;height:max-content;position:sticky;top:15px}
.side .caption{font-size:11px;color:var(--muted);font-weight:700;text-transform:uppercase;padding:9px 10px}
.side a{display:block;padding:10px;border-radius:8px;color:#334155;margin:2px 0}.side a.active{background:#eaf2fb;color:#164e83;font-weight:700}
.main{min-width:0}.heading{display:flex;justify-content:space-between;align-items:flex-start;gap:15px;margin:2px 0 18px;flex-wrap:wrap}
h1{font-size:24px;margin:0 0 4px}h2{font-size:17px;margin:0 0 14px}h3{font-size:15px;margin:0 0 12px}.sub{color:var(--muted)}
.grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px;margin-bottom:18px}
.card,.panel{background:#fff;border:1px solid var(--line);border-radius:12px;padding:17px;min-width:0}
.metric .label{color:var(--muted);font-size:12px}.metric strong{display:block;font-size:23px;margin-top:5px;overflow-wrap:anywhere}
.panel{margin-bottom:16px}.panel-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px}
.table-wrap{overflow-x:auto}table{border-collapse:collapse;width:100%;min-width:700px}th,td{text-align:left;padding:11px 10px;border-bottom:1px solid var(--line);vertical-align:top}th{font-size:11px;color:#64748b;text-transform:uppercase;letter-spacing:.04em;background:#fafbfd;white-space:nowrap}td{font-size:13px}
.status{display:inline-block;padding:3px 8px;border-radius:20px;font-size:11px;font-weight:700;background:#eef2f6;color:#475569;white-space:nowrap}.good{background:#e7f6ed;color:var(--green)}.warn{background:#fff4d8;color:var(--amber)}.bad{background:#ffebe9;color:var(--red)}
.search{display:flex;gap:8px;flex-wrap:wrap}.search input{padding:9px 11px;border:1px solid #d5dde7;border-radius:8px;min-width:230px}.search button,.btn{border:0;background:var(--blue);color:#fff;padding:9px 13px;border-radius:8px;cursor:pointer;display:inline-block}
.back{display:inline-block;margin-bottom:14px}.detail-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-bottom:16px}.fact{padding:12px;background:#f8fafc;border-radius:8px}.fact span{display:block;color:var(--muted);font-size:11px}.fact strong{display:block;margin-top:3px;overflow-wrap:anywhere}
.notice{padding:12px 14px;border-radius:9px;background:#eef5fc;color:#284c70;margin-bottom:16px}.empty{padding:24px;text-align:center;color:var(--muted)}
@media(max-width:1000px){.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.shell{grid-template-columns:190px minmax(0,1fr)}}
@media(max-width:680px){.shell{display:block;padding:12px}.side{position:static;display:flex;overflow-x:auto;white-space:nowrap;margin-bottom:15px}.side .caption{display:none}.side a{display:inline-block}.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.detail-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.top{padding:15px}.top .right{width:100%}}
@media(max-width:380px){.grid,.detail-grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<header class="top">
 <div><div class="brand">Water Supply · Master Admin</div><small>Read-only system oversight</small></div>
 <div class="right">Signed in as <?= e($user['name']) ?> &nbsp;·&nbsp; <a href="<?= e(app_url('admin/logout.php')) ?>">Logout</a></div>
</header>
<div class="shell">
 <nav class="side">
  <div class="caption">System monitoring</div>
  <?php foreach($nav as $key=>$label): ?>
   <a class="<?= $tab===$key && !$detail ? 'active' : '' ?>" href="?tab=<?= e($key) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
 </nav>
 <main class="main">
 <?php if($detail): ?>
  <a class="back" href="?tab=<?= e($detailType==='customer'?'customers':($detailType==='rider'?'riders':'suppliers')) ?>">← Back to list</a>
  <div class="heading"><div><h1><?= e($title) ?></h1><div class="sub">Read-only record · No operational controls</div></div></div>
  <?php if($detailType==='customer'): ?>
   <section class="panel">
    <h2><?= e($detail['name']) ?> · <?= e($detail['phone']) ?></h2>
    <div class="detail-grid">
     <div class="fact"><span>Supplier</span><strong><?= e($detail['business_name'] ?? '—') ?></strong></div>
     <div class="fact"><span>Account status</span><strong><?= ma_status($detail['status']) ?></strong></div>
     <div class="fact"><span>Credit permission</span><strong><?= (int)$detail['credit_allowed'] ? 'Enabled' : 'Disabled' ?></strong></div>
     <div class="fact"><span>Profile picture</span><strong><?php if(!empty($detail['profile_image'])): ?><a href="<?= e(profile_image_url($detail['profile_image'], (int)$detail['user_id'])) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open profile image in a new tab" style="display:inline-block;"><img src="<?= e(profile_image_url($detail['profile_image'], (int)$detail['user_id'])) ?>" alt="Customer profile" style="width:72px;height:72px;object-fit:cover;border-radius:50%;"></a><?php else: ?>Not uploaded<?php endif; ?></strong></div>
     <div class="fact"><span>Total charged</span><strong><?= ma_money($detail['account']['charged']) ?></strong></div>
     <div class="fact"><span>Total paid / credited</span><strong><?= ma_money($detail['account']['credited']) ?></strong></div>
     <div class="fact"><span>Outstanding</span><strong><?= ma_money($detail['account']['outstanding']) ?></strong></div>
     <div class="fact"><span>Email</span><strong><?= e($detail['email'] ?: '—') ?></strong></div>
     <div class="fact"><span>Customer code</span><strong><?= e($detail['customer_code'] ?: '—') ?></strong></div>
     <div class="fact"><span>Registered</span><strong><?= e(ma_date($detail['created_at'])) ?></strong></div>
    </div>
   </section>
   <section class="panel"><h2>Addresses</h2><div class="table-wrap"><table><tr><th>Label</th><th>Address</th><th>City / Area</th><th>Default</th></tr>
   <?php foreach($detail['addresses'] as $r): ?><tr><td><?= e($r['title']) ?></td><td><?= e($r['address']) ?></td><td><?= e(trim(($r['area']??'').' '.($r['city']??''))) ?></td><td><?= $r['is_default']?'Yes':'No' ?></td></tr><?php endforeach; ?>
   <?php if(!$detail['addresses']): ?><tr><td colspan="4" class="empty">No addresses recorded.</td></tr><?php endif; ?></table></div></section>
   <section class="panel"><h2>Bottle holdings by size</h2><div class="table-wrap"><table><tr><th>Product</th><th>Delivered</th><th>Empty returned</th><th>Currently held</th></tr>
   <?php foreach($detail['bottles'] as $r): ?><tr><td><?= e($r['name']) ?> (<?= e($r['size_liters']) ?> L)</td><td><?= (int)$r['delivered'] ?></td><td><?= (int)$r['returned'] ?></td><td><strong><?= (int)$r['held'] ?></strong></td></tr><?php endforeach; ?>
   <?php if(!$detail['bottles']): ?><tr><td colspan="4" class="empty">No bottle ledger entries.</td></tr><?php endif; ?></table></div></section>
   <section class="panel"><h2>Order history</h2><div class="table-wrap"><table><tr><th>Order</th><th>Date</th><th>Rider</th><th>Order status</th><th>Payment</th><th>Total</th></tr>
   <?php foreach($detail['orders'] as $r): ?><tr><td><?= e($r['order_number']) ?></td><td><?= e(ma_date($r['created_at'])) ?></td><td><?= e($r['rider_name'] ?: 'Unassigned') ?></td><td><?= ma_status($r['order_status']) ?></td><td><?= ma_status($r['payment_status']) ?></td><td><?= ma_money($r['total']) ?></td></tr><?php endforeach; ?>
   <?php if(!$detail['orders']): ?><tr><td colspan="6" class="empty">No orders recorded.</td></tr><?php endif; ?></table></div></section>
   <section class="panel"><h2>Account transaction history</h2><div class="table-wrap"><table><tr><th>Date</th><th>Type</th><th>Order</th><th>Method</th><th>Amount</th><th>Notes</th></tr>
   <?php foreach($detail['transactions'] as $r): $positive=in_array($r['entry_type'],['payment','credit_adjustment'],true); ?><tr><td><?= e(ma_date($r['created_at'])) ?></td><td><?= e(ucwords(str_replace('_',' ',$r['entry_type']))) ?></td><td><?= e($r['order_number'] ?: '—') ?></td><td><?= e($r['payment_method'] ?: '—') ?></td><td><?= $positive?'+':'−' ?> <?= ma_money($r['amount']) ?></td><td><?= e($r['notes'] ?: '—') ?></td></tr><?php endforeach; ?>
   <?php if(!$detail['transactions']): ?><tr><td colspan="6" class="empty">No account transactions.</td></tr><?php endif; ?></table></div></section>
  <?php elseif($detailType==='rider'): ?>
   <section class="panel"><h2><?= e($detail['name']) ?> · <?= e($detail['phone']) ?></h2><div class="detail-grid">
    <div class="fact"><span>Supplier</span><strong><?= e($detail['business_name'] ?: '—') ?></strong></div>
    <div class="fact"><span>Status</span><strong><?= ma_status($detail['status']) ?></strong></div>
    <div class="fact"><span>Profile picture</span><strong><?php if(!empty($detail['profile_image'])): ?><a href="<?= e(profile_image_url($detail['profile_image'], (int)$detail['id'])) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open profile image in a new tab" style="display:inline-block;"><img src="<?= e(profile_image_url($detail['profile_image'], (int)$detail['id'])) ?>" alt="Rider profile" style="width:72px;height:72px;object-fit:cover;border-radius:50%;"></a><?php else: ?>Not uploaded<?php endif; ?></strong></div>
    <div class="fact"><span>Email</span><strong><?= e($detail['email'] ?: '—') ?></strong></div>
    <div class="fact"><span>Joined</span><strong><?= e(ma_date($detail['created_at'])) ?></strong></div>
   </div></section>
   <section class="panel"><h2>Current bottle stock</h2><div class="table-wrap"><table><tr><th>Product</th><th>Full</th><th>Empty</th></tr><?php foreach($detail['inventory'] as $r): ?><tr><td><?= e($r['name']) ?> (<?= e($r['size_liters']) ?> L)</td><td><?= (int)$r['full_bottles'] ?></td><td><?= (int)$r['empty_bottles'] ?></td></tr><?php endforeach; ?><?php if(!$detail['inventory']): ?><tr><td colspan="3" class="empty">No rider stock records.</td></tr><?php endif; ?></table></div></section>
   <section class="panel"><h2>Assigned order history</h2><div class="table-wrap"><table><tr><th>Order</th><th>Customer</th><th>Date</th><th>Order status</th><th>Payment</th><th>Total</th></tr><?php foreach($detail['orders'] as $r): ?><tr><td><?= e($r['order_number']) ?></td><td><?= e($r['customer_name']) ?></td><td><?= e(ma_date($r['created_at'])) ?></td><td><?= ma_status($r['order_status']) ?></td><td><?= ma_status($r['payment_status']) ?></td><td><?= ma_money($r['total']) ?></td></tr><?php endforeach; ?><?php if(!$detail['orders']): ?><tr><td colspan="6" class="empty">No assigned orders.</td></tr><?php endif; ?></table></div></section>
   <section class="panel"><h2>Cash collections</h2><div class="table-wrap"><table><tr><th>Date</th><th>Order</th><th>Customer</th><th>Amount</th><th>Handover ID</th></tr><?php foreach($detail['collections'] as $r): ?><tr><td><?= e(ma_date($r['collected_at'])) ?></td><td><?= e($r['order_number']) ?></td><td><?= e($r['customer_name']) ?></td><td><?= ma_money($r['amount']) ?></td><td><?= e($r['handover_id'] ?: 'Not handed over') ?></td></tr><?php endforeach; ?><?php if(!$detail['collections']): ?><tr><td colspan="5" class="empty">No cash collection records.</td></tr><?php endif; ?></table></div></section>
   <section class="panel"><h2>Cash handovers</h2><div class="table-wrap"><table><tr><th>Handover</th><th>Date</th><th>Amount</th><th>Status</th><th>Verified</th></tr><?php foreach($detail['handovers'] as $r): ?><tr><td><?= e($r['handover_number']) ?></td><td><?= e(ma_date($r['handed_over_at'])) ?></td><td><?= ma_money($r['amount']) ?></td><td><?= ma_status($r['status']) ?></td><td><?= e(ma_date($r['verified_at'])) ?></td></tr><?php endforeach; ?><?php if(!$detail['handovers']): ?><tr><td colspan="5" class="empty">No handovers recorded.</td></tr><?php endif; ?></table></div></section>
   <section class="panel"><h2>Recent stock movements</h2><div class="table-wrap"><table><tr><th>Date</th><th>Product</th><th>Movement</th><th>Order</th><th>Full qty</th><th>Empty qty</th><th>Notes</th></tr><?php foreach($detail['movements'] as $r): ?><tr><td><?= e(ma_date($r['created_at'])) ?></td><td><?= e($r['product_name']) ?></td><td><?= e(ucwords(str_replace('_',' ',$r['movement_type']))) ?></td><td><?= e($r['order_number'] ?: '—') ?></td><td><?= (int)$r['full_quantity'] ?></td><td><?= (int)$r['empty_quantity'] ?></td><td><?= e($r['notes']) ?></td></tr><?php endforeach; ?></table></div></section>
  <?php elseif($detailType==='supplier'): ?>
   <section class="panel"><h2><?= e($detail['business_name']) ?></h2><div class="detail-grid">
    <div class="fact"><span>Owner</span><strong><?= e($detail['owner_name'] ?: '—') ?></strong></div><div class="fact"><span>Phone</span><strong><?= e($detail['phone'] ?: '—') ?></strong></div>
    <div class="fact"><span>Status</span><strong><?= ma_status($detail['status']) ?></strong></div><div class="fact"><span>Email</span><strong><?= e($detail['email'] ?: '—') ?></strong></div>
    <div class="fact"><span>Address</span><strong><?= e($detail['address'] ?: '—') ?></strong></div><div class="fact"><span>Created</span><strong><?= e(ma_date($detail['created_at'])) ?></strong></div>
   </div><?php if($detail['owner']): ?><h3>Owner account</h3><?php if(!empty($detail['owner']['profile_image'])): ?><a href="<?= e(profile_image_url($detail['owner']['profile_image'], (int)$detail['owner']['id'])) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open profile image in a new tab" style="display:inline-block;"><img src="<?= e(profile_image_url($detail['owner']['profile_image'], (int)$detail['owner']['id'])) ?>" alt="Owner profile" style="width:56px;height:56px;object-fit:cover;border-radius:50%;vertical-align:middle;margin-right:10px;"></a><?php endif; ?><?= e($detail['owner']['name']) ?> · <?= e($detail['owner']['phone']) ?> · <?= ma_status($detail['owner']['status']) ?><?php endif; ?></section>
   <section class="panel"><h2>Customers</h2><div class="table-wrap"><table><tr><th>Customer</th><th>Phone</th><th>Status</th><th>Credit</th><th>Outstanding</th></tr><?php foreach($detail['customers'] as $r): ?><tr><td><a href="?view=customer&id=<?= (int)$r['customer_id'] ?>"><?= e($r['name']) ?></a></td><td><?= e($r['phone']) ?></td><td><?= ma_status($r['status']) ?></td><td><?= (int)$r['credit_allowed']?'Enabled':'Disabled' ?></td><td><?= ma_money($r['outstanding']) ?></td></tr><?php endforeach; ?></table></div></section>
   <section class="panel"><h2>Riders</h2><div class="table-wrap"><table><tr><th>Name</th><th>Phone</th><th>Status</th></tr><?php foreach($detail['riders'] as $r): ?><tr><td><a href="?view=rider&id=<?= (int)$r['id'] ?>"><?= e($r['name']) ?></a></td><td><?= e($r['phone']) ?></td><td><?= ma_status($r['status']) ?></td></tr><?php endforeach; ?></table></div></section>
   <section class="panel"><h2>Recent orders</h2><div class="table-wrap"><table><tr><th>Order</th><th>Customer</th><th>Rider</th><th>Order</th><th>Payment</th><th>Total</th></tr><?php foreach($detail['orders'] as $r): ?><tr><td><?= e($r['order_number']) ?></td><td><?= e($r['customer_name']) ?></td><td><?= e($r['rider_name'] ?: '—') ?></td><td><?= ma_status($r['order_status']) ?></td><td><?= ma_status($r['payment_status']) ?></td><td><?= ma_money($r['total']) ?></td></tr><?php endforeach; ?></table></div></section>
  <?php endif; ?>
 <?php elseif($tab==='overview'): ?>
  <div class="heading"><div><h1>System Overview</h1><div class="sub">Live read-only snapshot across all suppliers and users.</div></div></div>
  <div class="notice">Master Admin is an oversight role only. Supplier setup, order handling, customer approvals, stock changes and payment recording remain with operational users.</div>
  <div class="grid">
   <div class="card metric"><div class="label">Suppliers</div><strong><?= (int)$stats['suppliers'] ?></strong></div>
   <div class="card metric"><div class="label">Owners</div><strong><?= (int)$stats['owners'] ?></strong></div>
   <div class="card metric"><div class="label">Customers</div><strong><?= (int)$stats['customers'] ?></strong></div>
   <div class="card metric"><div class="label">Riders</div><strong><?= (int)$stats['riders'] ?></strong></div>
   <div class="card metric"><div class="label">All orders</div><strong><?= (int)$stats['orders_total'] ?></strong></div>
   <div class="card metric"><div class="label">Delivered orders</div><strong><?= (int)$stats['delivered'] ?></strong></div>
   <div class="card metric"><div class="label">Active orders</div><strong><?= (int)$stats['active_orders'] ?></strong></div>
   <div class="card metric"><div class="label">Delivered order value</div><strong><?= ma_money($stats['delivered_value']) ?></strong></div>
   <div class="card metric"><div class="label">Account outstanding</div><strong><?= ma_money($stats['outstanding']) ?></strong></div>
   <div class="card metric"><div class="label">Verified payments</div><strong><?= ma_money($stats['verified_payments']) ?></strong></div>
  </div>
  <section class="panel"><div class="panel-head"><h2>Latest operational orders</h2><?= ma_link('View all orders','orders') ?></div><div class="table-wrap"><table><tr><th>Order</th><th>Supplier</th><th>Customer</th><th>Rider</th><th>Order status</th><th>Payment</th><th>Total</th><th>Date</th></tr>
  <?php foreach(ma_all("SELECT o.*,s.business_name,cu.name customer_name,ru.name rider_name FROM orders o LEFT JOIN suppliers s ON s.id=o.supplier_id JOIN customers c ON c.id=o.customer_id JOIN users cu ON cu.id=c.user_id LEFT JOIN users ru ON ru.id=o.rider_id ORDER BY o.created_at DESC LIMIT 10") as $r): ?>
   <tr><td><?= e($r['order_number']) ?></td><td><?= e($r['business_name']) ?></td><td><?= e($r['customer_name']) ?></td><td><?= e($r['rider_name'] ?: '—') ?></td><td><?= ma_status($r['order_status']) ?></td><td><?= ma_status($r['payment_status']) ?></td><td><?= ma_money($r['total']) ?></td><td><?= e(ma_date($r['created_at'])) ?></td></tr>
  <?php endforeach; ?></table></div></section>
  <section class="panel"><div class="panel-head"><h2>Recent account transactions</h2><?= ma_link('View account ledger','accounts') ?></div><div class="table-wrap"><table><tr><th>Date</th><th>Customer</th><th>Order</th><th>Type</th><th>Amount</th></tr>
  <?php foreach(ma_all("SELECT t.*,o.order_number,u.name customer_name FROM customer_account_transactions t LEFT JOIN orders o ON o.id=t.order_id LEFT JOIN customers c ON c.id=t.customer_id LEFT JOIN users u ON u.id=c.user_id ORDER BY t.created_at DESC,t.id DESC LIMIT 10") as $r): ?>
   <tr><td><?= e(ma_date($r['created_at'])) ?></td><td><?= e($r['customer_name']) ?></td><td><?= e($r['order_number'] ?: '—') ?></td><td><?= e(ucwords(str_replace('_',' ',$r['entry_type']))) ?></td><td><?= ma_money($r['amount']) ?></td></tr>
  <?php endforeach; ?></table></div></section>
 <?php else: ?>
  <div class="heading"><div><h1><?= e($nav[$tab]) ?></h1><div class="sub">Browse operational records. This area is view-only.</div></div>
   <form class="search" method="get"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input name="q" value="<?= e($search) ?>" placeholder="Search records"><button type="submit">Search</button></form>
  </div>
  <section class="panel"><div class="table-wrap">
  <?php if($tab==='suppliers'): ?>
   <table><tr><th>Photo</th><th>Business</th><th>Owner</th><th>Phone</th><th>Customers</th><th>Riders</th><th>Orders</th><th>Status</th><th></th></tr><?php foreach($rows as $r): ?><tr><td><?php if(!empty($r['owner_profile_image']) && !empty($r['owner_user_id'])): ?><a href="<?= e(profile_image_url($r['owner_profile_image'], (int)$r['owner_user_id'])) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open owner profile image in a new tab" style="display:inline-block;"><img src="<?= e(profile_image_url($r['owner_profile_image'], (int)$r['owner_user_id'])) ?>" alt="Owner profile" style="width:42px;height:42px;object-fit:cover;border-radius:50%;"></a><?php else: ?>—<?php endif; ?></td><td><?= e($r['business_name']) ?></td><td><?= e($r['owner_name']) ?></td><td><?= e($r['phone']) ?></td><td><?= (int)$r['customer_count'] ?></td><td><?= (int)$r['rider_count'] ?></td><td><?= (int)$r['order_count'] ?></td><td><?= ma_status($r['status']) ?></td><td><a href="?view=supplier&id=<?= (int)$r['id'] ?>">View</a></td></tr><?php endforeach; ?></table>
  <?php elseif($tab==='customers'): ?>
   <table><tr><th>Photo</th><th>Customer</th><th>Phone</th><th>Supplier</th><th>Status</th><th>Credit</th><th>Charged</th><th>Paid</th><th>Outstanding</th><th></th></tr><?php foreach($rows as $r): ?><tr><td><?php if(!empty($r['profile_image'])): ?><a href="<?= e(profile_image_url($r['profile_image'], (int)$r['user_id'])) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open profile image in a new tab" style="display:inline-block;"><img src="<?= e(profile_image_url($r['profile_image'], (int)$r['user_id'])) ?>" alt="" style="width:42px;height:42px;object-fit:cover;border-radius:50%;"></a><?php else: ?>—<?php endif; ?></td><td><?= e($r['name']) ?></td><td><?= e($r['phone']) ?></td><td><?= e($r['business_name']) ?></td><td><?= ma_status($r['status']) ?></td><td><?= (int)$r['credit_allowed']?'Enabled':'Disabled' ?></td><td><?= ma_money($r['charged']) ?></td><td><?= ma_money($r['paid']) ?></td><td><strong><?= ma_money($r['outstanding']) ?></strong></td><td><a href="?view=customer&id=<?= (int)$r['customer_id'] ?>">View</a></td></tr><?php endforeach; ?></table>
  <?php elseif($tab==='riders'): ?>
   <table><tr><th>Photo</th><th>Rider</th><th>Phone</th><th>Supplier</th><th>Status</th><th>Orders</th><th>Delivered</th><th>Cash collected</th><th></th></tr><?php foreach($rows as $r): ?><tr><td><?php if(!empty($r['profile_image'])): ?><a href="<?= e(profile_image_url($r['profile_image'], (int)$r['id'])) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open profile image in a new tab" style="display:inline-block;"><img src="<?= e(profile_image_url($r['profile_image'], (int)$r['id'])) ?>" alt="" style="width:42px;height:42px;object-fit:cover;border-radius:50%;"></a><?php else: ?>—<?php endif; ?></td><td><?= e($r['name']) ?></td><td><?= e($r['phone']) ?></td><td><?= e($r['business_name']) ?></td><td><?= ma_status($r['status']) ?></td><td><?= (int)$r['order_count'] ?></td><td><?= (int)$r['delivered_count'] ?></td><td><?= ma_money($r['cash_collected']) ?></td><td><a href="?view=rider&id=<?= (int)$r['id'] ?>">View</a></td></tr><?php endforeach; ?></table>
  <?php elseif($tab==='orders'): ?>
   <table><tr><th>Order</th><th>Supplier</th><th>Customer</th><th>Phone</th><th>Rider</th><th>Order status</th><th>Payment</th><th>Total</th><th>Date</th></tr><?php foreach($rows as $r): ?><tr><td><?= e($r['order_number']) ?></td><td><?= e($r['business_name']) ?></td><td><?= e($r['customer_name']) ?></td><td><?= e($r['customer_phone']) ?></td><td><?= e($r['rider_name'] ?: '—') ?></td><td><?= ma_status($r['order_status']) ?></td><td><?= ma_status($r['payment_status']) ?></td><td><?= ma_money($r['total']) ?></td><td><?= e(ma_date($r['created_at'])) ?></td></tr><?php endforeach; ?></table>
  <?php elseif($tab==='payments'): ?>
   <table><tr><th>Date</th><th>Customer</th><th>Phone</th><th>Supplier</th><th>Order</th><th>Rider</th><th>Method</th><th>Amount</th><th>Status</th><th>Reference</th></tr><?php foreach($rows as $r): ?><tr><td><?= e(ma_date($r['paid_at'] ?: $r['created_at'])) ?></td><td><?= e($r['customer_name']) ?></td><td><?= e($r['customer_phone']) ?></td><td><?= e($r['business_name']) ?></td><td><?= e($r['order_number']) ?></td><td><?= e($r['rider_name'] ?: '—') ?></td><td><?= e($r['payment_method']) ?></td><td><?= ma_money($r['amount']) ?></td><td><?= ma_status($r['status']) ?></td><td><?= e($r['reference_no'] ?: '—') ?></td></tr><?php endforeach; ?></table>
  <?php elseif($tab==='accounts'): ?>
   <table><tr><th>Date</th><th>Customer</th><th>Phone</th><th>Supplier</th><th>Order</th><th>Entry</th><th>Method</th><th>Amount</th><th>Reference</th><th>Notes</th></tr><?php foreach($rows as $r): ?><tr><td><?= e(ma_date($r['created_at'])) ?></td><td><?= e($r['customer_name']) ?></td><td><?= e($r['customer_phone']) ?></td><td><?= e($r['business_name']) ?></td><td><?= e($r['order_number'] ?: '—') ?></td><td><?= e(ucwords(str_replace('_',' ',$r['entry_type']))) ?></td><td><?= e($r['payment_method'] ?: '—') ?></td><td><?= ma_money($r['amount']) ?></td><td><?= e($r['reference_no'] ?: '—') ?></td><td><?= e($r['notes'] ?: '—') ?></td></tr><?php endforeach; ?></table>
  <?php elseif($tab==='inventory'): ?>
   <table><tr><th>Date</th><th>Supplier</th><th>Product</th><th>Movement</th><th>Rider</th><th>Order</th><th>Full qty</th><th>Empty qty</th><th>Notes</th></tr><?php foreach($rows as $r): ?><tr><td><?= e(ma_date($r['created_at'])) ?></td><td><?= e($r['business_name']) ?></td><td><?= e($r['product_name']) ?> (<?= e($r['size_liters']) ?> L)</td><td><?= e(ucwords(str_replace('_',' ',$r['movement_type']))) ?></td><td><?= e($r['rider_name'] ?: '—') ?></td><td><?= e($r['order_number'] ?: '—') ?></td><td><?= (int)$r['full_quantity'] ?></td><td><?= (int)$r['empty_quantity'] ?></td><td><?= e($r['notes']) ?></td></tr><?php endforeach; ?></table>
  <?php elseif($tab==='activity'): ?>
   <table><tr><th>Date</th><th>Supplier</th><th>Event</th><th>Reference</th><th>Details</th></tr><?php foreach($rows as $r): ?><tr><td><?= e(ma_date($r['event_at'])) ?></td><td><?= e($r['business_name'] ?: '—') ?></td><td><?= e($r['event_type']) ?></td><td><?= e($r['reference'] ?: '—') ?></td><td><?= e($r['description']) ?></td></tr><?php endforeach; ?></table>
  <?php endif; ?>
  <?php if(!$rows): ?><div class="empty">No records found<?= $search?' for this search':'' ?>.</div><?php endif; ?>
  </div></section>
 <?php endif; ?>
 </main>
</div>
</body>
</html>
