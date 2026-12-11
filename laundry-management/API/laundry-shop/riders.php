<?php
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
require_auth(['shop_owner']);
$rows = q("SELECT u.id, u.full_name, u.phone, r.vehicle_type, r.plate_number, r.service_area, r.is_available
           FROM users u JOIN riders r ON r.user_id = u.id
           WHERE u.role = 'rider' AND u.account_status = 'Approved'
           ORDER BY r.is_available DESC, u.full_name")->fetchAll();
ok('Riders loaded.', $rows);