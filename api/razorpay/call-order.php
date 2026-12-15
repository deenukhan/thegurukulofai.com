<?php
/**
 * Called when a buyer clicks Pay on /one-to-one-call/. Holds the time, then makes the Razorpay order.
 * The price is set here; an amount sent by the browser is never read.
 */
require __DIR__ . '/lib.php';
require __DIR__ . '/store.php';
require __DIR__ . '/emails.php';
require __DIR__ . '/calls.php';

$config = rp_config();
rp_cors($config);
$input = rp_body();

if (!tg_calls_open($config)) {
    rp_json(503, ['ok' => false, 'error' => 'not_open']);
}

$kind  = is_string($input['call'] ?? null) ? $input['call'] : '';
$slot  = is_int($input['slot'] ?? null) ? $input['slot'] : 0;
$name  = rp_clean($input['name'] ?? '', 80);
$email = mb_strtolower(rp_clean($input['email'] ?? '', 120));
$phone = preg_replace('/\D+/', '', is_scalar($input['phone'] ?? '') ? (string) ($input['phone'] ?? '') : '');
if (strlen($phone) === 12 && str_starts_with($phone, '91')) {
    $phone = substr($phone, 2);
}

if (!isset(TG_CALLS[$kind]) || $slot <= 0) {
    rp_json(422, ['ok' => false, 'error' => 'invalid_call']);
}
if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[6-9]\d{9}$/', $phone)) {
    rp_json(422, ['ok' => false, 'error' => 'invalid_details']);
}

// Each try holds a real time, so this is tighter than the masterclass limit.
rp_rate_limit($config, 12, 600, 'call:');

$utm = [];
foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'] as $key) {
    $value = rp_clean($input['utm'][$key] ?? '', 100);
    if ($value !== '') {
        $utm[$key] = $value;
    }
}

$pdo = tg_calls_db($config);
$now = rp_now($config);
try {
    $id = tg_call_hold($pdo, $now, ['kind' => $kind, 'slot' => $slot, 'name' => $name, 'email' => $email,
        'phone' => $phone, 'amount' => TG_CALL_PRICE * 100, 'utm' => $utm]);
} catch (Throwable $e) {
    error_log('calls: hold failed: ' . $e->getMessage());
    rp_json(503, ['ok' => false, 'error' => 'try_again']);
}
if ($id === null) {
    rp_json(409, ['ok' => false, 'error' => 'slot_taken']);
}

$when = tg_call_when(['kind' => $kind, 'slot_at' => tg_ist($slot)]);
$order = rp_create_order($config, [
    'amount'   => TG_CALL_PRICE * 100,
    'currency' => 'INR',
    'receipt'  => 'call-' . $id . '-' . bin2hex(random_bytes(4)),
    // Enough to rebuild the booking from Razorpay alone.
    'notes'    => [
        'product'  => TG_CALL_PREFIX . $kind,
        'name'     => $name,
        'email'    => $email,
        'phone'    => $phone,
        'when'     => $when['day'] . ', ' . $when['span'],
        'slot_at'  => (string) $slot,
        'call_ref' => (string) $id,
    ] + $utm,
]);
if ($order === null) {
    tg_call_release($pdo, $id);
    rp_json(502, ['ok' => false, 'error' => 'order_failed']);
}
try {
    $pdo->prepare('UPDATE calls SET order_id = ? WHERE id = ?')->execute([$order['id'], $id]);
} catch (Throwable $e) {
    error_log('calls: order id not saved for call ' . $id . ': ' . $e->getMessage()); // the call_ref note finds it
}

rp_json(200, [
    'ok'       => true,
    'key'      => $config['key_id'],
    'order_id' => $order['id'],
    'amount'   => TG_CALL_PRICE * 100,
    'phone'    => $phone,
    'name'     => TG_CALLS[$kind]['name'],
    'when'     => $when['day'] . ', ' . $when['span'],
    'timeout'  => TG_CALL_PAY_WINDOW,
]);
