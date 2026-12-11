<?php
require_once __DIR__ . '/../config/database.php';
$m = allow(['GET', 'PUT']);
$admin = require_auth(['admin']);
$in = input();

if ($m === 'GET') {
    $rows = q("SELECT s.id, s.shop_name, s.address, s.phone, s.logo, s.is_open, s.is_featured, s.delivery_fee,
                      u.id AS owner_id, u.full_name AS owner_name, u.email, u.account_status,
                      (SELECT COUNT(*) FROM laundry_services ls WHERE ls.shop_id = s.id AND ls.is_active = 1) AS services_count,
                      (SELECT COUNT(*) FROM orders o WHERE o.shop_id = s.id) AS orders_count,
                      (SELECT ROUND(AVG(r.rating),1) FROM reviews r WHERE r.shop_id = s.id) AS rating
               FROM laundry_shops s JOIN users u ON u.id = s.owner_id ORDER BY s.created_at DESC")->fetchAll();
    ok('Shops loaded.', $rows);
}

$id = int_in($in, 'shop_id');
$shop = $id ? q('SELECT id, shop_name FROM laundry_shops WHERE id = ?', [$id])->fetch() : null;
if (!$shop) fail('Shop not found.', 404);
$featured = !empty($in['is_featured']) ? 1 : 0;
q('UPDATE laundry_shops SET is_featured = ? WHERE id = ?', [$featured, $id]);
log_admin((int)$admin['id'], $featured ? 'feature_shop' : 'unfeature_shop', 'shop', $id, $shop['shop_name']);
ok($shop['shop_name'] . ($featured ? ' is now featured on the home page.' : ' was removed from featured shops.'));
