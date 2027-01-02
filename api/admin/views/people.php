<?php
/** People: everyone who filled the form, and each person's full history. */
return static function (array $d): array {
    $pdo = $d['pdo'];
    $id = ctype_digit((string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;

    // ---------- One person ----------
    if ($id > 0) {
        $p = row($pdo, 'SELECT * FROM contacts WHERE id = ?', [$id]);
        if (!$p) {
            return ['title' => 'Not found', 'back' => ['People', admin_url(['view' => 'people'])],
                'body' => ui_empty('This person is not in the store.', 'Unpaid leads are removed after the keep limit.')];
        }
        $bookings = rows($pdo, 'SELECT b.*, cp.code AS coupon_code, cp.discount_type, cp.discount_value FROM bookings b
            LEFT JOIN coupons cp ON cp.id = b.coupon_id WHERE b.contact_id = ? ORDER BY b.created_at DESC, b.id DESC', [$id]);
        $paid = array_filter($bookings, static fn($b) => $b['status'] === 'paid');
        $later = array_filter($paid, static fn($b) => m_is_later($b)); // recordings bought later: paid, but no seat and no form
        $seats = count($paid) - count($later);
        $spent = array_sum(array_map(static fn($b) => (int) $b['amount_paise'] - (int) $b['refunded_paise'], $paid));
        $cfgCode = strtoupper(trim((string) ($d['config']['coupon']['code'] ?? '')));
        $cfgCode = $cfgCode === '' || str_starts_with($cfgCode, 'PASTE') ? '' : $cfgCode;
        $couponText = static function (array $b) use ($cfgCode): string {
            if (!$b['coupon']) {
                return '';
            }
            if ($b['coupon_id'] === null) {
                return 'the Settings coupon' . ($cfgCode !== '' ? ' (' . $cfgCode . ')' : '');
            }
            if (($b['coupon_code'] ?? '') === '') {
                return 'a coupon since deleted';
            }
            $off = $b['discount_type'] === 'percent' ? (int) $b['discount_value'] . '% off' : money((int) $b['discount_value']) . ' off';
            return $b['coupon_code'] . ' (' . $off . ')';
        };

        // ---- Their story, in time order (12 Dec 2026, Deenu's ask) ----
        // Each checkout try is a booking made when they sent the form. The checkout coupon messages are
        // outbox rows on the try they were about; the coupon made for that try names it in its note.
        $ids = array_map(static fn($b) => (int) $b['id'], $bookings);
        $couponMsgs = [];
        $codeSentAt = [];
        if ($ids) {
            $in = implode(',', $ids);
            $made = [];
            foreach (rows($pdo, "SELECT code, note FROM coupons WHERE batch = ? AND note IN ('" . implode("','", array_map(static fn($i) => 'Checkout coupon, booking ' . $i, $ids)) . "') ORDER BY id",
                    [TG_NUDGE_BATCH]) as $c) {
                $made[(int) substr((string) $c['note'], strlen('Checkout coupon, booking '))] ??= (string) $c['code'];
            }
            // A lasting coupon's note moves to their newest try when it is sent again, so an earlier message whose
            // try no longer names a code was about that same code when they only ever had one.
            $onlyCode = count(array_unique($made)) === 1 ? (string) reset($made) : '';
            $couponMsgs = rows($pdo, "SELECT booking_id, channel, sent_at FROM outbox WHERE booking_id IN ({$in}) AND template = 'nudge'
                AND status = 'sent' AND sent_at IS NOT NULL ORDER BY sent_at, id");
            foreach ($couponMsgs as &$m) {
                $m['code'] = $made[(int) $m['booking_id']] ?? $onlyCode;
                if ($m['code'] !== '' && !isset($codeSentAt[$m['code']])) {
                    $codeSentAt[$m['code']] = (string) $m['sent_at'];
                }
            }
            unset($m);
        }
        $ts = static fn(?string $at): int => $at ? (new DateTimeImmutable($at, ist()))->getTimestamp() : 0;
        $events = [];
        $oldest = array_reverse($bookings);
        $firstForm = [];
        $since = []; // per product: the first try since their last payment
        foreach ($oldest as $b) {
            if (m_is_later($b)) {
                $events[] = [$ts($b['paid_at']), 3, $b['paid_at'], 'Bought the recording later, ' . money((int) $b['amount_paise']),
                    implode(' · ', array_filter(['On the payment page', $b['session_at'] ? session_label($b['session_at']) : 'class not known',
                        (int) $b['refunded_paise'] > 0 ? money((int) $b['refunded_paise']) . ' refunded since' : ''])), ''];
                if ($b['addon_sent_at']) {
                    $events[] = [$ts($b['addon_sent_at']), 5, $b['addon_sent_at'], 'Recording sent', 'The recording they bought', ''];
                }
                continue;
            }
            $prod = (string) $b['product'];
            $first = !isset($firstForm[$prod]);
            $firstForm[$prod] ??= $b['created_at'];
            $since[$prod] ??= $b['created_at'];
            $fromPayment = in_array((string) $b['source'], ['webhook', 'reconcile'], true);
            $what = $fromPayment ? 'Booking recorded from the payment' : ($first ? 'Filled the booking form' : 'Filled the form again');
            $bits = [$b['session_at'] ? 'for ' . session_label($b['session_at']) : '', money((int) $b['amount_paise']),
                $b['addon'] ? 'with add-on' : '', $b['coupon'] ? 'coupon ' . $couponText($b) : ''];
            $tail = $b['status'] === 'paid' ? '' : ($b['status'] === 'started' ? 'did not pay' : 'payment failed' . ($b['fail_reason'] ? ': ' . $b['fail_reason'] : ''));
            $events[] = [$ts($b['created_at']), 1, $b['created_at'], $what, implode(' · ', array_filter($bits)) . ($tail !== '' ? ' · ' . $tail : ''), ''];
            if ($b['status'] === 'paid' && $b['paid_at']) {
                $gaps = $fromPayment && $since[$prod] === $b['created_at'] ? []
                    : ['Paid ' . span_text($ts($b['paid_at']) - $ts($since[$prod])) . ' after first filling the form'];
                if (($b['coupon_code'] ?? '') !== '' && isset($codeSentAt[$b['coupon_code']]) && $ts($codeSentAt[$b['coupon_code']]) <= $ts($b['paid_at'])) {
                    $gaps[] = span_text($ts($b['paid_at']) - $ts($codeSentAt[$b['coupon_code']])) . ' after the coupon was sent';
                }
                $tries = count(array_filter($oldest, static fn($o) => (string) $o['product'] === $prod
                    && $ts($o['created_at']) >= $ts($since[$prod]) && $ts($o['created_at']) <= $ts($b['created_at'])));
                if ($tries > 1) {
                    $gaps[] = $tries . ' tries';
                }
                $bits = [$b['session_at'] ? 'Seat for ' . session_label($b['session_at']) : '', $b['addon'] ? 'with add-on' : 'ticket only',
                    $b['coupon'] ? 'coupon ' . $couponText($b) : 'no coupon', (int) $b['refunded_paise'] > 0 ? money((int) $b['refunded_paise']) . ' refunded since' : ''];
                $events[] = [$ts($b['paid_at']), 3, $b['paid_at'], 'Paid ' . money((int) $b['amount_paise']), implode(' · ', array_filter($bits)), implode(' · ', $gaps)];
                unset($since[$prod]);
            }
            if ($b['first_join_at']) {
                $events[] = [$ts($b['first_join_at']), 4, $b['first_join_at'], 'Opened the join link',
                    ((int) $b['join_clicks'] > 1 ? (int) $b['join_clicks'] . ' times in all' : 'once') . ($b['session_at'] ? ' · ' . session_label($b['session_at']) : ''), ''];
            }
            if ($b['addon_sent_at']) {
                $events[] = [$ts($b['addon_sent_at']), 5, $b['addon_sent_at'], 'Recording sent', 'The add-on: recording and Vault', ''];
            }
        }
        foreach ($couponMsgs as $m) {
            $events[] = [$ts($m['sent_at']), 2, $m['sent_at'], 'Checkout coupon sent ' . ($m['channel'] === 'whatsapp' ? 'on WhatsApp' : 'by email'),
                $m['code'] !== '' ? 'Code ' . $m['code'] : 'Their personal coupon', ''];
        }
        $l2Sales = m_lab_of($d, (string) $p['email'], (string) $p['phone']);
        $l2Paid = m_lab_sum($l2Sales);
        foreach ($l2Sales as $s) {
            $events[] = [$ts($s['paid_at']), 3, $s['paid_at'], 'Paid ' . money((int) $s['amount_paise']) . ' for the Edit Desk Lab (L2)',
                implode(' · ', array_filter([$s['source'] === 'manual' ? 'Paid directly' : 'On the payment page', (int) $s['price_paise'] === TG_LAB_PART ? 'one part of two' : '',
                    (int) $s['refunded_paise'] > 0 ? money((int) $s['refunded_paise']) . ' refunded since' : ''])), ''];
        }
        usort($events, static fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $story = '<ol class="timeline">';
        foreach ($events as [, $kind, $at, $what, $detail, $gap]) {
            $story .= '<li class="tl-' . ($kind === 3 ? 'paid' : ($kind === 2 ? 'coupon' : 'step')) . '"><span class="tl-when">' . h(when($at, 'j M Y, g:i A')) . '</span>'
                . '<div class="tl-what"><strong>' . h($what) . '</strong>' . ($detail !== '' ? '<small>' . h($detail) . '</small>' : '')
                . ($gap !== '' ? '<span class="tl-gap">' . h($gap) . '</span>' : '') . '</div></li>';
        }
        $story .= '</ol>';
        $storyCard = $events ? ui_card('Their story', $story, ['size' => 'two-thirds', 'sub' => 'Every form, coupon and payment, oldest first']) : '';

        $facts = ui_facts([
            ['Email', h($p['email'])],
            ['WhatsApp', m_whatsapp((string) $p['phone'])],
            ['First seen', h(when($p['created_at'], 'j M Y, g:i A'))],
            ['Paid in all', count($paid) > 0 ? h(money($spent)) . ' <span class="muted">(' . $seats . ' seat' . ($seats === 1 ? '' : 's') . ($later ? ' + ' . m_later_text(count($later)) : '') . ')</span>' : '<span class="muted">Nothing yet</span>'],
            ['Filled the form', h((string) (count($bookings) - count($later))) . ' time' . (count($bookings) - count($later) === 1 ? '' : 's')],
            ['Booking updates', $p['consent_at'] ? 'Agreed ' . h(when($p['consent_at'], 'j M Y')) . ' <span class="muted">(wording ' . h($p['consent_version']) . ')</span>' : '<span class="muted">Before consent wording existed</span>'],
            ['Offers', $p['email_unsub_at'] ? ui_pill('Unsubscribed', 'warn') : ($p['marketing_optin'] ? ui_pill('Said yes', 'good') : '<span class="muted">No</span>')],
            ['WhatsApp messages', $p['wa_optout_at'] ? ui_pill('Opted out', 'warn') : '<span class="muted">Allowed</span>'],
            ...($l2Paid > 0 ? [['L2 Edit Desk Lab', h(money($l2Paid)) . ' <span class="muted">(not in the total above)</span>']] : []),
            ['1:1 setup', $p['bought_1on1'] ? ui_pill('Bought', 'good') : '<span class="muted">No</span>'],
        ]);
        $about = ui_card('Details', $facts, ['size' => 'third']);

        // Resend asks first: the link opens a short confirm box above the table.
        $resendId = (int) ($_GET['resend'] ?? 0);
        $confirm = '';
        foreach ($bookings as $b) {
            if ((int) $b['id'] === $resendId && $b['status'] === 'paid' && !m_is_later($b)) {
                $confirm = ui_card('Send the confirmation email again?', '<p>To <strong>' . h($p['email']) . '</strong>, the same email as before, with '
                    . 'the session, personal join link, community link and calendar invite.</p>'
                    . '<div class="confirm-actions">' . ui_post('resend_confirm', ['booking_id' => $b['id']], '', 'Send it again', 'primary')
                    . ui_button('Cancel', admin_url(['view' => 'people', 'id' => $id]), 'quiet') . '</div>', ['wide' => true]);
            }
        }
        $list = [];
        foreach ($bookings as $b) {
            $isLater = m_is_later($b);
            $conf = $b['status'] === 'paid' && !$isLater ? admin_confirmation($d['config'], $b['payment_id']) : null;
            $list[] = [
                h(when($b['created_at'])),
                m_status_pill($b, $d['now']) . ($b['fail_reason'] ? '<small class="sub">' . h($b['fail_reason']) . '</small>' : ''),
                $b['session_at'] ? '<a href="' . h(admin_url(['view' => 'sessions', 'at' => $b['session_at']])) . '">' . h(session_label($b['session_at'])) . '</a>' : '—',
                h(money((int) $b['amount_paise'])) . ($isLater ? '<small class="sub">recording, bought later</small>' : '') . ($b['addon'] ? '<small class="sub">with add-on' . ($b['status'] === 'paid' ? ($b['addon_sent_at'] ? ', sent' : ', not sent yet') : '') . '</small>' : '') . ($b['coupon'] ? '<small class="sub">coupon ' . h($couponText($b)) . '</small>' : '')
                    . ((int) $b['refunded_paise'] > 0 ? '<small class="sub tone-warn">' . h(money((int) $b['refunded_paise'])) . ' refunded</small>' : ''),
                $conf ? admin_confirmation_pill($conf) . ui_owner('<a class="row-link" href="' . h(admin_url(['view' => 'people', 'id' => $id, 'resend' => $b['id']])) . '">Resend</a>') : '<span class="muted">—</span>',
                $b['status'] === 'paid' && !$isLater ? ((int) $b['join_clicks'] > 0 ? ui_pill('Opened ' . (int) $b['join_clicks'] . '×', 'good') : '<span class="muted">Not yet</span>') : '<span class="muted">—</span>',
                $isLater ? '<span class="muted">Payment page</span>' : '<span class="clip">' . h(m_source($b)) . '</span>',
            ];
        }
        $history = ui_card('Bookings', ui_table(
            [['Started', 'muted nowrap'], ['Status', ''], ['Session', 'nowrap'], ['Amount', 'num'], ['Confirmation', ''], ['Join link', ''], ['Came from', '']],
            $list
        ), ['wide' => true, 'flush' => true]);

        $mails = rows($pdo, 'SELECT o.channel, o.template, o.status, o.due_at, o.sent_at, o.tries, o.last_error, o.delivered_at, o.read_at FROM outbox o
            JOIN bookings b ON b.id = o.booking_id WHERE b.contact_id = ? ORDER BY o.due_at DESC, o.channel LIMIT 80', [$id]);
        $mailRows = [];
        foreach ($mails as $m) {
            $mailRows[] = [m_message_label($d['config'], $m), m_message_status($m),
                h(when($m['sent_at'] ?? $m['due_at'])), $m['last_error'] ? '<span class="muted">' . h($m['last_error']) . '</span>' : ''];
        }
        $optout = $p['wa_optout_at'] ? '<p class="notice">' . icon('info') . 'Replied STOP on WhatsApp on ' . h(when($p['wa_optout_at'])) . '. Emails still go.</p>' : '';
        $mailCard = ui_card('Reminders', ui_table([['Message', ''], ['Status', ''], ['When', 'muted nowrap'], ['Note', '']], $mailRows,
            ['empty' => 'No reminders for this person.']) . $optout, ['size' => 'two-thirds', 'flush' => true,
            'sub' => 'By email and WhatsApp. The payment confirmation email is shown on each booking above.']);

        return [
            'title' => $p['name'] !== '' ? $p['name'] : $p['email'],
            'intro' => count($paid) > 0 ? 'Buyer · ' . money($spent + $l2Paid) . ' paid in all' . ($l2Paid > 0 ? ', ' . money($l2Paid) . ' of it for L2' : '') : ($l2Paid > 0 ? 'L2 buyer · ' . money($l2Paid) . ' paid' : 'Lead · has not paid yet'),
            'back'  => ['People', admin_url(['view' => 'people'])],
            'body'  => ui_grid(...array_filter([$confirm, $storyCard, $about, $history, $mailCard])),
        ];
    }

    // ---------- Everyone ----------
    $show = in_array($_GET['show'] ?? '', ['buyers', 'leads', 'offers', 'unsub'], true) ? (string) $_GET['show'] : '';
    $q = rp_clean($_GET['q'] ?? '', 80);
    $where = ['1 = 1'];
    $args = [$d['product'], $d['product'], $d['product'], ...m_products($d)];
    $having = '';
    if ($show === 'buyers') {
        $having = 'HAVING paid > 0 OR later > 0';
    } elseif ($show === 'leads') {
        $having = 'HAVING paid = 0 AND later = 0';
    } elseif ($show === 'offers') {
        $where[] = 'c.marketing_optin = 1 AND c.email_unsub_at IS NULL';
    } elseif ($show === 'unsub') {
        $where[] = '(c.email_unsub_at IS NOT NULL OR c.wa_optout_at IS NOT NULL)';
    }
    if ($q !== '') {
        [$find, $findArgs] = m_find_sql($q);
        $where[] = $find;
        $args = array_merge($args, $findArgs);
    }
    $sql = 'SELECT c.id AS contact_id, c.name, c.email, c.phone, c.created_at, c.marketing_optin, c.email_unsub_at,
            COALESCE(SUM(b.product = ?), 0) AS bookings, COALESCE(SUM(b.product = ? AND b.status = \'paid\'), 0) AS paid,
            COALESCE(SUM(b.product <> ? AND b.status = \'paid\'), 0) AS later,
            COALESCE(SUM(CASE WHEN b.status = \'paid\' THEN b.amount_paise - b.refunded_paise ELSE 0 END), 0) AS spent,
            MAX(b.created_at) AS last_at
        FROM contacts c LEFT JOIN bookings b ON b.contact_id = c.id AND b.product IN (?, ?)
        WHERE ' . implode(' AND ', $where) . ' GROUP BY c.id ' . $having . ' ORDER BY last_at DESC, c.id DESC';

    if (($_GET['export'] ?? '') === 'csv') {
        $all = rows($pdo, $sql, $args);
        tg_audit($d['config'], admin_actor(), 'export_csv', 'people: ' . count($all) . ' rows' . ($show !== '' ? ', ' . $show : ''));
        // One person can be two contacts (two emails, one number). Here each L2 payment is on one row only, the
        // contact it is credited to when that one is in the list, so the column adds up.
        $inList = array_flip(array_column($all, 'contact_id'));
        $used = [];
        $l2Of = static function (array $p) use ($d, $inList, &$used): int {
            $mine = array_filter(m_lab_of($d, (string) $p['email'], (string) $p['phone']), static fn(array $s): bool => !isset($used[$s['id']])
                && ($s['contact_id'] === (int) $p['contact_id'] || !isset($inList[$s['contact_id']])));
            $used += array_flip(array_column($mine, 'id'));
            return m_lab_sum($mine);
        };
        $lines = [];
        foreach ($all as $p) {
            $lines[] = [$p['name'], $p['email'], tg_phone_full((string) $p['phone']), (int) $p['paid'] > 0 ? 'buyer' : ((int) $p['later'] > 0 ? 'recording only' : 'lead'),
                (int) $p['bookings'], number_format($p['spent'] / 100, 2, '.', ''), $p['marketing_optin'] && !$p['email_unsub_at'] ? 'yes' : 'no',
                $p['created_at'], number_format($l2Of($p) / 100, 2, '.', '')];
        }
        send_csv('masterclass-people-' . date('Y-m-d') . '.csv', ['name', 'email', 'whatsapp', 'type', 'bookings', 'paid_rs', 'offers_optin', 'first_seen', 'l2_paid_rs'], $lines);
    }

    $totals = row($pdo, "SELECT COUNT(*) AS people,
            COALESCE(SUM(EXISTS (SELECT 1 FROM bookings b WHERE b.contact_id = c.id AND b.product = ? AND b.status = 'paid')), 0) AS buyers,
            COALESCE(SUM(NOT EXISTS (SELECT 1 FROM bookings b WHERE b.contact_id = c.id AND b.product IN (?, ?) AND b.status = 'paid')), 0) AS leads,
            COALESCE(SUM(c.marketing_optin = 1 AND c.email_unsub_at IS NULL), 0) AS offers,
            COALESCE(SUM((SELECT COUNT(*) FROM bookings b WHERE b.contact_id = c.id AND b.product = ? AND b.status = 'paid') > 1), 0) AS repeat_buyers
        FROM contacts c", [$d['product'], ...m_products($d), $d['product']]);
    $onlyLater = (int) $totals['people'] - (int) $totals['buyers'] - (int) $totals['leads']; // bought a recording, never a seat
    $body = ui_kpis([
        ['label' => 'People', 'value' => h(num((int) $totals['people'])), 'note' => 'Booked, or filled the booking form'],
        ['label' => 'Buyers', 'value' => h(num((int) $totals['buyers'])), 'note' => (int) $totals['repeat_buyers'] . ' bought more than once' . ($onlyLater > 0 ? ' · ' . $onlyLater . ' more bought only a recording' : '')],
        ['label' => 'Leads', 'value' => h(num((int) $totals['leads'])), 'note' => 'Have not paid yet'],
        ['label' => 'Said yes to offers', 'value' => h(num((int) $totals['offers'])), 'note' => pct((int) $totals['offers'], (int) $totals['people']) . ' of people'],
    ]);

    $list = rows($pdo, $sql . ' LIMIT 500', $args);
    $table = [];
    foreach ($list as $p) {
        $table[] = [
            m_person($p) . '<small class="sub">' . h($p['email']) . '</small>',
            m_whatsapp((string) $p['phone']),
            (int) $p['paid'] > 0 ? ui_pill((int) $p['paid'] > 1 ? 'Buyer ×' . (int) $p['paid'] : 'Buyer', 'good') : ((int) $p['later'] > 0 ? ui_pill('Recording only', 'good') : ui_pill('Lead', 'neutral')),
            ((int) $p['paid'] + (int) $p['later'] > 0 ? h(money((int) $p['spent'])) : '<span class="muted">—</span>')
                . (($l2 = m_lab_sum(m_lab_of($d, (string) $p['email'], (string) $p['phone']))) > 0 ? '<small class="sub">+ L2 ' . h(money($l2)) . '</small>' : ''),
            $p['email_unsub_at'] ? ui_pill('Unsubscribed', 'warn') : ($p['marketing_optin'] ? ui_pill('Yes', 'good') : '<span class="muted">No</span>'),
            h(when($p['last_at'] ?? $p['created_at'])),
        ];
    }
    $base = ['view' => 'people', 'show' => $show, 'q' => $q];
    $tools = '<div class="toolbar">' . ui_chips(['' => 'Everyone', 'buyers' => 'Buyers', 'leads' => 'Leads', 'offers' => 'Said yes to offers', 'unsub' => 'Unsubscribed'],
        $show, 'show', array_diff_key($base, ['show' => 1])) . ui_search($q, array_diff_key($base, ['q' => 1]), 'Search name, email or phone') . '</div>';
    $body .= ui_grid(ui_card('Everyone', $tools . ui_table(
        [['Person', ''], ['WhatsApp', 'nowrap'], ['Type', ''], ['Paid', 'num'], ['Offers', ''], ['Last booking', 'muted nowrap']],
        $table, ['empty' => 'Nobody matches.', 'note' => count($list) === 500 ? 'Showing 500. Download the CSV for everyone.' : '']
    ), ['wide' => true, 'flush' => true, 'sub' => count($list) . ' shown. Open a name for their full history.']));

    return [
        'body'    => $body,
        'actions' => ui_button('Download CSV', admin_url($base + ['export' => 'csv']), 'quiet', 'download'),
    ];
};
