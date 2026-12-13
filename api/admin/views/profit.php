<?php
/**
 * Profit: what the masterclass made after Razorpay's fees, refunds, Meta ad spend and
 * WhatsApp, for the period and day by day. Ad spend is Meta's figure before GST (Deenu
 * claims the GST back). WhatsApp is our estimate. Recordings bought later on the Payment Page
 * are in it, but are not seats. Fixed costs (Zoom, tools, team) and the 1:1 offer are not.
 */
return static function (array $d): array {
    [$start, $end] = m_money_period($d);
    $prev = m_money_before($d, $start, $end);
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
        $profit = $n['gross'] - $n['fees'] - $n['refunded'] - $n['wa'] - ($adsOk ? $n['ads'] : 0);
        $list[] = ['day' => $day, 'profit' => $profit] + $n;
    }

    if (($_GET['export'] ?? '') === 'csv') {
        tg_audit($d['config'], admin_actor(), 'export_csv', 'profit: ' . count($list) . ' days, ' . $d['range']['label']);
        $rs = static fn(int $paise): string => number_format($paise / 100, 2, '.', '');
        $lines = [];
        foreach ($list as $r) {
            $lines[] = [$r['day'], $r['seats'], $rs($r['gross']), $rs($r['fees']), $r['fee_missing'], $rs($r['refunded']),
                $adsOk ? $rs($r['ads']) : '', $rs($r['wa']), $rs($r['profit']), $r['later']];
        }
        send_csv('masterclass-profit-' . date('Y-m-d') . '.csv', ['day', 'seats', 'revenue_rs', 'razorpay_fee_rs', 'fees_not_known_yet',
            'refunded_rs', 'meta_ad_spend_rs', 'whatsapp_estimate_rs', $adsOk ? 'profit_rs' : 'profit_before_ads_rs', 'recordings_later'], $lines);
    }

    $split = m_money_split($d, $t, $start, $end);
    $organic = $split['organic'];
    $margin = $t['gross'] > 0 ? (int) round($t['profit'] / $t['gross'] * 100) : null;
    $body = ui_kpis([
        ['label' => $adsOk ? 'Profit' : 'Profit before ads', 'value' => h(m_signed($t['profit'])),
         'note2' => $organic['gross'] > 0 ? m_signed($organic['profit']) . ' from organic · ' . $organic['seats'] . ' seat' . ($organic['seats'] === 1 ? '' : 's') : 'No organic sales in this period',
         'note' => $adsOk ? 'After fees, refunds, ads and WhatsApp' : ($money['ads'] === 'error' ? 'Meta did not answer, so ads are left out' : 'Meta not connected, so ads are left out'),
         'trend' => $b !== null && $b['profit_full'] ? m_trend_profit($t['profit'], $b['profit'], $vs) : null],
        ['label' => 'Revenue', 'value' => h(money($t['gross'])), 'note' => num($t['seats']) . ' seat' . ($t['seats'] === 1 ? '' : 's') . ($t['later'] > 0 ? ' + ' . m_later_text($t['later']) : '') . ' · ' . $d['range']['label'],
         'trend' => $b !== null ? m_trend($t['gross'], $b['gross'], $vs) : null],
        ['label' => 'Costs', 'value' => h(money($t['costs'])), 'note' => $adsOk ? 'Fees, refunds, ads and WhatsApp' : 'Fees, refunds and WhatsApp',
         'trend' => $b !== null && $b['profit_full'] ? m_trend_cost($t['costs'], $b['costs'], $vs) : null],
        ['label' => 'Margin', 'value' => $margin === null ? '<span class="muted">—</span>' : h(($margin < 0 ? '−' . -$margin : $margin) . '%'),
         'note' => 'Profit ÷ revenue', 'tone' => $margin !== null && $margin < 0 ? 'bad' : null],
    ]);

    $note = 'Ad spend is the whole Meta ad account, before GST. WhatsApp is our estimate. Not counted: Zoom, tools, team pay, and the 1:1 offer.';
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

    // Where the profit came from: ads, organic, no tag.
    $srcRows = [];
    foreach ([['ads', 'From ads', 'Meta campaign tag'], ['organic', 'Organic', 'Your tagged links: reel DMs, bio'], ['none', 'No tag', 'Typed address, old or plain links, and WhatsApp or email follow-ups with no ad or tagged link in the 30 days before']] as [$k, $label, $what]) {
        $n = $split[$k];
        $isAds = $k === 'ads';
        $profitCell = $k === 'none'
            ? '<span class="muted">' . h(m_signed($n['profit'])) . '</span>'
            : '<strong class="' . ($n['profit'] < 0 ? 'tone-bad' : 'tone-good') . '">' . h(m_signed($n['profit'])) . '</strong>';
        $srcRows[] = [
            '<strong>' . h($label) . '</strong><small class="sub">' . h($what) . '</small>',
            h(num($n['seats'])) . ($n['later'] > 0 ? '<small class="sub">' . h('+ ' . m_later_text($n['later'])) . '</small>' : ''),
            h(money($n['gross'])),
            ($n['fees'] + $n['refunded']) > 0 ? '−' . h(money($n['fees'] + $n['refunded'])) : '<span class="muted">' . money(0) . '</span>',
            $isAds ? ($adsOk ? ($t['ads'] > 0 ? '−' . h(money((int) $t['ads'])) : '<span class="muted">' . money(0) . '</span>') : '<span class="muted">—</span>') : '<span class="muted">—</span>',
            $isAds && !$adsOk ? '<span class="muted">' . h(m_signed($n['profit'])) . ' before ads</span>' : $profitCell,
        ];
    }
    $srcCard = ui_card('Where the profit came from', ui_table([['Source', ''], ['Seats', 'num'], ['Revenue', 'num'], ['Fees and refunds', 'num'],
        ['Ad spend', 'num'], ['Profit', 'num']], $srcRows),
        ['wide' => true, 'flush' => true, 'sub' => 'Organic counts only sales from your tagged links. "No tag" is kept apart, because some of those are ad buyers whose link tags Instagram dropped. WhatsApp (' . money($t['wa']) . ') is in the total profit only.']);

    // Day by day.
    $less = static fn(int $paise): string => $paise > 0 ? '−' . money($paise) : '<span class="muted">' . money(0) . '</span>';
    $cells = [];
    foreach ($list as $r) {
        $cells[] = [
            '<span class="nowrap">' . h((new DateTimeImmutable($r['day'], ist()))->format('D j M')) . '</span>',
            h(num($r['seats'])) . ($r['later'] > 0 ? '<small class="sub">' . h('+ ' . m_later_text($r['later'])) . '</small>' : ''),
            h(money($r['gross'])),
            $less($r['fees']) . ($r['fee_missing'] > 0 ? '<small class="sub">' . h($r['fee_missing'] . ' to come') . '</small>' : ''),
            $less($r['refunded']),
            $adsOk ? $less($r['ads']) : '<span class="muted">—</span>',
            $less($r['wa']),
            '<strong class="' . ($r['profit'] < 0 ? 'tone-bad' : '') . '">' . h(m_signed($r['profit'])) . '</strong>',
            $adsOk && $r['ads'] > 0 ? h(number_format($r['ads_gross'] / $r['ads'], 1) . '×') : '<span class="muted">—</span>',
        ];
    }
    $dayCard = ui_card('Day by day', ui_table([['Day', ''], ['Seats', 'num'], ['Revenue', 'num'], ['Razorpay fees', 'num'], ['Refunds', 'num'],
        ['Ad spend', 'num'], ['WhatsApp', 'num'], [$adsOk ? 'Profit' : 'Before ads', 'num'], ['Return', 'num']], $cells,
        ['empty' => 'Nothing in this period.']), ['wide' => true, 'flush' => true, 'sub' => 'Newest first. Refunds sit on the day of the sale they belong to. Return is ad sales ÷ ad spend.']);

    return [
        'body'    => $body . ui_grid($moneyCard, $chart, $srcCard, $dayCard),
        'actions' => ui_button('Download CSV', admin_url(['view' => 'profit', 'range' => $d['range']['key'] === '30d' ? '' : $d['range']['key'], 'export' => 'csv']), 'quiet', 'download'),
    ];
};
