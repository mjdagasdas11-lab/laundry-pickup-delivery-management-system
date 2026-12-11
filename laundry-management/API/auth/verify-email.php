<?php
require_once __DIR__ . '/../config/codes.php';
allow(['POST']);
$in = input();
require_fields($in, ['email', 'code']);
$email = strtolower(str_in($in, 'email', 160));
$code = preg_replace('/\s+/', '', str_in($in, 'code', 20));

$u = q('SELECT id, full_name, role, email_verified_at FROM users WHERE email = ?', [$email])->fetch();
if (!$u) fail('That code is not valid. Request a new one.', 422);
if ($u['email_verified_at'] !== null) ok('Your email is already confirmed.', ['already' => true]);

check_code($email, 'verify', $code);

q('UPDATE users SET email_verified_at = NOW() WHERE id = ?', [$u['id']]);
notify_admins('New registration', $u['full_name'] . ' registered as ' . ($u['role'] === 'shop_owner' ? 'a laundry shop' : 'a customer') . ' and is waiting for approval.');
ok('Email confirmed. An administrator will now review your account before you can log in.');
