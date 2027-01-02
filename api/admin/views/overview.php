<?php
/** Overview: the few numbers that matter, the next session, and anything that needs Deenu. */
return static function (array $d): array {
    $sales = m_sales($d);
    $funnel = m_funnel($d);
    $next = m_next_session($d);
    $issues = array_filter(admin_checks($d['pdo'], $d['config'], $d['now']), static fn($c) => in_array($c['level'], ['bad', 'warn'], true));

    // Anything that needs Deenu, kept short: the three most urgent (problems before warnings),
    // and a link to System health for the rest, so the numbers and chart stay in view.
    $needs = '';
    if ($issues) {
        $issues = array_values($issues);
        $n = count($issues);
        $title = admin_read_only() ? ($n === 1 ? '1 thing needs attention' : $n . ' things need attention') : ($n === 1 ? '1 thing needs you' : $n . ' things need you');
        $more = $n > 3 ? ui_button(($n - 3) . ' more in System health', admin_url(['view' => 'health']), 'quiet', 'arrow') : '';
        $needs = ui_card($title, ui_checks(array_slice($issues, 0, 3)), ['wide' => true, 'flush' => true, 'action' => $more]);
    }

    // Money in and out: the period, the period before (for trend chips) and the chart's days, in one read.
    [$start, $end] = m_money_period($d);
    $prev = admin_range_before($d['range']);
    $chartStart = m_chart_days($d)[0]->format('Y-m-d');
    $money = m_money_days($d, min($start, $chartStart, $prev[0] ?? $start), $end);
    $t = m_money_sum($money, $start, $end);
    $b = $prev !== null ? m_money_sum($money, $prev[0], $prev[1]) : null;

    // Trend chips: this period against the one before it, of the same length.
    $before = m_sales_before($d);
    $vs = admin_range_vs($d['range']);
    $convert = $funnel['visits'] > 0 ? pct($funnel['paid'], $funnel['visits']) : pct($funnel['paid'], $funnel['forms']);
    $split = m_money_split($d, $t, $start, $end);
    $organic = $split['organic'];
    $profitNote = match ($money['ads']) {
        'ok'    => 'After fees, refunds, ads, WhatsApp and running costs',
        'error' => 'Meta did not answer, so ads are left out',
        default => 'Meta not connected, so ads are left out',
    };
    $adsValue = $t['ads'] === null ? '<span class="muted">—</span>' : h(money($t['ads']));
    $adsNote = $t['ads'] === null ? ($money['ads'] === 'error' ? 'Meta did not answer, try again soon' : 'Not connected yet')
        : ($t['ads'] > 0 ? money(m_with_gst($t['ads'])) . ' with GST' : 'No spend in this period');
    // The numbers first (the first one is the filled hero card), then anything that needs Deenu.
    $body = ui_kpis([
        ['label' => $t['profit_full'] ? 'Profit' : 'Profit before ads', 'value' => h(m_signed($t['profit'])), 'note' => $profitNote,
         'note2' => m_profit_note($t),
         'note3' => $organic['gross'] + $organic['l2_gross'] > 0 ? m_signed($organic['profit']) . ' from organic · ' . $organic['seats'] . ' seat' . ($organic['seats'] === 1 ? '' : 's') . ($organic['l2_gross'] > 0 ? ' + L2' : '') : 'No organic sales in this period',
         'trend' => $b !== null && $b['profit_full'] ? m_trend_profit($t['profit'], $b['profit'], $vs) : null],
        ['label' => 'Revenue', 'value' => h(money($t['gross'])), 'note' => m_offer_note($t),
         'trend' => $b !== null ? m_trend($t['gross'], $b['gross'], $vs) : null],
        ['label' => 'Ad spend', 'value' => $adsValue, 'note' => $adsNote, 'note2' => $t['ads'] > 0 ? m_return_note($t) : '',
         'trend' => $b !== null && $b['ads'] !== null && $t['ads'] !== null ? m_trend_cost($t['ads'], $b['ads'], $vs) : null],
        ['label' => 'Seats sold', 'value' => h(num($sales['seats'])),
         'note' => $sales['addons'] . ' with add-on · ' . $convert . ' of ' . ($funnel['visits'] > 0 ? 'visits' : 'forms') . ' paid',
         'trend' => $before !== null ? m_trend($sales['seats'], $before['seats'], $vs) : null],
    ]) . $needs;

    $chart = ui_card('Revenue by day', ui_columns(m_money_points($d, $money, static fn(array $n): int => $n['gross']), 'm_axis_money'),
        ['size' => 'two-thirds', 'sub' => 'L1 and L2 together. Hover a day for seats, ad spend and profit', 'action' => ui_button('All sales', admin_url(['view' => 'sales', 'range' => $d['range']['key'] === '30d' ? '' : $d['range']['key']]), 'quiet', 'arrow')]);
    $moneyCard = ui_card('Where the money went', m_money_facts($t, $money),
        ['size' => 'third', 'sub' => $d['range']['label'], 'action' => ui_button('Profit', admin_url(['view' => 'profit', 'range' => $d['range']['key'] === '30d' ? '' : $d['range']['key']]), 'quiet', 'arrow')]);

    $fromCard = ui_card('Where the money came from', m_offer_bars($t), ['wide' => true, 'sub' => 'Revenue of each offer, ' . $d['range']['label'] . '. Left is after its own fees, refunds, ads and costs.',
        'action' => ui_button('L2 payments', admin_url(['view' => 'lab']), 'quiet', 'arrow')]);

    $monthCard = ui_card('Month by month', m_month_revenue($d), ['wide' => true, 'flush' => true, 'id' => 'months', 'sub' => 'Revenue of each month, whatever period is picked above. Open a month to see all of it.',
        'action' => ui_button('Profit by month', admin_url(['view' => 'profit']) . '#months', 'quiet', 'arrow')]);

    $closed = $d['now'] >= $next['close'];
    $session = '<p class="hero-date">' . h((new DateTimeImmutable($next['at'], ist()))->format('l, j F')) . '</p>'
        . '<p class="muted">3 PM to 6 PM · starts ' . h(until($next['unix'], $d['now'])) . '</p>'
        . ui_facts([
            ['Seats booked', '<strong>' . num($next['seats']) . '</strong>'],
            ['With add-on', num($next['addons'])],
            ['Sales close', h(date('D j M, g:i A', $next['close'])) . ($closed ? ' ' . ui_pill('Closed', 'neutral') : '')],
            ['Zoom link', $next['zoom_set'] ? ui_pill('Set', 'good') : ui_pill('Not set', 'bad')],
        ]);
    $sessionCard = ui_card('Next session', $session,
        ['size' => 'third', 'action' => ui_button('Open', admin_url(['view' => 'sessions', 'at' => $next['at']]), 'quiet', 'arrow')]);

    $latest = rows($d['pdo'], "SELECT b.contact_id, c.name, c.email, b.amount_paise, b.addon, b.product, b.paid_at, b.utm_campaign, b.utm_content, b.utm_source
        FROM bookings b JOIN contacts c ON c.id = b.contact_id WHERE b.product IN (?, ?) AND b.status = 'paid'
        ORDER BY b.paid_at DESC, b.id DESC LIMIT 6", m_products($d));
    // L2 payments join the list by time.
    $labDb = tg_lab_db($d['config']);
    $latest = array_merge($latest, $labDb === null ? [] : rows($labDb, "SELECT 1 AS l2, name, email, amount_paise, paid_at, source FROM offer_sales WHERE state = 'counted' ORDER BY paid_at DESC, id DESC LIMIT 6"));
    usort($latest, static fn(array $x, array $y): int => $y['paid_at'] <=> $x['paid_at']);
    $list = [];
    foreach (array_slice($latest, 0, 6) as $b) {
        $l2 = isset($b['l2']);
        $list[] = [$l2 ? '<a class="person" href="' . h(admin_url(['view' => 'lab'])) . '">' . h($b['name'] !== '' ? $b['name'] : $b['email']) . '</a>' : m_person($b),
            h(when($b['paid_at'], $l2 && $b['source'] === 'manual' ? 'j M' : 'j M, g:i A')),
            $l2 ? ui_pill('L2 Lab', 'good') : (m_is_later($b) ? ui_pill('Recording', 'neutral') : ($b['addon'] ? ui_pill('Add-on', 'info') : '')), h(money((int) $b['amount_paise']))];
    }
    $latestCard = ui_card('Latest sales', ui_table([['Buyer', ''], ['Paid', 'muted'], ['', ''], ['Amount', 'num']], $list,
        ['empty' => 'No sales yet.']), ['size' => 'two-thirds', 'flush' => true, 'action' => ui_button('All sales', admin_url(['view' => 'sales']), 'quiet', 'arrow')]);

    $steps = [
        ['Page visits', $funnel['visits']], ['Opened the booking pop-up', $funnel['popups']],
        ['Filled the form', $funnel['forms']], ['Paid for the masterclass (L1)', $funnel['paid']], ['Paid for the Edit Desk Lab (L2)', $funnel['l2']],
    ];
    $bars = [];
    foreach ($steps as [$label, $n]) {
        $bars[] = ['label' => $label, 'value' => $n, 'display' => num($n)];
    }
    $funnelCard = ui_card('Funnel', ui_bars($bars, (float) max($funnel['visits'], $funnel['forms'], $funnel['l2'], 1)),
        ['wide' => true, 'sub' => $d['range']['label'], 'action' => ui_button('Details', admin_url(['view' => 'funnel', 'range' => $d['range']['key'] === '30d' ? '' : $d['range']['key']]), 'quiet', 'arrow')]);

    $body .= ui_grid($fromCard, $monthCard, $chart, $moneyCard, $latestCard, $sessionCard, $funnelCard);
    if (!$issues) {
        $body .= '<p class="all-clear">' . icon('check') . 'Everything is working. Nothing needs you right now.</p>';
    }
    // A friendly greeting with the signed-in person's first name (none for the single password).
    $hour = (int) (new DateTimeImmutable('@' . $d['now']))->setTimezone(ist())->format('G');
    $greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $first = explode(' ', admin_display_name(admin_who()['user']))[0];
    return [
        'body'    => $body,
        'heading' => h($greet) . ($first !== '' ? ', <span class="greet-name">' . h($first) . '</span>' : ''),
        'intro'   => (new DateTimeImmutable('@' . $d['now']))->setTimezone(ist())->format('l, j F') . ' · How sales are going, and anything that needs you.',
    ];
};
