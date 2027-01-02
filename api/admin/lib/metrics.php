<?php
/**
 * Numbers more than one page needs, worked out the same way everywhere.
 * A paid seat is a booking with status "paid"; money is in paise.
 *
 * Recordings bought later on the Razorpay Payment Page (recording_sales.php) are rows of
 * their own product: their money counts everywhere revenue does, but they are never a seat.
 */

/** The two products money is counted for: the masterclass, and its recording bought later. For `product IN (?, ?)`. */
function m_products(array $d): array
{
    return [$d['product'], tg_recording_product($d['config'])];
}

/** SQL: the row is a seat, not a recording bought later. */
function m_seat_sql(string $p = ''): string
{
    return "({$p}product NOT LIKE '" . TG_RECORDING_PREFIX . "%')";
}

/** True for a recording bought later (the PHP twin of NOT m_seat_sql). */
function m_is_later(array $b): bool
{
    return str_starts_with((string) ($b['product'] ?? ''), TG_RECORDING_PREFIX);
}

/** "2 recordings later" for a note, or '' when there are none. */
function m_later_text(int $n): string
{
    return $n > 0 ? $n . ' recording' . ($n === 1 ? '' : 's') . ' later' : '';
}


/**
 * Sales inside the period: seats, add-ons, coupons, gross, known fees and refunds. payments
 * counts every payment, later the recordings bought later (with their gross), and upgraded
 * the seats of the period that got their recording that way (they are in addons too).
 */
