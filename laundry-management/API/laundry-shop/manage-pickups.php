<?php
require_once __DIR__ . '/../config/database.php';
$m = allow(['GET', 'PUT']);
$u = require_auth(['shop_owner']);
$shop = shop_of((int)$u['id']);
$sid = (int)$shop['id'];
$in = input();

if ($m === 'GET') {
    $filter = str_in($in, 'when', 10);
    $sql = 'SELECT o.id AS order_id, o.order_no, o.status AS order_status, c.full_name AS customer, c.phone AS customer_phone,
                   ps.pickup_address, ps.pickup_date, ps.pickup_time, ps.rider_id, ps.rider_name, ps.status
            FROM pickup_schedules ps JOIN orders o ON o.id = ps.order_id JOIN users c ON c.id = o.customer_id WHERE o.shop_id = ?';
    if ($filter === 'today') $sql .= ' AND ps.pickup_date = CURDATE()';
    elseif ($filter === 'upcoming') $sql .= ' AND ps.pickup_date > CURDATE()';
    elseif ($filter === 'open') $sql .= " AND ps.status = 'Scheduled'";
    ok('Pickups loaded.', q($sql . ' ORDER BY ps.pickup_date, ps.pickup_time', [$sid])->fetchAll());
}

$order = shop_order(int_in($in, 'order_id'), $sid);
$ps = q('SELECT * FROM pickup_schedules WHERE order_id = ?', [$order['id']])->fetch();
if (!$ps) fail('No pickup is scheduled for this order.', 404);

$pdo = db();
$pdo->beginTransaction();
try {
    if (isset($in['pickup_date']) || isset($in['pickup_time']) || array_key_exists('rider_id', $in) || isset($in['rider_name'])) {
        $d = str_in($in, 'pickup_date', 10) ?: $ps['pickup_date'];
        $t = str_in($in, 'pickup_time', 8) ?: $ps['pickup_time'];
        if (!valid_date($d) || !valid_time($t)) fail('Enter a valid pickup date and time.', 422);
        if ($ps['status'] !== 'Scheduled') fail('Only scheduled pickups can be rescheduled.', 409);

        $riderId = array_key_exists('rider_id', $in)
            ? (int_in($in, 'rider_id') ?: null)
            : ($ps['rider_id'] ? (int)$ps['rider_id'] : null);
        $riderName = array_key_exists('rider_name', $in)
            ? (str_in($in, 'rider_name', 100) ?: null)
            : $ps['rider_name'];

        if (array_key_exists('rider_id', $in)) {
            if ($riderId) {
                $ru = q("SELECT full_name FROM users WHERE id = ? AND role = 'rider' AND account_status = 'Approved'", [$riderId])->fetch();
                if (!$ru) fail('Selected rider is not available.', 422);
                $riderName = $ru['full_name'];
            } elseif (!isset($in['rider_name']) || trim((string)$in['rider_name']) === '') {
                $riderName = null;
            }
        }

        q('UPDATE pickup_schedules SET pickup_date=?, pickup_time=?, rider_id=?, rider_name=? WHERE order_id=?',
            [$d, $t, $riderId, $riderName, $order['id']]);

        if ($riderId && (int)$riderId !== (int)($ps['rider_id'] ?? 0)) {
            notify($riderId, 'Pickup assigned', 'Order ' . $order['order_no'] . ' pickup on ' . $d . ' at ' . substr($t, 0, 5) . ' was assigned to you.');
        }

        if ($d !== $ps['pickup_date'] || substr($t, 0, 5) !== substr($ps['pickup_time'], 0, 5)) {
            add_history((int)$order['id'], $order['status'], 'Pickup rescheduled to ' . $d . ' ' . substr($t, 0, 5) . '.', (int)$u['id']);
            notify((int)$order['customer_id'], 'Pickup rescheduled', 'Pickup for order ' . $order['order_no'] . ' is now ' . $d . ' at ' . substr($t, 0, 5) . '.');
        }
    }
    $status = str_in($in, 'status', 20);
    if ($status === 'Picked Up') {
        set_order_status($order, 'Picked Up', 'Laundry collected from customer.', (int)$u['id']);
    } elseif ($status === 'Missed') {
        if ($ps['status'] !== 'Scheduled') fail('Only scheduled pickups can be marked as missed.', 409);
        q("UPDATE pickup_schedules SET status='Missed' WHERE order_id = ?", [$order['id']]);
        add_history((int)$order['id'], $order['status'], 'Pickup missed. Needs rescheduling.', (int)$u['id']);
        notify((int)$order['customer_id'], 'Pickup missed', 'We could not collect your laundry for order ' . $order['order_no'] . '. The shop will contact you.');
    } elseif ($status === 'Scheduled' && $ps['status'] === 'Missed') {
        q("UPDATE pickup_schedules SET status='Scheduled' WHERE order_id = ?", [$order['id']]);
    } elseif ($status !== '' && $status !== $ps['status']) {
        fail('That pickup status change is not allowed.', 422);
    }
    $pdo->commit();
} catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
ok('Pickup updated.');