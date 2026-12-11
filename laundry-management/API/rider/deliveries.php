<?php
require_once __DIR__ . '/../config/database.php';
$m = allow(['GET', 'PUT']);
$u = require_auth(['rider']);
rider_of((int)$u['id']);
$rid = (int)$u['id'];
$in = input();

if ($m === 'GET') {
    $tab = str_in($in, 'tab', 20) ?: 'assigned';
    $sql = "SELECT o.id AS order_id, o.order_no, o.status AS order_status, o.total, o.notes,
                   s.shop_name, s.address AS shop_address, s.phone AS shop_phone,
                   c.full_name AS customer, c.phone AS customer_phone,
                   ds.delivery_address, ds.delivery_date, ds.delivery_time, ds.rider_id, ds.rider_name, ds.status,
                   p.method, p.status AS payment_status
            FROM delivery_schedules ds
            JOIN orders o ON o.id = ds.order_id
            JOIN laundry_shops s ON s.id = o.shop_id
            JOIN users c ON c.id = o.customer_id
            LEFT JOIN payments p ON p.order_id = o.id
            WHERE 1=1";
    $p = [];
    if ($tab === 'assigned') {
        $sql .= " AND ds.rider_id = ? AND ds.status IN ('Scheduled','Out for Delivery')";
        $p[] = $rid;
    } elseif ($tab === 'today') {
        $sql .= " AND ds.rider_id = ? AND ds.delivery_date = CURDATE() AND ds.status IN ('Scheduled','Out for Delivery')";
        $p[] = $rid;
    } elseif ($tab === 'open') {
        $sql .= " AND ds.rider_id IS NULL AND ds.status = 'Scheduled' AND o.status = 'Ready for Delivery'";
    } else {
        $sql .= " AND ds.rider_id = ? AND ds.status IN ('Delivered','Failed')";
        $p[] = $rid;
    }
    ok('Deliveries loaded.', q($sql . ' ORDER BY ds.delivery_date, ds.delivery_time', $p)->fetchAll());
}

$oid = int_in($in, 'order_id');
$row = q("SELECT o.*, s.owner_id, ds.rider_id, ds.status AS sched_status, p.method, p.status AS payment_status
          FROM orders o JOIN laundry_shops s ON s.id = o.shop_id JOIN delivery_schedules ds ON ds.order_id = o.id
          LEFT JOIN payments p ON p.order_id = o.id
          WHERE o.id = ?", [$oid])->fetch();
if (!$row) fail('Delivery task not found.', 404);

$action = str_in($in, 'action', 25);
$pdo = db();
$pdo->beginTransaction();
try {
    if ($action === 'claim') {
        if ($row['rider_id'] !== null) fail('Another rider already claimed this delivery.', 409);
        if ($row['status'] !== 'Ready for Delivery') fail('This order is not ready for delivery yet.', 409);
        q('UPDATE delivery_schedules SET rider_id = ?, rider_name = ? WHERE order_id = ?', [$rid, $u['full_name'], $oid]);
        add_history($oid, $row['status'], 'Rider ' . $u['full_name'] . ' assigned to delivery.', $rid);
        notify((int)$row['owner_id'], 'Delivery claimed', $u['full_name'] . ' claimed delivery for order ' . $row['order_no'] . '.');
    } else {
        if ((int)$row['rider_id'] !== $rid) fail('This delivery is not assigned to you.', 403);
        if ($action === 'Out for Delivery') {
            set_order_status($row, 'Out for Delivery', 'Picked up from shop by rider ' . $u['full_name'] . '.', $rid);
        } elseif ($action === 'Delivered') {
            set_order_status($row, 'Delivered', 'Delivered by rider ' . $u['full_name'] . '.', $rid);
            if (!empty($in['cod_collected']) && $row['method'] === 'Cash on Delivery' && $row['payment_status'] === 'Unpaid') {
                q("UPDATE payments SET status='Paid', paid_at=NOW(), collected_by=? WHERE order_id = ?", [$rid, $oid]);
                add_history($oid, 'Payment Paid', 'COD collected by rider ' . $u['full_name'] . '.', $rid);
                notify((int)$row['owner_id'], 'COD collected', $u['full_name'] . ' collected ' . number_format((float)$row['total'], 2) . ' COD for order ' . $row['order_no'] . '.');
            }
        } elseif ($action === 'Failed') {
            $reason = str_in($in, 'note', 255);
            if ($reason === '') fail('Enter a reason for the failed delivery.', 422);
            if ($row['status'] !== 'Out for Delivery') fail('Only orders out for delivery can be marked failed.', 409);
            q("UPDATE delivery_schedules SET status='Failed' WHERE order_id = ?", [$oid]);
            q("UPDATE orders SET status='Ready for Delivery' WHERE id = ?", [$oid]);
            add_history($oid, 'Ready for Delivery', 'Delivery attempt failed (' . $reason . ').', $rid);
            notify((int)$row['customer_id'], 'Delivery attempt failed', 'Could not deliver order ' . $row['order_no'] . ': ' . $reason);
            notify((int)$row['owner_id'], 'Delivery failed', $u['full_name'] . ' could not deliver order ' . $row['order_no'] . '.');
        } else {
            fail('Unknown delivery action.', 422);
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
ok('Delivery updated.');