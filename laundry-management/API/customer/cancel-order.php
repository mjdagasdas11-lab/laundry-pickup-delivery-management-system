<?php
// api/customer/cancel-order.php — customers may cancel only while the order is Pending
require_once __DIR__ . '/../config/database.php';
requireMethod('POST');
$user = requireRole('customer');

$orderId = (int)(jsonInput()['order_id'] ?? 0);
if ($orderId <= 0) jsonResponse(false, 'Order ID required.', [], 422);

$stmt = db()->prepare('SELECT o.order_code, o.order_status, s.user_id AS owner_id
                       FROM orders o JOIN laundry_shops s ON s.shop_id=o.shop_id
                       WHERE o.order_id=? AND o.customer_id=?');
$stmt->execute([$orderId, $user['user_id']]);
$order = $stmt->fetch();
if (!$order) jsonResponse(false, 'Order not found.', [], 404);
if ($order['order_status'] !== 'Pending') {
    jsonResponse(false, 'Only pending orders can be cancelled. Please contact the shop.', [], 409);
}

try {
    db()->beginTransaction();
    db()->prepare('UPDATE orders SET order_status="Cancelled" WHERE order_id=?')->execute([$orderId]);
    db()->prepare('UPDATE pickup_schedules SET status="Cancelled" WHERE order_id=?')->execute([$orderId]);
    db()->prepare('INSERT INTO order_status_history (order_id, status, remarks, changed_by) VALUES (?,?,?,?)')
        ->execute([$orderId, 'Cancelled', 'Cancelled by customer', $user['user_id']]);
    createNotification((int)$order['owner_id'], 'Order cancelled',
        "Order {$order['order_code']} was cancelled by the customer.", 'incoming-orders.html');
    db()->commit();
} catch (Throwable $e) {
    db()->rollBack();
    jsonResponse(false, 'Could not cancel the order.', [], 500);
}
jsonResponse(true, 'Order cancelled.');
