<?php
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
$u = require_auth(['shop_owner']);
$shop = shop_of((int)$u['id']);
$sid = $shop['id'];

$stats = q("SELECT COALESCE(SUM(status='Pending'),0) AS pending,
                   COALESCE(SUM(status NOT IN ('Pending','Delivered','Cancelled','Rejected')),0) AS in_progress,
                   COALESCE(SUM(status='Delivered'),0) AS delivered
            FROM orders WHERE shop_id = ?", [$sid])->fetch();
$stats['pickups_today'] = (int)q("SELECT COUNT(*) FROM pickup_schedules ps JOIN orders o ON o.id = ps.order_id WHERE o.shop_id = ? AND ps.pickup_date = CURDATE() AND ps.status = 'Scheduled'", [$sid])->fetchColumn();
$stats['deliveries_today'] = (int)q("SELECT COUNT(*) FROM delivery_schedules ds JOIN orders o ON o.id = ds.order_id WHERE o.shop_id = ? AND ds.delivery_date = CURDATE() AND ds.status IN ('Scheduled','Out for Delivery')", [$sid])->fetchColumn();
$stats['revenue_month'] = (float)q("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN orders o ON o.id = p.order_id WHERE o.shop_id = ? AND p.status='Paid' AND p.paid_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')", [$sid])->fetchColumn();
$stats['rating'] = q('SELECT ROUND(AVG(rating),1) FROM reviews WHERE shop_id = ?', [$sid])->fetchColumn();
$stats['services'] = (int)q('SELECT COUNT(*) FROM laundry_services WHERE shop_id = ? AND is_active = 1', [$sid])->fetchColumn();

$recent = q("SELECT o.id, o.order_no, o.status, o.total, o.created_at, c.full_name AS customer
             FROM orders o JOIN users c ON c.id = o.customer_id WHERE o.shop_id = ? AND o.status NOT IN ('Delivered','Cancelled','Rejected')
             ORDER BY (o.status='Pending') DESC, o.created_at DESC LIMIT 6", [$sid])->fetchAll();
ok('Dashboard loaded.', ['shop_name' => $shop['shop_name'], 'is_open' => (int)$shop['is_open'], 'stats' => $stats, 'recent_orders' => $recent]);
