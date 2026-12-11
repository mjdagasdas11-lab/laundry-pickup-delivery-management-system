<?php
require_once __DIR__ . '/../config/database.php';
$m = allow(['GET', 'PUT']);
$u = require_auth(['rider']);
$rider = rider_of((int)$u['id']);

if ($m === 'GET') {
    ok('Profile loaded.', [
        'full_name' => $u['full_name'],
        'email' => $u['email'],
        'phone' => $u['phone'],
        'address' => $u['address'],
        'vehicle_type' => $rider['vehicle_type'],
        'plate_number' => $rider['plate_number'],
        'service_area' => $rider['service_area'],
        'is_available' => (int)$rider['is_available'],
    ]);
}

$in = input();
require_fields($in, ['full_name', 'phone', 'address', 'vehicle_type', 'service_area']);
$phone = str_in($in, 'phone', 30);
$vehicle = str_in($in, 'vehicle_type', 20);
if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) fail('Enter a valid phone number.', 422);
if (!in_array($vehicle, ['Motorcycle', 'Bicycle', 'Tricycle', 'Van'], true)) fail('Choose a valid vehicle type.', 422);

q('UPDATE users SET full_name=?, phone=?, address=? WHERE id=?',
    [str_in($in, 'full_name', 120), $phone, str_in($in, 'address', 255), $u['id']]);
q('UPDATE riders SET vehicle_type=?, plate_number=?, service_area=?, is_available=? WHERE user_id=?',
    [$vehicle, str_in($in, 'plate_number', 30) ?: null, str_in($in, 'service_area', 160), !empty($in['is_available']) ? 1 : 0, $u['id']]);
ok('Rider profile saved.');