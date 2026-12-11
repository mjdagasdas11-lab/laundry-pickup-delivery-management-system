<?php
// Public (no login) list used by the landing page. Exposes only non-sensitive shop info.
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
$rows = q("SELECT s.id, s.shop_name, s.address, s.description, s.logo, s.delivery_fee,
                  (SELECT ROUND(AVG(r.rating),1) FROM reviews r WHERE r.shop_id = s.id) AS rating,
                  (SELECT MIN(ls.price) FROM laundry_services ls WHERE ls.shop_id = s.id AND ls.is_active = 1) AS from_price
           FROM laundry_shops s JOIN users u ON u.id = s.owner_id AND u.account_status = 'Approved'
           ORDER BY s.is_featured DESC, rating DESC, s.created_at DESC LIMIT 6")->fetchAll();
$cats = q('SELECT name, description FROM service_categories WHERE is_active = 1 ORDER BY name')->fetchAll();
ok('Loaded.', ['shops' => $rows, 'categories' => $cats]);
