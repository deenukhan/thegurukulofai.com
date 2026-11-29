<?php
/**
 * A buyer's personal recording link: /recording/?t=<token> (the same token as their
 * join link). It opens the recording saved for their class on the dashboard's
 * Recordings page, so the link sent on WhatsApp and by email never changes, even when
 * the recording does. Only paid bookings with the recording add-on get in.
 *
 * Without a passcode it forwards straight to the recording. With one, it shows the
 * passcode and a button, because Zoom asks for it on the next page.
 */
require dirname(__DIR__) . '/api/razorpay/lib.php';
require dirname(__DIR__) . '/api/razorpay/store.php';
require dirname(__DIR__) . '/api/razorpay/emails.php';

$config = rp_config();
$token = (string) ($_GET['t'] ?? '');
$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$help = '<p>Need help? Message us on WhatsApp: ' . $h(tg_support_whatsapp($config)) . '</p>';

if (!preg_match('/^[0-9a-f]{24}$/', $token)) {
    tg_page(404, 'This link does not work', '<p>Please use the recording link in your latest message from us.</p>' . $help);
}
$pdo = tg_db($config);
if ($pdo === null) {
    tg_page(503, 'Please try again in a minute', '<p>We could not open your recording just now. Try this same link again shortly.</p>' . $help);
}

try {
    $find = $pdo->prepare("SELECT b.id, b.session_at, b.addon FROM bookings b
        WHERE b.join_token = ? AND b.status = 'paid' LIMIT 1");
    $find->execute([$token]);
    $booking = $find->fetch() ?: null;
} catch (Throwable $e) {
    error_log('recording link: booking lookup failed: ' . $e->getMessage());
    tg_page(503, 'Please try again in a minute', '<p>We could not open your recording just now. Try this same link again shortly.</p>' . $help);
}
if ($booking === null) {
    tg_page(404, 'This link does not work', '<p>Please use the recording link in your latest message from us.</p>' . $help);
}
if ((int) $booking['addon'] !== 1) {
    tg_page(403, 'The recording is an add-on', '<p>This seat was booked without the class recording, so this link does not open it.</p>' . $help);
}

// The newest recording saved for the day of their class (IST). The table is made by the
// dashboard's Recordings page, so it may not exist yet.
$recording = null;
try {
    $day = (new DateTimeImmutable((string) $booking['session_at'], new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    $rec = $pdo->prepare('SELECT url, passcode FROM recordings WHERE session_date = ? ORDER BY id DESC LIMIT 1');
    $rec->execute([$day]);
    $recording = $rec->fetch() ?: null;
} catch (Throwable $e) {
    $recording = null;
}
$url = (string) ($recording['url'] ?? '');
if ($recording === null || !preg_match('~^https://[^\s<>"]+$~i', $url)) {
    $when = tg_session_parts((string) $booking['session_at']);
    tg_page(200, 'Your recording is not ready yet', '<p>The recording of your ' . $h((string) $config['event']['name'])
        . ' from ' . $h($when['day']) . ' is still being prepared. We will message you on WhatsApp and email as soon as it is ready.</p>' . $help);
}

$passcode = trim((string) ($recording['passcode'] ?? ''));
if ($passcode === '') {
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('Location: ' . $url, true, 302);
    exit;
}
tg_page(200, 'Your class recording', '<p>The recording asks for a passcode. Copy it, then open the recording.</p>'
    . '<p>Passcode: <strong style="font-size:20px;letter-spacing:.04em;user-select:all">' . $h($passcode) . '</strong></p>'
    . '<p><a href="' . $h($url) . '" rel="noopener noreferrer" style="display:inline-block;font-weight:600;background:#2D4A3E;color:#fff;'
    . 'border-radius:10px;padding:12px 20px;text-decoration:none">Open the recording</a></p>' . $help);
