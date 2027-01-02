<?php
/**
 * Sends scheduled messages: buyer reminders by email and WhatsApp, the 9 AM summary
 * for Deenu, and an alert when a message finally fails. All the logic is in ../outbox.php.
 *
 * Cron job in hPanel, every 5 minutes:
 *   /usr/bin/php /home/u886151741/domains/thegurukulofai.com/public_html/api/razorpay/cron/worker.php
 *
 * Prints one line only when something happened, never names or emails.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/lib.php';
require dirname(__DIR__) . '/store.php';
require dirname(__DIR__) . '/emails.php';
require dirname(__DIR__) . '/outbox.php';
require dirname(__DIR__) . '/recording_sales.php';
require dirname(__DIR__) . '/lab_sales.php';
require dirname(__DIR__) . '/calls.php';

$config = rp_config();

// One run at a time. A run still sending when the next one starts is left alone.
$lock = fopen(dirname($config['sent_dir']) . '/razorpay-worker.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}

$sum = tg_outbox_run($config, rp_now($config));
// 1:1 calls: confirmations that did not go, and reminders an hour before.
$calls = isset($sum['error']) ? 0 : tg_calls_run($config, rp_now($config));
// Every 15 minutes, after the messages: recordings bought on the Payment Page that the webhook missed.
$later = ['added' => 0];
$lab = ['added' => 0];
if (!isset($sum['error']) && intdiv(rp_now($config), 60) % 15 < 5) {
    $later = tg_recording_sweep($config, rp_now($config));
    $lab = tg_lab_sweep($config, rp_now($config)); // and L2 sales, from their Payment Pages
}
flock($lock, LOCK_UN);

// The dashboard reads this to tell whether the cron job is still running.
@file_put_contents(dirname($config['sent_dir']) . '/razorpay-worker.last', json_encode(['at' => time()] + $sum), LOCK_EX);

if (isset($sum['error'])) {
    fwrite(STDERR, $sum['error'] . " Check the db block in the private config.\n");
    exit(1);
}
$parts = [];
foreach (['planned', 'sent', 'retrying', 'failed', 'undelivered', 'expired', 'cancelled', 'alerted'] as $key) {
    if ($sum[$key] > 0) {
        $parts[] = $sum[$key] . ' ' . $key;
    }
}
if ($later['added'] > 0) {
    $parts[] = $later['added'] . ' recording sale' . ($later['added'] === 1 ? '' : 's') . ' added';
}
if ($lab['added'] > 0) {
    $parts[] = $lab['added'] . ' payment page sale' . ($lab['added'] === 1 ? '' : 's') . ' added';
}
if ($calls > 0) {
    $parts[] = $calls . ' call email' . ($calls === 1 ? '' : 's') . ' sent';
}
if ($sum['paused']) {
    $parts[] = 'paused: the mail server kept failing';
}
if ($sum['wa_paused']) {
    $parts[] = 'paused: WhatsApp kept failing';
}
if (!empty($sum['wa_paused_now'])) {
    $parts[] = 'stopped: WhatsApp was paused in Settings during the run';
}
if (!empty($sum['out_of_time'])) {
    $parts[] = 'stopped: out of time, the rest go next run';
}
if ($parts) {
    echo date('Y-m-d H:i'), ' ', implode(', ', $parts), "\n";
}
exit($sum['failed'] > 0 ? 1 : 0);
