<?php
/**
 * L1, L2 and the running costs on the money pages (Deenu, 2 Jan 2027).
 *   L1  the masterclass: seats, add-ons and recordings bought later (the bookings table)
 *   L2  The Edit Desk Lab (the offer_sales table, filled by api/razorpay/lab_sales.php)
 * Ad spend is L1's: every Meta campaign sells the masterclass. WhatsApp and costs marked
 * "both" belong to neither, so they come off the total only. L1 left + L2 left − shared = profit.
 */
require_once dirname(__DIR__, 2) . '/razorpay/lab_sales.php';

const M_OFFERS = ['l1' => 'L1 · Masterclass', 'l2' => 'L2 · Edit Desk Lab'];
const M_COST_FOR = ['both' => 'Both', 'l1' => 'L1 · Masterclass', 'l2' => 'L2 · Edit Desk Lab'];

/** Every cost, running ones first. */
function m_costs(array $config): array
{
    $pdo = tg_lab_db($config);
    return $pdo === null ? [] : rows($pdo, 'SELECT * FROM costs ORDER BY to_day IS NOT NULL, kind, from_day, id');
}

/**
 * What one cost comes to on one day. A monthly cost is spread over the days of its month, so a
 * part month costs its share and the days of a full month always add up to the exact amount.
 */
function m_cost_on(array $c, string $day): int
{
    if ($day < $c['from_day'] || ($c['to_day'] !== null && $day > $c['to_day'])) {
        return 0;
    }
    $amount = (int) $c['amount_paise'];
    if ($c['kind'] === 'once') {
        return $day === $c['from_day'] ? $amount : 0;
    }
    $n = (int) substr($day, 8, 2);
    $in = (int) date('t', strtotime($day));
    return (int) round($amount * $n / $in) - (int) round($amount * ($n - 1) / $in);
}

/** What one cost comes to between two days (both counted). */
function m_cost_between(array $c, string $start, string $end): int
{
    $sum = 0;
    $last = new DateTimeImmutable($end, ist());
    for ($day = new DateTimeImmutable(max($start, $c['from_day']), ist()); $day <= $last; $day = $day->modify('+1 day')) {
        $sum += m_cost_on($c, $day->format('Y-m-d'));
    }
    return $sum;
}

/**
 * Who paid which L2 payment: sale id => person id. The same email or the same number is one
 * person; a payment with neither goes by its name. $sales is newest first.
 */
function m_lab_people(array $sales): array
{
    $person = $keys = [];
    foreach (array_reverse($sales) as $s) { // oldest first, each joins who it matches
        $name = 'n:' . mb_strtolower($s['name']);
        $mine = array_filter([$s['email'] !== '' ? 'e:' . $s['email'] : '', $s['phone'] !== '' ? 'p:' . $s['phone'] : '']);
        $found = array_values(array_unique(array_intersect_key($keys, array_flip($mine ?: [$name]))));
        $id = $found[0] ?? (int) $s['id'];
        foreach ($keys as $k => $p) { // this payment ties two people we had together
            $keys[$k] = in_array($p, $found, true) ? $id : $p;
        }
        $person = array_map(static fn(int $p): int => in_array($p, $found, true) ? $id : $p, $person);
        $person[(int) $s['id']] = $id;
        foreach ($mine as $k) {
            $keys[$k] = $id;
        }
        $keys[$name] ??= $id;
    }
    return $person;
}

/**
 * Every L2 payment that counts, newest first, with person (m_lab_people) and where that person
 * first came from: src (ads, organic or none), contact_id, booking_id and the utm_* tags. The Lab
 * is sold to masterclass people on a Razorpay page that carries no tags, so an L2 sale is credited
 * to what brought the person to the masterclass (Deenu, 2 Jan 2027): their first paid booking
 * with a source, else their first paid one, else a form they filled. Only bookings made by the
 * day they paid for L2. Somebody we can't find there has src none and booking_id 0.
 */
