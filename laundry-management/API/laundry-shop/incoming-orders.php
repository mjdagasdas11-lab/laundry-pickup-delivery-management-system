<?php
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
$u = require_auth(['shop_owner']);
$shop = shop_of((int)$u['id']);
$in = input();

$sql = 'SELECT o.id, o.order_no, o.status, o.subtotal, o.delivery_fee, o.total, o.notes, o.created_at,
               c.full_name AS customer, c.phone AS customer_phone,
               p.method, p.status AS payment_status, p.reference_no,
               ps.pickup_address, ps.pickup_date, ps.pickup_time, ds.delivery_address, ds.delivery_date, ds.delivery_time
        FROM orders o JOIN users c ON c.id = o.customer_id
        LEFT JOIN payments p ON p.order_id = o.id
        LEFT JOIN pickup_schedules ps ON ps.order_id = o.id
        LEFT JOIN delivery_schedules ds ON ds.order_id = o.id
        WHERE o.shop_id = ?';
$params = [$shop['id']];
$status = str_in($in, 'status', 30);
if ($status === 'active') $sql .= " AND o.status NOT IN ('Delivered','Cancelled','Rejected')";
elseif ($status === 'closed') $sql .= " AND o.status IN ('Delivered','Cancelled','Rejected')";
elseif ($status !== '') { $sql .= ' AND o.status = ?'; $params[] = $status; }
$orders = q($sql . ' ORDER BY (o.status = \'Pending\') DESC, o.created_at DESC LIMIT 200', $params)->fetchAll();

if ($orders) {
    $ids = array_column($orders, 'id');
    $in_list = implode(',', array_fill(0, count($ids), '?'));
    $items = q("SELECT order_id, service_name, unit, quantity, line_total FROM order_items WHERE order_id IN ($in_list)", $ids)->fetchAll();
    $by = [];
    foreach ($items as $it) $by[$it['order_id']][] = $it;
    foreach ($orders as &$o) $o['items'] = $by[$o['id']] ?? [];
    unset($o);
}
ok('Orders loaded.', $orders);
