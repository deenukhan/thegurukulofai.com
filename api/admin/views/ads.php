<?php
/** Ads: which campaigns and ads bring paying buyers, and (once connected) what they cost. */
return static function (array $d): array {
    $pdo = $d['pdo'];
    $config = $d['config'];
    $s = m_sales($d);

    $by = static fn(string $expr, string $where = '1 = 1'): array => m_by_tag($d, $expr, $where);
    $table = static function (array $list, string $empty, string $blankLabel = 'No tag (typed address, old DM links, plain shared links)', ?callable $label = null): string {
        $out = [];
        foreach ($list as $r) {
            $out[] = [
                $r['name'] === '' ? '<span class="muted">' . h($blankLabel) . '</span>'
                    : ($label !== null ? $label($r['name']) : '<span class="clip wide">' . h($r['name']) . '</span>'),
                h(num($r['views'])),
                h(num($r['paid'])),
                // Visits started on 29 Nov 2026, so a range with older sales can show more sales than visits.
                h($r['views'] > 0 && $r['paid'] <= $r['views'] ? pct($r['paid'], $r['views']) : '—'),
                h(money($r['gross'])),
                $r['l2_gross'] > 0 ? h(money($r['l2_gross'])) : '<span class="muted">' . h(money(0)) . '</span>',
            ];
        }
        return ui_table([['Name', ''], ['Visits', 'num'], ['Sales', 'num'], ['Visit to sale', 'num'], ['L1 revenue', 'num'], ['L2 revenue', 'num']],
            $out, ['empty' => $empty]);
    };

    // Meta's ad links carry the campaign ID (all digits) as utm_campaign; any other tagged link is organic (m_organic_sql).
    // Sales are credited to the person's first source (m_credited_bookings), so WhatsApp and email follow-ups count for the ad.
    $isAd = m_ad_sql();
    $campaigns = $by("COALESCE(utm_campaign, '')", $isAd);
    $ads = $by("COALESCE(utm_content, '')", $isAd);
    $split = $by("CASE WHEN {$isAd} THEN 'Ads (Meta campaign tag)' WHEN " . m_organic_sql() . " THEN 'Organic (your tagged links)'
        WHEN " . m_followup_sql() . " THEN 'WhatsApp or email follow-up, no ad or tagged link in the 30 days before'
        WHEN COALESCE(utm_source, '') = '' AND COALESCE(utm_medium, '') = '' AND COALESCE(utm_campaign, '') = '' AND COALESCE(utm_content, '') = '' THEN ''
        ELSE 'Other tags (source only, no campaign or content)' END");
    [$condP, $argsP] = in_range($d['range'], 'paid_at');
    $fromAds = row($pdo, "SELECT COALESCE(SUM(" . m_seat_sql() . "), 0) AS seats, COALESCE(SUM(amount_paise), 0) AS gross FROM " . m_credited_bookings() . " b
        WHERE product IN (?, ?) AND status = 'paid' AND {$isAd} AND {$condP}", array_merge(m_products($d), $argsP));

    // L2 payments of people an ad brought to the masterclass.
    $l2Ads = m_lab_tagged($d, "''", $isAd);
    $l2Back = m_lab_sum($l2Ads); // after refunds, as on Overview and Profit
    $l2People = m_lab_count($l2Ads);

    // ---- Spend from Meta, when connected ----
    $spend = null;
    $spendCard = '';
    if (admin_meta_ads_ready($config)) {
        $since = $d['range']['day'] ?? M_ADS_SINCE;
        $until = $d['range']['until'] ?? (new DateTimeImmutable('@' . $d['now']))->setTimezone(ist())->format('Y-m-d');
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
        ['label' => 'Ad spend', 'value' => $spend === null ? '<span class="muted">—</span>' : h(money($spend)), 'note' => $spend === null ? 'Not connected yet' : ($spend > 0 ? money(m_with_gst($spend)) . ' with GST · ' : '') . $d['range']['label']],
        ['label' => 'Seats from ads', 'value' => h(num($seats)), 'note' => pct($seats, $s['seats']) . ' of all seats (Meta campaign tag)',
         'note2' => $l2People > 0 ? $l2People . ($l2People === 1 ? ' person' : ' people') . ' from ads bought L2' : ''],
        ['label' => 'Cost per seat', 'value' => $spend !== null && $seats > 0 ? h(money(intdiv($spend, $seats))) : '<span class="muted">—</span>', 'note' => 'Spend ÷ seats from ads'],
        ['label' => 'Return on ad spend', 'value' => $spend ? h(m_times((int) $fromAds['gross'], $spend, 2)) : '<span class="muted">—</span>', 'note' => 'L1 only: revenue from ads ÷ spend',
         'note2' => $spend ? 'With L2 ' . m_times((int) $fromAds['gross'] + $l2Back, $spend, 2) : ''],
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
        ['wide' => true, 'flush' => true, 'sub' => 'Ads are links with Meta\'s campaign ID; organic is every other tagged link (reel DMs, bio). Visits are counted from 29 Nov 2026. L2 revenue counts for what first brought that person to the masterclass.',
         'action' => ui_button('Each reel', admin_url(['view' => 'reels', 'range' => $d['range']['key'] !== '30d' ? $d['range']['key'] : '']), 'quiet', 'arrow')]);
    $campaignCard = ui_card('Ads: by campaign', $table($campaigns, 'No ad visits or sales in this period.'), ['size' => 'two-thirds', 'flush' => true, 'sub' => 'Meta campaign ID, from the ad link']);
    $adCard = ui_card('Ads: by ad', $table($ads, 'No ad visits or sales in this period.', 'No ad ID'), ['wide' => true, 'flush' => true, 'sub' => 'Meta ad ID, from the ad link. The same IDs are in Ads Manager.']);

    return ['body' => $body . ui_grid($splitCard, $spendCard, $campaignCard, $capiCard, $adCard)];
};
