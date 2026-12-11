<?php
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
$u = require_auth();
$unread = (int)q('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$u['id']])->fetchColumn();
ok('Session active.', [
    'user' => ['id' => (int)$u['id'], 'full_name' => $u['full_name'], 'email' => $u['email'], 'phone' => $u['phone'], 'role' => $u['role'], 'account_status' => $u['account_status']],
    'csrf_token' => csrf_token(),
    'unread_notifications' => $unread,
    'home' => role_home($u['role']),
]);
