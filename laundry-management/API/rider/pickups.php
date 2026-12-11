<?php
require_once __DIR__ . '/../config/database.php';
$m = allow(['GET', 'PUT']);
$u = require_auth(['rider']);
rider_of((int)$u['id']);
$rid = (int)$u['id'];
$in = input();

if ($m === 'GET') {
    $tab = str_in($in, 'tab', 20) ?: 'assigned';
    $sql = "SELECT o.id AS order_id, o.order_no, o.status AS order_status, o.notes, s.shop_name, s.address AS shop_address, s.phone AS shop_phone,
                   c.full_name AS customer, c.phone AS customer_phone,
                   ps.pickup_address, ps.pickup_date, ps.pickup_time, ps.rider_id, ps.rider_name, ps.status
            FROM pickup_schedules ps
            JOIN orders o ON o.id = ps.order_id
            JOIN laundry_shops s ON s.id = o.shop_id
            JOIN users c ON c.id = o.customer_id
            WHERE 1=1";
    $p = [];
    if ($tab === 'assigned') {
        $sql .= " AND ps.rider_id = ? AND ps.status IN ('Scheduled','Missed')";
        $p[] = $rid;
    } elseif ($tab === 'today') {
        $sql .= " AND ps.rider_id = ? AND ps.pickup_date = CURDATE() AND ps.status = 'Scheduled'";
        $p[] = $rid;
    } elseif ($tab === 'open') {
        $sql .= " AND ps.rider_id IS NULL AND ps.status = 'Scheduled' AND o.status = 'Accepted'";
    } else {
        $sql .= " AND ps.rider_id = ? AND ps.status = 'Picked Up'";
        $p[] = $rid;
    }
    ok('Pickups loaded.', q($sql . ' ORDER BY ps.pickup_date, ps.pickup_time', $p)->fetchAll());
}

$oid = int_in($in, 'order_id');
$row = q("SELECT o.*, s.owner_id, ps.rider_id, ps.status AS sched_status
          FROM orders o JOIN laundry_shops s ON s.id = o.shop_id JOIN pickup_schedules ps ON ps.order_id = o.id
          WHERE o.id = ?", [$oid])->fetch();
if (!$row) fail('Pickup task not found.', 404);

$action = str_in($in, 'action', 20);
$pdo = db();
$pdo->beginTransaction();
try {
    if ($action === 'claim') {
        if ($row['rider_id'] !== null) fail('Another rider already claimed this pickup.', 409);
        if ($row['status'] !== 'Accepted' || $row['sched_status'] !== 'Scheduled') fail('This pickup cannot be claimed right now.', 409);
        q('UPDATE pickup_schedules SET rider_id = ?, rider_name = ? WHERE order_id = ?', [$rid, $u['full_name'], $oid]);
        add_history($oid, $row['status'], 'Rider ' . $u['full_name'] . ' assigned to pickup.', $rid);
        notify((int)$row['owner_id'], 'Pickup claimed', $u['full_name'] . ' claimed pickup for order ' . $row['order_no'] . '.');
    } else {
        if ((int)$row['rider_id'] !== $rid) fail('This pickup is not assigned to you.', 403);
        if ($action === 'Picked Up') {
            set_order_status($row, 'Picked Up', 'Picked up by rider ' . $u['full_name'] . '.', $rid);
            notify((int)$row['owner_id'], 'Order picked up', $u['full_name'] . ' collected laundry for order ' . $row['order_no'] . '.');
        } elseif ($action === 'Missed') {
            $reason = str_in($in, 'note', 255);
            if ($reason === '') fail('Enter a short reason why the pickup was missed.', 422);
            if ($row['sched_status'] !== 'Scheduled') fail('Only scheduled pickups can be marked missed.', 409);
            q("UPDATE pickup_schedules SET status='Missed' WHERE order_id = ?", [$oid]);
            add_history($oid, $row['status'], 'Pickup missed by rider: ' . $reason, $rid);
            notify((int)$row['customer_id'], 'Pickup missed', 'Rider could not collect order ' . $row['order_no'] . ': ' . $reason);
            notify((int)$row['owner_id'], 'Pickup missed', $u['full_name'] . ' reported missed pickup on ' . $row['order_no'] . '.');
        } else {
            fail('Unknown pickup action.', 422);
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
ok('Pickup updated.');