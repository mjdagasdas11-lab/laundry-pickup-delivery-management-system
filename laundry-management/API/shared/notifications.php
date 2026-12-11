<?php
require_once __DIR__ . '/../config/database.php';
$m = allow(['GET', 'PUT', 'DELETE']);
$u = require_auth();
$in = input();

if ($m === 'GET') {
    $rows = q('SELECT id, title, message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100', [$u['id']])->fetchAll();
    $unread = (int)q('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$u['id']])->fetchColumn();
    ok('Notifications loaded.', ['items' => $rows, 'unread' => $unread]);
}
if ($m === 'PUT') {
    if (!empty($in['all'])) q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$u['id']]);
    else q('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', [int_in($in, 'id'), $u['id']]);
    ok('Marked as read.');
}
if (!empty($in['all'])) q('DELETE FROM notifications WHERE user_id = ?', [$u['id']]);
else q('DELETE FROM notifications WHERE id = ? AND user_id = ?', [int_in($in, 'id'), $u['id']]);
ok('Notification removed.');
