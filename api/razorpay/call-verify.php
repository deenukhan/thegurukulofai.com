<?php
/**
 * Called by the buyer's browser straight after Razorpay reports a payment for a call.
 * Razorpay's signature proves it is real. The call is marked paid here too, so a slow
 * webhook can never let the time go, and the thank-you page gets the time and Meet link.
 * The emails still come from the webhook (or the 5-minute worker).
 */
require __DIR__ . '/lib.php';
require __DIR__ . '/store.php';
require __DIR__ . '/emails.php';
require __DIR__ . '/calls.php';

$config = rp_config();
rp_cors($config);
$input = rp_body();

$orderId   = rp_clean($input['razorpay_order_id'] ?? '', 40);
$paymentId = rp_clean($input['razorpay_payment_id'] ?? '', 40);
$signature = rp_clean($input['razorpay_signature'] ?? '', 128);
$expected  = hash_hmac('sha256', $orderId . '|' . $paymentId, $config['key_secret']);
if ($orderId === '' || $paymentId === '' || !hash_equals($expected, $signature)) {
    rp_json(400, ['ok' => false, 'error' => 'invalid_signature']);
}

$pdo = tg_calls_db($config);
$row = null;
try {
    $row = $pdo !== null ? tg_call_paid($pdo, rp_now($config), $orderId, $paymentId) : null;
} catch (Throwable $e) {
    error_log('calls: verify could not save ' . $orderId . ': ' . $e->getMessage());
}
if ($row === null || $row['status'] !== 'paid') {
    // Paid for sure, but the details are not at hand: the page then points to the email.
    rp_json(200, ['ok' => true, 'known' => false]);
}
$when = tg_call_when($row);
$clash = (int) $row['clash'] > 0;
rp_json(200, [
    'ok'    => true,
    'known' => true,
    'clash' => $clash,
    'double' => tg_call_double($row),
    'name'  => tg_call_name($row),
    'day'   => $when['day'],
    'span'  => $when['span'],
    'meet'  => $clash ? null : tg_call_meet($config),
]);
