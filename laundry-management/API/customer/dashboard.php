<?php
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
$u = require_auth(['customer']);
$stats = q("SELECT COUNT(*) AS total,
                   COALESCE(SUM(status NOT IN ('Delivered','Cancelled','Rejected')),0) AS active,
                   COALESCE(SUM(status = 'Delivered'),0) AS delivered
            FROM orders WHERE customer_id = ?", [$u['id']])->fetch();
$unpaid = (float)q("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN orders o ON o.id = p.order_id
                    WHERE o.customer_id = ? AND p.status = 'Unpaid' AND o.status NOT IN ('Cancelled','Rejected')", [$u['id']])->fetchColumn();
$active = q("SELECT o.id, o.order_no, o.status, o.total, s.shop_name, ps.pickup_date, ds.delivery_date
             FROM orders o JOIN laundry_shops s ON s.id = o.shop_id
             LEFT JOIN pickup_schedules ps ON ps.order_id = o.id LEFT JOIN delivery_schedules ds ON ds.order_id = o.id
             WHERE o.customer_id = ? AND o.status NOT IN ('Delivered','Cancelled','Rejected') ORDER BY o.created_at DESC LIMIT 5", [$u['id']])->fetchAll();
$toReview = q("SELECT o.id, o.order_no, s.shop_name FROM orders o JOIN laundry_shops s ON s.id = o.shop_id
               WHERE o.customer_id = ? AND o.status = 'Delivered' AND NOT EXISTS (SELECT 1 FROM reviews r WHERE r.order_id = o.id) LIMIT 3", [$u['id']])->fetchAll();
ok('Dashboard loaded.', ['name' => $u['full_name'], 'stats' => $stats, 'unpaid' => $unpaid, 'active_orders' => $active, 'to_review' => $toReview]);
