<?php
require_once __DIR__ . '/../config/database.php';
$m = allow(['GET', 'POST']);
$u = require_auth(['shop_owner']);
$shop = shop_of((int)$u['id']);

if ($m === 'GET') {
    $shop['owner_name'] = $u['full_name'];
    $shop['email'] = $u['email'];
    ok('Shop profile loaded.', $shop);
}

// POST (multipart/form-data so a logo can be uploaded)
$in = input();
require_fields($in, ['shop_name', 'address']);
$open = str_in($in, 'opening_time', 8); $close = str_in($in, 'closing_time', 8);
if (!valid_time($open) || !valid_time($close)) fail('Enter valid opening and closing times.', 422);
if ($open >= $close) fail('Closing time must be later than opening time.', 422);
$fee = isset($in['delivery_fee']) && is_numeric($in['delivery_fee']) ? (float)$in['delivery_fee'] : -1;
if ($fee < 0 || $fee > 5000) fail('Enter a delivery fee between 0 and 5000.', 422);
$phone = str_in($in, 'phone', 30);
if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) fail('Enter a valid shop phone number.', 422);

$logo = save_image('logo') ?? $shop['logo'];
if ($logo !== $shop['logo'] && $shop['logo'] && strpos($shop['logo'], UPLOAD_URL) === 0) {
    @unlink(UPLOAD_DIR . basename($shop['logo']));
}
q('UPDATE laundry_shops SET shop_name=?, address=?, phone=?, description=?, opening_time=?, closing_time=?, delivery_fee=?, is_open=?, logo=? WHERE id=?',
    [str_in($in, 'shop_name', 140), str_in($in, 'address', 255), $phone ?: null, str_in($in, 'description', 1000) ?: null,
     $open, $close, $fee, !empty($in['is_open']) && $in['is_open'] !== '0' ? 1 : 0, $logo, $shop['id']]);
ok('Shop profile saved.', ['logo' => $logo]);
