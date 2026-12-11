<?php
require_once __DIR__ . '/../config/database.php';
allow(['GET']);
require_auth(['customer']);
$in = input();

$sql = "SELECT ls.id, ls.shop_id, ls.name, ls.description, ls.price, ls.unit, ls.turnaround_hours, c.id AS category_id, c.name AS category, s.shop_name, s.is_open
        FROM laundry_services ls
        JOIN service_categories c ON c.id = ls.category_id AND c.is_active = 1
        JOIN laundry_shops s ON s.id = ls.shop_id
        JOIN users u ON u.id = s.owner_id AND u.account_status = 'Approved'
        WHERE ls.is_active = 1";
$p = [];
if (!empty($in['shop_id'])) { $sql .= ' AND ls.shop_id = ?'; $p[] = int_in($in, 'shop_id'); }
if (!empty($in['category_id'])) { $sql .= ' AND ls.category_id = ?'; $p[] = int_in($in, 'category_id'); }
$services = q($sql . ' ORDER BY c.name, ls.price', $p)->fetchAll();
$cats = q('SELECT id, name FROM service_categories WHERE is_active = 1 ORDER BY name')->fetchAll();
ok('Services loaded.', ['services' => $services, 'categories' => $cats]);
