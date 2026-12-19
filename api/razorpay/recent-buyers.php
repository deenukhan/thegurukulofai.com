<?php
/**
 * First names of real recent buyers, for the "booked a seat this week" pop-up on
 * /ai-video-editing-webinar/ (Deenu, 19 Dec 2026).
 *
 * Paid masterclass seats only: no recordings bought later, no refunds, no test payments
 * under ₹500. Paid in the last 7 days ("week", shown as "past week"); with fewer than 5 of
 * those, the last 30 days ("month", shown as "recently"); with fewer than 3 even then, nothing.
 *
 * Only a first name ever leaves the server: never a surname, email, phone, city or time, and
 * at most 8 of them, shuffled, so the list gives away neither the number of sales nor their order.
 * Someone who asks to be left out goes in the private config: 'recent_buyers' => ['exclude' => ['a@b.in']].
 * The answer is kept in a private file (10 minutes, 1 minute when empty), so visitors never load the database.
 */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/store.php';

const TG_RECENT_CACHE_SECONDS = 600;
const TG_RECENT_MIN_WEEK = 5;
const TG_RECENT_MIN_MONTH = 3;
const TG_RECENT_MAX = 8;
const TG_RECENT_MIN_PAISE = 50000;
/** Titles skipped before the first name. */
const TG_RECENT_TITLES = ['dr', 'mr', 'mrs', 'ms', 'miss', 'md', 'mohd', 'sk', 'er', 'smt', 'shri', 'sri', 'shree', 'ca', 'adv', 'prof', 'ar', 'sir', 'mx'];
/** Words people type instead of a name. */
const TG_RECENT_NOT_NAMES = ['test', 'testing', 'demo', 'admin', 'user', 'name', 'abc', 'xyz', 'na', 'none', 'null', 'hello', 'hi', 'asdf', 'qwerty'];
/** Never shown, even inside a longer word. Only words no real name contains. */
const TG_RECENT_RUDE = ['fuck', 'shit', 'bitch', 'porn', 'cunt', 'chutiya', 'chod', 'bsdk'];
/** Never shown as the whole name, but fine inside one (Randeep, Dickson). */
const TG_RECENT_RUDE_WHOLE = ['sex', 'dick', 'gandu', 'randi', 'lund', 'harami', 'kutta', 'kutti', 'kamina', 'saala', 'sala'];

/** "priya sharma" → "Priya". Null for anything that isn't a plain first name. */
function tg_recent_first_name(string $full): ?string
{
    $full = trim(preg_replace('/\s+/u', ' ', $full) ?? '');
    if ($full === '') {
        return null;
    }
    // A title is not a name: "Dr Priya Shah" shows Priya.
    $words = explode(' ', $full);
    while (count($words) > 1 && in_array(rtrim(mb_strtolower($words[0]), '.'), TG_RECENT_TITLES, true)) {
        array_shift($words);
    }
    $first = $words[0];
    // Letters only (any script), with an inner apostrophe or hyphen; 2 to 20 characters.
    if (!preg_match("/^\\p{L}[\\p{L}\\p{M}'’-]{1,19}$/u", $first) || preg_match("/['’-]$/u", $first)) {
        return null;
    }
    // Initials ("A.") fail above; a lone letter twice ("Aa") or anything that reads as a test is dropped.
    $low = mb_strtolower($first);
    if (in_array($low, TG_RECENT_TITLES, true) || in_array($low, TG_RECENT_NOT_NAMES, true) || in_array($low, TG_RECENT_RUDE_WHOLE, true)) {
        return null;
    }
    foreach (TG_RECENT_RUDE as $bad) {
        if (str_contains($low, $bad)) {
            return null;
        }
    }
    return mb_convert_case(mb_strtolower($first), MB_CASE_TITLE, 'UTF-8');
}

/**
 * Every usable name in the rows: one per buyer, cleaned, skipping anyone on the exclude list.
 * Not cut or shuffled here: tg_recent_pick counts them first, then trims.
 *
 * @param array<int, array{contact_id: int|string, name: string, email?: string}> $rows
 * @param string[] $exclude lower-case emails of people who asked to be left out
 * @return string[]
 */
