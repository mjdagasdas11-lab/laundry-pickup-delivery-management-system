<?php
require_once __DIR__ . '/../config/database.php';
allow(['POST']);
$u = require_auth(['shop_owner']);
$shop = shop_of((int)$u['id']);
$in = input();
$order = shop_order(int_in($in, 'order_id'), (int)$shop['id']);
$note = str_in($in, 'note', 255) ?: null;
$status = str_in($in, 'status', 30);
$pay = str_in($in, 'payment_status', 20);
if ($status === '' && $pay === '') fail('Choose a new status or payment status.', 422);

$pdo = db();
$pdo->beginTransaction();
try {
    if ($status !== '') {
        if (in_array($status, ['Rejected', 'Cancelled'], true) && !$note) fail('Add a short reason for the customer.', 422);
        set_order_status($order, $status, $note, (int)$u['id']);
    }
    if ($pay !== '') {
        if (!in_array($pay, ['Unpaid', 'Paid', 'Refunded'], true)) fail('Unknown payment status.', 422);
        if (in_array($order['status'], ['Rejected', 'Cancelled'], true) && $pay === 'Paid') fail('A closed order cannot be marked as paid.', 409);
        q("UPDATE payments SET status = ?, reference_no = COALESCE(?, reference_no), paid_at = IF(? = 'Paid', NOW(), IF(? = 'Unpaid', NULL, paid_at)) WHERE order_id = ?",
            [$pay, str_in($in, 'reference_no', 60) ?: null, $pay, $pay, $order['id']]);
        add_history((int)$order['id'], 'Payment ' . $pay, null, (int)$u['id']);
        notify((int)$order['customer_id'], 'Payment update', 'Payment for order ' . $order['order_no'] . ' is now marked ' . $pay . '.');
    }
    $pdo->commit();
} catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
ok('Order ' . $order['order_no'] . ' updated.');
