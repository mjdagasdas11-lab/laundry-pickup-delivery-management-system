<?php
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
require_auth(['admin']);

$count = fn(string $sql) => (int)q($sql)->fetchColumn();
$stats = [
    'pending_accounts' => $count("SELECT COUNT(*) FROM users WHERE account_status='Pending'"),
    'customers' => $count("SELECT COUNT(*) FROM users WHERE role='customer' AND account_status='Approved'"),
    'shops' => $count("SELECT COUNT(*) FROM users WHERE role='shop_owner' AND account_status='Approved'"),
    'orders_total' => $count('SELECT COUNT(*) FROM orders'),
    'orders_active' => $count("SELECT COUNT(*) FROM orders WHERE status NOT IN ('Delivered','Cancelled','Rejected')"),
    'revenue' => (float)q("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='Paid'")->fetchColumn(),
];
$pending = q("SELECT u.id, u.full_name, u.role, u.created_at, s.shop_name FROM users u LEFT JOIN laundry_shops s ON s.owner_id = u.id
              WHERE u.account_status='Pending' ORDER BY u.created_at ASC LIMIT 5")->fetchAll();
$recent = q('SELECT o.order_no, o.status, o.total, o.created_at, c.full_name AS customer, s.shop_name
             FROM orders o JOIN users c ON c.id = o.customer_id JOIN laundry_shops s ON s.id = o.shop_id
             ORDER BY o.created_at DESC LIMIT 6')->fetchAll();
ok('Dashboard loaded.', ['stats' => $stats, 'pending' => $pending, 'recent_orders' => $recent]);
