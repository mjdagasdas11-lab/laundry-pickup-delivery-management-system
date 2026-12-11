<?php
// api/customer/change-password.php
require_once __DIR__ . '/../config/database.php';
requireMethod('POST');
$user = requireRole('customer');

if (!rateLimit('change_password', 5, 300)) {
    jsonResponse(false, 'Too many attempts. Try again in a few minutes.', [], 429);
}

$input   = jsonInput();
$current = $input['current_password'] ?? '';
$new     = $input['new_password'] ?? '';

if (!password_verify($current, $user['password_hash'])) {
    jsonResponse(false, 'Current password is incorrect.', [], 401);
}
if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
    jsonResponse(false, 'New password must be 8+ characters with letters and numbers.', [], 422);
}
if (password_verify($new, $user['password_hash'])) {
    jsonResponse(false, 'New password must be different from the current one.', [], 422);
}

db()->prepare('UPDATE users SET password_hash=? WHERE user_id=?')
    ->execute([password_hash($new, PASSWORD_BCRYPT), $user['user_id']]);
session_regenerate_id(true);

jsonResponse(true, 'Password changed successfully.');
