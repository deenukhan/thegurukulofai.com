<?php
/**
 * Reels & links: sales from your own tagged links (any tagged link that is not a Meta ad,
 * m_organic_sql), one row per reel DM or link, with each sale's time. New tags appear by
 * themselves on their first visit or sale. Ads are on the Ads page. WhatsApp and email
 * follow-ups are never a row: their sales count for the person's first source (m_credited_bookings).
 */
return static function (array $d): array {
    $pdo = $d['pdo'];
    $organic = m_organic_sql();
    $reels = m_by_tag($d, m_reel_key_sql(), $organic);

    // Every organic sale in the period, newest first: for the list, each reel's sales and "last sale".
    [$condP, $argsP] = in_range($d['range'], 'b.paid_at');
    $sales = rows($pdo, "SELECT " . m_reel_key_sql('b.') . " AS name, b.contact_id, c.name AS buyer, c.email,
            b.paid_at, b.amount_paise, b.addon, b.product, b.utm_medium, b.utm_campaign, b.utm_content
        FROM " . m_credited_bookings() . " b JOIN contacts c ON c.id = b.contact_id
        WHERE b.product IN (?, ?) AND b.status = 'paid' AND " . m_organic_sql('b.') . " AND {$condP} ORDER BY b.paid_at DESC", array_merge(m_products($d), $argsP));
    // Recordings bought later are in the lists and the revenue, but a "sale" here is a seat, so the visit-to-sale rate stays true.
    $seatCount = count(array_filter($sales, static fn($s) => !m_is_later($s)));
    $byReel = [];
    foreach ($sales as $s) {
        $byReel[$s['name']][] = $s;
    }
    $unix = static fn(string $at): int => (new DateTimeImmutable($at, ist()))->getTimestamp();
    $title = static function (string $name): array {
        [$place, $tag] = array_pad(explode('|', $name, 2), 2, '');
        return [$tag !== '' ? m_tag_name($tag) : m_place($place), m_place($place), $tag];
    };

    // ---------- KPIs ----------
    $visits = array_sum(array_column($reels, 'views'));
    $revenue = array_sum(array_map(static fn($s) => (int) $s['amount_paise'], $sales));
    $best = null;
    foreach ($reels as $r) {
        if ($r['paid'] > 0 && ($best === null || $r['paid'] > $best['paid'])) {
            $best = $r;
        }
    }
    $body = ui_kpis([
        ['label' => 'Sales from your links', 'value' => h(num($seatCount)), 'note' => $sales ? 'Last sale ' . ago($unix($sales[0]['paid_at']), $d['now']) : $d['range']['label']],
        ['label' => 'Revenue', 'value' => h(money($revenue)), 'note' => count($sales) > $seatCount ? 'With ' . m_later_text(count($sales) - $seatCount) : $d['range']['label']],
        ['label' => 'Visits from your links', 'value' => h(num($visits)), 'note' => $visits > 0 ? pct($seatCount, $visits) . ' of visits bought' : 'Counted from 29 Nov 2026'],
        ['label' => 'Best reel', 'value' => $best ? h($title($best['name'])[0]) : '<span class="muted">—</span>',
         'note' => $best ? num($best['paid']) . ' sale' . ($best['paid'] === 1 ? '' : 's') . ' · ' . money($best['gross']) : 'No sales yet'],
    ]);

    // ---------- Each reel ----------
    $rows = [];
    foreach ($reels as $r) {
        [$name, $place, $tag] = $title($r['name']);
        $mine = $byReel[$r['name']] ?? [];
        $list = '';
        foreach ($mine as $s) {
            $list .= '<li><span>' . h(when($s['paid_at'], 'D j M, g:i A')) . '</span>'
                . m_person(['contact_id' => $s['contact_id'], 'name' => $s['buyer'], 'email' => $s['email']])
                . '<b>' . (m_is_later($s) ? 'Recording ' : '') . h(money((int) $s['amount_paise'])) . '</b></li>';
        }
        $rate = $r['views'] > 0 && $r['paid'] <= $r['views'] ? pct($r['paid'], $r['views']) . ' of visits' : '';
        $rows[] = [
            '<strong title="' . h($tag) . '">' . h($name) . '</strong><small class="sub">' . h($place) . '</small>',
            h(num($r['views'])),
            ($mine ? '<details class="sales-of"><summary>' . h(num($r['paid'])) . '</summary><ul>' . $list . '</ul></details>' : h(num($r['paid'])))
                . ($rate !== '' && $r['paid'] > 0 ? '<small class="sub">' . h($rate) . '</small>' : ''),
            h(money($r['gross'])),
            $mine ? h(ago($unix($mine[0]['paid_at']), $d['now'])) . '<small class="sub">' . h(when($mine[0]['paid_at'], 'j M, g:i A')) . '</small>'
                : '<span class="muted">—</span>',
        ];
    }
    $reelCard = ui_card('Your reels and links', ui_table([['Reel or link', ''], ['Visits', 'num'], ['Sales', 'num'], ['Revenue', 'num'], ['Last sale', 'nowrap']],
        $rows, ['empty' => 'No visits or sales from your tagged links in this period.']),
        ['wide' => true, 'flush' => true, 'id' => 'reels', 'sub' => 'Click a number under Sales to see each sale and its time.']);

    // ---------- Sales by day ----------
    $chart = ui_card('Sales by day', ui_columns(m_daily_revenue($d, $organic), 'm_axis_money'),
        ['wide' => true, 'id' => 'days', 'sub' => 'From your reels and links. Hover a day for its sales.']);

    // ---------- Every sale ----------
    $list = [];
    foreach (array_slice($sales, 0, 50) as $s) {
        [$name, $place] = $title($s['name']);
        $list[] = [
            h(when($s['paid_at'], 'D j M, g:i A')) . '<small class="sub">' . h(ago($unix($s['paid_at']), $d['now'])) . '</small>',
            m_person(['contact_id' => $s['contact_id'], 'name' => $s['buyer'], 'email' => $s['email']])
                . '<small class="sub">' . h(m_is_later($s) ? 'Recording, bought later' : ($s['addon'] ? 'Ticket + add-on' : 'Ticket')) . '</small>',
            h($name) . '<small class="sub">' . h($place) . '</small>',
            h(money((int) $s['amount_paise'])),
        ];
    }
    $saleCard = ui_card('Every sale', ui_table([['When', 'nowrap'], ['Buyer', ''], ['From', ''], ['Amount', 'num']], $list,
        ['empty' => 'No sales from your links in this period.']), ['wide' => true, 'flush' => true, 'id' => 'sales', 'sub' => 'Newest first']);

    return ['body' => $body . ui_grid($reelCard, $chart, $saleCard)];
};
