<?php
// Run with php scripts/masterclass/recent_buyers_test.php (SQLite in memory).
if (PHP_SAPI !== 'cli') {
    exit;
}
define('TG_RECENT_NO_RUN', true);
require __DIR__ . '/../../api/razorpay/recent-buyers.php';

function check(bool $ok, string $description): void
{
    if (!$ok) {
        throw new RuntimeException($description);
    }
    echo "Pass: $description\n";
}

$db = new PDO('sqlite::memory:');
$db->exec('CREATE TABLE contacts (id INTEGER PRIMARY KEY, name TEXT, email TEXT)');
$db->exec('CREATE TABLE bookings (contact_id INTEGER, product TEXT, status TEXT, paid_at TEXT, session_at TEXT, refunded_paise INTEGER, amount_paise INTEGER)');
$now = (new DateTimeImmutable('2026-12-20 14:44:59', new DateTimeZone('Asia/Kolkata')))->getTimestamp();
$upcoming = '2026-12-20 15:00:00';
$config = ['product' => 'seat', 'recent_buyers' => ['exclude' => [' SKIP@example.org ']]];
$add = function ($name, $age, $product = 'seat', $status = 'paid', $refund = 0, $price = 149900, $email = '', $session = null) use ($db, $now) {
    $db->prepare('INSERT INTO contacts (name, email) VALUES (?, ?)')->execute([$name, $email]);
    $db->prepare('INSERT INTO bookings VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([
        $db->lastInsertId(), $product, $status, tg_ist($now - $age), $session, $refund, $price,
    ]);
};
$add('Dr. Priya Shah', 305, session: $upcoming);
$add('Priya Rao', 600);
$add('Isha', 1200, 'recording');
$add('Akash', 100, 'seat', 'started');
$add('Meera', 60, 'seat', 'paid', 100);
$add('Rahul', 10, 'seat', 'paid', 0, 49999);
$add('Optout', 180, 'seat', 'paid', 0, 149900, 'skip@example.org');
$add('Test User', 10);
$add('Future', -1);
$add('Expired', 31 * 86400);
$add('Neha', 3599);
check(tg_recent_sample($db, $config, $now) === [], 'Too few distinct eligible first names');
$add('Raj', 9 * 86400, session: '2026-12-13 15:00:00');
$sample = tg_recent_sample($db, $config, $now);
check($sample === ['Priya' => 'upcoming', 'Neha' => 'week', 'Raj' => 'month'], 'Filters, distinct names, confirmed session and 30-day fallback');
check(tg_recent_public($sample) === [
    ['name' => 'Priya', 'upcoming' => true],
    ['name' => 'Neha', 'upcoming' => false],
    ['name' => 'Raj', 'upcoming' => false],
], 'Only a matching session gets Sunday copy. No payment times are sent');
$afterCutoff = tg_recent_public(tg_recent_sample($db, $config, $now + 1));
check(!in_array(true, array_column($afterCutoff, 'upcoming'), true), 'Sunday cutoff stops matching the session that just closed');
$add('Megha', 100, session: '2026-12-27 15:00:00');
check(tg_recent_public(tg_recent_sample($db, $config, $now + 1))[0] === ['name' => 'Megha', 'upcoming' => true],
    'The new Sunday session takes priority at the cutoff');
foreach (['Arun', 'Preeti', 'Manoj', 'Deepa', 'Samir', 'Sonal', 'Abhi', 'Harish'] as $name) {
    $add($name, 2 * 86400);
}
$sample = tg_recent_sample($db, $config, $now);
check(count($sample) === 8 && isset($sample['Priya']) && !isset($sample['Raj']), 'Weekly sample caps at eight and keeps the upcoming seat');
$buyers = tg_recent_public($sample);
check(count(array_unique(array_column($buyers, 'name'))) === 4 &&
      $buyers[0] === ['name' => 'Priya', 'upcoming' => true], 'Four distinct names per visit, confirmed Sunday first');
