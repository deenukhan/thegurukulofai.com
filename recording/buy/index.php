<?php
/**
 * "Get the recording" button in the A1 WhatsApp message (mc_fv_a1_thanks_recording):
 * /recording/buy/?utm_source=whatsapp&utm_medium=funnel&utm_campaign=a1.
 *
 * Meta only lets template buttons link to our own site, so the button points here and this
 * page sends people on to the recording's Razorpay Payment Page, keeping the link's utm_*
 * tags (and nothing else). The Payment Page can be changed in the private config
 * (`recording_buy_url`, a pages.razorpay.com or rzp.io link) without a new template.
 */
require dirname(__DIR__, 2) . '/api/razorpay/lib.php';

const TG_RECORDING_BUY_URL = 'https://pages.razorpay.com/thegurukulofai';

$target = TG_RECORDING_BUY_URL;
try {
    // Read only when the private config is there: rp_config() would stop with a 503 otherwise.
    $set = is_file(rp_config_path()) ? (string) (rp_config()['recording_buy_url'] ?? '') : '';
    if (preg_match('~^https://(pages\.razorpay\.com|rzp\.io)/[A-Za-z0-9/_\-]{1,100}$~', $set)) {
        $target = $set;
    }
} catch (Throwable $e) {
    // No private config (or it could not be read): the default Payment Page still works.
}

// Only the link's tags travel on, each a short plain value, so nothing else can ride along.
$tags = [];
foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $k) {
    $v = $_GET[$k] ?? null;
    if (is_string($v) && preg_match('/^[A-Za-z0-9_.\-]{1,60}$/', $v)) {
        $tags[$k] = $v;
    }
}
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header('Location: ' . $target . ($tags ? '?' . http_build_query($tags) : ''), true, 302);
exit;
