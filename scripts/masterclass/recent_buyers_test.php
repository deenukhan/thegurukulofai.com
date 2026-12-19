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
$db->exec('CREATE TABLE bookings (contact_id INTEGER, product TEXT, status TEXT, paid_at TEXT, refunded_paise INTEGER, amount_paise INTEGER)');
$now = 1800000000;
$config = ['product' => 'seat', 'recent_buyers' => ['exclude' => [' SKIP@example.org ']]];
$add = function ($name, $age, $product = 'seat', $status = 'paid', $refund = 0, $price = 149900, $email = '') use ($db, $now) {
    $db->prepare('INSERT INTO contacts (name, email) VALUES (?, ?)')->execute([$name, $email]);
    $db->prepare('INSERT INTO bookings VALUES (?, ?, ?, ?, ?, ?)')->execute([
        $db->lastInsertId(), $product, $status, tg_ist($now - $age), $refund, $price,
    ]);
};
$add('Dr. Priya Shah', 305);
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
$add('Raj', 9 * 86400);
$sample = tg_recent_sample($db, $config, $now);
check($sample === ['Priya' => $now - 305, 'Neha' => $now - 3599, 'Raj' => $now - 9 * 86400], 'Filters, newest booking per name, IST parsing and 30-day fallback');
$public = tg_recent_public($sample, $now);
check(in_array(['name' => 'Priya', 'minutes' => 5], $public, true) &&
      in_array(['name' => 'Neha', 'minutes' => 59], $public, true) &&
      $public[2] === ['name' => 'Raj'], 'Recent minutes first, older bookings only expose the first name');
$later = tg_recent_public($sample, $now + 60);
check($later === [['name' => 'Priya', 'minutes' => 6], ['name' => 'Neha'],
                  ['name' => 'Raj']], 'Cached payments lose the minute count after an hour');
$boundary = tg_recent_public(['Priya' => $now - 780, 'Neha' => $now - 3600, 'Raj' => $now - 7 * 86400,
                              'Arun' => $now - 7 * 86400 - 1, 'Old' => $now - 31 * 86400], $now);
check(count($boundary) === 4 && $boundary[0] === ['name' => 'Priya', 'minutes' => 13] &&
      in_array(['name' => 'Neha'], $boundary, true) &&
      in_array(['name' => 'Raj'], $boundary, true) &&
      $boundary[3] === ['name' => 'Arun'], 'One-hour and seven-day boundaries, oldest bookings last');
foreach (['Arun', 'Preeti', 'Manoj', 'Deepa', 'Samir', 'Sonal', 'Abhi', 'Harish'] as $name) {
    $add($name, 2 * 86400);
}
$sample = tg_recent_sample($db, $config, $now);
check(count($sample) === 8 && isset($sample['Priya'], $sample['Neha']) && !isset($sample['Raj']), 'Weekly sample caps at eight and retains recent bookings');

$buyers = tg_recent_public($sample, $now);
check(count(array_unique(array_column($buyers, 'name'))) === 4 &&
      count(array_column($buyers, 'minutes')) === 2, 'Four distinct names per visit, fresh bookings first');
