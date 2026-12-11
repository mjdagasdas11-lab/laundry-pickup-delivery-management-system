<?php
require_once __DIR__ . '/../config/database.php';
$m = allow(['GET', 'PUT', 'DELETE']);
$admin = require_auth(['admin']);
$in = input();

if ($m === 'GET') {
    $role = str_in($in, 'role', 20);
    $status = str_in($in, 'status', 20);
    $search = str_in($in, 'q', 60);
    $sql = "SELECT u.id, u.role, u.full_name, u.email, u.phone, u.address, u.account_status, u.status_reason, u.created_at,
                   (SELECT COUNT(*) FROM orders o WHERE o.customer_id = u.id) AS orders_count
            FROM users u WHERE u.role <> 'admin'";
    $p = [];
    if (in_array($role, ['customer', 'shop_owner'], true)) { $sql .= ' AND u.role = ?'; $p[] = $role; }
    if (in_array($status, ['Pending', 'Approved', 'Rejected', 'Suspended'], true)) { $sql .= ' AND u.account_status = ?'; $p[] = $status; }
    if ($search !== '') { $sql .= ' AND (u.full_name LIKE ? OR u.email LIKE ?)'; $p[] = "%$search%"; $p[] = "%$search%"; }
    ok('Users loaded.', q($sql . ' ORDER BY u.created_at DESC', $p)->fetchAll());
}

$id = int_in($in, 'user_id');
$u = $id ? q("SELECT id, full_name, account_status FROM users WHERE id = ? AND role <> 'admin'", [$id])->fetch() : null;
if (!$u) fail('User not found.', 404);

if ($m === 'PUT') {
    $status = str_in($in, 'status', 20);
    $reason = str_in($in, 'reason', 255);
    if (!in_array($status, ['Approved', 'Suspended'], true)) fail('Status can only be changed to Approved or Suspended here.', 422);
    if ($status === 'Suspended' && $reason === '') fail('Give a reason for the suspension.', 422);
    q('UPDATE users SET account_status = ?, status_reason = ? WHERE id = ?', [$status, $status === 'Suspended' ? $reason : null, $id]);
    notify($id, $status === 'Suspended' ? 'Account suspended' : 'Account reactivated',
        $status === 'Suspended' ? 'Your account was suspended. Reason: ' . $reason : 'Your account is active again.');
    log_admin((int)$admin['id'], strtolower($status) . '_user', 'user', $id, $reason ?: null);
    ok($u['full_name'] . ($status === 'Suspended' ? ' was suspended.' : ' was reactivated.'), ['account_status' => $status]);
}

// DELETE
$active = (int)q("SELECT COUNT(*) FROM orders o LEFT JOIN laundry_shops s ON s.id = o.shop_id
                  WHERE (o.customer_id = ? OR s.owner_id = ?) AND o.status NOT IN ('Delivered','Cancelled','Rejected')", [$id, $id])->fetchColumn();
if ($active > 0) fail('This user still has active orders. Suspend the account instead.', 409);
q('DELETE FROM users WHERE id = ?', [$id]);
log_admin((int)$admin['id'], 'delete_user', 'user', $id, $u['full_name']);
ok($u['full_name'] . ' was deleted.');
