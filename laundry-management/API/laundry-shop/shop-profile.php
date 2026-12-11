<?php
// api/laundry-shop/shop-profile.php  (GET = load, PUT = update)
require_once __DIR__ . '/../config/database.php';
$user = requireRole('laundry_shop');

$stmt = db()->prepare('SELECT shop_id FROM laundry_shops WHERE user_id=? LIMIT 1');
$stmt->execute([$user['user_id']]);
$shopId = (int)$stmt->fetchColumn();
if (!$shopId) jsonResponse(false, 'No shop associated with this account.', [], 404);

if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    $in   = jsonInput();
    $name = trim($in['shop_name'] ?? '');
    $addr = trim($in['address'] ?? '');
    $city = trim($in['city'] ?? '');
    $tel  = trim($in['contact_number'] ?? '');
    $desc = trim($in['description'] ?? '');
    $fee  = (float)($in['delivery_fee'] ?? 0);
    $open = !empty($in['is_open']) ? 1 : 0;

    if (mb_strlen($name) < 2 || mb_strlen($name) > 120) jsonResponse(false, 'Shop name must be 2-120 characters.', [], 422);
    if ($addr === '') jsonResponse(false, 'Shop address is required.', [], 422);
    if ($fee < 0 || $fee > 10000) jsonResponse(false, 'Delivery fee must be between 0 and 10,000.', [], 422);

    db()->prepare('UPDATE laundry_shops SET shop_name=?, address=?, city=?, contact_number=?, description=?, delivery_fee=?, is_open=? WHERE shop_id=?')
        ->execute([$name, $addr, $city ?: null, $tel ?: null, $desc ?: null, $fee, $open, $shopId]);
    jsonResponse(true, 'Shop profile updated.');
}

$stmt = db()->prepare(
    'SELECT shop_name, description, address, city, contact_number, delivery_fee, is_open, rating,
            (SELECT COUNT(*) FROM laundry_services WHERE shop_id=laundry_shops.shop_id) AS services_count
     FROM laundry_shops WHERE shop_id=?'
);
$stmt->execute([$shopId]);
jsonResponse(true, 'Shop loaded.', ['shop' => $stmt->fetch()]);