function m_lab_sales(array $d): array
{
    static $list = null;
    if ($list !== null) {
        return $list;
    }
    $pdo = tg_lab_db($d['config']);
    $list = $pdo === null ? [] : rows($pdo, "SELECT * FROM offer_sales WHERE state = 'counted' ORDER BY paid_at DESC, id DESC");
    if (!$list) {
        return $list;
    }
    $person = m_lab_people($list);
    $find = $args = $who = $firstPaid = [];
    foreach ($list as $s) {
        $p = $person[(int) $s['id']];
        $firstPaid[$p] = substr((string) $s['paid_at'], 0, 10); // ends on the oldest
        foreach (['email', 'phone'] as $k) {
            if ($s[$k] !== '') {
                $who[$k . ':' . mb_strtolower($s[$k])] = $p;
                $find[$k][$s[$k]] = true;
            }
        }
    }
    $or = [];
    foreach ($find as $k => $values) {
        $or[] = "c.{$k} IN (" . implode(', ', array_fill(0, count($values), '?')) . ')';
        $args = array_merge($args, array_map('strval', array_keys($values)));
    }
    $best = [];
    foreach ($or ? rows($pdo, 'SELECT b.id, b.contact_id, b.status, b.created_at, b.utm_source, b.utm_medium, b.utm_campaign, b.utm_content, c.email, c.phone,
            CASE WHEN ' . m_ad_sql('b.') . " THEN 'ads' WHEN " . m_organic_sql('b.') . " THEN 'organic' ELSE 'none' END AS src
        FROM " . m_credited_bookings() . ' b JOIN contacts c ON c.id = b.contact_id
        WHERE b.product IN (?, ?) AND (' . implode(' OR ', $or) . ') ORDER BY b.created_at, b.id', array_merge(m_products($d), $args)) : [] as $b) {
        $rank = ($b['status'] === 'paid' ? 2 : 0) + ($b['src'] !== 'none' ? 1 : 0);
        foreach (array_unique(array_filter([$who['email:' . mb_strtolower((string) $b['email'])] ?? 0, $who['phone:' . $b['phone']] ?? 0])) as $p) {
            if (substr((string) $b['created_at'], 0, 10) <= $firstPaid[$p] && $rank > ($best[$p]['rank'] ?? -1)) {
                $best[$p] = ['rank' => $rank] + $b;
            }
        }
    }
    foreach ($list as $i => $s) {
        $p = $person[(int) $s['id']];
        $b = $best[$p] ?? [];
        $list[$i] += ['person' => $p, 'src' => $b['src'] ?? 'none', 'booking_id' => (int) ($b['id'] ?? 0), 'contact_id' => (int) ($b['contact_id'] ?? 0)];
        foreach (['source', 'medium', 'campaign', 'content'] as $c) {
            $list[$i]['utm_' . $c] = (string) ($b['utm_' . $c] ?? '');
        }
    }
    return $list;
}

/** The L2 payments inside the chosen period, newest first. */
function m_lab_in_range(array $d): array
{
    $from = $d['range']['from'];
    $to = $d['range']['to'] ?? null;
    return array_values(array_filter(m_lab_sales($d), static fn(array $s): bool => ($from === null || $s['paid_at'] >= $from) && ($to === null || $s['paid_at'] < $to)));
}

/** How many people are behind some L2 payments. Somebody refunded in full is not counted. */
function m_lab_count(array $sales): int
{
    return count(array_unique(array_column(array_filter($sales, static fn(array $s): bool => (int) $s['refunded_paise'] < (int) $s['amount_paise']), 'person')));
}

/**
 * The period's L2 payments with name: what the SQL expression $expr over the tag columns gives
 * for the person's first source, as in m_by_tag. Ones outside $where are left out.
 */
function m_lab_tagged(array $d, string $expr, string $where = '1 = 1'): array
{
    $sales = m_lab_in_range($d);
    if (!$sales) {
        return [];
    }
    $ids = implode(', ', array_unique(array_map(static fn(array $s): int => $s['booking_id'], $sales)));
    $names = [];
    foreach (rows($d['pdo'], "SELECT id, {$expr} AS name FROM (SELECT id, utm_source, utm_medium, utm_campaign, utm_content FROM " . m_credited_bookings() . " b WHERE id IN ({$ids})
        UNION ALL SELECT 0, '', '', '', '') t WHERE {$where}") as $r) {
        $names[(int) $r['id']] = (string) $r['name'];
    }
    $out = [];
    foreach ($sales as $s) {
        if (isset($names[$s['booking_id']])) {
            $out[] = ['name' => $names[$s['booking_id']], 'buyer' => $s['name']] + $s;
        }
    }
    return $out;
}

/** All L2 payments of one person in the contacts list, by email or number, newest first. */
function m_lab_of(array $d, string $email, string $phone): array
{
    $email = mb_strtolower($email);
    $mine = [];
    foreach (m_lab_sales($d) as $s) {
        if (($s['email'] !== '' && mb_strtolower($s['email']) === $email) || ($s['phone'] !== '' && $s['phone'] === $phone)) {
            $mine[$s['person']] = true;
        }
    }
    return $mine ? array_values(array_filter(m_lab_sales($d), static fn(array $s): bool => isset($mine[$s['person']]))) : [];
}

/** What some L2 payments come to, after refunds. */
function m_lab_sum(array $sales): int
{
    return array_sum(array_map(static fn(array $s): int => (int) $s['amount_paise'] - (int) $s['refunded_paise'], $sales));
}

/** "1.4×": money back for each rupee of ad spend. */
function m_times(int $gross, int $spend, int $decimals = 1): string
{
    return $spend > 0 ? number_format($gross / $spend, $decimals) . '×' : '—';
}

/**
 * "Ad return: L1 1.4× · with L2 1.6×", from m_money_sum. L1 is masterclass sales from ads ÷ ad
 * spend; with L2 adds what people an ad brought to the masterclass paid for L2, after refunds. Organic and
 * untagged buyers are in neither, so they never flatter the ads.
 */
function m_return_note(array $t): string
{
    return 'Ad return: L1 ' . m_times($t['ads_gross'], (int) $t['ads']) . ' · with L2 ' . m_times($t['ads_gross'] + $t['l2_ads_gross'], (int) $t['ads']);
}

/** L2 payments that count, per IST day: n, gross, fees, fee_missing, refunded. */
function m_lab_days(array $config, string $from, string $to): array
{
    $pdo = tg_lab_db($config);
    $out = [];
    foreach ($pdo === null ? [] : rows($pdo, "SELECT DATE(paid_at) AS day, COUNT(*) AS n, SUM(amount_paise) AS gross, COALESCE(SUM(fee_paise), 0) AS fees,
            SUM(fee_paise IS NULL AND source <> 'manual') AS fee_missing, SUM(refunded_paise) AS refunded
        FROM offer_sales WHERE state = 'counted' AND paid_at >= ? AND paid_at < ? GROUP BY DATE(paid_at)", [$from, $to]) as $r) {
        $out[$r['day']] = ['n' => (int) $r['n'], 'gross' => (int) $r['gross'], 'fees' => (int) $r['fees'], 'fee_missing' => (int) $r['fee_missing'], 'refunded' => (int) $r['refunded']];
    }
    return $out;
}

/** Profit of one day of m_money_days. */
function m_day_profit(array $n, bool $adsKnown): int
{
    return $n['gross'] - $n['fees'] - $n['refunded'] - $n['wa'] - $n['cost'] - ($adsKnown ? $n['ads'] : 0);
}

/**
 * The period by offer, from m_money_sum: l1, l2 and shared, each with gross, cut (fees and
 * refunds), ads, cost and left. The three "left" add up to the profit.
 */
function m_money_offers(array $t): array
{
    $l2cut = $t['l2_fees'] + $t['l2_refunded'];
    $out = [
        'l1'     => ['gross' => $t['gross'] - $t['l2_gross'], 'cut' => $t['fees'] + $t['refunded'] - $l2cut, 'ads' => (int) $t['ads'], 'cost' => $t['cost_l1']],
        'l2'     => ['gross' => $t['l2_gross'], 'cut' => $l2cut, 'ads' => 0, 'cost' => $t['cost_l2']],
        'shared' => ['gross' => 0, 'cut' => 0, 'ads' => 0, 'cost' => $t['wa'] + $t['cost'] - $t['cost_l1'] - $t['cost_l2']],
    ];
    foreach ($out as $k => $o) {
        $out[$k]['left'] = $o['gross'] - $o['cut'] - $o['ads'] - $o['cost'];
    }
    return $out;
}

/** "212 seats + 30 recordings" and "4 payments", for the two offers. */
function m_offer_counts(array $t): array
{
    return [
        'l1' => num($t['seats']) . ' seat' . ($t['seats'] === 1 ? '' : 's') . ($t['later'] > 0 ? ' + ' . m_later_text($t['later']) : ''),
        'l2' => num($t['l2_n']) . ' payment' . ($t['l2_n'] === 1 ? '' : 's'),
    ];
}

/** "L1 ₹4,10,000 · L2 ₹66,998", under a revenue figure. */
function m_offer_note(array $t): string
{
    return 'L1 ' . money($t['gross'] - $t['l2_gross']) . ' · L2 ' . money($t['l2_gross']);
}

/** "L1 ₹49,526 · L2 ₹65,818 · shared costs −₹11,613", under a profit figure: the parts that add up to it. The minus never parts from its amount. */
function m_profit_note(array $t): string
{
    $o = m_money_offers($t);
    return 'L1 ' . m_signed($o['l1']['left']) . ' · L2 ' . m_signed($o['l2']['left']) . ($o['shared']['left'] !== 0 ? ' · shared costs ' . str_replace('−', "−\u{2060}", m_signed($o['shared']['left'])) : '');
}

/** The Overview's "Where the money came from": revenue as a bar per offer, with what it leaves. */
function m_offer_bars(array $t): string
{
    $offers = m_money_offers($t);
    $counts = m_offer_counts($t);
    $bars = [];
    foreach (M_OFFERS as $k => $label) {
        $o = $offers[$k];
        $bars[] = ['label' => $label, 'value' => $o['gross'], 'display' => money($o['gross']) . ($t['gross'] > 0 ? ' · ' . pct($o['gross'], $t['gross']) : ''),
            'sub' => $counts[$k] . ' · ' . m_signed($o['left']) . ' left' . ($k === 'l1' && !$t['profit_full'] ? ' before ads' : '')];
    }
    return '<div class="offer-bars">' . ui_bars($bars, (float) max($t['gross'], 1)) . '</div>';
}

/** The Profit page's table: what each offer brought in, what it cost, and what it left. */
function m_offer_table(array $t): string
{
    $offers = m_money_offers($t);
    $counts = m_offer_counts($t);
    $less = static fn(int $paise): string => $paise > 0 ? '−' . h(money($paise)) : '<span class="muted">' . h(money(0)) . '</span>';
    $left = static fn(int $paise): string => '<strong class="' . ($paise < 0 ? 'tone-bad' : 'tone-good') . '">' . h(m_signed($paise)) . '</strong>';
    $none = '<span class="muted">—</span>';
    $rows = [];
    foreach (M_OFFERS as $k => $label) {
        $o = $offers[$k];
        $rows[] = ['<strong>' . h($label) . '</strong><small class="sub">' . h($counts[$k]) . '</small>', h(money($o['gross'])), $less($o['cut']),
            $k === 'l1' ? ($t['ads'] === null ? $none : $less($o['ads'])) : $none, $less($o['cost']), $left($o['left'])];
    }
    $s = $offers['shared'];
    $rows[] = ['<strong>Shared by both</strong><small class="sub">WhatsApp and the costs marked Both</small>', $none, $none, $none, $less($s['cost']), h(m_signed($s['left']))];
    $rows[] = ['<strong>Total</strong>', '<strong>' . h(money($t['gross'])) . '</strong>', $less($t['fees'] + $t['refunded']), $t['ads'] === null ? $none : $less((int) $t['ads']),
        $less($t['wa'] + $t['cost']), $left($t['profit'])];
    return ui_table([['Offer', ''], ['Revenue', 'num'], ['Fees and refunds', 'num'], ['Ad spend', 'num'], ['Other costs', 'num'], [$t['profit_full'] ? 'Left' : 'Left before ads', 'num']], $rows);
}

/**
 * Every month since the first sale, newest first: [month (Y-m), label, sums of m_money_sum]. This
 * month counts up to today. $withAds false leaves Meta out, for a page that shows revenue only.
 * The months add up to All time.
 */
function m_months(array $d, bool $withAds): array
{
    $today = (new DateTimeImmutable('@' . $d['now']))->setTimezone(ist())->format('Y-m-d');
    [$start] = m_money_period(['range' => ['day' => null, 'until' => null]] + $d);
    $money = m_money_days($d, $start, $today, $withAds);
    $out = [];
    for ($m = new DateTimeImmutable(substr($today, 0, 7) . '-01', ist()); $m->format('Y-m') >= substr($start, 0, 7); $m = $m->modify('-1 month')) {
        $out[] = [$m->format('Y-m'), admin_month_label($m->format('Y-m'), $today), m_money_sum($money, $m->format('Y-m-d'), min($m->format('Y-m-t'), $today))];
    }
    return $out;
}

/** The name cell of a month: opens this page for that month, when the picker has it. */
function m_month_link(array $d, string $month, string $label): string
{
    return $month < ADMIN_FIRST_MONTH ? '<strong>' . h($label) . '</strong>'
        : '<a class="person" href="' . h(admin_url(['view' => $d['view'] === 'overview' ? '' : $d['view'], 'range' => $month])) . '">' . h($label) . '</a>';
}

/** The Overview's "Month by month": revenue of the last 12 months, L1 and L2. */
function m_month_revenue(array $d): string
{
    $rows = [];
    foreach (array_slice(m_months($d, false), 0, 12) as [$month, $label, $t]) {
        $rows[] = [m_month_link($d, $month, $label), '<strong>' . h(money($t['gross'])) . '</strong>', h(money($t['gross'] - $t['l2_gross'])), h(money($t['l2_gross'])), h(num($t['seats']))];
    }
    return ui_table([['Month', 'nowrap'], ['Revenue', 'num'], ['L1 revenue', 'num'], ['L2 revenue', 'num'], ['Seats', 'num']], $rows);
}

/** The Profit page's "Month by month": revenue, costs, profit and ad return of each month, and all of them together. */
function m_month_table(array $d): string
{
    $months = m_months($d, true);
    $adsOk = $months && $months[0][2]['profit_full'];
    $less = static fn(int $paise): string => $paise > 0 ? '−' . h(money($paise)) : '<span class="muted">' . h(money(0)) . '</span>';
    $none = '<span class="muted">—</span>';
    $line = static fn(string $name, array $t): array => [$name, '<strong>' . h(money($t['gross'])) . '</strong>', h(money($t['gross'] - $t['l2_gross'])), h(money($t['l2_gross'])), h(num($t['seats'])),
        $less($t['fees'] + $t['refunded']), $t['ads'] === null ? $none : $less((int) $t['ads']), $less($t['wa'] + $t['cost']),
        '<strong class="' . ($t['profit'] < 0 ? 'tone-bad' : 'tone-good') . '">' . h(m_signed($t['profit'])) . '</strong>',
        $t['ads'] > 0 ? h(m_times($t['ads_gross'], $t['ads'])) . '<small class="sub">with L2 ' . h(m_times($t['ads_gross'] + $t['l2_ads_gross'], $t['ads'])) . '</small>' : $none];
    $rows = [];
    $sum = [];
    foreach ($months as [$month, $label, $t]) {
        $rows[] = $line(m_month_link($d, $month, $label), $t);
        foreach ($t as $k => $v) {
            if (!is_array($v)) {
                $sum[$k] = ($sum[$k] ?? 0) + (int) $v;
            }
        }
    }
    if (count($rows) > 1) {
        $rows[] = $line('<strong>All time</strong>', ['ads' => $adsOk ? $sum['ads'] : null] + $sum);
    }
    return ui_table([['Month', 'nowrap'], ['Revenue', 'num'], ['L1 revenue', 'num'], ['L2 revenue', 'num'], ['Seats', 'num'], ['Fees and refunds', 'num'], ['Ad spend', 'num'], ['Other costs', 'num'],
        [$adsOk ? 'Profit' : 'Before ads', 'num'], ['Ad return', 'num']], $rows);
}

/** A rupee amount typed by hand ("17,000", "₹ 17000.50") in paise, or null. Up to ₹1 crore. */
function m_typed_rupees(mixed $typed): ?int
{
    $t = is_string($typed) ? preg_replace('/[\s,₹]+/u', '', $typed) : '';
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', (string) $t)) {
        return null;
    }
    $paise = (int) round((float) $t * 100);
    return $paise > 0 && $paise <= 1000000000 ? $paise : null;
}

/** The changes on the Edit Desk Lab page and the Profit page's costs. */
function admin_money_action(PDO $pdo, array $config, string $action): void
{
    if (tg_lab_db($config) === null) {
        admin_flash('bad', 'The database is not answering. Nothing changed.');
        return;
    }
    if (!admin_code_ok($pdo, $config)) {
        return;
    }
    $id = is_string($_POST['id'] ?? null) ? (int) $_POST['id'] : 0;
    $today = substr(tg_ist(rp_now($config)), 0, 10);
    $since = (new DateTimeImmutable(TG_COSTS_SINCE, ist()))->format('j M Y');

    if ($action === 'lab_count' || $action === 'lab_not' || $action === 'lab_delete') {
        $sale = row($pdo, 'SELECT * FROM offer_sales WHERE id = ?', [$id]);
        if (!$sale || ($sale['source'] === 'manual') !== ($action === 'lab_delete')) {
            admin_flash('bad', 'That payment could not be found. Nothing changed.');
            return;
        }
        $what = money((int) $sale['amount_paise']) . ' from ' . ($sale['name'] !== '' ? $sale['name'] : 'this buyer');
        if ($action === 'lab_delete') {
            $pdo->prepare("DELETE FROM offer_sales WHERE id = ? AND source = 'manual'")->execute([$id]);
            tg_audit($config, admin_actor(), 'lab_payment_deleted', 'sale ' . $id . ', ' . money((int) $sale['amount_paise']) . ', ' . substr((string) $sale['paid_at'], 0, 10));
            admin_flash('good', 'Deleted ' . $what . '. It no longer counts.');
            return;
        }
        $pdo->prepare('UPDATE offer_sales SET state = ? WHERE id = ?')->execute([$action === 'lab_count' ? 'counted' : 'not', $id]);
        tg_audit($config, admin_actor(), $action === 'lab_count' ? 'lab_payment_counted' : 'lab_payment_left_out', 'payment ' . $sale['payment_id']);
        admin_flash('good', $what . ($action === 'lab_count' ? ' now counts as L2.' : ' is left out of L2.'));
        return;
    }

    if ($action === 'cost_stop' || $action === 'cost_delete') {
        $cost = row($pdo, 'SELECT * FROM costs WHERE id = ?', [$id]);
        if (!$cost || ($action === 'cost_stop' && ($cost['kind'] !== 'monthly' || $cost['to_day'] !== null))) {
            admin_flash('bad', 'That cost could not be found. Nothing changed.');
            return;
        }
        if ($action === 'cost_stop' && $cost['from_day'] > $today) {
            admin_flash('warn', $cost['label'] . ' has not started yet. Delete it if you do not need it.');
            return;
        }
        if ($action === 'cost_stop') {
            $pdo->prepare('UPDATE costs SET to_day = ? WHERE id = ?')->execute([max($today, (string) $cost['from_day']), $id]);
            admin_flash('good', $cost['label'] . ' stops after today. The days before still count.');
        } else {
            $pdo->prepare('DELETE FROM costs WHERE id = ?')->execute([$id]);
            admin_flash('good', $cost['label'] . ' is deleted from every day, past ones too.');
        }
        tg_audit($config, admin_actor(), $action === 'cost_stop' ? 'cost_stopped' : 'cost_deleted', $cost['label'] . ', ' . money((int) $cost['amount_paise']) . ' ' . $cost['kind']);
        return;
    }

    // ---- Adding a payment or a cost: both need an amount and a day ----
    $amount = m_typed_rupees($_POST['amount'] ?? null);
    $day = is_string($_POST['day'] ?? null) ? $_POST['day'] : '';
    if ($amount === null) {
        admin_flash('bad', 'Type the amount in rupees, like 17000. Nothing was added.');
        return;
    }
    // A monthly cost may start tomorrow: after a price change the old one still counts today.
    $last = $action === 'cost_add' && ($_POST['kind'] ?? '') !== 'once' ? (new DateTimeImmutable($today, ist()))->modify('+1 day')->format('Y-m-d') : $today;
    if (admin_day($day) === null || $day < TG_COSTS_SINCE || $day > $last) {
        admin_flash('bad', 'Pick a day from ' . $since . ' to ' . ($last === $today ? 'today' : 'tomorrow') . '. Nothing was added.');
        return;
    }
    if ($action === 'lab_add') {
        $name = rp_clean($_POST['name'] ?? '', 80);
        $email = mb_strtolower(rp_clean($_POST['email'] ?? '', 120));
        $typedPhone = rp_clean($_POST['phone'] ?? '', 30);
        $phone = tg_phone_store($typedPhone);
        $note = rp_clean($_POST['note'] ?? '', 160);
        if ($name === '' || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) || ($typedPhone !== '' && $phone === '')) {
            admin_flash('bad', $name === '' ? 'Type who paid. Nothing was added.' : 'Check the ' . ($typedPhone !== '' && $phone === '' ? 'number' : 'email') . ', or leave it empty. Nothing was added.');
            return;
        }
        if (value($pdo, "SELECT 1 FROM offer_sales WHERE source = 'manual' AND name = ? AND amount_paise = ? AND DATE(paid_at) = ? AND note = ?", [$name, $amount, $day, $note])) {
            admin_flash('warn', 'This payment is already in the list, so it was not added twice. If they really paid twice that day, write something different in the note.');
            return;
        }
        $pdo->prepare("INSERT INTO offer_sales (state, source, name, email, phone, price_paise, amount_paise, fee_paise, note, paid_at) VALUES ('counted', 'manual', ?, ?, ?, ?, ?, 0, ?, ?)")
            ->execute([$name, $email, $phone, $amount, $amount, $note, $day . ' 12:00:00']);
        tg_audit($config, admin_actor(), 'lab_payment_added', 'sale ' . $pdo->lastInsertId() . ', ' . money($amount) . ', ' . $day);
        admin_flash('good', 'Added ' . money($amount) . ' from ' . $name . '. It counts as L2 from now.');
        return;
    }
    $label = rp_clean($_POST['label'] ?? '', 60);
    $kind = ($_POST['kind'] ?? '') === 'once' ? 'once' : 'monthly';
    $offer = is_string($_POST['offer'] ?? null) && isset(M_COST_FOR[$_POST['offer']]) ? $_POST['offer'] : 'both';
    if ($label === '') {
        admin_flash('bad', 'Type what the cost is, like Zoom. Nothing was added.');
        return;
    }
    $same = row($pdo, 'SELECT * FROM costs WHERE label = ? AND kind = ? AND amount_paise = ? AND from_day = ? AND offer = ? ORDER BY to_day IS NOT NULL LIMIT 1', [$label, $kind, $amount, $day, $offer]);
    // The same monthly cost twice on one day would come off the profit twice.
    $clash = $kind === 'monthly' ? row($pdo, "SELECT * FROM costs WHERE label = ? AND kind = 'monthly' AND offer = ? AND id <> ? AND (to_day IS NULL OR to_day >= ?) ORDER BY to_day IS NULL DESC LIMIT 1",
        [$label, $offer, (int) ($same['id'] ?? 0), $day]) : null;
    if ($clash && !($same && $same['to_day'] === null)) {
        $dayText = static fn(string $d): string => (new DateTimeImmutable($d, ist()))->format('j M Y');
        admin_flash('warn', $clash['to_day'] === null
            ? $clash['label'] . ' is already running at ' . money((int) $clash['amount_paise']) . ' a month. Stop it first, or give this one another name. Nothing was added.'
            : $clash['label'] . ' still counts up to ' . $dayText($clash['to_day']) . ', so start this one the day after. To undo the stop, add ' . money((int) $clash['amount_paise']) . ' from ' . $dayText($clash['from_day']) . ' again. Nothing was added.');
        return;
    }
    if ($same && $same['to_day'] !== null) { // stopped by mistake: the same cost from the same day runs on
        $pdo->prepare('UPDATE costs SET to_day = NULL WHERE id = ?')->execute([$same['id']]);
        tg_audit($config, admin_actor(), 'cost_resumed', $label . ', ' . money($amount) . ' ' . $kind);
        admin_flash('good', $label . ' is running again, as if it was never stopped.');
        return;
    }
    if ($same) {
        admin_flash('warn', 'This cost is already in the list, so it was not added twice.');
        return;
    }
    $pdo->prepare('INSERT INTO costs (label, kind, offer, amount_paise, from_day) VALUES (?, ?, ?, ?, ?)')->execute([$label, $kind, $offer, $amount, $day]);
    tg_audit($config, admin_actor(), 'cost_added', $label . ', ' . money($amount) . ' ' . $kind . ', ' . $offer . ', from ' . $day);
    admin_flash('good', $label . ' is added: ' . money($amount) . ($kind === 'monthly' ? ' a month' : ' once') . '.');
}
