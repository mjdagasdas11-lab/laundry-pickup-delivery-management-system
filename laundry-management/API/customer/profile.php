<?php
require_once __DIR__ . '/../config/database.php';
$m = allow(['GET', 'PUT']);
$u = require_auth(['customer']);

if ($m === 'GET') {
    $stats = q("SELECT COUNT(*) AS orders, COALESCE(SUM(CASE WHEN status='Delivered' THEN total END),0) AS spent FROM orders WHERE customer_id = ?", [$u['id']])->fetch();
    ok('Profile loaded.', ['profile' => ['full_name' => $u['full_name'], 'email' => $u['email'], 'phone' => $u['phone'], 'address' => $u['address']], 'stats' => $stats]);
}
$in = input();
require_fields($in, ['full_name', 'phone', 'address']);
$phone = str_in($in, 'phone', 30);
if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) fail('Enter a valid phone number.', 422);
if (mb_strlen(str_in($in, 'full_name', 120)) < 2) fail('Enter your full name.', 422);
q('UPDATE users SET full_name=?, phone=?, address=? WHERE id=?', [str_in($in, 'full_name', 120), $phone, str_in($in, 'address', 255), $u['id']]);
ok('Profile saved.');
