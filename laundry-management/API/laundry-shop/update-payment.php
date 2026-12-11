<?php
// api/laundry-shop/update-payment.php — mark an order Paid / Unpaid
require_once __DIR__ . '/../config/database.php';
requireMethod('POST');
$user = requireRole('laundry_shop');

$stmt = db()->prepare('SELECT shop_id FROM laundry_shops WHERE user_id=?');
$stmt->execute([$user['user_id']]);
$shopId = (int)$stmt->fetchColumn();

$input   = jsonInput();
$orderId = (int)($input['order_id'] ?? 0);
$pay     = $input['payment_status'] ?? '';
if ($orderId <= 0 || !in_array($pay, ['Paid', 'Unpaid'], true)) {
    jsonResponse(false, 'Order ID and a valid payment status are required.', [], 422);
}

$stmt = db()->prepare('SELECT order_code, customer_id FROM orders WHERE order_id=? AND shop_id=?');
$stmt->execute([$orderId, $shopId]);
$order = $stmt->fetch();
if (!$order) jsonResponse(false, 'Order not found.', [], 404);

db()->prepare('UPDATE orders SET payment_status=? WHERE order_id=?')->execute([$pay, $orderId]);
if ($pay === 'Paid') {
    createNotification((int)$order['customer_id'], 'Payment received',
        "Payment for order {$order['order_code']} was recorded. Thank you!", 'order-history.html');
}
jsonResponse(true, "Payment marked as $pay.");
