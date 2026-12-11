<?php
require_once __DIR__ . '/../config/database.php';
$m = allow(['GET', 'POST', 'PUT', 'DELETE']);
$u = require_auth(['shop_owner']);
$shop = shop_of((int)$u['id']);
$sid = (int)$shop['id'];
$in = input();

if ($m === 'GET') {
    $services = q('SELECT ls.*, c.name AS category FROM laundry_services ls JOIN service_categories c ON c.id = ls.category_id WHERE ls.shop_id = ? ORDER BY c.name, ls.name', [$sid])->fetchAll();
    $cats = q('SELECT id, name FROM service_categories WHERE is_active = 1 ORDER BY name')->fetchAll();
    ok('Services loaded.', ['services' => $services, 'categories' => $cats]);
}

function service_fields(array $in): array
{
    require_fields($in, ['name', 'category_id', 'price', 'unit']);
    $name = str_in($in, 'name', 120);
    $cat = int_in($in, 'category_id');
    $price = is_numeric($in['price']) ? (float)$in['price'] : -1;
    $unit = str_in($in, 'unit', 10);
    $hours = isset($in['turnaround_hours']) && is_numeric($in['turnaround_hours']) ? (int)$in['turnaround_hours'] : 48;
    if (mb_strlen($name) < 2) fail('Enter a service name.', 422);
    if (!q('SELECT id FROM service_categories WHERE id = ? AND is_active = 1', [$cat])->fetch()) fail('Choose a valid category.', 422);
    if ($price <= 0 || $price > 100000) fail('Enter a price greater than zero.', 422);
    if (!in_array($unit, ['kg', 'piece', 'set'], true)) fail('Choose how this service is priced (kg, piece or set).', 422);
    if ($hours < 1 || $hours > 720) fail('Turnaround must be between 1 and 720 hours.', 422);
    return [$name, $cat, str_in($in, 'description') ?: null, money($price), $unit, $hours, !isset($in['is_active']) || !empty($in['is_active']) ? 1 : 0];
}

if ($m === 'POST') {
    [$name, $cat, $desc, $price, $unit, $hours, $active] = service_fields($in);
    q('INSERT INTO laundry_services (shop_id, category_id, name, description, price, unit, turnaround_hours, is_active) VALUES (?,?,?,?,?,?,?,?)',
        [$sid, $cat, $name, $desc, $price, $unit, $hours, $active]);
    ok('Service added.');
}

$id = int_in($in, 'service_id');
if (!q('SELECT id FROM laundry_services WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch()) fail('Service not found in your shop.', 404);

if ($m === 'PUT') {
    [$name, $cat, $desc, $price, $unit, $hours, $active] = service_fields($in);
    q('UPDATE laundry_services SET category_id=?, name=?, description=?, price=?, unit=?, turnaround_hours=?, is_active=? WHERE id=? AND shop_id=?',
        [$cat, $name, $desc, $price, $unit, $hours, $active, $id, $sid]);
    ok('Service updated.');
}
q('DELETE FROM laundry_services WHERE id = ? AND shop_id = ?', [$id, $sid]);
ok('Service deleted. Past orders keep their original details.');
