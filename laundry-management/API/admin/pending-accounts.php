<?php
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
require_auth(['admin']);
$in = input();
$status = str_in($in, 'status', 20) ?: 'Pending';
if (!in_array($status, ['Pending', 'Approved', 'Rejected', 'Suspended'], true)) fail('Unknown status filter.', 422);

$rows = q("SELECT u.id, u.role, u.full_name, u.email, u.phone, u.address, u.account_status, u.status_reason, u.created_at,
                  s.shop_name, s.address AS shop_address, r.vehicle_type, r.plate_number, r.service_area
           FROM users u
           LEFT JOIN laundry_shops s ON s.owner_id = u.id
           LEFT JOIN riders r ON r.user_id = u.id
           WHERE u.role <> 'admin' AND u.email_verified_at IS NOT NULL AND u.account_status = ?
           ORDER BY u.created_at ASC", [$status])->fetchAll();
ok('Accounts loaded.', $rows);