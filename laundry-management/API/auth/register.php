<?php
require_once __DIR__ . '/../config/codes.php';
allow(['POST']);
require_mail_ready();
$in = input();

$role = str_in($in, 'role', 20);
if (!in_array($role, ['customer', 'shop_owner', 'rider'], true)) {
    fail('Choose whether you are registering as a customer, laundry shop owner, or rider.', 422);
}

require_fields($in, ['full_name', 'email', 'phone', 'password', 'address']);
$name = str_in($in, 'full_name', 120);
$email = strtolower(str_in($in, 'email', 160));
$phone = str_in($in, 'phone', 30);
$address = str_in($in, 'address', 255);
$pass = (string)($in['password'] ?? '');

if (mb_strlen($name) < 2) fail('Enter your full name.', 422);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Enter a valid email address.', 422);
if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) fail('Enter a valid phone number (7 to 20 digits).', 422);
if (strlen($pass) < 8 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass)) {
    fail('Password must be at least 8 characters and include a letter and a number.', 422);
}
if (isset($in['confirm_password']) && $in['confirm_password'] !== $pass) fail('The two passwords do not match.', 422);

$shopName = '';
$shopAddress = '';
if ($role === 'shop_owner') {
    require_fields($in, ['shop_name', 'shop_address']);
    $shopName = str_in($in, 'shop_name', 140);
    $shopAddress = str_in($in, 'shop_address', 255);
    if (mb_strlen($shopName) < 2) fail('Enter your shop name.', 422);
}

$vehicleType = 'Motorcycle';
$plateNumber = '';
$serviceArea = '';
if ($role === 'rider') {
    require_fields($in, ['vehicle_type', 'service_area']);
    $vehicleType = str_in($in, 'vehicle_type', 20);
    $plateNumber = str_in($in, 'plate_number', 30);
    $serviceArea = str_in($in, 'service_area', 160);
    if (!in_array($vehicleType, ['Motorcycle', 'Bicycle', 'Tricycle', 'Van'], true)) fail('Choose a valid vehicle type.', 422);
    if (mb_strlen($serviceArea) < 2) fail('Enter your service area.', 422);
}

$existing = q('SELECT id, account_status, email_verified_at FROM users WHERE email = ?', [$email])->fetch();
if ($existing && ($existing['email_verified_at'] !== null || $existing['account_status'] !== 'Pending')) {
    fail('That email is already registered. Try logging in instead.', 409);
}

$pdo = db();
$pdo->beginTransaction();
try {
    if ($existing) {
        $uid = (int)$existing['id'];
        q('UPDATE users SET role=?, full_name=?, phone=?, address=?, password_hash=? WHERE id=?',
            [$role, $name, $phone, $address, password_hash($pass, PASSWORD_DEFAULT), $uid]);
        if ($role !== 'shop_owner') q('DELETE FROM laundry_shops WHERE owner_id = ?', [$uid]);
        if ($role !== 'rider') q('DELETE FROM riders WHERE user_id = ?', [$uid]);
    } else {
        q('INSERT INTO users (role, full_name, email, phone, address, password_hash, account_status) VALUES (?,?,?,?,?,?,?)',
            [$role, $name, $email, $phone, $address, password_hash($pass, PASSWORD_DEFAULT), 'Pending']);
        $uid = (int)$pdo->lastInsertId();
    }

    if ($role === 'shop_owner') {
        q('INSERT INTO laundry_shops (owner_id, shop_name, address, phone) VALUES (?,?,?,?)
           ON DUPLICATE KEY UPDATE shop_name = VALUES(shop_name), address = VALUES(address), phone = VALUES(phone)',
            [$uid, $shopName, $shopAddress, $phone]);
    } elseif ($role === 'rider') {
        q('INSERT INTO riders (user_id, vehicle_type, plate_number, service_area) VALUES (?,?,?,?)
           ON DUPLICATE KEY UPDATE vehicle_type = VALUES(vehicle_type), plate_number = VALUES(plate_number), service_area = VALUES(service_area)',
            [$uid, $vehicleType, $plateNumber ?: null, $serviceArea]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

$r = issue_code($email, 'verify', $name);
if (!$r['ok']) fail($r['message'], $r['status'], ['retry_after' => $r['retry_after'] ?? null, 'email' => $email]);

ok('We sent a 6-digit code to ' . $email . '. Enter it to confirm your email.', ['email' => $email, 'cooldown' => CODE_RESEND_SECONDS]);