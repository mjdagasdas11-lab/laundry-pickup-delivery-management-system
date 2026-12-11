<?php
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
$u = require_auth(['rider']);
rider_of((int)$u['id']);
$rid = (int)$u['id'];

$trips = q("SELECT 'Pickup' AS type, o.order_no, s.shop_name, c.full_name AS customer, ps.pickup_address AS address,
                   ps.pickup_date AS sched_date, ps.status, NULL AS cod_amount, NULL AS payment_status
            FROM pickup_schedules ps JOIN orders o ON o.id = ps.order_id JOIN laundry_shops s ON s.id = o.shop_id JOIN users c ON c.id = o.customer_id
            WHERE ps.rider_id = ? AND ps.status IN ('Picked Up','Missed')
            UNION ALL
            SELECT 'Delivery' AS type, o.order_no, s.shop_name, c.full_name AS customer, ds.delivery_address AS address,
                   ds.delivery_date AS sched_date, ds.status,
                   IF(p.method='Cash on Delivery', p.amount, NULL) AS cod_amount, p.status AS payment_status
            FROM delivery_schedules ds JOIN orders o ON o.id = ds.order_id JOIN laundry_shops s ON s.id = o.shop_id JOIN users c ON c.id = o.customer_id
            LEFT JOIN payments p ON p.order_id = o.id
            WHERE ds.rider_id = ? AND ds.status IN ('Delivered','Failed')
            ORDER BY sched_date DESC LIMIT 150", [$rid, $rid])->fetchAll();

$cod = q("SELECT COALESCE(SUM(CASE WHEN p.status='Paid' THEN p.amount END),0) AS collected,
                 COALESCE(SUM(CASE WHEN p.status='Unpaid' AND o.status='Delivered' THEN p.amount END),0) AS pending
          FROM delivery_schedules ds JOIN orders o ON o.id = ds.order_id JOIN payments p ON p.order_id = o.id
          WHERE ds.rider_id = ? AND p.method = 'Cash on Delivery'", [$rid])->fetch();

ok('History loaded.', ['trips' => $trips, 'cod' => $cod]);