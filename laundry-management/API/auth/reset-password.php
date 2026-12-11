<?php
require_once __DIR__ . '/../config/codes.php';
allow(['POST']);
$in = input();
require_fields($in, ['email', 'code', 'new_password']);
$email = strtolower(str_in($in, 'email', 160));
$code = preg_replace('/\s+/', '', str_in($in, 'code', 20));
$new = (string)$in['new_password'];

if (!valid_password_rules($new)) fail('Password must be at least 8 characters and include a letter and a number.', 422);
if (isset($in['confirm_password']) && $in['confirm_password'] !== $new) fail('The two passwords do not match.', 422);

$u = q('SELECT id FROM users WHERE email = ? AND email_verified_at IS NOT NULL', [$email])->fetch();
if (!$u) fail('That code is not valid. Request a new one.', 422);

check_code($email, 'reset', $code);

q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
q('UPDATE email_codes SET used_at = NOW() WHERE email = ? AND used_at IS NULL', [$email]);
unset($_SESSION['login_lock']);
notify((int)$u['id'], 'Password changed', 'Your password was reset using an email code. If this was not you, contact an administrator.');
ok('Password updated. You can now log in with your new password.');
