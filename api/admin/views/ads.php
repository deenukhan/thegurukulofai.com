<?php
/** Ads: which campaigns and ads bring paying buyers, and (once connected) what they cost. */
return static function (array $d): array {
    $pdo = $d['pdo'];
    $config = $d['config'];
    $s = m_sales($d);

    [$cond, $args] = in_range($d['range'], 'created_at');
    [$condV, $argsV] = in_range($d['range'], 'day');
    // Bookings and visits for one tag column (or one SQL expression), merged by name. $where
    // narrows both (it may only name the tag columns, which both tables have).
    // Visits are counted from 29 Nov 2026, so older bookings show 0 visits.
    $by = static function (string $expr, string $where = '1 = 1') use ($pdo, $d, $cond, $args, $condV, $argsV): array {
        $out = [];
        $blank = ['forms' => 0, 'paid' => 0, 'gross' => 0, 'views' => 0, 'popups' => 0];
        foreach (rows($pdo, "SELECT {$expr} AS name, COUNT(*) AS forms, COALESCE(SUM(status = 'paid'), 0) AS paid,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN amount_paise ELSE 0 END), 0) AS gross
            FROM bookings WHERE product = ? AND {$cond} AND {$where} GROUP BY 1", array_merge([$d['product']], $args)) as $r) {
            $out[(string) $r['name']] = ['forms' => (int) $r['forms'], 'paid' => (int) $r['paid'], 'gross' => (int) $r['gross']] + $blank;
        }
        try {
            $visits = rows($pdo, "SELECT {$expr} AS name, COALESCE(SUM(CASE WHEN name = 'view' THEN hits ELSE 0 END), 0) AS views,
                    COALESCE(SUM(CASE WHEN name = 'popup' THEN hits ELSE 0 END), 0) AS popups
                FROM visit_sources WHERE {$condV} AND {$where} GROUP BY 1", $argsV);
        } catch (Throwable $e) {
            $visits = []; // table not made yet
        }
        foreach ($visits as $r) {
            $k = (string) $r['name'];
            $out[$k] = ($out[$k] ?? $blank);
            $out[$k]['views'] = (int) $r['views'];
            $out[$k]['popups'] = (int) $r['popups'];
        }
        uasort($out, static fn($a, $b) => [$b['paid'], $b['views'], $b['forms']] <=> [$a['paid'], $a['views'], $a['forms']]);
        $list = [];
        foreach (array_slice($out, 0, 25, true) as $name => $r) {
            $list[] = ['name' => (string) $name] + $r;
        }
        return $list;
    };
    $table = static function (array $list, string $empty, string $blankLabel = 'No tag (typed address, old DM links, plain shared links)', ?callable $label = null): string {
        $out = [];
        foreach ($list as $r) {
            $out[] = [
                $r['name'] === '' ? '<span class="muted">' . h($blankLabel) . '</span>'
                    : ($label !== null ? $label($r['name']) : '<span class="clip wide">' . h($r['name']) . '</span>'),
                h(num($r['views'])),
                h(num($r['popups'])),
                h(num($r['forms'])),
                h(num($r['paid'])),
                // Visits started on 29 Nov 2026, so a range with older sales can show more sales than visits.
                h($r['views'] > 0 && $r['paid'] <= $r['views'] ? pct($r['paid'], $r['views']) : '—'),
                h(money($r['gross'])),
            ];
        }
        return ui_table([['Name', ''], ['Visits', 'num'], ['Pop-ups', 'num'], ['Forms', 'num'], ['Paid', 'num'], ['Visit to sale', 'num'], ['Revenue', 'num']],
            $out, ['empty' => $empty]);
    };

    // Meta's ad links carry the campaign ID (all digits) as utm_campaign; organic links carry utm_medium=organic.
    $isAd = "COALESCE(utm_campaign, '') REGEXP '^[0-9]{6,}$'";
    $campaigns = $by("COALESCE(utm_campaign, '')", $isAd);
    $ads = $by("COALESCE(utm_content, '')", $isAd);
    // Each tagged reel or link: its place (reel_dm, bio) and its own tag, one row each.
    $reels = $by("CONCAT(COALESCE(utm_campaign, ''), '|', COALESCE(utm_content, ''))", "utm_medium = 'organic'");
    $split = $by("CASE WHEN {$isAd} THEN 'Ads (Meta campaign tag)' WHEN utm_medium = 'organic' THEN 'Organic (your tagged links)'
        WHEN COALESCE(utm_source, '') = '' AND COALESCE(utm_medium, '') = '' AND COALESCE(utm_campaign, '') = '' AND COALESCE(utm_content, '') = '' THEN ''
        ELSE 'Other tags (such as link_in_bio)' END");
    [$condP, $argsP] = in_range($d['range'], 'paid_at');
    $fromAds = row($pdo, "SELECT COUNT(*) AS seats, COALESCE(SUM(amount_paise), 0) AS gross FROM bookings
        WHERE product = ? AND status = 'paid' AND {$isAd} AND {$condP}", array_merge([$d['product']], $argsP));

    // ---- Spend from Meta, when connected ----
    $spend = null;
    $spendCard = '';
    if (admin_meta_ads_ready($config)) {
        $since = $d['range']['day'] ?? '2026-11-08';
        $until = (new DateTimeImmutable('@' . $d['now']))->setTimezone(ist())->format('Y-m-d');
        $meta = admin_meta_spend($config, $since, $until);
        if (!empty($meta['ok'])) {
            $spend = array_sum(array_column($meta['rows'], 'spend'));
            $rowsHtml = [];
            foreach ($meta['rows'] as $r) {
                $rowsHtml[] = ['<span class="clip wide">' . h($r['name']) . '</span>', h(money($r['spend'])), h(num($r['impressions'])),
                    h(num($r['clicks'])), h(num($r['purchases'])), h($r['purchases'] > 0 ? money(intdiv($r['spend'], $r['purchases'])) : '—')];
            }
            $spendCard = ui_card('Spend by campaign', ui_table([['Campaign', ''], ['Spend', 'num'], ['Shown', 'num'], ['Clicks', 'num'], ['Purchases (Meta)', 'num'], ['Cost per purchase', 'num']],
                $rowsHtml, ['empty' => 'No spend in this period.', 'note' => 'From Meta, checked ' . h(ago((int) $meta['at'], $d['now'])) . '. Meta counts purchases its own way, so they can differ from your sales.']),
                ['wide' => true, 'flush' => true]);
        } else {
            $spendCard = ui_card('Spend by campaign', ui_empty('Meta did not answer', (string) ($meta['error'] ?? 'Try again in a few minutes.')), ['wide' => true]);
        }
    } else {
        $spendCard = ui_card('Connect ad spend', '<div class="steps"><p>Add two lines to the <code>meta</code> block in the private config to see spend, cost per seat and return on ad spend here:</p>'
            . '<pre class="code">\'ad_account_id\' => \'737272332594464\',' . "\n" . '\'ads_token\'     => \'PASTE_A_READ_ONLY_ADS_TOKEN\',</pre>'
            . '<p class="muted">The token needs only the <strong>ads_read</strong> permission. Create it in Meta Business Settings, under System users. Until then, this page shows sales by ad tag only.</p></div>',
            ['wide' => true]);
    }

    $seats = (int) $fromAds['seats'];
    $body = ui_kpis([
        ['label' => 'Ad spend', 'value' => $spend === null ? '<span class="muted">—</span>' : h(money($spend)), 'note' => $spend === null ? 'Not connected yet' : $d['range']['label']],
        ['label' => 'Seats from ads', 'value' => h(num($seats)), 'note' => pct($seats, $s['seats']) . ' of all seats (Meta campaign tag)'],
        ['label' => 'Cost per seat', 'value' => $spend !== null && $seats > 0 ? h(money(intdiv($spend, $seats))) : '<span class="muted">—</span>', 'note' => 'Spend ÷ seats from ads'],
        ['label' => 'Return on ad spend', 'value' => $spend ? h(number_format((int) $fromAds['gross'] / $spend, 2) . '×') : '<span class="muted">—</span>', 'note' => 'Revenue from ads ÷ spend'],
    ]);

    // ---- Purchases sent to Meta by the server ----
    $paid = rows($pdo, "SELECT payment_id FROM bookings WHERE product = ? AND status = 'paid' AND {$condP}", array_merge([$d['product']], $argsP));
    $metaOk = $metaFail = $metaNone = 0;
    foreach ($paid as $p) {
        $m = admin_confirmation($config, $p['payment_id'])['meta'];
        $m === 'ok' ? $metaOk++ : ($m === 'failed' ? $metaFail++ : $metaNone++);
    }
    $capi = ui_bars([
        ['label' => 'Sent to Meta', 'value' => $metaOk, 'display' => num($metaOk)],
        ['label' => 'Meta refused', 'value' => $metaFail, 'display' => num($metaFail)],
        ['label' => 'Not sent', 'value' => $metaNone, 'display' => num($metaNone), 'sub' => 'Before tracking was on, or switched off'],
    ], (float) max(count($paid), 1));
    $capiCard = ui_card('Purchases reported to Meta', $capi, ['size' => 'third', 'sub' => 'From the server, so ad blockers can\'t hide them']);

    $splitCard = ui_card('Ads vs organic', $table($split, 'No visits or bookings in this period.', 'No tag (old DM links, typed address, plain shared links)'),
        ['wide' => true, 'flush' => true, 'sub' => 'Ads are links with Meta\'s campaign ID; organic links carry utm_medium=organic. Visits are counted from 29 Nov 2026.']);
    $reelLabel = static function (string $name): string {
        [$place, $tag] = array_pad(explode('|', $name, 2), 2, '');
        return '<strong>' . h($tag !== '' ? m_tag_name($tag) : m_place($place)) . '</strong>'
            . '<small class="sub">' . h(m_place($place) . ($tag !== '' ? ' · ' . $tag : '')) . '</small>';
    };
    $reelCard = ui_card('Your reels and links', $table($reels, 'No visits or sales from your tagged links in this period.', '', $reelLabel),
        ['wide' => true, 'flush' => true, 'id' => 'reels', 'sub' => 'One row per tagged reel DM or link (utm_medium=organic), best sellers first. Visits are counted from 29 Nov 2026.']);

    // The latest sales, each with where it came from.
    [$condS, $argsS] = in_range($d['range'], 'b.paid_at');
    $latest = [];
    foreach (rows($pdo, "SELECT b.contact_id, c.name, c.email, b.paid_at, b.amount_paise, b.addon, b.session_at,
            b.utm_source, b.utm_medium, b.utm_campaign, b.utm_content
        FROM bookings b JOIN contacts c ON c.id = b.contact_id
        WHERE b.product = ? AND b.status = 'paid' AND {$condS} ORDER BY b.paid_at DESC LIMIT 25", array_merge([$d['product']], $argsS)) as $b) {
        $kind = m_is_ad($b) ? ui_pill('Ad', 'info') : (($b['utm_medium'] ?? '') === 'organic' ? ui_pill('Organic', 'good')
            : (array_filter([$b['utm_source'], $b['utm_campaign'], $b['utm_content']]) ? ui_pill('Other tag', 'neutral') : ui_pill('No tag', 'neutral')));
        $latest[] = [
            h(when($b['paid_at'], 'j M, g:i A')),
            m_person($b) . '<small class="sub">' . h($b['addon'] ? 'Ticket + add-on' : 'Ticket') . ' · ' . h(session_label($b['session_at'])) . '</small>',
            $kind . ' <span class="clip">' . h(array_filter([$b['utm_source'], $b['utm_campaign'], $b['utm_content']]) ? m_source($b) : 'typed address or plain link') . '</span>',
            h(money((int) $b['amount_paise'])),
        ];
    }
    $latestCard = ui_card('Latest sales and where they came from', ui_table([['Paid', 'muted nowrap'], ['Buyer', ''], ['Came from', ''], ['Amount', 'num']],
        $latest, ['empty' => 'No sales in this period.']), ['wide' => true, 'flush' => true, 'id' => 'latest', 'sub' => 'The 25 newest in this period']);

    $campaignCard = ui_card('Ads: by campaign', $table($campaigns, 'No ad visits or sales in this period.'), ['size' => 'two-thirds', 'flush' => true, 'sub' => 'Meta campaign ID, from the ad link']);
    $adCard = ui_card('Ads: by ad', $table($ads, 'No ad visits or sales in this period.', 'No ad ID'), ['wide' => true, 'flush' => true, 'sub' => 'Meta ad ID, from the ad link. The same IDs are in Ads Manager.']);

    return ['body' => $body . ui_grid($splitCard, $reelCard, $latestCard, $spendCard, $campaignCard, $capiCard, $adCard)];
};
