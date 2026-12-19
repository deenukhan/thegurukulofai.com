<?php
/**
 * Registration pop-up for /ai-video-editing-webinar/. The private cache holds a
 * sample of paid seats. Only first names and a match to the upcoming class go public.
 * Opt-outs go in the private config under recent_buyers.exclude (email addresses).
 */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/store.php';

const TG_RECENT_CACHE_SECONDS = 120;
const TG_RECENT_SLOTS = 4;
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
    $q = $pdo->prepare("SELECT b.contact_id, c.name, c.email, b.paid_at, b.session_at
        FROM bookings b JOIN contacts c ON c.id = b.contact_id
        WHERE b.product = ? AND b.status = 'paid' AND b.paid_at BETWEEN ? AND ?
          AND b.refunded_paise = 0 AND b.amount_paise >= ? ORDER BY b.paid_at DESC LIMIT 300");
    $q->execute([(string) $config['product'], tg_ist($now - 30 * 86400), tg_ist($now), TG_RECENT_MIN_PAISE]);

    $exclude = tg_recent_exclude($config);
    $session = rp_next_session($now)->format('Y-m-d H:i:s');
    $since = tg_ist($now - 7 * 86400);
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
            // The stored dates and the checkout schedule both use IST.
            $month[$name] = $r['session_at'] === $session ? 'upcoming'
                : ($r['paid_at'] >= $since ? 'week' : 'month');
        }
    }

    if (count($month) < TG_RECENT_MIN_MONTH) {
        return [];
    }
    // Use the wider pool only if the upcoming session and last week cannot fill all slots.
    $week = array_filter($month, fn ($group) => $group !== 'month');
    $pool = count($week) >= TG_RECENT_SLOTS ? $week : $month;
    return array_slice(tg_recent_order($pool), 0, TG_RECENT_MAX, true);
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

/** Randomize within each group, prioritizing verified bookings for the advertised Sunday. */
function tg_recent_order(array $sample): array
{
    $ordered = [];
    foreach (['upcoming', 'week', 'month'] as $group) {
        foreach (tg_recent_shuffle(array_keys($sample, $group, true)) as $name) {
            $ordered[$name] = $group;
        }
    }
    return $ordered;
}

function tg_recent_public(array $sample): array
{
    $buyers = [];
    foreach (array_slice(tg_recent_order($sample), 0, TG_RECENT_SLOTS, true) as $name => $group) {
        $buyers[] = ['name' => $name, 'upcoming' => $group === 'upcoming'];
    }
    return count($buyers) >= TG_RECENT_MIN_MONTH ? $buyers : [];
}

if (!defined('TG_RECENT_NO_RUN')) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        rp_json(405, ['ok' => false]);
    }
    $config = rp_config();
    $cache = dirname((string) $config['sent_dir']) . '/razorpay-recent-buyers.json';
    $now = rp_now($config);
    // Expire the previous week's cache immediately at the Sunday booking cutoff.
    $session = rp_next_session($now)->getTimestamp();
    $saved = is_file($cache) ? json_decode((string) @file_get_contents($cache), true) : null;
    $sample = ($saved['session'] ?? null) === $session ? ($saved['sample'] ?? null) : null;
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
        @file_put_contents($cache, json_encode(['at' => $now, 'session' => $session, 'sample' => $sample], JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
    header('X-Content-Type-Options: nosniff');
    rp_json(200, ['buyers' => tg_recent_public($sample)]);
}
