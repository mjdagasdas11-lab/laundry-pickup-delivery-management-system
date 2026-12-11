<?php
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
$u = require_auth(['customer']);
$in = input();
$id = int_in($in, 'order_id');

$o = q('SELECT o.*, s.shop_name, s.phone AS shop_phone, s.address AS shop_address FROM orders o JOIN laundry_shops s ON s.id = o.shop_id
        WHERE o.id = ? AND o.customer_id = ?', [$id, $u['id']])->fetch();
if (!$o) fail('Order not found.', 404);

$o['items'] = q('SELECT service_name, unit, unit_price, quantity, line_total FROM order_items WHERE order_id = ?', [$id])->fetchAll();
$o['history'] = q('SELECT status, note, created_at FROM order_status_history WHERE order_id = ? ORDER BY created_at, id', [$id])->fetchAll();
$o['pickup'] = q('SELECT pickup_address, pickup_date, pickup_time, rider_name, status FROM pickup_schedules WHERE order_id = ?', [$id])->fetch();
$o['delivery'] = q('SELECT delivery_address, delivery_date, delivery_time, rider_name, status FROM delivery_schedules WHERE order_id = ?', [$id])->fetch();
$o['payment'] = q('SELECT method, amount, status, reference_no, paid_at FROM payments WHERE order_id = ?', [$id])->fetch();
$o['review'] = q('SELECT rating, comment FROM reviews WHERE order_id = ?', [$id])->fetch() ?: null;
ok('Order loaded.', $o);
