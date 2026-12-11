<?php
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
require_auth(['admin']);
$in = input();
$status = str_in($in, 'status', 30);
$sql = 'SELECT o.id, o.order_no, o.status, o.total, o.created_at, c.full_name AS customer, s.shop_name, p.status AS payment_status, p.method
        FROM orders o JOIN users c ON c.id = o.customer_id JOIN laundry_shops s ON s.id = o.shop_id LEFT JOIN payments p ON p.order_id = o.id';
$p = [];
if ($status !== '') { $sql .= ' WHERE o.status = ?'; $p[] = $status; }
ok('Orders loaded.', q($sql . ' ORDER BY o.created_at DESC LIMIT 300', $p)->fetchAll());
