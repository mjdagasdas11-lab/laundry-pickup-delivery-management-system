<?php
require_once __DIR__ . '/../config/database.php';
allow(['POST']);
$u = require_auth(['customer']);
$in = input();
$id = int_in($in, 'order_id');
$rating = int_in($in, 'rating');
if ($rating < 1 || $rating > 5) fail('Choose a rating from 1 to 5 stars.', 422);

$o = q('SELECT o.id, o.order_no, o.status, o.shop_id, s.owner_id FROM orders o JOIN laundry_shops s ON s.id = o.shop_id WHERE o.id = ? AND o.customer_id = ?', [$id, $u['id']])->fetch();
if (!$o) fail('Order not found.', 404);
if ($o['status'] !== 'Delivered') fail('You can review an order after it has been delivered.', 409);
if (q('SELECT id FROM reviews WHERE order_id = ?', [$id])->fetch()) fail('You already reviewed this order.', 409);

q('INSERT INTO reviews (order_id, customer_id, shop_id, rating, comment) VALUES (?,?,?,?,?)', [$id, $u['id'], $o['shop_id'], $rating, str_in($in, 'comment', 500) ?: null]);
notify((int)$o['owner_id'], 'New review', $u['full_name'] . ' rated order ' . $o['order_no'] . ' ' . $rating . ' out of 5.');
ok('Thanks for your feedback.');
