<?php
/** Ads: which campaigns and ads bring paying buyers, and (once connected) what they cost. */
return static function (array $d): array {
    $pdo = $d['pdo'];
    $config = $d['config'];
    $s = m_sales($d);

    [$cond, $args] = in_range($d['range'], 'created_at');
    [$condV, $argsV] = in_range($d['range'], 'day');
    // Bookings and visits for one tag column (or one SQL expression), merged by name.
    // Visits are counted from 29 Nov 2026, so older bookings show 0 visits.
    $by = static function (string $expr) use ($pdo, $d, $cond, $args, $condV, $argsV): array {
        $out = [];
        $blank = ['forms' => 0, 'paid' => 0, 'gross' => 0, 'views' => 0, 'popups' => 0];
        foreach (rows($pdo, "SELECT {$expr} AS name, COUNT(*) AS forms, COALESCE(SUM(status = 'paid'), 0) AS paid,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN amount_paise ELSE 0 END), 0) AS gross
            FROM bookings WHERE product = ? AND {$cond} GROUP BY 1", array_merge([$d['product']], $args)) as $r) {
            $out[(string) $r['name']] = ['forms' => (int) $r['forms'], 'paid' => (int) $r['paid'], 'gross' => (int) $r['gross']] + $blank;
        }
        try {
            $visits = rows($pdo, "SELECT {$expr} AS name, COALESCE(SUM(CASE WHEN name = 'view' THEN hits ELSE 0 END), 0) AS views,
                    COALESCE(SUM(CASE WHEN name = 'popup' THEN hits ELSE 0 END), 0) AS popups
                FROM visit_sources WHERE {$condV} GROUP BY 1", $argsV);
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
    $table = static function (array $list, string $empty, string $blankLabel = 'No tag (typed address, old DM links, plain shared links)'): string {
        $out = [];
        foreach ($list as $r) {
            $out[] = [
                $r['name'] === '' ? '<span class="muted">' . h($blankLabel) . '</span>' : '<span class="clip wide">' . h($r['name']) . '</span>',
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

    $campaigns = $by("COALESCE(utm_campaign, '')");
    $ads = $by("COALESCE(utm_content, '')");
    // Two groups only: links tagged organic, and everything else (the ads keep a plain link).
    // Meta's ad links carry the campaign ID (all digits) as utm_campaign; organic links carry utm_medium=organic.
    $isAd = "COALESCE(utm_campaign, '') REGEXP '^[0-9]{6,}$'";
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
    $campaignCard = ui_card('By campaign', $table($campaigns, 'No visits or bookings in this period.'), ['size' => 'two-thirds', 'flush' => true, 'sub' => 'From the utm_campaign tag, such as bio or reel_dm']);
    $adCard = ui_card('By reel or ad', $table($ads, 'No visits or bookings in this period.', 'No reel tag (bio and other links)'), ['wide' => true, 'flush' => true, 'sub' => 'From the utm_content tag, one row per reel']);

    return ['body' => $body . ui_grid($splitCard, $spendCard, $campaignCard, $capiCard, $adCard)];
};
