<?php
/**
 * Profit: what L1 (the masterclass) and L2 (The Edit Desk Lab) made after Razorpay's fees,
 * refunds, Meta ad spend, WhatsApp and the running costs listed at the bottom (Zoom and any
 * others Deenu adds), for the period and day by day. Ad spend is Meta's figure before GST (Deenu
 * claims the GST back). WhatsApp is our estimate. Recordings bought later on the Payment Page
 * are in it, but are not seats. The 1:1 offers are not in it. See lib/money.php.
 */
return static function (array $d): array {
    [$start, $end] = m_money_period($d);
    $prev = admin_range_before($d['range']);
    $chartStart = m_chart_days($d)[0]->format('Y-m-d');
    $money = m_money_days($d, min($start, $chartStart, $prev[0] ?? $start), $end);
    $t = m_money_sum($money, $start, $end);
    $b = $prev !== null ? m_money_sum($money, $prev[0], $prev[1]) : null;
    $vs = admin_range_vs($d['range']);
    $adsOk = $money['ads'] === 'ok';

    // Every day of the period, newest first (the CSV and the table share these rows).
    $list = [];
    foreach (array_reverse($money['days'], true) as $day => $n) {
        if ($day < $start || $day > $end) {
            continue;
        }
        $list[] = ['day' => $day, 'profit' => m_day_profit($n, $adsOk)] + $n;
    }

    if (($_GET['export'] ?? '') === 'csv') {
        tg_audit($d['config'], admin_actor(), 'export_csv', 'profit: ' . count($list) . ' days, ' . $d['range']['label']);
        $rs = static fn(int $paise): string => number_format($paise / 100, 2, '.', '');
        $lines = [];
        foreach ($list as $r) {
            $lines[] = [$r['day'], $r['seats'], $rs($r['gross']), $rs($r['fees']), $r['fee_missing'], $rs($r['refunded']),
                $adsOk ? $rs($r['ads']) : '', $rs($r['wa']), $rs($r['profit']), $r['later'],
                $rs($r['gross'] - $r['l2_gross']), $rs($r['l2_gross']), $r['l2_n'], $rs($r['cost']), $rs($r['ads_gross']), $rs($r['l2_ads_gross'])];
        }
        send_csv('masterclass-profit-' . date('Y-m-d') . '.csv', ['day', 'seats', 'revenue_rs', 'razorpay_fee_rs', 'fees_not_known_yet',
            'refunded_rs', 'meta_ad_spend_rs', 'whatsapp_estimate_rs', $adsOk ? 'profit_rs' : 'profit_before_ads_rs', 'recordings_later',
            'l1_revenue_rs', 'l2_revenue_rs', 'l2_payments', 'running_costs_rs', 'l1_from_ads_rs', 'l2_from_ads_rs'], $lines);
    }

    $split = m_money_split($d, $t, $start, $end);
    $organic = $split['organic'];
    $margin = $t['gross'] > 0 ? (int) round($t['profit'] / $t['gross'] * 100) : null;
    $body = ui_kpis([
        ['label' => $adsOk ? 'Profit' : 'Profit before ads', 'value' => h(m_signed($t['profit'])),
         'note2' => m_profit_note($t),
         'note3' => $organic['gross'] + $organic['l2_gross'] > 0 ? m_signed($organic['profit']) . ' from organic · ' . $organic['seats'] . ' seat' . ($organic['seats'] === 1 ? '' : 's') . ($organic['l2_gross'] > 0 ? ' + L2' : '') : 'No organic sales in this period',
         'note' => $adsOk ? 'After fees, refunds, ads, WhatsApp and running costs' : ($money['ads'] === 'error' ? 'Meta did not answer, so ads are left out' : 'Meta not connected, so ads are left out'),
         'trend' => $b !== null && $b['profit_full'] ? m_trend_profit($t['profit'], $b['profit'], $vs) : null],
        ['label' => 'Revenue', 'value' => h(money($t['gross'])), 'note' => m_offer_note($t),
         'trend' => $b !== null ? m_trend($t['gross'], $b['gross'], $vs) : null],
        ['label' => 'Costs', 'value' => h(money($t['costs'])), 'note' => $adsOk ? 'Fees, refunds, ads, WhatsApp and running costs' : 'Fees, refunds, WhatsApp and running costs',
         'trend' => $b !== null && $b['profit_full'] ? m_trend_cost($t['costs'], $b['costs'], $vs) : null],
        ['label' => 'Margin', 'value' => $margin === null ? '<span class="muted">—</span>' : h(($margin < 0 ? '−' . -$margin : $margin) . '%'),
         'note' => 'Profit ÷ revenue', 'tone' => $margin !== null && $margin < 0 ? 'bad' : null],
    ]);

    $note = 'Ad spend is the whole Meta ad account, before GST. WhatsApp is our estimate. Not counted: the 1:1 calls and 1:1 setup, and any cost not in your list below.';
    $moneyCard = ui_card('Where the money went', m_money_facts($t, $money) . '<p class="table-note">' . h($note) . '</p>',
        ['size' => 'third', 'sub' => $d['range']['label']]);

    if ($adsOk) {
        $chartBody = ui_columns(m_money_points($d, $money, static fn(array $n): int => $n['ads']), 'm_axis_money');
        $chartTitle = 'Ad spend by day';
        $chartSub = 'Hover a day for revenue and profit. From Meta, checked ' . ago((int) $money['ads_at'], $d['now']) . '.';
    } else {
        $chartBody = ui_columns(m_money_points($d, $money, static fn(array $n): int => $n['gross']), 'm_axis_money');
        $chartTitle = 'Revenue by day';
        $chartSub = $money['ads'] === 'error' ? 'Meta did not answer: ' . $money['ads_error'] : 'Connect Meta on the Ads page to see ad spend here.';
    }
    $chart = ui_card($chartTitle, $chartBody, ['size' => 'two-thirds', 'sub' => $chartSub,
        'action' => ui_button('Ads', admin_url(['view' => 'ads', 'range' => $d['range']['key'] === '30d' ? '' : $d['range']['key']]), 'quiet', 'arrow')]);

    $offerCard = ui_card('Where the money came from', m_offer_table($t), ['wide' => true, 'flush' => true, 'sub' => $d['range']['label'] . '. All Meta ads sell the masterclass, so ad spend sits with L1.',
        'action' => ui_button('L2 payments', admin_url(['view' => 'lab']), 'quiet', 'arrow')]);

    // Where the profit came from: ads, organic, no tag, with L1 and L2 apart.
    $srcRows = [];
    foreach ([['ads', 'From ads', 'Meta campaign tag'], ['organic', 'Organic', 'Your tagged links: reel DMs, bio'], ['none', 'No tag', 'Typed address, old or plain links, and WhatsApp or email follow-ups with no ad or tagged link in the 30 days before. L2 buyers with no masterclass booking are here too']] as [$k, $label, $what]) {
        $n = $split[$k];
        $isAds = $k === 'ads';
        $profitCell = $k === 'none'
            ? '<span class="muted">' . h(m_signed($n['profit'])) . '</span>'
            : '<strong class="' . ($n['profit'] < 0 ? 'tone-bad' : 'tone-good') . '">' . h(m_signed($n['profit'])) . '</strong>';
        $srcRows[] = [
            '<strong>' . h($label) . '</strong><small class="sub">' . h($what) . '</small>',
            h(num($n['seats'])) . ($n['later'] > 0 ? '<small class="sub">' . h('+ ' . m_later_text($n['later'])) . '</small>' : ''),
            h(money($n['gross'])),
            $n['l2_gross'] > 0 ? h(money($n['l2_gross'])) . '<small class="sub">' . $n['l2_n'] . ' payment' . ($n['l2_n'] === 1 ? '' : 's') . '</small>' : '<span class="muted">' . money(0) . '</span>',
            ($n['fees'] + $n['refunded']) > 0 ? '−' . h(money($n['fees'] + $n['refunded'])) : '<span class="muted">' . money(0) . '</span>',
            $isAds ? ($adsOk ? ($t['ads'] > 0 ? '−' . h(money((int) $t['ads'])) : '<span class="muted">' . money(0) . '</span>') : '<span class="muted">—</span>') : '<span class="muted">—</span>',
            $isAds && !$adsOk ? '<span class="muted">' . h(m_signed($n['profit'])) . ' before ads</span>' : $profitCell,
        ];
    }
    $srcCard = ui_card('Where the profit came from', ui_table([['Source', 'cell-name'], ['Seats', 'num'], ['L1 revenue', 'num'], ['L2 revenue', 'num'], ['Fees and refunds', 'num'],
        ['Ad spend', 'num'], ['Profit', 'num']], $srcRows),
        ['wide' => true, 'flush' => true, 'sub' => 'L1 and L2, before WhatsApp and running costs. An L2 sale counts for what first brought that person to the masterclass. Organic counts only sales from your tagged links. "No tag" is kept apart, because some of those are ad buyers whose link tags Instagram dropped.']);

    // Day by day.
    $less = static fn(int $paise): string => $paise > 0 ? '−' . money($paise) : '<span class="muted">' . money(0) . '</span>';
    $cells = [];
    foreach ($list as $r) {
        $cells[] = [
            '<span class="nowrap">' . h((new DateTimeImmutable($r['day'], ist()))->format('D j M')) . '</span>',
            h(num($r['seats'])) . ($r['later'] > 0 ? '<small class="sub">' . h('+ ' . m_later_text($r['later'])) . '</small>' : ''),
            h(money($r['gross'])) . ($r['l2_gross'] > 0 ? '<small class="sub">L2 ' . h(money($r['l2_gross'])) . '</small>' : ''),
            $less($r['fees']) . ($r['fee_missing'] > 0 ? '<small class="sub">' . h($r['fee_missing'] . ' to come') . '</small>' : ''),
            $less($r['refunded']),
            $adsOk ? $less($r['ads']) : '<span class="muted">—</span>',
            $less($r['wa']),
            $less($r['cost']),
            '<strong class="' . ($r['profit'] < 0 ? 'tone-bad' : '') . '">' . h(m_signed($r['profit'])) . '</strong>',
            $adsOk && $r['ads'] > 0 ? h(m_times($r['ads_gross'], $r['ads'])) . ($r['l2_ads_gross'] > 0 ? '<small class="sub">with L2 ' . h(m_times($r['ads_gross'] + $r['l2_ads_gross'], $r['ads'])) . '</small>' : '') : '<span class="muted">—</span>',
        ];
    }
    $dayCard = ui_card('Day by day', ui_table([['Day', ''], ['Seats', 'num'], ['Revenue', 'num'], ['Razorpay fees', 'num'], ['Refunds', 'num'],
        ['Ad spend', 'num'], ['WhatsApp', 'num'], ['Running costs', 'num'], [$adsOk ? 'Profit' : 'Before ads', 'num'], ['Return', 'num']], $cells,
        ['empty' => 'Nothing in this period.']), ['wide' => true, 'flush' => true, 'sub' => 'Newest first. Refunds sit on the day of the sale they belong to. Return is masterclass sales from ads ÷ ad spend; with L2 adds what L2 buyers from ads paid that day.']);

    $monthCard = ui_card('Month by month', m_month_table($d), ['wide' => true, 'flush' => true, 'id' => 'months', 'sub' => 'Every month since the first sale, whatever period is picked above. Open a month to see all of it. Other costs are WhatsApp and the running costs.']);

    // ---- Running costs: what Deenu pays every month or paid once ----
    $confirm = '';
    $costRows = [];
    $today = substr(tg_ist($d['now']), 0, 10);
    $dayText = static fn(string $day): string => (new DateTimeImmutable($day, ist()))->format('j M Y');
    $here = ['view' => 'profit', 'range' => $d['range']['key'] === '30d' ? '' : $d['range']['key']];
    foreach ($money['costs'] as $c) {
        $monthly = $c['kind'] === 'monthly';
        if ((int) $c['id'] === (int) ($_GET['ask'] ?? 0)) {
            $confirm = ui_confirm('Delete ' . $c['label'] . '?', '<p>It goes from every day, past ones too, so past profit changes. This cannot be undone.'
                . ($monthly && $c['to_day'] === null ? ' To keep the past and only end it, press Stop instead.' : '') . '</p>',
                ui_post('cost_delete', ['id' => $c['id'], '#' => 'costs'], ui_code_input(), 'Delete it', 'primary', 'inline'), admin_url($here) . '#costs');
        }
        $costRows[] = [
            '<strong>' . h($c['label']) . '</strong><small class="sub">' . h($c['offer'] === 'both' ? 'Shared by L1 and L2' : M_COST_FOR[$c['offer']]) . '</small>',
            h(money((int) $c['amount_paise'])) . '<small class="sub">' . ($monthly ? 'a month' : 'once') . '</small>',
            h($monthly ? 'From ' . $dayText($c['from_day']) . ($c['to_day'] !== null ? ' to ' . $dayText($c['to_day']) : '') : $dayText($c['from_day'])),
            $less(m_cost_between($c, $start, $end)),
            admin_read_only() ? '' : '<div class="row-actions">' . ($monthly && $c['to_day'] === null ? ui_post('cost_stop', ['id' => $c['id'], '#' => 'costs'], ui_code_input(), 'Stop', 'quiet', 'inline') : '')
                . '<a class="row-link" href="' . h(admin_url($here + ['ask' => (int) $c['id']])) . '#confirm">Delete</a></div>',
        ];
    }
    $addCost = ui_post('cost_add', ['#' => 'costs'],
        '<div class="form-row">' . ui_field('What is it?', 'label', 'maxlength="60" required placeholder="Zoom"')
        . ui_field('Amount (₹)', 'amount', 'inputmode="decimal" maxlength="14" required placeholder="12000"')
        . ui_select('How often', 'kind', ['monthly' => 'Every month', 'once' => 'Once'], 'monthly')
        . ui_select('For', 'offer', M_COST_FOR, 'both')
        . ui_field('From, or the day you paid', 'day', 'type="date" required min="' . TG_COSTS_SINCE . '" max="' . h((new DateTimeImmutable($today, ist()))->modify('+1 day')->format('Y-m-d')) . '" value="' . h($today) . '"') . '</div>' . ui_code_input(),
        'Add cost', 'primary', 'stack');
    $costCard = ui_card('Running costs', ui_table([['Cost', 'cell-name'], ['Amount', 'num'], ['Counts', 'nowrap'], ['In this period', 'num'], ['', 'num']], $costRows,
        ['empty' => 'No running costs yet.', 'note' => 'A monthly cost is spread over the days of its month, so a full month is exactly its amount and today only carries its share. If a price changes, stop the old one (today still counts) and add the new one from tomorrow.'])
        . ($addCost !== '' ? '<div class="card-pad">' . $addCost . '</div>' : ''), ['wide' => true, 'flush' => true, 'id' => 'costs', 'sub' => 'Zoom, tools, team: whatever you add here comes off the profit.']);

    return [
        'body'    => $body . ui_grid(...array_filter([$confirm, $offerCard, $monthCard, $moneyCard, $chart, $srcCard, $costCard, $dayCard])),
        'actions' => ui_button('Download CSV', admin_url(['view' => 'profit', 'range' => $d['range']['key'] === '30d' ? '' : $d['range']['key'], 'export' => 'csv']), 'quiet', 'download'),
    ];
};