function m_sales(array $d): array
{
    [$cond, $args] = in_range($d['range'], 'paid_at');
    $seat = m_seat_sql();
    $r = row($d['pdo'], "SELECT COALESCE(SUM({$seat}), 0) AS seats, COALESCE(SUM({$seat} AND addon = 1), 0) AS addons, COALESCE(SUM(coupon), 0) AS coupons,
            COALESCE(SUM(amount_paise), 0) AS gross, COALESCE(SUM(fee_paise), 0) AS fees,
            COALESCE(SUM(fee_paise IS NOT NULL), 0) AS fee_known, COALESCE(SUM(refunded_paise), 0) AS refunded,
            COUNT(*) AS payments, COALESCE(SUM(NOT {$seat}), 0) AS later, COALESCE(SUM(CASE WHEN {$seat} THEN 0 ELSE amount_paise END), 0) AS later_gross,
            COALESCE(SUM({$seat} AND addon = 1 AND EXISTS (SELECT 1 FROM bookings l WHERE l.for_booking_id = bookings.id)), 0) AS upgraded
        FROM bookings WHERE product IN (?, ?) AND status = 'paid' AND {$cond}", array_merge(m_products($d), $args));
    return array_map('intval', $r);
}

/**
 * Sales in the period just before the chosen one (admin_range_before), for the trend
 * chips. Null for "today" (a part day against a whole one misleads) and "all time".
 */
function m_sales_before(array $d): ?array
{
    $before = admin_range_before($d['range']);
    if ($before === null) {
        return null;
    }
    $from = new DateTimeImmutable($before[0], ist());
    $to = (new DateTimeImmutable($before[1], ist()))->modify('+1 day');
    $seat = m_seat_sql();
    $r = row($d['pdo'], "SELECT COALESCE(SUM({$seat}), 0) AS seats, COALESCE(SUM({$seat} AND addon = 1), 0) AS addons, COALESCE(SUM(amount_paise), 0) AS gross
        FROM bookings WHERE product IN (?, ?) AND status = 'paid' AND paid_at >= ? AND paid_at < ?",
        [...m_products($d), $from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')]);
    return array_map('intval', $r);
}

/** A trend chip: [text, good|bad|flat, caption] comparing now with before, or null with nothing to compare. */
function m_trend(int $now, int $before, string $caption): ?array
{
    if ($before <= 0) {
        return $now > 0 ? ['New', 'good', $caption] : null;
    }
    $change = (int) round(($now - $before) / $before * 100);
    return [($change > 0 ? '+' : '') . $change . '%', $change > 0 ? 'good' : ($change < 0 ? 'bad' : 'flat'), $caption];
}

/** The days a chart covers: the period (picked dates exactly), the last 14 days for "today", or since the first sale. Up to 180. */
function m_chart_days(array $d): array
{
    $today = (new DateTimeImmutable('@' . $d['now']))->setTimezone(ist())->setTime(0, 0);
    $days = $d['range']['days'];
    if ($d['range']['custom']) {
        $end = new DateTimeImmutable($d['range']['until'], ist());
        $days = min(180, $days);
        return [$end->modify('-' . ($days - 1) . ' days'), $days];
    }
    if ($days === null) {
        $first = value($d['pdo'], "SELECT MIN(DATE(paid_at)) FROM bookings WHERE product = ? AND status = 'paid'", [$d['product']]);
        $start = $first ? new DateTimeImmutable($first, ist()) : $today->modify('-13 days');
        $days = min(180, (int) $start->diff($today)->days + 1);
    } elseif ($days < 7) {
        $days = 14;
    }
    return [$today->modify('-' . ($days - 1) . ' days'), $days];
}

/** L1 revenue per day as chart points. $l2 adds some L2 payments (m_lab_tagged) to their days. */
function m_daily_revenue(array $d, string $where = '1 = 1', array $l2 = []): array
{
    [$start, $days] = m_chart_days($d);
    $byDay = [];
    foreach (rows($d['pdo'], "SELECT DATE(paid_at) AS day, SUM(" . m_seat_sql() . ") AS seats, SUM(NOT " . m_seat_sql() . ") AS later, SUM(amount_paise) AS gross
        FROM " . m_credited_bookings() . " b WHERE product IN (?, ?) AND status = 'paid' AND paid_at >= ? AND {$where} GROUP BY DATE(paid_at)",
        [...m_products($d), $start->format('Y-m-d 00:00:00')]) as $r) {
        $byDay[$r['day']] = $r;
    }
    $points = [];
    for ($i = 0; $i < $days; $i++) {
        $day = $start->modify('+' . $i . ' days');
        $r = $byDay[$day->format('Y-m-d')] ?? ['seats' => 0, 'later' => 0, 'gross' => 0];
        $lab = array_sum(array_map(static fn(array $s): int => str_starts_with((string) $s['paid_at'], $day->format('Y-m-d')) ? (int) $s['amount_paise'] : 0, $l2));
        $points[] = [
            'label' => $day->format('j M'),
            'value' => (int) $r['gross'] + $lab,
            'tip'   => $day->format('D j M') . ': ' . money((int) $r['gross'] + $lab) . ' · ' . (int) $r['seats'] . ' seat' . ((int) $r['seats'] === 1 ? '' : 's')
                . ((int) $r['later'] > 0 ? ' + ' . m_later_text((int) $r['later']) : '') . ($lab > 0 ? ' · L2 ' . money($lab) : ''),
        ];
    }
    return $points;
}

/** Axis text for money: ₹0, ₹5K, ₹1.5L. */
function m_axis_money(float $paise): string
{
    $rupees = $paise / 100;
    return match (true) {
        $rupees >= 100000 => '₹' . rtrim(rtrim(number_format($rupees / 100000, 1), '0'), '.') . 'L',
        $rupees >= 1000   => '₹' . rtrim(rtrim(number_format($rupees / 1000, 1), '0'), '.') . 'K',
        default           => '₹' . round($rupees),
    };
}

/** The funnel inside the period: visits, pop-ups, forms, payment windows, paid, and l2: people who paid for the Edit Desk Lab. */
function m_funnel(array $d): array
{
    [$condE, $argsE] = in_range($d['range'], 'day');
    $events = rows($d['pdo'], "SELECT name, SUM(hits) AS n FROM events WHERE {$condE} GROUP BY name", $argsE);
    $hits = array_column($events, 'n', 'name');
    [$cond, $args] = in_range($d['range'], 'created_at');
    $b = row($d['pdo'], "SELECT COUNT(*) AS forms, COALESCE(SUM(order_id IS NOT NULL), 0) AS orders, COALESCE(SUM(status = 'paid'), 0) AS paid
        FROM bookings WHERE product = ? AND {$cond}", array_merge([$d['product']], $args));
    return [
        'visits' => (int) ($hits['view'] ?? 0),
        'popups' => (int) ($hits['popup'] ?? 0),
        'forms'  => (int) ($b['forms'] ?? 0),
        'orders' => (int) ($b['orders'] ?? 0),
        'paid'   => (int) ($b['paid'] ?? 0),
        'l2'     => m_lab_count(m_lab_in_range($d)),
        'since'  => value($d['pdo'], 'SELECT MIN(day) FROM events') ?: null,
    ];
}

/** The next session: when it is, when sales close and how many seats are booked. */
function m_next_session(array $d): array
{
    $next = rp_next_session($d['now']);
    $at = $next->format('Y-m-d H:i:s');
    $r = row($d['pdo'], "SELECT COUNT(*) AS seats, COALESCE(SUM(addon), 0) AS addons, COALESCE(SUM(amount_paise), 0) AS gross
        FROM bookings WHERE product = ? AND status = 'paid' AND session_at = ?", [$d['product'], $at]);
    return [
        'at'       => $at,
        'unix'     => $next->getTimestamp(),
        'close'    => $next->getTimestamp() - 15 * 60,
        'seats'    => (int) $r['seats'],
        'addons'   => (int) $r['addons'],
        'gross'    => (int) $r['gross'],
        'zoom_set' => tg_zoom_url($d['config']) !== null,
    ];
}

/** How a booking reads to a person. A checkout still open under 45 minutes isn't abandoned yet. */
function m_status_pill(array $b, int $now): string
{
    return match ($b['status']) {
        'paid'         => ui_pill('Paid', 'good'),
        'failed'       => ui_pill('Payment failed', 'bad'),
        'order_failed' => ui_pill('Order error', 'bad'),
        default        => (new DateTimeImmutable($b['created_at'], ist()))->getTimestamp() > $now - 45 * 60
            ? ui_pill('Checking out', 'info') : ui_pill('Not paid', 'warn'),
    };
}

/** A link tag for people: "chhotu_trial" becomes "Chhotu trial". */
function m_tag_name(string $tag): string
{
    $tag = trim(str_replace(['_', '-'], ' ', $tag));
    return $tag === '' ? '' : mb_strtoupper(mb_substr($tag, 0, 1)) . mb_substr($tag, 1);
}

/** Where an organic link sits, from its utm_campaign: "Reel DM", "Bio link", "Community". */
function m_place(string $campaign): string
{
    return match ($campaign) {
        'reel_dm' => 'Reel DM',
        'bio'     => 'Bio link',
        'members' => 'Community',
        ''        => 'Link',
        default   => m_tag_name($campaign),
    };
}

/**
 * SQL: the link is one of Deenu's own (organic): tagged with a campaign or content, and not
 * a Meta ad. Older links said utm_medium=social, or had no utm_medium, so the medium is not
 * required (1 Dec 2026). $p is a table alias with its dot, such as 'b.', or ''.
 */
function m_organic_sql(string $p = ''): string
{
    return "(COALESCE({$p}utm_campaign, '') NOT REGEXP '^[0-9]{6,}$'"
        . " AND (COALESCE({$p}utm_campaign, '') <> '' OR COALESCE({$p}utm_content, '') <> '')"
        . " AND NOT " . m_followup_sql($p) . ")";
}

/**
 * SQL: a follow-up link (the WhatsApp video funnel and coupon, a broadcast, an email). It
 * brings back someone who already came, so it is never where a sale came from (Deenu,
 * 11 Dec 2026): the sale goes to that person's first source instead (m_credited_bookings).
 * Medium funnel, broadcast, whatsapp or email, or a source whatsapp, wa, wa_…, whatsapp… or
 * email, in any case. Tag hand-typed WhatsApp and email links this way (CLAUDE.md).
 */
function m_followup_sql(string $p = ''): string
{
    $m = "LOWER(TRIM(COALESCE({$p}utm_medium, '')))";
    $s = "LOWER(TRIM(COALESCE({$p}utm_source, '')))";
    return "({$m} IN ('funnel', 'broadcast', 'whatsapp', 'email') OR {$s} IN ('whatsapp', 'wa', 'email')"
        . " OR {$s} LIKE 'wa\\_%' OR {$s} LIKE 'whatsapp%')";
}

/**
 * SQL: a Meta ad link: Meta puts the campaign ID (all digits) in utm_campaign. A follow-up
 * link is never an ad, even with an all-digit campaign such as a date (QA, 11 Dec 2026).
 */
function m_ad_sql(string $p = ''): string
{
    return "(COALESCE({$p}utm_campaign, '') REGEXP '^[0-9]{6,}$' AND NOT " . m_followup_sql($p) . ")";
}

/** SQL: the link can be where someone came from: a Meta ad, or one of Deenu's own tagged links that is not a follow-up. */
function m_first_source_sql(string $p = ''): string
{
    return "(" . m_ad_sql($p) . " OR " . m_organic_sql($p) . ")";
}

/** How far back a sale looks for the person's first source. */
const M_CREDIT_DAYS = 30;

/**
 * SQL: bookings with each one credited to where the person came from ("first source wins",
 * Deenu, 11 Dec 2026), to use as `FROM <this> b` wherever sales are split into ads, organic
 * and no tag. A booking whose own link is an ad or one of Deenu's tagged links keeps it. One
 * with a follow-up link (WhatsApp, email) or no tag takes the tags of the same person's
 * earliest checkout in the M_CREDIT_DAYS before it that came from an ad or a tagged link;
 * if there is none it keeps its own. A recording bought later has no link of its own, so it
 * takes the tags of the person's earlier masterclass checkout the same way. utm_* are the credited tags, via_* the booking's own.
 */
function m_credited_bookings(): string
{
    $pick = [];
    foreach (['source', 'medium', 'campaign', 'content'] as $c) {
        $pick[] = "CASE WHEN f.id IS NULL THEN x.utm_{$c} ELSE f.utm_{$c} END AS utm_{$c}";
        $pick[] = "x.utm_{$c} AS via_{$c}";
    }
    // The earlier checkout's id is worked out as a column first, then joined on the primary key,
    // so both MariaDB and MySQL look it up once per booking (QA, 11 Dec 2026).
    return "(SELECT x.id, x.contact_id, x.product, x.status, x.created_at, x.paid_at, x.amount_paise, x.fee_paise, x.refunded_paise, x.addon, "
        . implode(', ', $pick)
        . " FROM (SELECT b.*, CASE WHEN " . m_first_source_sql('b.') . " THEN NULL ELSE (SELECT e.id FROM bookings e"
        . " WHERE e.contact_id = b.contact_id AND e.product = CASE WHEN " . m_seat_sql('b.') . " THEN b.product ELSE SUBSTRING(b.product, " . (strlen(TG_RECORDING_PREFIX) + 1) . ") END AND e.id <> b.id AND e.created_at <= b.created_at"
        . " AND e.created_at >= b.created_at - INTERVAL " . M_CREDIT_DAYS . " DAY AND " . m_first_source_sql('e.')
        . " ORDER BY e.created_at, e.id LIMIT 1) END AS src_id FROM bookings b) x LEFT JOIN bookings f ON f.id = x.src_id)";
}

/**
 * SQL: one row's key on the Reels page, "place|tag". The old bio link had no campaign
 * (utm_content=link_in_bio), so it joins the newer bio link's row ("bio|link_in_bio").
 */
function m_reel_key_sql(string $p = ''): string
{
    return "CONCAT(CASE WHEN COALESCE({$p}utm_campaign, '') = '' AND COALESCE({$p}utm_content, '') IN ('link_in_bio', 'bio') THEN 'bio'"
        . " ELSE COALESCE({$p}utm_campaign, '') END, '|', COALESCE({$p}utm_content, ''))";
}

/** True for one of Deenu's own tagged links (the PHP twin of m_organic_sql). */
function m_is_organic(array $b): bool
{
    return !m_is_ad($b) && !m_is_followup($b) && ((string) ($b['utm_campaign'] ?? '') !== '' || (string) ($b['utm_content'] ?? '') !== '');
}

/** True for a follow-up link (the PHP twin of m_followup_sql). */
function m_is_followup(array $b): bool
{
    $medium = strtolower(trim((string) ($b['utm_medium'] ?? '')));
    $source = strtolower(trim((string) ($b['utm_source'] ?? '')));
    return in_array($medium, ['funnel', 'broadcast', 'whatsapp', 'email'], true) || in_array($source, ['wa', 'email'], true)
        || str_starts_with($source, 'wa_') || str_starts_with($source, 'whatsapp');
}

/** True when a booking came from a Meta ad: Meta puts the campaign ID (all digits) in utm_campaign. */
function m_is_ad(array $b): bool
{
    return (bool) preg_match('/^[0-9]{6,}$/', (string) ($b['utm_campaign'] ?? '')) && !m_is_followup($b);
}

/**
 * Where a booking came from, as short text: "Meta ad …905730", "Reel DM: Chhotu trial",
 * "Bio link", "link_in_bio" for other tags, or "No tag".
 */
function m_source(array $b): string
{
    // A credited booking (m_credited_bookings) also names the link they paid through when it differs.
    if (array_key_exists('via_campaign', $b)) {
        $via = ['utm_source' => $b['via_source'] ?? '', 'utm_medium' => $b['via_medium'] ?? '', 'utm_campaign' => $b['via_campaign'] ?? '', 'utm_content' => $b['via_content'] ?? ''];
        unset($b['via_source'], $b['via_medium'], $b['via_campaign'], $b['via_content']);
        $own = m_source($b);
        $through = m_source($via);
        return $through === $own ? $own : $own . ' · paid via ' . ($through === 'No tag' ? 'an untagged link' : $through);
    }
    if (m_is_followup($b)) {
        $tag = (string) ($b['utm_campaign'] ?? '') !== '' ? (string) $b['utm_campaign'] : (string) ($b['utm_content'] ?? '');
        $from = strtolower(trim((string) ($b['utm_source'] ?? ''))) === 'email' || strtolower(trim((string) ($b['utm_medium'] ?? ''))) === 'email' ? 'Email' : 'WhatsApp';
        return $from . ($tag !== '' ? ': ' . m_tag_name($tag) : ' follow-up');
    }
    $campaign = (string) ($b['utm_campaign'] ?? '');
    $content = (string) ($b['utm_content'] ?? '');
    if (m_is_ad($b)) {
        return 'Meta ad' . ($content !== '' ? ' …' . substr($content, -6) : '');
    }
    if (m_is_organic($b)) {
        $place = $campaign === '' && in_array($content, ['link_in_bio', 'bio'], true) ? 'bio' : $campaign;
        return m_place($place) . ($content !== '' ? ': ' . m_tag_name($content) : '');
    }
    $parts = array_filter([$campaign, $content]);
    if ($parts) {
        return implode(' · ', $parts);
    }
    return ($b['utm_source'] ?? '') !== '' ? $b['utm_source'] : 'No tag';
}

/**
 * SQL that finds people by what was typed: part of a name or email, or a phone number however it
 * was written (+91 98110 00001, 098110-00001, 9811000001 or a part of it). Indian numbers are kept as 10
 * digits, so the +91 or a leading 0 is dropped before comparing. $extra adds more columns to look
 * in (a payment ID, a coupon code). Returns [sql, args].
 */
function m_find_sql(string $q, string $p = 'c.', array $extra = []): array
{
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $parts = ["{$p}name LIKE ?", "{$p}email LIKE ?"];
    $args = [$like, $like];
    $digits = preg_replace('/\D+/', '', $q);
    if (strlen($digits) >= 4 && strlen($digits) <= 16 && !preg_match('/[a-z@]/i', $q)) {
        // Try the digits as typed, and without a 00 / 91 / 0 in front, so "+91 98110" (a part, with the country
        // code) still finds it. Each try needs 4 digits or more, so "0091" or "9100" alone never matches everyone.
        $tries = [$digits];
        $d = str_starts_with($digits, '00') ? substr($digits, 2) : $digits;
        $tries[] = $d;
        if (str_starts_with($d, '91')) {
            $d = substr($d, 2);
            $tries[] = $d;
        }
        if (str_starts_with($d, '0')) {
            $tries[] = substr($d, 1);
        }
        foreach (array_unique(array_filter($tries, static fn($t) => strlen($t) >= 4)) as $t) {
            $parts[] = "{$p}phone LIKE ?";
            $args[] = '%' . $t . '%';
        }
    } else {
        $parts[] = "{$p}phone LIKE ?";
        $args[] = $like;
    }
    foreach ($extra as $col) {
        $parts[] = "{$col} LIKE ?";
        $args[] = $like;
    }
    return ['(' . implode(' OR ', $parts) . ')', $args];
}

/** A person's name linking to their page. */
function m_person(array $b): string
{
    $name = trim((string) ($b['name'] ?? '')) !== '' ? $b['name'] : $b['email'];
    return '<a class="person" href="' . h(admin_url(['view' => 'people', 'id' => $b['contact_id']])) . '">' . h($name) . '</a>';
}

/** A small WhatsApp chat link, or the plain number if it can't make one. */
function m_whatsapp(string $phone): string
{
    $link = wa_link($phone);
    if ($phone === '') {
        return '<span class="muted">—</span>';
    }
    return $link === null ? h($phone)
        : '<a class="wa" href="' . h($link) . '" target="_blank" rel="noopener noreferrer">' . icon('whatsapp') . h(phone_label($phone)) . '</a>';
}

/** A reminder email's state as a label. */
/** "Day-before reminder" with a small Email or WhatsApp tag, for any outbox row. */
function m_message_label(array $config, array $o): string
{
    if (($o['channel'] ?? 'email') === 'whatsapp') {
        // A template written on the dashboard is stored as c:<id>; the send log joins its name.
        $label = str_starts_with((string) $o['template'], 'c:') ? (string) ($o['custom_name'] ?? 'Your template')
            : ($o['template'] === 'text' ? 'Keyword reply' : (tg_wa_templates($config)[$o['template']]['label'] ?? $o['template']));
        return h($label) . ' ' . ui_pill('WhatsApp', 'good');
    }
    $label = tg_email_label((string) $o['template']);
    return h($label) . ' ' . ui_pill('Email', 'neutral');
}

/** Where a WhatsApp row with no booking came from, by its dedupe key, for the send log. */
function m_wa_origin(string $key): string
{
    return match (true) {
        str_starts_with($key, 'wa:inbox:')  => 'From the inbox',
        str_starts_with($key, 'wa:team:')   => 'Sale alert to your team',
        str_starts_with($key, 'wa:bctest:') => 'Broadcast test',
        str_starts_with($key, 'wa:bc')      => 'Broadcast',
        str_starts_with($key, 'wa:rtest:')  => 'Rule test',
        str_starts_with($key, 'wa:r')       => 'Automation rule',
        default                             => 'Test message',
    };
}

/** Status, plus WhatsApp's delivered and read ticks once Meta reports them. */
function m_message_status(array $o): string
{
    if (($o['status'] ?? '') === 'sent' && !empty($o['read_at'])) {
        return ui_pill('Read', 'good');
    }
    if (($o['status'] ?? '') === 'sent' && !empty($o['delivered_at'])) {
        return ui_pill('Delivered', 'good');
    }
    return m_outbox_pill((string) $o['status']);
}

function m_outbox_pill(string $status): string
{
    return match ($status) {
        'sent'      => ui_pill('Sent', 'good'),
        'queued'    => ui_pill('Waiting', 'info'),
        'sending'   => ui_pill('Sending', 'info'),
        'failed'    => ui_pill('Failed', 'bad'),
        'expired'   => ui_pill('Missed', 'bad'),
        'cancelled' => ui_pill('Stopped', 'neutral'),
        default     => ui_pill($status, 'neutral'),
    };
}

/**
 * Bookings and visits for one tag column (or one SQL expression over the tag columns),
 * merged by name (capitals don't matter), best sellers first, top 25 plus every other one that
 * brought money, so the money always adds up. $where narrows both tables (it may only name
 * the tag columns, which bookings and visit_sources share). Visits are counted from 29 Nov
 * 2026, so older bookings show 0 visits. gross is L1; l2_gross is the L2 money paid in the period
 * by people who first came from that tag.
 */
function m_by_tag(array $d, string $expr, string $where = '1 = 1'): array
{
    $pdo = $d['pdo'];
    [$cond, $args] = in_range($d['range'], 'created_at');
    [$condV, $argsV] = in_range($d['range'], 'day');
    $out = [];
    $blank = ['forms' => 0, 'paid' => 0, 'gross' => 0, 'l2_gross' => 0, 'views' => 0, 'popups' => 0];
    $seat = m_seat_sql();
    foreach (rows($pdo, "SELECT {$expr} AS name, COALESCE(SUM({$seat}), 0) AS forms, COALESCE(SUM({$seat} AND status = 'paid'), 0) AS paid,
            COALESCE(SUM(CASE WHEN status = 'paid' THEN amount_paise ELSE 0 END), 0) AS gross
        FROM " . m_credited_bookings() . " b WHERE product IN (?, ?) AND {$cond} AND {$where} GROUP BY 1", array_merge(m_products($d), $args)) as $r) {
        $out[mb_strtolower((string) $r['name'])] = ['name' => (string) $r['name'], 'forms' => (int) $r['forms'], 'paid' => (int) $r['paid'], 'gross' => (int) $r['gross']] + $blank;
    }
    try {
        $visits = rows($pdo, "SELECT {$expr} AS name, COALESCE(SUM(CASE WHEN name = 'view' THEN hits ELSE 0 END), 0) AS views,
                COALESCE(SUM(CASE WHEN name = 'popup' THEN hits ELSE 0 END), 0) AS popups
            FROM visit_sources WHERE {$condV} AND {$where} GROUP BY 1", $argsV);
    } catch (Throwable $e) {
        $visits = []; // table not made yet
    }
    foreach ($visits as $r) {
        $k = mb_strtolower((string) $r['name']);
        $out[$k] ??= ['name' => (string) $r['name']] + $blank;
        $out[$k]['views'] = (int) $r['views'];
        $out[$k]['popups'] = (int) $r['popups'];
    }
    foreach (m_lab_tagged($d, $expr, $where) as $s) {
        $k = mb_strtolower($s['name']);
        $out[$k] ??= ['name' => $s['name']] + $blank;
        $out[$k]['l2_gross'] += (int) $s['amount_paise'];
    }
    uasort($out, static fn($a, $b) => [$b['paid'], $b['l2_gross'], $b['views'], $b['forms']] <=> [$a['paid'], $a['l2_gross'], $a['views'], $a['forms']]);
    $out = array_values($out);
    return array_merge(array_slice($out, 0, 25), array_filter(array_slice($out, 25), static fn(array $r): bool => $r['gross'] + $r['l2_gross'] > 0));
}


/** The first day ad spend is read from Meta for "All time" (the masterclass ads began then). */
const M_ADS_SINCE = '2026-11-08';

/**
 * Money in and out per IST day, from $start to $end (Y-m-d, both counted): seats, gross,
 * later (recordings bought later, in gross but not a seat), L2 (The Edit Desk Lab: l2_n payments, and its
 * share of gross, fees and refunds in l2_gross, l2_fees and l2_refunded), running costs such as Zoom (cost, with
 * cost_l1 and cost_l2 the parts for one offer only; lib/money.php), Razorpay fees (with how many are still unknown), refunds, WhatsApp (our estimate) and
 * ad spend from Meta. Returns days (Y-m-d => numbers, oldest first), ads ('ok', 'off'
 * when Meta isn't connected, 'error'), ads_error and ads_at. Refunds count on the day of
 * the sale they belong to; ad spend is the whole ad account, as Meta bills it, before GST.
 */
function m_money_days(array $d, string $start, string $end, bool $withAds = true): array
{
    $from = new DateTimeImmutable($start, ist());
    $to = (new DateTimeImmutable($end, ist()))->modify('+1 day');
    $blank = ['seats' => 0, 'later' => 0, 'gross' => 0, 'fees' => 0, 'fee_missing' => 0, 'refunded' => 0, 'wa' => 0, 'ads' => 0, 'ads_seats' => 0, 'ads_gross' => 0,
        'l2_n' => 0, 'l2_gross' => 0, 'l2_fees' => 0, 'l2_refunded' => 0, 'l2_ads_gross' => 0, 'cost' => 0, 'cost_l1' => 0, 'cost_l2' => 0];
    $days = [];
    for ($day = $from; $day < $to; $day = $day->modify('+1 day')) {
        $days[$day->format('Y-m-d')] = $blank;
    }
    $window = [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')];
    // A sale from an ad: Meta puts the campaign ID (all digits) in utm_campaign. Sales are credited to the person's first
    // source (m_credited_bookings), so an ad buyer won back by WhatsApp still counts. ads_seats and ads_gross feed the return on ad spend.
    $isAd = m_ad_sql();
    $seat = m_seat_sql();

    foreach (rows($d['pdo'], "SELECT DATE(paid_at) AS day, COALESCE(SUM({$seat}), 0) AS seats, COALESCE(SUM(NOT {$seat}), 0) AS later, COALESCE(SUM(amount_paise), 0) AS gross,
            COALESCE(SUM(fee_paise), 0) AS fees, COALESCE(SUM(fee_paise IS NULL), 0) AS fee_missing, COALESCE(SUM(refunded_paise), 0) AS refunded,
            COALESCE(SUM({$isAd} AND {$seat}), 0) AS ads_seats, COALESCE(SUM(CASE WHEN {$isAd} THEN amount_paise ELSE 0 END), 0) AS ads_gross
        FROM " . m_credited_bookings() . " b WHERE product IN (?, ?) AND status = 'paid' AND paid_at >= ? AND paid_at < ? GROUP BY DATE(paid_at)",
        array_merge(m_products($d), $window)) as $r) {
        if (isset($days[$r['day']])) {
            foreach (['seats', 'later', 'gross', 'fees', 'fee_missing', 'refunded', 'ads_seats', 'ads_gross'] as $k) {
                $days[$r['day']][$k] = (int) $r[$k];
            }
        }
    }

    // L2, The Edit Desk Lab: its money joins the totals, and is kept apart too.
    foreach (m_lab_days($d['config'], ...$window) as $day => $r) {
        if (isset($days[$day])) {
            foreach (['gross', 'fees', 'refunded'] as $k) {
                $days[$day][$k] += $r[$k];
                $days[$day]['l2_' . $k] = $r[$k];
            }
            $days[$day]['fee_missing'] += $r['fee_missing'];
            $days[$day]['l2_n'] = $r['n'];
        }
    }

    // The part of it from people an ad brought to the masterclass, after refunds, for the ad return with L2.
    foreach (m_lab_sales($d) as $s) {
        $day = substr((string) $s['paid_at'], 0, 10);
        if ($s['src'] === 'ads' && isset($days[$day])) {
            $days[$day]['l2_ads_gross'] += (int) $s['amount_paise'] - (int) $s['refunded_paise'];
        }
    }

    // Running costs (Zoom and others), a monthly one spread over its month.
    $costs = m_costs($d['config']);
    foreach ($costs as $c) {
        foreach ($days as $day => $_) {
            $paise = m_cost_on($c, $day);
            $days[$day]['cost'] += $paise;
            if ($c['offer'] !== 'both') {
                $days[$day]['cost_' . $c['offer']] += $paise;
            }
        }
    }

    // WhatsApp: billable templates Meta accepted, at our rates (the WhatsApp Overview counts the same way).
    foreach (rows($d['pdo'], "SELECT DATE(created_at) AS day, UPPER(COALESCE(category, 'MARKETING')) AS cat, COUNT(*) AS n FROM wa_messages
        WHERE direction = 'out' AND billable = 1 AND status <> 'failed' AND created_at >= ? AND created_at < ? GROUP BY DATE(created_at), cat", $window) as $r) {
        if (isset($days[$r['day']])) {
            $days[$r['day']]['wa'] += (int) $r['n'] * tg_wa_rate((string) $r['cat']);
        }
    }

    $ads = 'off';
    $error = '';
    $at = null;
    if ($withAds && admin_meta_ads_ready($d['config'])) {
        $meta = admin_meta_spend_daily($d['config'], $start, $end);
        $at = (int) ($meta['at'] ?? 0);
        if (!empty($meta['ok'])) {
            $ads = 'ok';
            foreach ($meta['days'] as $day => $paise) {
                if (isset($days[$day])) {
                    $days[$day]['ads'] = (int) $paise;
                }
            }
        } else {
            $ads = 'error';
            $error = (string) ($meta['error'] ?? 'Meta did not answer.');
        }
    }
    return ['days' => $days, 'costs' => $costs, 'ads' => $ads, 'ads_error' => $error, 'ads_at' => $at];
}

/**
 * The sums of m_money_days between two days (both counted), with costs and profit.
 * ads is null when spend isn't known (not connected, or Meta didn't answer), and then
 * profit leaves ad spend out (profit_full says whether it is the full picture).
 */
function m_money_sum(array $money, string $start, string $end): array
{
    $t = array_fill_keys(['seats', 'later', 'gross', 'fees', 'fee_missing', 'refunded', 'wa', 'ads', 'ads_seats', 'ads_gross',
        'l2_n', 'l2_gross', 'l2_fees', 'l2_refunded', 'l2_ads_gross', 'cost', 'cost_l1', 'cost_l2'], 0);
    foreach ($money['days'] as $day => $n) {
        if ($day >= $start && $day <= $end) {
            foreach ($t as $k => $_) {
                $t[$k] += $n[$k];
            }
        }
    }
    $known = $money['ads'] === 'ok';
    $t['ads'] = $known ? $t['ads'] : null;
    $t['costs'] = $t['fees'] + $t['refunded'] + $t['wa'] + $t['cost'] + (int) $t['ads'];
    $t['profit'] = $t['gross'] - $t['costs'];
    $t['profit_full'] = $known;
    // Each cost by name, biggest first, for "Where the money went".
    $t['cost_names'] = [];
    foreach ($money['costs'] as $c) {
        $paise = m_cost_between($c, $start, $end);
        if ($paise > 0) {
            $t['cost_names'][$c['label']] = ($t['cost_names'][$c['label']] ?? 0) + $paise;
        }
    }
    arsort($t['cost_names']);
    return $t;
}

/**
 * Where the profit came from, between two days (both counted): ads (Meta's campaign tag), organic
 * (Deenu's own tagged links: reel DMs, bio) and none (no tag: typed address, old or plain links,
 * and ad buyers whose tags Instagram's browser dropped). Each has seats, gross (L1), l2_gross (L2,
 * credited to what first brought the person, m_lab_sales), fees, refunded and profit (both offers
 * − fees − refunds); ads also subtract ad spend when it is known ($t from m_money_sum). Untagged
 * sales are never counted as organic (Deenu, 6 Dec), so the organic figure is never too high.
 * WhatsApp and running costs stay in the total only.
 */
function m_money_split(array $d, array $t, string $start, string $end): array
{
    $from = (new DateTimeImmutable($start, ist()))->format('Y-m-d H:i:s');
    $to = (new DateTimeImmutable($end, ist()))->modify('+1 day')->format('Y-m-d H:i:s');
    $blank = ['seats' => 0, 'later' => 0, 'gross' => 0, 'fees' => 0, 'refunded' => 0];
    $l2 = ['l2_n' => 0, 'l2_gross' => 0];
    $out = ['ads' => $blank + $l2, 'organic' => $blank + $l2, 'none' => $blank + $l2];
    $bucket = "CASE WHEN " . m_ad_sql() . " THEN 'ads' WHEN " . m_organic_sql() . " THEN 'organic' ELSE 'none' END";
    foreach (rows($d['pdo'], "SELECT {$bucket} AS src, COALESCE(SUM(" . m_seat_sql() . "), 0) AS seats, COALESCE(SUM(NOT " . m_seat_sql() . "), 0) AS later, COALESCE(SUM(amount_paise), 0) AS gross,
            COALESCE(SUM(fee_paise), 0) AS fees, COALESCE(SUM(refunded_paise), 0) AS refunded
        FROM " . m_credited_bookings() . " b WHERE product IN (?, ?) AND status = 'paid' AND paid_at >= ? AND paid_at < ? GROUP BY src",
        [...m_products($d), $from, $to]) as $r) {
        foreach ($blank as $k => $_) {
            $out[$r['src']][$k] = (int) $r[$k];
        }
    }
    foreach (m_lab_sales($d) as $s) {
        if ($s['paid_at'] >= $from && $s['paid_at'] < $to) {
            $out[$s['src']]['l2_n']++;
            $out[$s['src']]['l2_gross'] += (int) $s['amount_paise'];
            $out[$s['src']]['fees'] += (int) $s['fee_paise'];
            $out[$s['src']]['refunded'] += (int) $s['refunded_paise'];
        }
    }
    foreach ($out as $k => $n) {
        $out[$k]['profit'] = $n['gross'] + $n['l2_gross'] - $n['fees'] - $n['refunded'] - ($k === 'ads' ? (int) $t['ads'] : 0);
    }
    return $out;
}

/** The days the chosen period covers, as [first, last] (Y-m-d). "All time" starts at the first sale or the first ad day. */
function m_money_period(array $d): array
{
    $today = (new DateTimeImmutable('@' . $d['now']))->setTimezone(ist())->format('Y-m-d');
    $start = $d['range']['day'];
    if ($start === null) {
        $first = value($d['pdo'], "SELECT MIN(DATE(paid_at)) FROM bookings WHERE product = ? AND status = 'paid'", [$d['product']]);
        $start = $first && $first < M_ADS_SINCE ? (string) $first : M_ADS_SINCE;
    }
    return [$start, $d['range']['until'] ?? $today];
}

/** A trend chip for profit, which can go below zero (m_trend expects a positive "before"). */
function m_trend_profit(int $now, int $before, string $caption): ?array
{
    if ($before === 0) {
        return $now === 0 ? null : [$now > 0 ? 'New' : 'Loss', $now > 0 ? 'good' : 'bad', $caption];
    }
    $change = (int) round(($now - $before) / abs($before) * 100);
    return [($change > 0 ? '+' : '') . $change . '%', $change > 0 ? 'good' : ($change < 0 ? 'bad' : 'flat'), $caption];
}

/** A trend chip for a cost: shown without good or bad, since more spend can be the plan. */
function m_trend_cost(int $now, int $before, string $caption): ?array
{
    $t = m_trend($now, $before, $caption);
    return $t === null ? null : [$t[0], 'flat', $t[2]];
}

/** Money that can be below zero: "−₹1,200". */
function m_signed(int $paise): string
{
    return $paise < 0 ? '−' . money(-$paise) : money($paise);
}

/** Meta spend with 18% GST added: what actually leaves the ad account. Shown for reference only; profit stays before GST (Deenu claims it back). */
function m_with_gst(int $paise): int
{
    return (int) round($paise * 1.18);
}

/** Chart points for the days a chart covers, from m_money_days: value from $pick, a tip with revenue, ad spend and profit. */
function m_money_points(array $d, array $money, callable $pick): array
{
    [$start, $count] = m_chart_days($d);
    $points = [];
    for ($i = 0; $i < $count; $i++) {
        $day = $start->modify('+' . $i . ' days');
        $n = $money['days'][$day->format('Y-m-d')] ?? null;
        if ($n === null) {
            continue;
        }
        $profit = m_day_profit($n, $money['ads'] === 'ok');
        $tip = $day->format('D j M') . ': ' . money($n['gross']) . ' · ' . $n['seats'] . ' seat' . ($n['seats'] === 1 ? '' : 's')
            . ($n['later'] > 0 ? ' + ' . m_later_text($n['later']) : '') . ($n['l2_gross'] > 0 ? ' · L2 ' . money($n['l2_gross']) : '');
        if ($money['ads'] === 'ok') {
            $tip .= "\nAds " . money($n['ads']) . ' · profit ' . m_signed($profit); // second line of the tip
        }
        $points[] = ['label' => $day->format('j M'), 'value' => (int) $pick($n, $profit), 'tip' => $tip];
    }
    return $points;
}

/**
 * The "Where the money went" card body: revenue, each cost, profit, then cost per seat
 * and return on ad spend. $t is from m_money_sum; $money for the ad-spend state.
 */
function m_money_facts(array $t, array $money): string
{
    $less = static fn(int $paise): string => $paise > 0 ? '−' . money($paise) : money(0);
    $adsCell = match ($money['ads']) {
        'ok'    => h($less((int) $t['ads'])) . ($t['ads'] > 0 ? '<small class="sub">' . h(money(m_with_gst((int) $t['ads'])) . ' with GST') . '</small>' : ''),
        'error' => ui_pill('Meta did not answer', 'warn'),
        default => ui_pill('Not connected', 'neutral'),
    };
    $feeNote = $t['fee_missing'] > 0 ? ' <small class="sub">' . h($t['fee_missing'] . ' still to come from Razorpay') . '</small>' : '';
    // Zoom and the other running costs by name: the four biggest, the rest together.
    $named = [];
    foreach (array_slice($t['cost_names'], 0, 4, true) as $label => $paise) {
        $named[] = [(string) $label, h($less($paise))];
    }
    if (count($t['cost_names']) > 4) {
        $named[] = ['Other costs', h($less(array_sum(array_slice($t['cost_names'], 4))))];
    }
    $pairs = [
        ['Revenue', '<strong>' . h(money($t['gross'])) . '</strong><small class="sub">' . h(m_offer_note($t)) . '</small>'],
        ['Razorpay fees', h($less($t['fees'])) . $feeNote],
        ['Refunds', h($less($t['refunded']))],
        ['Ad spend (Meta)', $adsCell],
        ['WhatsApp (estimate)', h($less($t['wa']))],
        ...$named,
        [$t['profit_full'] ? 'Profit' : 'Profit before ads', '<strong class="' . ($t['profit'] < 0 ? 'tone-bad' : 'tone-good') . '">' . h(m_signed($t['profit'])) . '</strong>'],
    ];
    if ($t['ads'] !== null) {
        // Both use ad sales only (Meta campaign tag), like the Ads page, so organic sales don't flatter the ads (Deenu, 6 Dec).
        $pairs[] = ['Ad spend per seat from ads', $t['ads_seats'] > 0 ? h(money(intdiv((int) $t['ads'], $t['ads_seats']))) : '—'];
        $pairs[] = ['Ad return, L1', h(m_times($t['ads_gross'], $t['ads'], 2)) . ($t['ads'] > 0 ? '<small class="sub">masterclass sales from ads</small>' : '')];
        $pairs[] = ['Ad return, with L2', h(m_times($t['ads_gross'] + $t['l2_ads_gross'], $t['ads'], 2)) . ($t['ads'] > 0 ? '<small class="sub">+ ' . h(money($t['l2_ads_gross'])) . ' from L2 buyers ads brought in</small>' : '')];
    }
    return ui_facts($pairs);
}
