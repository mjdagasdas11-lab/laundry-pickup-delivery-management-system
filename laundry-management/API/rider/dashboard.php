<?php
require_once __DIR__ . '/../config/database.php';
$m = allow(['GET', 'PUT']);
$u = require_auth(['rider']);
$rider = rider_of((int)$u['id']);
$rid = (int)$u['id'];

if ($m === 'PUT') {
    $in = input();
    $avail = !empty($in['is_available']) ? 1 : 0;
    q('UPDATE riders SET is_available = ? WHERE user_id = ?', [$avail, $rid]);
    ok($avail ? 'You are now online and available for dispatch.' : 'You are now offline.', ['is_available' => $avail]);
}

$stats = [
    'pickups_today' => (int)q("SELECT COUNT(*) FROM pickup_schedules ps JOIN orders o ON o.id = ps.order_id WHERE ps.rider_id = ? AND ps.pickup_date = CURDATE() AND ps.status = 'Scheduled'", [$rid])->fetchColumn(),
    'deliveries_today' => (int)q("SELECT COUNT(*) FROM delivery_schedules ds JOIN orders o ON o.id = ds.order_id WHERE ds.rider_id = ? AND ds.delivery_date = CURDATE() AND ds.status IN ('Scheduled','Out for Delivery')", [$rid])->fetchColumn(),
    'out_for_delivery' => (int)q("SELECT COUNT(*) FROM delivery_schedules WHERE rider_id = ? AND status = 'Out for Delivery'", [$rid])->fetchColumn(),
    'completed_trips' => (int)q("SELECT (SELECT COUNT(*) FROM pickup_schedules WHERE rider_id = ? AND status = 'Picked Up') + (SELECT COUNT(*) FROM delivery_schedules WHERE rider_id = ? AND status = 'Delivered')", [$rid, $rid])->fetchColumn(),
    'cod_collected_today' => (float)q("SELECT COALESCE(SUM(amount),0) FROM payments WHERE collected_by = ? AND status = 'Paid' AND DATE(paid_at) = CURDATE()", [$rid])->fetchColumn(),
];

$pickups = q("SELECT o.id AS order_id, o.order_no, o.status AS order_status, s.shop_name, c.full_name AS customer, c.phone AS customer_phone,
                     ps.pickup_address AS address, ps.pickup_date AS sched_date, ps.pickup_time AS sched_time, ps.status
              FROM pickup_schedules ps JOIN orders o ON o.id = ps.order_id JOIN laundry_shops s ON s.id = o.shop_id JOIN users c ON c.id = o.customer_id
              WHERE ps.rider_id = ? AND ps.status = 'Scheduled' ORDER BY ps.pickup_date, ps.pickup_time LIMIT 6", [$rid])->fetchAll();

$deliveries = q("SELECT o.id AS order_id, o.order_no, o.status AS order_status, o.total, s.shop_name, c.full_name AS customer, c.phone AS customer_phone,
                        ds.delivery_address AS address, ds.delivery_date AS sched_date, ds.delivery_time AS sched_time, ds.status,
                        p.method, p.status AS payment_status
                 FROM delivery_schedules ds JOIN orders o ON o.id = ds.order_id JOIN laundry_shops s ON s.id = o.shop_id JOIN users c ON c.id = o.customer_id
                 LEFT JOIN payments p ON p.order_id = o.id
                 WHERE ds.rider_id = ? AND ds.status IN ('Scheduled','Out for Delivery') ORDER BY ds.delivery_date, ds.delivery_time LIMIT 6", [$rid])->fetchAll();

ok('Rider dashboard loaded.', [
    'rider' => [
        'full_name' => $u['full_name'],
        'vehicle_type' => $rider['vehicle_type'],
        'plate_number' => $rider['plate_number'],
        'service_area' => $rider['service_area'],
        'is_available' => (int)$rider['is_available'],
    ],
    'stats' => $stats,
    'upcoming_pickups' => $pickups,
    'upcoming_deliveries' => $deliveries,
]);