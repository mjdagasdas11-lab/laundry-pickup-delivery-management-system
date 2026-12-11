<?php
require_once __DIR__ . '/../config/database.php';
allow(['POST']);
$admin = require_auth(['admin']);
$id = int_in(input(), 'user_id');
if (!$id) fail('Choose an account to approve.', 422);

$u = q("SELECT id, full_name, role, account_status, email_verified_at FROM users WHERE id = ? AND role <> 'admin'", [$id])->fetch();
if (!$u) fail('Account not found.', 404);
if ($u['email_verified_at'] === null) fail('This person has not confirmed their email yet.', 409);
if ($u['account_status'] === 'Approved') fail('This account is already approved.', 409);

q("UPDATE users SET account_status='Approved', status_reason=NULL, approved_by=?, approved_at=NOW() WHERE id=?", [$admin['id'], $id]);
notify($id, 'Account approved', 'Your account has been approved. You can now log in and start using the platform.');
log_admin((int)$admin['id'], 'approve_account', 'user', $id, $u['full_name']);
ok($u['full_name'] . ' was approved.', ['account_status' => 'Approved']);
