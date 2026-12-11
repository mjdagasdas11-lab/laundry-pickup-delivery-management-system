<?php
require_once __DIR__ . '/../config/database.php';
$m = allow(['GET', 'PUT']);
$u = require_auth(['shop_owner']);
$shop = shop_of((int)$u['id']);
$sid = (int)$shop['id'];
$in = input();

if ($m === 'GET') {
    $filter = str_in($in, 'when', 10);
    $sql = 'SELECT o.id AS order_id, o.order_no, o.status AS order_status, o.total, c.full_name AS customer, c.phone AS customer_phone,
                   ds.delivery_address, ds.delivery_date, ds.delivery_time, ds.rider_id, ds.rider_name, ds.status,
                   p.method, p.status AS payment_status
            FROM delivery_schedules ds JOIN orders o ON o.id = ds.order_id JOIN users c ON c.id = o.customer_id
            LEFT JOIN payments p ON p.order_id = o.id WHERE o.shop_id = ?';
    if ($filter === 'today') $sql .= ' AND ds.delivery_date = CURDATE()';
    elseif ($filter === 'upcoming') $sql .= ' AND ds.delivery_date > CURDATE()';
    elseif ($filter === 'open') $sql .= " AND ds.status IN ('Scheduled','Out for Delivery')";
    ok('Deliveries loaded.', q($sql . ' ORDER BY ds.delivery_date, ds.delivery_time', [$sid])->fetchAll());
}

$order = shop_order(int_in($in, 'order_id'), $sid);
$ds = q('SELECT * FROM delivery_schedules WHERE order_id = ?', [$order['id']])->fetch();
if (!$ds) fail('No delivery is scheduled for this order.', 404);

$pdo = db();
$pdo->beginTransaction();
try {
    if (isset($in['delivery_date']) || isset($in['delivery_time']) || array_key_exists('rider_id', $in) || isset($in['rider_name'])) {
        $d = str_in($in, 'delivery_date', 10) ?: $ds['delivery_date'];
        $t = str_in($in, 'delivery_time', 8) ?: $ds['delivery_time'];
        if (!valid_date($d) || !valid_time($t)) fail('Enter a valid delivery date and time.', 422);
        if (!in_array($ds['status'], ['Scheduled', 'Failed'], true)) fail('This delivery can no longer be rescheduled.', 409);

        $riderId = array_key_exists('rider_id', $in)
            ? (int_in($in, 'rider_id') ?: null)
            : ($ds['rider_id'] ? (int)$ds['rider_id'] : null);
        $riderName = array_key_exists('rider_name', $in)
            ? (str_in($in, 'rider_name', 100) ?: null)
            : $ds['rider_name'];

        if (array_key_exists('rider_id', $in)) {
            if ($riderId) {
                $ru = q("SELECT full_name FROM users WHERE id = ? AND role = 'rider' AND account_status = 'Approved'", [$riderId])->fetch();
                if (!$ru) fail('Selected rider is not available.', 422);
                $riderName = $ru['full_name'];
            } elseif (!isset($in['rider_name']) || trim((string)$in['rider_name']) === '') {
                $riderName = null;
            }
        }

        q("UPDATE delivery_schedules SET delivery_date=?, delivery_time=?, rider_id=?, rider_name=?, status='Scheduled' WHERE order_id=?",
            [$d, $t, $riderId, $riderName, $order['id']]);

        if ($riderId && (int)$riderId !== (int)($ds['rider_id'] ?? 0)) {
            notify($riderId, 'Delivery assigned', 'Order ' . $order['order_no'] . ' delivery on ' . $d . ' at ' . substr($t, 0, 5) . ' was assigned to you.');
        }

        if ($d !== $ds['delivery_date'] || substr($t, 0, 5) !== substr($ds['delivery_time'], 0, 5)) {
            add_history((int)$order['id'], $order['status'], 'Delivery rescheduled to ' . $d . ' ' . substr($t, 0, 5) . '.', (int)$u['id']);
            notify((int)$order['customer_id'], 'Delivery rescheduled', 'Delivery for order ' . $order['order_no'] . ' is now ' . $d . ' at ' . substr($t, 0, 5) . '.');
        }
    }
    $status = str_in($in, 'status', 20);
    if ($status === 'Out for Delivery') set_order_status($order, 'Out for Delivery', 'Rider is on the way.', (int)$u['id']);
    elseif ($status === 'Delivered') set_order_status($order, 'Delivered', 'Delivered to customer.', (int)$u['id']);
    elseif ($status === 'Failed') {
        if ($order['status'] !== 'Out for Delivery') fail('Only deliveries that are out can be marked as failed.', 409);
        q("UPDATE delivery_schedules SET status='Failed' WHERE order_id = ?", [$order['id']]);
        q("UPDATE orders SET status='Ready for Delivery' WHERE id = ?", [$order['id']]);
        add_history((int)$order['id'], 'Ready for Delivery', 'Delivery attempt failed. Needs rescheduling.', (int)$u['id']);
        notify((int)$order['customer_id'], 'Delivery attempt failed', 'We could not deliver order ' . $order['order_no'] . '. The shop will reschedule with you.');
    } elseif ($status !== '' && $status !== $ds['status']) fail('That delivery status change is not allowed.', 422);
    $pdo->commit();
} catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
ok('Delivery updated.');