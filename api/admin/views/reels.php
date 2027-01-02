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
    // L2 payments of people who first came from one of these links join the same lists.
    $l2 = m_lab_tagged($d, m_reel_key_sql(), $organic);
    $l2Gross = array_sum(array_map(static fn(array $s): int => (int) $s['amount_paise'], $l2));
    $sales = array_merge($sales, array_map(static fn(array $s): array => $s + ['l2' => true], $l2));
    usort($sales, static fn(array $x, array $y): int => $y['paid_at'] <=> $x['paid_at']);
    $isL2 = static fn(array $s): bool => isset($s['l2']);
    $saleTime = static fn(array $s, string $day): string => when($s['paid_at'], $isL2($s) && $s['source'] === 'manual' ? $day : $day . ', g:i A');
    // Recordings bought later are in the lists and the revenue, but a "sale" here is a seat, so the visit-to-sale rate stays true.
    $seats = array_values(array_filter($sales, static fn($s) => !$isL2($s) && !m_is_later($s)));
    $seatCount = count($seats);
    $byReel = [];
    foreach ($sales as $s) {
        $byReel[mb_strtolower($s['name'])][] = $s;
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
        ['label' => 'Sales from your links', 'value' => h(num($seatCount)), 'note' => $seats ? 'Last sale ' . ago($unix($seats[0]['paid_at']), $d['now']) : $d['range']['label']],
        ['label' => 'Revenue', 'value' => h(money($revenue)), 'note' => 'L1 ' . money($revenue - $l2Gross) . ' · L2 ' . money($l2Gross),
         'note2' => count($sales) - count($l2) > $seatCount ? 'With ' . m_later_text(count($sales) - count($l2) - $seatCount) : ''],
        ['label' => 'Visits from your links', 'value' => h(num($visits)), 'note' => $visits > 0 ? pct($seatCount, $visits) . ' of visits bought' : 'Counted from 29 Nov 2026'],
        ['label' => 'Best reel', 'value' => $best ? h($title($best['name'])[0]) : '<span class="muted">—</span>',
         'note' => $best ? num($best['paid']) . ' sale' . ($best['paid'] === 1 ? '' : 's') . ' · ' . money($best['gross']) : 'No seats sold in this period'],
    ]);

    // ---------- Each reel ----------
    $rows = [];
    foreach ($reels as $r) {
        [$name, $place, $tag] = $title($r['name']);
        $mine = $byReel[mb_strtolower($r['name'])] ?? [];
        $list = '';
        foreach ($mine as $s) {
            $list .= '<li><span>' . h($saleTime($s, 'D j M')) . '</span>'
                . m_person(['contact_id' => $s['contact_id'], 'name' => $s['buyer'], 'email' => $s['email']])
                . '<b>' . ($isL2($s) ? 'L2 ' : (m_is_later($s) ? 'Recording ' : '')) . h(money((int) $s['amount_paise'])) . '</b></li>';
        }
        $rate = $r['views'] > 0 && $r['paid'] <= $r['views'] ? pct($r['paid'], $r['views']) . ' of visits' : '';
        $rows[] = [
            '<strong title="' . h($tag) . '">' . h($name) . '</strong><small class="sub">' . h($place) . '</small>',
            h(num($r['views'])),
            ($mine ? '<details class="sales-of"><summary>' . h(num($r['paid']) . ($r['paid'] === 0 && $r['l2_gross'] > 0 ? ' + L2' : '')) . '</summary><ul>' . $list . '</ul></details>' : h(num($r['paid'])))
                . ($rate !== '' && $r['paid'] > 0 ? '<small class="sub">' . h($rate) . '</small>' : ''),
            h(money($r['gross'])),
            $r['l2_gross'] > 0 ? h(money($r['l2_gross'])) : '<span class="muted">' . h(money(0)) . '</span>',
            $mine ? h(ago($unix($mine[0]['paid_at']), $d['now'])) . '<small class="sub">' . h($saleTime($mine[0], 'j M')) . '</small>'
                : '<span class="muted">—</span>',
        ];
    }
    $reelCard = ui_card('Your reels and links', ui_table([['Reel or link', ''], ['Visits', 'num'], ['Sales', 'num'], ['L1 revenue', 'num'], ['L2 revenue', 'num'], ['Last sale', 'nowrap']],
        $rows, ['empty' => 'No visits or sales from your tagged links in this period.']),
        ['wide' => true, 'flush' => true, 'id' => 'reels', 'sub' => 'Click a number under Sales to see each sale and its time. L2 counts for the link that first brought the person.']);

    // ---------- Sales by day ----------
    $chart = ui_card('Sales by day', ui_columns(m_daily_revenue($d, $organic, $l2), 'm_axis_money'),
        ['wide' => true, 'id' => 'days', 'sub' => 'From your reels and links. Hover a day for its sales.']);

    // ---------- Every sale ----------
    $list = [];
    foreach (array_slice($sales, 0, 50) as $s) {
        [$name, $place] = $title($s['name']);
        $list[] = [
            h($saleTime($s, 'D j M')) . '<small class="sub">' . h(ago($unix($s['paid_at']), $d['now'])) . '</small>',
            m_person(['contact_id' => $s['contact_id'], 'name' => $s['buyer'], 'email' => $s['email']])
                . '<small class="sub">' . h($isL2($s) ? 'Edit Desk Lab (L2)' : (m_is_later($s) ? 'Recording, bought later' : ($s['addon'] ? 'Ticket + add-on' : 'Ticket'))) . '</small>',
            h($name) . '<small class="sub">' . h($place) . '</small>',
            h(money((int) $s['amount_paise'])),
        ];
    }
    $saleCard = ui_card('Every sale', ui_table([['When', 'nowrap'], ['Buyer', ''], ['From', ''], ['Amount', 'num']], $list,
        ['empty' => 'No sales from your links in this period.']), ['wide' => true, 'flush' => true, 'id' => 'sales', 'sub' => 'Newest first']);

    return ['body' => $body . ui_grid($reelCard, $chart, $saleCard)];
};