function tg_recent_names(array $rows, array $exclude = []): array
{
    $seen = [];
    $names = [];
    foreach ($rows as $r) {
        $id = (int) $r['contact_id'];
        if (isset($seen[$id])) {
            continue;
        }
        $seen[$id] = true;
        if (in_array(strtolower(trim((string) ($r['email'] ?? ''))), $exclude, true)) {
            continue;
        }
        $name = tg_recent_first_name((string) $r['name']);
        if ($name !== null) {
            $names[] = $name;
        }
    }
    return $names;
}

/** The emails in the private config's recent_buyers.exclude, lower case. */
function tg_recent_exclude(array $config): array
{
    $list = $config['recent_buyers']['exclude'] ?? [];
    return is_array($list) ? array_values(array_filter(array_map(fn ($e) => strtolower(trim((string) $e)), $list))) : [];
}

/**
 * The answer for the page: week if enough people paid this week, else month, else none.
 *
 * @param string[] $week names paid in the last 7 days
 * @param string[] $month names paid in the last 30 days
 */
function tg_recent_pick(array $week, array $month): array
{
    $out = fn (string $period, array $names) => ['period' => $period, 'names' => array_slice(tg_recent_shuffle($names), 0, TG_RECENT_MAX)];
    if (count($week) >= TG_RECENT_MIN_WEEK) {
        return $out('week', $week);
    }
    if (count($month) >= TG_RECENT_MIN_MONTH) {
        return $out('month', $month);
    }
    return ['period' => '', 'names' => []];
}

/** A copy in random order. */
function tg_recent_shuffle(array $names): array
{
    for ($i = count($names) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$names[$i], $names[$j]] = [$names[$j], $names[$i]];
    }
    return $names;
}

/** Paid seats since $since (IST "Y-m-d H:i:s"), newest first. */
function tg_recent_rows(PDO $pdo, array $config, string $since): array
{
    $q = $pdo->prepare("SELECT b.contact_id, c.name, c.email FROM bookings b JOIN contacts c ON c.id = b.contact_id
        WHERE b.product = ? AND b.status = 'paid' AND b.paid_at >= ? AND b.refunded_paise = 0
          AND b.amount_paise >= ? ORDER BY b.paid_at DESC LIMIT 300");
    $q->execute([(string) $config['product'], $since, TG_RECENT_MIN_PAISE]);
    return $q->fetchAll();
}

/** Sends the answer with a short public cache, so a busy page asks the server rarely. */
function tg_recent_send(array $body, int $maxAge): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=' . $maxAge);
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit(0);
}

if (!defined('TG_RECENT_NO_RUN')) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        rp_json(405, ['ok' => false]);
    }
    $config = rp_config();
    $cache = dirname((string) $config['sent_dir']) . '/razorpay-recent-buyers.json';
    $now = rp_now($config);

    $saved = is_file($cache) ? json_decode((string) @file_get_contents($cache), true) : null;
    if (is_array($saved) && is_array($saved['body'] ?? null) && ($now - (int) ($saved['at'] ?? 0)) < (int) ($saved['ttl'] ?? 0)) {
        tg_recent_send($saved['body'], $saved['body']['names'] ? 300 : 60);
    }

    // An empty answer (database down, or too few buyers) is kept for a minute too, so a busy
    // page never makes every visitor wait on the database.
    $body = ['period' => '', 'names' => []];
    $pdo = tg_db($config);
    if ($pdo !== null) {
        try {
            $exclude = tg_recent_exclude($config);
            $month = tg_recent_names(tg_recent_rows($pdo, $config, tg_ist($now - 30 * 86400)), $exclude);
            $week = tg_recent_names(tg_recent_rows($pdo, $config, tg_ist($now - 7 * 86400)), $exclude);
            $body = tg_recent_pick($week, $month);
        } catch (Throwable $e) {
            error_log('recent buyers: ' . $e->getMessage());
        }
    }
    $ttl = $body['names'] ? TG_RECENT_CACHE_SECONDS : 60;
    @file_put_contents($cache, json_encode(['at' => $now, 'ttl' => $ttl, 'body' => $body], JSON_UNESCAPED_UNICODE), LOCK_EX);
    tg_recent_send($body, $body['names'] ? 300 : 60);
}
