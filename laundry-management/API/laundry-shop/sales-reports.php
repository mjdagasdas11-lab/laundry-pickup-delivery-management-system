<?php
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
$u = require_auth(['shop_owner']);
$shop = shop_of((int)$u['id']);
$sid = (int)$shop['id'];
$in = input();
$from = str_in($in, 'from', 10); $to = str_in($in, 'to', 10);
if (!valid_date($from)) $from = date('Y-m-d', strtotime('-29 days'));
if (!valid_date($to)) $to = date('Y-m-d');
$r = [$sid, $from . ' 00:00:00', $to . ' 23:59:59'];

$summary = q("SELECT COUNT(*) AS orders,
                     COALESCE(SUM(o.status='Delivered'),0) AS delivered,
                     COALESCE(SUM(o.status IN ('Cancelled','Rejected')),0) AS closed_unfulfilled,
                     COALESCE(SUM(CASE WHEN p.status='Paid' THEN p.amount END),0) AS collected,
                     COALESCE(SUM(CASE WHEN p.status='Unpaid' AND o.status NOT IN ('Cancelled','Rejected') THEN p.amount END),0) AS outstanding
              FROM orders o LEFT JOIN payments p ON p.order_id = o.id WHERE o.shop_id = ? AND o.created_at BETWEEN ? AND ?", $r)->fetch();
$daily = q("SELECT DATE(o.created_at) AS day, COUNT(*) AS orders, COALESCE(SUM(CASE WHEN p.status='Paid' THEN p.amount END),0) AS revenue
            FROM orders o LEFT JOIN payments p ON p.order_id = o.id WHERE o.shop_id = ? AND o.created_at BETWEEN ? AND ? GROUP BY DATE(o.created_at) ORDER BY day", $r)->fetchAll();
$byService = q("SELECT oi.service_name, ROUND(SUM(oi.quantity),1) AS quantity, SUM(oi.line_total) AS sales
                FROM order_items oi JOIN orders o ON o.id = oi.order_id
                WHERE o.shop_id = ? AND o.created_at BETWEEN ? AND ? AND o.status NOT IN ('Cancelled','Rejected')
                GROUP BY oi.service_name ORDER BY sales DESC LIMIT 10", $r)->fetchAll();
$reviews = q('SELECT r.rating, r.comment, r.created_at, c.full_name FROM reviews r JOIN users c ON c.id = r.customer_id WHERE r.shop_id = ? ORDER BY r.created_at DESC LIMIT 6', [$sid])->fetchAll();
$rating = q('SELECT ROUND(AVG(rating),1) AS avg, COUNT(*) AS total FROM reviews WHERE shop_id = ?', [$sid])->fetch();
ok('Report ready.', compact('from', 'to', 'summary', 'daily', 'byService', 'reviews', 'rating'));
