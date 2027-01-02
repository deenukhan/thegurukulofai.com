<?php
/** Sales: every masterclass (L1) payment (L2 has its own page, views/lab.php), money after Razorpay's fee, and payouts to the bank. */
return static function (array $d): array {
    $pdo = $d['pdo'];
    $q = rp_clean($_GET['q'] ?? '', 80);
    $type = in_array($_GET['type'] ?? '', ['addon', 'ticket', 'coupon', 'recording'], true) ? (string) $_GET['type'] : '';

    // ---- More filters (12 Dec 2026, Deenu's ask): amount, coupon code, where they came from, session, refunds ----
    $amin = preg_match('/^\d{1,7}$/', (string) ($_GET['amin'] ?? '')) ? (int) $_GET['amin'] : null;
    $amax = preg_match('/^\d{1,7}$/', (string) ($_GET['amax'] ?? '')) ? (int) $_GET['amax'] : null;
    if ($amin !== null && $amax !== null && $amin > $amax) {
        [$amin, $amax] = [$amax, $amin];
    }
    $code = strtoupper(preg_replace('/[^A-Za-z0-9-]+/', '', (string) ($_GET['code'] ?? '')));
    $code = substr($code, 0, 24);
    // The Settings coupon has a code in the private config but no coupons row: its sales are coupon = 1, coupon_id NULL.
    $cfgCode = strtoupper(trim((string) ($d['config']['coupon']['code'] ?? '')));
    $cfgCode = $cfgCode === '' || str_starts_with($cfgCode, 'PASTE') ? '' : $cfgCode;
    $cfgSql = '(b.coupon = 1 AND b.coupon_id IS NULL)';
    $src = in_array($_GET['src'] ?? '', ['ad', 'organic', 'notag'], true) ? (string) $_GET['src'] : '';
    $ref = in_array($_GET['ref'] ?? '', ['yes', 'no'], true) ? (string) $_GET['ref'] : '';
    $sessions = array_column(rows($pdo, "SELECT DISTINCT session_at FROM bookings WHERE product = ? AND status = 'paid' AND session_at IS NOT NULL
        ORDER BY session_at DESC LIMIT 60", [$d['product']]), 'session_at');
    // Any real date and time counts (an older class than the list shows still filters); the list then offers it too.
    $sess = (string) ($_GET['sess'] ?? '');
    $sess = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $sess) && strtotime($sess) !== false ? $sess : '';
    if ($sess !== '' && !in_array($sess, $sessions, true)) {
        $sessions[] = $sess;
    }
    $filtered = $amin !== null || $amax !== null || $code !== '' || $src !== '' || $ref !== '' || $sess !== '';

    // A search looks through every sale ever, so an older buyer is never missed because of the period picked.
    $where = ["b.product IN (?, ?)", "b.status = 'paid'"];
    $params = m_products($d);
    if ($q === '') {
        [$cond, $args] = in_range($d['range'], 'b.paid_at');
        $where[] = $cond;
        $params = array_merge($params, $args);
    }
    if ($type === 'addon') {
        $where[] = 'b.addon = 1 AND ' . m_seat_sql('b.');
    } elseif ($type === 'ticket') {
        $where[] = 'b.addon = 0 AND ' . m_seat_sql('b.');
    } elseif ($type === 'recording') {
        $where[] = 'NOT ' . m_seat_sql('b.');
    } elseif ($type === 'coupon') {
        $where[] = 'b.coupon = 1';
    }
    if ($q !== '') {
        [$find, $findArgs] = m_find_sql($q, 'c.', ['b.payment_id', 'CAST(cp.code AS CHAR CHARACTER SET utf8mb4)']);
        if ($cfgCode !== '' && strtoupper(preg_replace('/\s+/', '', $q)) === $cfgCode) {
            $find = '(' . $find . ' OR ' . $cfgSql . ')';
        }
        $where[] = $find;
        $params = array_merge($params, $findArgs);
    }
    if ($amin !== null) {
        $where[] = 'b.amount_paise >= ?';
        $params[] = $amin * 100;
    }
    if ($amax !== null) {
        $where[] = 'b.amount_paise <= ?';
        $params[] = $amax * 100;
    }
    if ($code !== '') {
        $where[] = $code === $cfgCode ? $cfgSql : 'cp.code = ?';
        if ($code !== $cfgCode) {
            $params[] = $code;
        }
    }
    if ($src === 'ad') {
        $where[] = m_ad_sql('cr.');
    } elseif ($src === 'organic') {
        $where[] = m_organic_sql('cr.');
    } elseif ($src === 'notag') {
        $where[] = 'NOT ' . m_ad_sql('cr.') . ' AND NOT ' . m_organic_sql('cr.');
    }
    if ($sess !== '') {
        $where[] = 'b.session_at = ?';
        $params[] = $sess;
    }
    if ($ref === 'yes') {
        $where[] = 'b.refunded_paise > 0';
    } elseif ($ref === 'no') {
        $where[] = 'b.refunded_paise = 0';
    }
    $sql = 'SELECT b.id AS booking_id, b.contact_id, c.name, c.email, c.phone, b.paid_at, b.session_at, b.amount_paise, b.fee_paise, b.refunded_paise,
            b.addon, b.product, b.look, b.coupon, b.coupon_id, b.payment_id, b.order_id, cr.utm_source, cr.utm_medium, cr.utm_campaign, cr.utm_content,
            cr.via_source, cr.via_medium, cr.via_campaign, cr.via_content, b.source, cp.code AS coupon_code
        FROM bookings b JOIN contacts c ON c.id = b.contact_id JOIN ' . m_credited_bookings() . ' cr ON cr.id = b.id
        LEFT JOIN coupons cp ON cp.id = b.coupon_id WHERE ' . implode(' AND ', $where) . ' ORDER BY b.paid_at DESC, b.id DESC';
    $listLabel = $q !== '' ? 'all time' : $d['range']['label'];

    if (($_GET['export'] ?? '') === 'csv') {
        $all = rows($pdo, $sql, $params);
        tg_audit($d['config'], admin_actor(), 'export_csv', 'sales: ' . count($all) . ' rows, ' . $listLabel . ($q !== '' || $filtered || $type !== '' ? ', filtered' : ''));
        $lines = [];
        foreach ($all as $b) {
            $lines[] = [$b['paid_at'], $b['name'], $b['email'], tg_phone_full((string) $b['phone']), session_label($b['session_at']),
                $b['addon'] ? 'yes' : 'no', $b['coupon'] ? 'yes' : 'no', number_format($b['amount_paise'] / 100, 2, '.', ''),
                $b['fee_paise'] === null ? '' : number_format($b['fee_paise'] / 100, 2, '.', ''),
                number_format($b['refunded_paise'] / 100, 2, '.', ''), $b['via_source'], $b['via_campaign'], $b['via_content'],
                $b['payment_id'], $b['order_id'], m_is_later($b) ? 'not needed' : admin_confirmation($d['config'], $b['payment_id'])['state'], m_source($b), $b['via_medium'],
                (string) (($b['coupon_code'] ?? '') !== '' ? $b['coupon_code'] : ($b['coupon'] && $b['coupon_id'] === null ? $cfgCode : '')), m_is_later($b) ? 'recording later' : 'seat'];
        }
        send_csv('masterclass-sales-' . date('Y-m-d') . '.csv', ['paid_at', 'name', 'email', 'whatsapp', 'session', 'addon', 'coupon',
            'amount_rs', 'razorpay_fee_rs', 'refunded_rs', 'utm_source', 'utm_campaign', 'utm_content', 'payment_id', 'order_id', 'confirmation_email',
            'came_from', 'utm_medium', 'coupon_code', 'bought'], $lines);
    }

    $s = m_sales($d);
    $net = $s['gross'] - $s['fees'] - $s['refunded'];
    $feeNote = $s['payments'] === 0 ? '' : ($s['fee_known'] < $s['payments']
        ? 'Fee known for ' . $s['fee_known'] . ' of ' . $s['payments'] . ' payments'
        : 'Razorpay fee incl. GST');
    $body = ui_kpis([
        ['label' => 'Revenue', 'value' => h(money($s['gross'])), 'note' => num($s['seats']) . ' seat' . ($s['seats'] === 1 ? '' : 's') . ($s['later'] > 0 ? ' + ' . m_later_text($s['later']) : '')],
        ['label' => 'Razorpay fees', 'value' => h(money($s['fees'])), 'note' => $feeNote],
        ['label' => 'Refunds', 'value' => h(money($s['refunded'])), 'note' => $s['refunded'] > 0 ? 'Paid back to buyers' : 'None', 'tone' => $s['refunded'] > 0 ? 'warn' : null],
        ['label' => 'You keep', 'value' => h(money($net)), 'note' => 'After fees and refunds' . ($s['fee_known'] < $s['payments'] ? ', so far' : '')],
    ]);

    $chart = ui_card('Revenue by day', ui_columns(m_daily_revenue($d), 'm_axis_money'), ['size' => 'two-thirds', 'sub' => 'Hover a day for seats and amount']);

    $ticket = $s['seats'] - $s['addons'];
    $mix = ui_bars([
        ['label' => 'Ticket only', 'value' => $ticket, 'display' => num($ticket) . ' · ' . pct($ticket, $s['seats'])],
        ['label' => 'Ticket + add-on', 'value' => $s['addons'] - $s['upgraded'], 'display' => num($s['addons'] - $s['upgraded']) . ' · ' . pct($s['addons'] - $s['upgraded'], $s['seats'])],
        ...($s['upgraded'] > 0 ? [['label' => 'Ticket, then the recording', 'value' => $s['upgraded'], 'display' => num($s['upgraded']) . ' · ' . pct($s['upgraded'], $s['seats'])]] : []),
        ['label' => 'Used the coupon', 'value' => $s['coupons'], 'display' => num($s['coupons']) . ' · ' . pct($s['coupons'], $s['seats'])],
    ], (float) max($s['seats'], 1));
    $coupon = admin_coupon($d['config']);
    if ($coupon !== null) {
        $mix .= '<p class="table-note">Coupon uses so far: ' . $coupon['used'] . ($coupon['max'] !== null ? ' of ' . $coupon['max'] : '') . '.</p>';
    }
    $mixCard = ui_card('What people bought', $mix, ['size' => 'third', 'sub' => $d['range']['label']]);

    // ---- Payments ----
    $list = rows($pdo, $sql . ' LIMIT 500', $params);
    $table = [];
    foreach ($list as $b) {
        $later = m_is_later($b);
        $conf = $later ? null : admin_confirmation($d['config'], $b['payment_id']);
        $amount = h(money((int) $b['amount_paise']));
        if ((int) $b['refunded_paise'] > 0) {
            $amount .= '<small class="sub tone-warn">' . h(money((int) $b['refunded_paise'])) . ' refunded</small>';
        }
        $table[] = [
            h(when($b['paid_at'])) . '<small class="sub"><code>' . h((string) $b['payment_id']) . '</code></small>',
            m_person($b) . '<small class="sub">' . h($b['email']) . '</small>',
            $later ? ui_pill('Recording', 'neutral') . ($b['look'] !== null ? '<small class="sub"><a class="row-link" href="' . h(admin_url(['view' => 'recordings'])) . '#later">Needs a look</a></small>' : '')
                : ($b['addon'] ? ui_pill('Add-on', 'info') . ' ' : '') . ($b['coupon'] ? ui_pill(($b['coupon_code'] ?? '') !== '' ? (string) $b['coupon_code'] : ($b['coupon_id'] === null && $cfgCode !== '' ? $cfgCode : 'Coupon'), 'neutral') : ($b['addon'] ? '' : '<span class="muted">Ticket</span>')),
            h(session_label($b['session_at'])),
            '<span class="clip">' . h(m_source($b)) . '</span>',
            $conf === null ? '<span class="muted">Razorpay receipt</span>' : admin_confirmation_pill($conf)
                . (in_array($conf['state'], ['missing', 'retrying'], true) ? ui_owner('<a class="row-link" href="' . h(admin_url(['view' => 'people', 'id' => $b['contact_id'], 'resend' => $b['booking_id']])) . '">Send by hand</a>') : '')
                . ($conf['tries'] > 0 && $conf['state'] === 'sent' ? '<small class="sub">after ' . $conf['tries'] . ' failed tr' . ($conf['tries'] === 1 ? 'y' : 'ies') . '</small>' : ''),
            $amount,
        ];
    }
    $more = ['amin' => $amin === null ? '' : (string) $amin, 'amax' => $amax === null ? '' : (string) $amax, 'code' => $code, 'src' => $src, 'sess' => $sess, 'ref' => $ref];
    $base = ['view' => 'sales', 'range' => $d['range']['key'] === '30d' ? '' : $d['range']['key'], 'type' => $type, 'q' => $q] + $more;
    $filters = '<div class="toolbar">' . ui_chips(['' => 'All', 'ticket' => 'Ticket only', 'addon' => 'With add-on', 'recording' => 'Recording later', 'coupon' => 'Coupon'], $type, 'type',
        array_diff_key($base, ['type' => 1])) . ui_search($q, array_diff_key($base, ['q' => 1]), 'Search name, email, phone or coupon') . '</div>';

    // The filter row: a plain GET form that keeps the period, chip and search.
    $keep = '';
    foreach (array_diff_key($base, $more) as $k => $v) {
        if ($v !== '') {
            $keep .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
        }
    }
    $sessOptions = ['' => 'Any session'];
    foreach ($sessions as $at) {
        $sessOptions[$at] = session_label($at);
    }
    $clear = admin_url(array_diff_key($base, $more));
    $filters .= '<form class="filters" id="filters" method="get" action="./#payments">' . $keep
        . '<label class="field"><span>Amount from (₹)</span><input type="number" name="amin" min="0" max="9999999" step="1" inputmode="numeric" placeholder="Any" value="' . h($more['amin']) . '"></label>'
        . '<label class="field"><span>Amount to (₹)</span><input type="number" name="amax" min="0" max="9999999" step="1" inputmode="numeric" placeholder="Any" value="' . h($more['amax']) . '"></label>'
        . '<label class="field"><span>Coupon code</span><input type="text" name="code" maxlength="24" autocomplete="off" placeholder="Any" value="' . h($code) . '"></label>'
        . ui_select('Came from', 'src', ['' => 'Anywhere', 'ad' => 'Meta ad', 'organic' => 'Your reels and links', 'notag' => 'No tag'], $src)
        . ui_select('Session', 'sess', $sessOptions, $sess)
        . ui_select('Refunds', 'ref', ['' => 'All', 'no' => 'Not refunded', 'yes' => 'Refunded'], $ref)
        . '<div class="filters-go"><button type="submit" class="btn btn-primary">Apply</button>'
        . ($filtered ? ui_button('Clear', $clear . '#payments', 'quiet') : '') . '</div></form>';

    $shownSum = array_sum(array_map(static fn($b) => (int) $b['amount_paise'], $list));
    $payments = ui_card('Payments', $filters . ui_table(
        [['Paid', 'muted nowrap'], ['Buyer', ''], ['Bought', ''], ['Session', 'nowrap'], ['Came from', ''], ['Confirmation email', ''], ['Amount', 'num']],
        $table,
        ['empty' => $q !== '' || $type !== '' || $filtered ? 'No payments match.' : 'No payments in this period.',
         'note' => count($list) === 500 ? 'Showing the newest 500. Download the CSV for all of them.' : '']
    ), ['wide' => true, 'flush' => true, 'id' => 'payments',
        'sub' => count($list) . ' shown · ' . money($shownSum) . ($q !== '' ? ' · searching all time' : ' · ' . $d['range']['label'])
            . ($filtered || $type !== '' ? ' · filtered' : '')]);

    // ---- Who is this? A search answers it for everyone ever, buyers and those who never paid ----
    $who = '';
    if ($q !== '') {
        [$find, $findArgs] = m_find_sql($q);
        // A payment ID or coupon code typed in the search names the person who used it.
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $find = '(' . $find . " OR c.id IN (SELECT b2.contact_id FROM bookings b2 LEFT JOIN coupons cp2 ON cp2.id = b2.coupon_id
            WHERE b2.payment_id LIKE ? OR CAST(cp2.code AS CHAR CHARACTER SET utf8mb4) LIKE ?"
            . ($cfgCode !== '' && strtoupper(preg_replace('/\s+/', '', $q)) === $cfgCode ? ' OR (b2.coupon = 1 AND b2.coupon_id IS NULL)' : '') . '))';
        array_push($findArgs, $like, $like);
        $people = rows($pdo, "SELECT c.id AS contact_id, c.name, c.email, c.phone, c.bought_1on1,
                COUNT(b.id) AS tries, COALESCE(SUM(b.status = 'paid'), 0) AS paid,
                COALESCE(SUM(CASE WHEN b.status = 'paid' THEN b.amount_paise - b.refunded_paise ELSE 0 END), 0) AS spent,
                MAX(CASE WHEN b.status = 'paid' THEN b.paid_at END) AS last_paid,
                (SELECT COALESCE(SUM(l.amount_paise - l.refunded_paise), 0) FROM bookings l WHERE l.contact_id = c.id AND l.product = ? AND l.status = 'paid') AS later, MAX(b.created_at) AS last_try
            FROM contacts c LEFT JOIN bookings b ON b.contact_id = c.id AND b.product = ?
            WHERE {$find} GROUP BY c.id ORDER BY paid DESC, last_try DESC, c.id DESC LIMIT 21", array_merge([tg_recording_product($d['config']), $d['product']], $findArgs));
        $more21 = count($people) > 20;
        $people = array_slice($people, 0, 20);
        $whoRows = [];
        foreach ($people as $p) {
            $verdict = (int) $p['paid'] > 0
                ? ((int) $p['spent'] > 0
                    ? ui_pill((int) $p['paid'] > 1 ? 'Buyer ×' . (int) $p['paid'] : 'Buyer', 'good') . '<small class="sub">' . h(money((int) $p['spent'] + (int) $p['later'])) . ((int) $p['later'] > 0 ? ' with the recording' : '') . ' · last paid ' . h(when($p['last_paid'], 'j M Y')) . '</small>'
                    : ui_pill('Refunded', 'warn') . '<small class="sub">Paid ' . h(when($p['last_paid'], 'j M Y')) . ', all paid back</small>')
                : ((int) $p['later'] > 0 ? ui_pill('Recording only', 'good') . '<small class="sub">' . h(money((int) $p['later'])) . ', no seat booked</small>'
                    : ((int) $p['tries'] > 0
                    ? ui_pill('Not a buyer', 'neutral') . '<small class="sub">Filled the form ' . (int) $p['tries'] . '×, never paid</small>'
                    : ui_pill('Not a buyer', 'neutral') . '<small class="sub">' . ($p['bought_1on1'] ? 'Bought the 1:1 setup only' : 'No masterclass booking') . '</small>'));
            $l2Paid = m_lab_sum(m_lab_of($d, (string) $p['email'], (string) $p['phone']));
            $verdict .= $l2Paid > 0 ? '<small class="sub">+ ' . h(money($l2Paid)) . ' for the Edit Desk Lab (L2)</small>' : '';
            $whoRows[] = [m_person($p) . '<small class="sub">' . h($p['email']) . '</small>', m_whatsapp((string) $p['phone']), $verdict];
        }
        $who = ui_card('Who is “' . $q . '”?', $whoRows
            ? ui_table([['Person', ''], ['WhatsApp', 'nowrap'], ['Buyer?', '']], $whoRows,
                ['note' => $more21 ? 'Showing the first 20. Type more of the name, email or number.' : ''])
            : ui_empty('No one found', 'Nobody with this name, email or number is in your records: not a buyer, and never filled the booking form.'),
            ['wide' => true, 'flush' => true, 'id' => 'who', 'sub' => 'Everyone ever, buyers first. Open a name for their full story.']);
    }

    // ---- Payouts ----
    $settle = admin_settlements($d['config']);
    if (empty($settle['ok'])) {
        $payouts = ui_empty('Razorpay did not answer', 'Payouts show here when Razorpay can be reached. Try again in a few minutes.');
    } else {
        $rowsHtml = [];
        foreach ($settle['items'] as $st) {
            $tone = $st['status'] === 'processed' ? 'good' : ($st['status'] === 'failed' ? 'bad' : 'info');
            $rowsHtml[] = [h(date('j M, g:i A', $st['at'])), ui_pill(ucfirst($st['status'] ?: 'unknown'), $tone),
                '<code>' . h($st['utr'] ?: '—') . '</code>', h(money($st['amount']))];
        }
        $payouts = ui_table([['Date', 'muted'], ['Status', ''], ['Bank reference (UTR)', 'muted'], ['Amount', 'num']], $rowsHtml,
            ['empty' => 'No payouts yet.', 'note' => 'Checked ' . h(ago((int) $settle['at'], $d['now'])) . '.']);
    }
    $payoutCard = ui_card('Payouts to your bank', $payouts, ['wide' => true, 'flush' => true,
        'sub' => 'From Razorpay. These cover the whole Razorpay account, including other products.']);

    // This page is L1 only: say so when L2 money came in too, so the two pages never look at odds.
    [$from, $until] = m_money_period($d);
    $l2 = m_lab_days($d['config'], $from . ' 00:00:00', (new DateTimeImmutable($until, ist()))->modify('+1 day')->format('Y-m-d H:i:s'));
    if ($l2) {
        $body .= '<p class="notice sales-l2">' . icon('info') . '<span>These numbers are the masterclass (L1) only. L2, The Edit Desk Lab, brought in ' . h(money(array_sum(array_column($l2, 'gross'))))
            . ' more in this period. <a href="' . h(admin_url(['view' => 'lab'])) . '">See L2 payments</a></span></p>';
    }

    return [
        'body'    => $body . ui_grid(...array_filter([$who, $chart, $mixCard, $payments, $payoutCard])),
        'actions' => ui_button('Download CSV', admin_url($base + ['export' => 'csv']), 'quiet', 'download'),
    ];
};
