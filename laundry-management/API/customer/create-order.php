<?php
require_once __DIR__ . '/../config/database.php';
allow(['POST']);
$u = require_auth(['customer']);
$in = input();

$shopId = int_in($in, 'shop_id');
$shop = q("SELECT s.*, u.id AS owner_user FROM laundry_shops s JOIN users u ON u.id = s.owner_id AND u.account_status = 'Approved' WHERE s.id = ?", [$shopId])->fetch();
if (!$shop) fail('That shop is not available.', 404);
if (!(int)$shop['is_open']) fail('This shop is not accepting orders right now.', 409);

$items = $in['items'] ?? [];
if (!is_array($items) || count($items) === 0) fail('Add at least one service to your order.', 422);
if (count($items) > 20) fail('An order can contain up to 20 different services.', 422);

$pickupAddr = str_in($in, 'pickup_address', 255);
$deliveryAddr = str_in($in, 'delivery_address', 255) ?: $pickupAddr;
$pDate = str_in($in, 'pickup_date', 10); $pTime = str_in($in, 'pickup_time', 8);
$dDate = str_in($in, 'delivery_date', 10); $dTime = str_in($in, 'delivery_time', 8);
$method = str_in($in, 'payment_method', 30);

if ($pickupAddr === '') fail('Enter the pickup address.', 422);
if (!valid_date($pDate) || !valid_time($pTime)) fail('Choose a valid pickup date and time.', 422);
if (!valid_date($dDate) || !valid_time($dTime)) fail('Choose a valid delivery date and time.', 422);
if ($pDate < date('Y-m-d')) fail('The pickup date cannot be in the past.', 422);
if ($dDate < $pDate) fail('Delivery must be on or after the pickup date.', 422);
if (!in_array($method, ['Cash on Delivery', 'GCash', 'Bank Transfer'], true)) fail('Choose a payment method.', 422);

$lines = []; $subtotal = 0.0; $seen = [];
foreach ($items as $it) {
    if (!is_array($it)) fail('Each order item must include a service and a quantity.', 422);
    $sid = (int)($it['service_id'] ?? 0);
    $qty = is_numeric($it['quantity'] ?? null) ? round((float)$it['quantity'], 2) : 0;
    if (isset($seen[$sid])) fail('Each service can only be listed once.', 422);
    $seen[$sid] = true;
    if ($qty <= 0 || $qty > 100) fail('Quantities must be between 0.1 and 100.', 422);
    $svc = q('SELECT id, name, unit, price FROM laundry_services WHERE id = ? AND shop_id = ? AND is_active = 1', [$sid, $shopId])->fetch();
    if (!$svc) fail('One of the selected services is no longer available at this shop.', 422);
    $line = money((float)$svc['price'] * $qty);
    $subtotal += $line;
    $lines[] = [$svc, $qty, $line];
}
$fee = money((float)$shop['delivery_fee']);
$total = money($subtotal + $fee);

$pdo = db();
$pdo->beginTransaction();
try {
    do { $no = 'Washify' . date('ymd') . random_int(1000, 9999); } while (q('SELECT id FROM orders WHERE order_no = ?', [$no])->fetch());
    q('INSERT INTO orders (order_no, customer_id, shop_id, subtotal, delivery_fee, total, notes) VALUES (?,?,?,?,?,?,?)',
        [$no, $u['id'], $shopId, money($subtotal), $fee, $total, str_in($in, 'notes', 500) ?: null]);
    $oid = (int)$pdo->lastInsertId();
    foreach ($lines as [$svc, $qty, $line]) {
        q('INSERT INTO order_items (order_id, service_id, service_name, unit, unit_price, quantity, line_total) VALUES (?,?,?,?,?,?,?)',
            [$oid, $svc['id'], $svc['name'], $svc['unit'], $svc['price'], $qty, $line]);
    }
    q('INSERT INTO pickup_schedules (order_id, pickup_address, pickup_date, pickup_time) VALUES (?,?,?,?)', [$oid, $pickupAddr, $pDate, $pTime]);
    q('INSERT INTO delivery_schedules (order_id, delivery_address, delivery_date, delivery_time) VALUES (?,?,?,?)', [$oid, $deliveryAddr, $dDate, $dTime]);
    q('INSERT INTO payments (order_id, method, amount, status) VALUES (?,?,?,?)', [$oid, $method, $total, 'Unpaid']);
    add_history($oid, 'Pending', 'Order placed by customer.', (int)$u['id']);
    notify((int)$shop['owner_user'], 'New order ' . $no, $u['full_name'] . ' placed an order worth ' . number_format($total, 2) . '. Review it in Incoming orders.');
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}
ok('Order ' . $no . ' placed. The shop will confirm it shortly.', ['order_id' => $oid, 'order_no' => $no, 'total' => $total]);
