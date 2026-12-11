<?php
require_once __DIR__ . '/../config/database.php';
allow(['POST']);
$u = require_auth();
$in = input();
require_fields($in, ['current_password', 'new_password']);
$row = q('SELECT password_hash FROM users WHERE id = ?', [$u['id']])->fetch();
if (!password_verify((string)$in['current_password'], $row['password_hash'])) fail('Your current password is incorrect.', 422);
$new = (string)$in['new_password'];
if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) fail('New password must be at least 8 characters and include a letter and a number.', 422);
q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
ok('Password changed.');
