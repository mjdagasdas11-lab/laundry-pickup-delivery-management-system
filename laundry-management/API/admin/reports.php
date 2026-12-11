<?php
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
require_auth(['admin']);
$in = input();
$from = str_in($in, 'from', 10);
$to = str_in($in, 'to', 10);
if (!valid_date($from)) $from = date('Y-m-d', strtotime('-29 days'));
if (!valid_date($to)) $to = date('Y-m-d');

$range = [$from . ' 00:00:00', $to . ' 23:59:59'];
$summary = q("SELECT COUNT(*) AS orders, COALESCE(SUM(CASE WHEN o.status NOT IN ('Cancelled','Rejected') THEN o.total END),0) AS booked,
                     COALESCE(SUM(CASE WHEN p.status='Paid' THEN p.amount END),0) AS collected
              FROM orders o LEFT JOIN payments p ON p.order_id = o.id WHERE o.created_at BETWEEN ? AND ?", $range)->fetch();
$byStatus = q('SELECT status, COUNT(*) AS total FROM orders WHERE created_at BETWEEN ? AND ? GROUP BY status ORDER BY total DESC', $range)->fetchAll();
$daily = q("SELECT DATE(o.created_at) AS day, COUNT(*) AS orders, COALESCE(SUM(CASE WHEN p.status='Paid' THEN p.amount END),0) AS revenue
            FROM orders o LEFT JOIN payments p ON p.order_id = o.id WHERE o.created_at BETWEEN ? AND ? GROUP BY DATE(o.created_at) ORDER BY day", $range)->fetchAll();
$topShops = q("SELECT s.shop_name, COUNT(o.id) AS orders, COALESCE(SUM(CASE WHEN p.status='Paid' THEN p.amount END),0) AS revenue,
                      (SELECT ROUND(AVG(r.rating),1) FROM reviews r WHERE r.shop_id = s.id) AS rating
               FROM laundry_shops s JOIN orders o ON o.shop_id = s.id LEFT JOIN payments p ON p.order_id = o.id
               WHERE o.created_at BETWEEN ? AND ? GROUP BY s.id ORDER BY orders DESC LIMIT 8", $range)->fetchAll();
$signups = q("SELECT role, account_status, COUNT(*) AS total FROM users WHERE role <> 'admin' GROUP BY role, account_status")->fetchAll();
$logs = q('SELECT l.action, l.target_type, l.details, l.created_at, u.full_name AS admin FROM admin_logs l LEFT JOIN users u ON u.id = l.admin_id ORDER BY l.created_at DESC LIMIT 12')->fetchAll();
ok('Report ready.', compact('from', 'to', 'summary', 'byStatus', 'daily', 'topShops', 'signups', 'logs'));
