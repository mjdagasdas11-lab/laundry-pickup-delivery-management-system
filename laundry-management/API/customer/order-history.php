<?php
require_once __DIR__ . '/../config/database.php';
$m = allow(['GET', 'PUT']);
$u = require_auth(['customer']);
$in = input();

if ($m === 'GET') {
    $rows = q('SELECT o.id, o.order_no, o.status, o.total, o.created_at, s.shop_name, p.status AS payment_status, p.method,
                      (SELECT COUNT(*) FROM reviews r WHERE r.order_id = o.id) AS reviewed
               FROM orders o JOIN laundry_shops s ON s.id = o.shop_id LEFT JOIN payments p ON p.order_id = o.id
               WHERE o.customer_id = ? ORDER BY o.created_at DESC', [$u['id']])->fetchAll();
    ok('Orders loaded.', $rows);
}

// PUT: cancel a pending order
$id = int_in($in, 'order_id');
$o = q('SELECT o.id, o.order_no, o.status, s.owner_id FROM orders o JOIN laundry_shops s ON s.id = o.shop_id WHERE o.id = ? AND o.customer_id = ?', [$id, $u['id']])->fetch();
if (!$o) fail('Order not found.', 404);
if ($o['status'] !== 'Pending') fail('Only orders that the shop has not accepted yet can be cancelled.', 409);

$pdo = db();
$pdo->beginTransaction();
try {
    q("UPDATE orders SET status='Cancelled' WHERE id = ?", [$id]);
    q("UPDATE pickup_schedules SET status='Cancelled' WHERE order_id = ?", [$id]);
    q("UPDATE delivery_schedules SET status='Cancelled' WHERE order_id = ?", [$id]);
    add_history($id, 'Cancelled', 'Cancelled by customer.', (int)$u['id']);
    notify((int)$o['owner_id'], 'Order cancelled', 'Order ' . $o['order_no'] . ' was cancelled by the customer.');
    $pdo->commit();
} catch (Throwable $e) { $pdo->rollBack(); throw $e; }
ok('Order ' . $o['order_no'] . ' was cancelled.');
