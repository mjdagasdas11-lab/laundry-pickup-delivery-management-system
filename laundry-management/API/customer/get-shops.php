<?php
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
require_auth(['customer']);
$in = input();

$base = "SELECT s.id, s.shop_name, s.address, s.phone, s.description, s.logo, s.opening_time, s.closing_time, s.delivery_fee, s.is_open,
                (SELECT ROUND(AVG(r.rating),1) FROM reviews r WHERE r.shop_id = s.id) AS rating,
                (SELECT COUNT(*) FROM reviews r WHERE r.shop_id = s.id) AS reviews_count,
                (SELECT COUNT(*) FROM laundry_services ls WHERE ls.shop_id = s.id AND ls.is_active = 1) AS services_count,
                (SELECT MIN(ls.price) FROM laundry_services ls WHERE ls.shop_id = s.id AND ls.is_active = 1) AS from_price
         FROM laundry_shops s JOIN users u ON u.id = s.owner_id AND u.account_status = 'Approved'";

if (!empty($in['id'])) {
    $shop = q($base . ' WHERE s.id = ?', [int_in($in, 'id')])->fetch();
    if (!$shop) fail('That shop is not available.', 404);
    $shop['services'] = q('SELECT ls.id, ls.name, ls.description, ls.price, ls.unit, ls.turnaround_hours, c.name AS category
                           FROM laundry_services ls JOIN service_categories c ON c.id = ls.category_id
                           WHERE ls.shop_id = ? AND ls.is_active = 1 ORDER BY c.name, ls.name', [$shop['id']])->fetchAll();
    $shop['reviews'] = q('SELECT r.rating, r.comment, r.created_at, u.full_name FROM reviews r JOIN users u ON u.id = r.customer_id
                          WHERE r.shop_id = ? ORDER BY r.created_at DESC LIMIT 8', [$shop['id']])->fetchAll();
    ok('Shop loaded.', $shop);
}

$sql = $base . ' WHERE 1=1';
$p = [];
$search = str_in($in, 'q', 60);
if ($search !== '') { $sql .= ' AND (s.shop_name LIKE ? OR s.address LIKE ?)'; $p[] = "%$search%"; $p[] = "%$search%"; }
ok('Shops loaded.', q($sql . ' ORDER BY s.is_open DESC, rating DESC, s.shop_name', $p)->fetchAll());
