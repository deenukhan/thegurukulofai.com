<?php
/**
 * Counts two funnel steps for the dashboard: a visit to the masterclass page and
 * an opened booking pop-up, in total and by the link's utm tags (bio, a reel, no tag).
 *
 * Only day totals are kept. No names, cookies or addresses are stored.
 */
require __DIR__ . '/lib.php';
require __DIR__ . '/store.php';

$config = rp_config();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    rp_json(405, ['ok' => false]);
}
// Only the site itself may count. Browsers name the page's origin, or at least its address.
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origin === '' || $origin === 'null') {
    $referer = parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''));
    $origin = isset($referer['scheme'], $referer['host']) ? $referer['scheme'] . '://' . $referer['host'] : '';
}
if (!in_array($origin, ['https://thegurukulofai.com', 'https://www.thegurukulofai.com'], true)) {
    rp_json(403, ['ok' => false]);
}
rp_rate_limit($config, 40, 600, 'track');

// The page sends {"e":"view","utm":{...}} with the link's tags. An older cached page sends
// just the word, which is still counted (with no tags).
$raw = trim((string) file_get_contents('php://input', false, null, 0, 1024));
$utm = [];
if (str_starts_with($raw, '{')) {
    $in = json_decode($raw, true);
    $name = is_array($in) ? (string) ($in['e'] ?? '') : '';
    $utm = is_array($in) && is_array($in['utm'] ?? null) ? $in['utm'] : [];
} else {
    $name = $raw;
}
if (!in_array($name, ['view', 'popup'], true)) {
    rp_json(422, ['ok' => false]);
}
tg_count_event($config, $name);
tg_count_source($config, $name, $utm);
http_response_code(204);
