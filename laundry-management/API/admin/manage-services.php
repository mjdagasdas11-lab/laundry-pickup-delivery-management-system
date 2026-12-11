<?php
require_once __DIR__ . '/../config/database.php';
$m = allow(['GET', 'POST', 'PUT', 'DELETE']);
$admin = require_auth(['admin']);
$in = input();

if ($m === 'GET') {
    $cats = q('SELECT c.*, (SELECT COUNT(*) FROM laundry_services s WHERE s.category_id = c.id) AS services_count FROM service_categories c ORDER BY c.name')->fetchAll();
    $services = q('SELECT s.id, s.name, s.price, s.unit, s.is_active, c.name AS category, sh.shop_name
                   FROM laundry_services s JOIN service_categories c ON c.id = s.category_id JOIN laundry_shops sh ON sh.id = s.shop_id
                   ORDER BY sh.shop_name, s.name')->fetchAll();
    ok('Services loaded.', ['categories' => $cats, 'services' => $services]);
}

if ($m === 'POST') {
    $name = str_in($in, 'name', 80);
    if (mb_strlen($name) < 2) fail('Enter a category name.', 422);
    if (q('SELECT id FROM service_categories WHERE name = ?', [$name])->fetch()) fail('A category with that name already exists.', 409);
    q('INSERT INTO service_categories (name, description) VALUES (?,?)', [$name, str_in($in, 'description') ?: null]);
    log_admin((int)$admin['id'], 'create_category', 'category', (int)db()->lastInsertId(), $name);
    ok('Category added.');
}

if ($m === 'PUT') {
    // Toggle a shop's service on or off
    if (!empty($in['service_id'])) {
        $sid = int_in($in, 'service_id');
        if (!q('SELECT id FROM laundry_services WHERE id = ?', [$sid])->fetch()) fail('Service not found.', 404);
        q('UPDATE laundry_services SET is_active = ? WHERE id = ?', [!empty($in['is_active']) ? 1 : 0, $sid]);
        log_admin((int)$admin['id'], 'toggle_service', 'service', $sid);
        ok('Service updated.');
    }
    $id = int_in($in, 'category_id');
    $name = str_in($in, 'name', 80);
    if (!$id || mb_strlen($name) < 2) fail('Enter a category name.', 422);
    if (q('SELECT id FROM service_categories WHERE name = ? AND id <> ?', [$name, $id])->fetch()) fail('Another category already uses that name.', 409);
    q('UPDATE service_categories SET name=?, description=?, is_active=? WHERE id=?',
        [$name, str_in($in, 'description') ?: null, !empty($in['is_active']) ? 1 : 0, $id]);
    log_admin((int)$admin['id'], 'update_category', 'category', $id, $name);
    ok('Category updated.');
}

$id = int_in($in, 'category_id');
if (!$id) fail('Choose a category.', 422);
if ((int)q('SELECT COUNT(*) FROM laundry_services WHERE category_id = ?', [$id])->fetchColumn() > 0) fail('Shops are still using this category. Deactivate it instead of deleting.', 409);
q('DELETE FROM service_categories WHERE id = ?', [$id]);
log_admin((int)$admin['id'], 'delete_category', 'category', $id);
ok('Category deleted.');
