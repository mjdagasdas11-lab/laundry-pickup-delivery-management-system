<?php
require_once __DIR__ . '/../config/database.php';
allow(['POST']);
$admin = require_auth(['admin']);
$in = input();
$id = int_in($in, 'user_id');
$reason = str_in($in, 'reason', 255);
if (!$id) fail('Choose an account to reject.', 422);
if ($reason === '') fail('Give a short reason so the applicant knows what to fix.', 422);

$u = q("SELECT id, full_name, account_status FROM users WHERE id = ? AND role <> 'admin'", [$id])->fetch();
if (!$u) fail('Account not found.', 404);
if ($u['account_status'] !== 'Pending') fail('Only pending accounts can be rejected.', 409);

q("UPDATE users SET account_status='Rejected', status_reason=?, approved_by=?, approved_at=NOW() WHERE id=?", [$reason, $admin['id'], $id]);
log_admin((int)$admin['id'], 'reject_account', 'user', $id, $reason);
ok($u['full_name'] . ' was rejected.', ['account_status' => 'Rejected']);
