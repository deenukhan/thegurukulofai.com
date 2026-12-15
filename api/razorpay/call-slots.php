<?php
/**
 * The times someone can book on /one-to-one-call/, and the price the page shows.
 * Gives only free start times: nothing about who booked the others.
 */
require __DIR__ . '/lib.php';
require __DIR__ . '/store.php';
require __DIR__ . '/emails.php';
require __DIR__ . '/calls.php';

$config = rp_config();
rp_cors($config);
rp_rate_limit($config, 120, 600, 'call-slots:');

if (!tg_calls_open($config)) {
    rp_json(200, ['ok' => true, 'open' => false, 'slots' => []]);
}
try {
    $slots = tg_call_free(tg_calls_db($config), rp_now($config));
} catch (Throwable $e) {
    error_log('calls: slots not read: ' . $e->getMessage());
    rp_json(503, ['ok' => false, 'error' => 'try_again']);
}
rp_json(200, [
    'ok'    => true,
    'open'  => true,
    'slots' => $slots,
    'price' => TG_CALL_PRICE,
]);
