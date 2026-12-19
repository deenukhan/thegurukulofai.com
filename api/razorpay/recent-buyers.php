<?php
/**
 * Registration pop-up for /ai-video-editing-webinar/. The private cache holds a
 * sample of paid seats. Only first names and relative ages go public.
 * Opt-outs go in the private config under recent_buyers.exclude (email addresses).
 */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/store.php';

const TG_RECENT_CACHE_SECONDS = 120;
const TG_RECENT_MAX_MINUTES = 120;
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

/** Newest paid seat per buyer and displayed first name. Rows are newest first. */
function tg_recent_sample(PDO $pdo, array $config, int $now): array
{
    $q = $pdo->prepare("SELECT b.contact_id, c.name, c.email, b.paid_at
        FROM bookings b JOIN contacts c ON c.id = b.contact_id
        WHERE b.product = ? AND b.status = 'paid' AND b.paid_at BETWEEN ? AND ?
          AND b.refunded_paise = 0 AND b.amount_paise >= ? ORDER BY b.paid_at DESC LIMIT 300");
    $q->execute([(string) $config['product'], tg_ist($now - 30 * 86400), tg_ist($now), TG_RECENT_MIN_PAISE]);

    $exclude = tg_recent_exclude($config);
    $ist = new DateTimeZone('Asia/Kolkata');
    $seen = [];
    $month = [];
    foreach ($q as $r) {
        $id = (int) $r['contact_id'];
        if (isset($seen[$id]) || in_array(strtolower(trim((string) $r['email'])), $exclude, true)) {
            continue;
        }
        $seen[$id] = true;
        $name = tg_recent_first_name((string) $r['name']);
        if ($name !== null && !isset($month[$name])) {
            $month[$name] = (new DateTimeImmutable($r['paid_at'], $ist))->getTimestamp();
        }
    }

    if (count($month) < TG_RECENT_MIN_MONTH) {
        return [];
    }
    $week = array_filter($month, fn ($paid) => $paid >= $now - 7 * 86400);
    $pool = count($week) >= TG_RECENT_MIN_WEEK ? $week : $month;
    if (count($pool) <= TG_RECENT_MAX) {
        return $pool;
    }

    // Keep recent seats in the sample even when there are many older bookings.
    $recent = array_filter($pool, fn ($paid) => $paid >= $now - TG_RECENT_MAX_MINUTES * 60);
    $older = array_diff_key($pool, $recent);
    $names = array_merge(tg_recent_shuffle(array_keys($recent)), tg_recent_shuffle(array_keys($older)));
    return array_intersect_key($pool, array_flip(array_slice($names, 0, TG_RECENT_MAX)));
}

/** The emails in the private config's recent_buyers.exclude, lower case. */
function tg_recent_exclude(array $config): array
{
    $list = $config['recent_buyers']['exclude'] ?? [];
    return is_array($list) ? array_values(array_filter(array_map(fn ($e) => strtolower(trim((string) $e)), $list))) : [];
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

/** Recalculate ages on every request, including cache hits. Never send payment timestamps. */
function tg_recent_public(array $sample, int $now): array
{
    $recent = [];
    $older = [];
    foreach ($sample as $name => $paid) {
        $age = $now - $paid;
        if ($age < 0 || $age > 30 * 86400) {
            continue;
        }
        if ($age <= TG_RECENT_MAX_MINUTES * 60) {
            $recent[] = ['name' => $name, 'minutes' => intdiv($age, 60)];
        } else {
            // Older bookings only expose whole hours or days.
            $older[] = $age < 86400
                ? ['name' => $name, 'hours' => intdiv($age, 3600)]
                : ['name' => $name, 'days' => intdiv($age, 86400)];
        }
    }
    return count($recent) + count($older) >= TG_RECENT_MIN_MONTH
        ? array_merge(tg_recent_shuffle($recent), tg_recent_shuffle($older)) : [];
}

if (!defined('TG_RECENT_NO_RUN')) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        rp_json(405, ['ok' => false]);
    }
    $config = rp_config();
    $cache = dirname((string) $config['sent_dir']) . '/razorpay-recent-buyers.json';
    $now = rp_now($config);
    $saved = is_file($cache) ? json_decode((string) @file_get_contents($cache), true) : null;
    $sample = $saved['sample'] ?? null;
    if (!is_array($sample) || $now - (int) ($saved['at'] ?? 0) >= TG_RECENT_CACHE_SECONDS) {
        $sample = [];
        $pdo = tg_db($config);
        if ($pdo !== null) {
            try {
                $sample = tg_recent_sample($pdo, $config, $now);
            } catch (Throwable $e) {
                error_log('recent buyers: ' . $e->getMessage());
            }
        }
        @file_put_contents($cache, json_encode(['at' => $now, 'sample' => $sample], JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
    header('X-Content-Type-Options: nosniff');
    rp_json(200, ['buyers' => tg_recent_public($sample, $now)]);
}
