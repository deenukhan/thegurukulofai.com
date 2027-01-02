<?php
/**
 * L2, The Edit Desk Lab: every payment from its Razorpay Payment Pages (brought in by
 * api/razorpay/lab_sales.php), and payments made to Deenu directly, which are added here by
 * hand. Page payments we can't be sure about wait at the top for a yes or no.
 */
return static function (array $d): array {
    $pdo = tg_lab_db($d['config']);
    if ($pdo === null) {
        return ['body' => ui_grid(ui_card('Payments', ui_empty('The database is not answering', 'Try again in a minute.'), ['wide' => true]))];
    }
    $all = rows($pdo, 'SELECT * FROM offer_sales ORDER BY paid_at DESC, id DESC');
    $counted = array_values(array_filter($all, static fn(array $s): bool => $s['state'] === 'counted'));
    $sum = static fn(string $k): int => array_sum(array_map(static fn(array $s): int => (int) $s[$k], $counted));

    // People, and who has paid only one of two parts. The same email or the same number is one
    // person; a payment with neither goes by its name. Oldest first, each joins who it matches.
    $person = $keys = [];
    foreach (array_reverse($counted) as $s) {
        $name = 'n:' . mb_strtolower($s['name']);
        $mine = array_filter([$s['email'] !== '' ? 'e:' . $s['email'] : '', $s['phone'] !== '' ? 'p:' . $s['phone'] : '']);
        $found = array_values(array_unique(array_intersect_key($keys, array_flip($mine ?: [$name]))));
        $id = $found[0] ?? (int) $s['id'];
        foreach ($keys as $k => $p) { // this payment ties two people we had together
            $keys[$k] = in_array($p, $found, true) ? $id : $p;
        }
        $person = array_map(static fn(int $p): int => in_array($p, $found, true) ? $id : $p, $person);
        $person[(int) $s['id']] = $id;
        foreach ($mine as $k) {
            $keys[$k] = $id;
        }
        $keys[$name] ??= $id;
    }
    $who = static fn(array $s): int => $person[(int) $s['id']] ?? 0;
    $people = $parts = [];
    foreach ($counted as $s) {
        if ((int) $s['refunded_paise'] < (int) $s['amount_paise']) {
            $people[$who($s)] = true;
            if ((int) $s['price_paise'] === TG_LAB_PART) {
                $parts[$who($s)] = ($parts[$who($s)] ?? 0) + 1;
            }
        }
    }
    $half = array_filter($parts, static fn(int $n): bool => $n % 2 === 1);
    $missing = count(array_filter($counted, static fn(array $s): bool => $s['fee_paise'] === null));
    $keep = $sum('amount_paise') - $sum('fee_paise') - $sum('refunded_paise');
    $body = ui_kpis([
        ['label' => 'L2 revenue', 'value' => h(money($sum('amount_paise'))), 'note' => count($counted) . ' payment' . (count($counted) === 1 ? '' : 's') . ', all time'],
        ['label' => 'People', 'value' => h(num(count($people))), 'note' => 'Two part payments are one person'],
        ['label' => 'You keep', 'value' => h(money($keep)), 'note' => 'After Razorpay fees and refunds' . ($missing > 0 ? ', ' . $missing . ' fee' . ($missing === 1 ? '' : 's') . ' still to come' : '')],
        ['label' => 'Second part due', 'value' => h(money(count($half) * TG_LAB_PART)), 'note' => $half ? count($half) . ' ' . (count($half) === 1 ? 'person has' : 'people have') . ' paid one part of two' : 'Nobody owes a second part', 'tone' => $half ? 'warn' : null],
    ]);

    $confirm = '';
    $here = admin_url(['view' => 'lab']);
    $row = static function (array $s, string $actions) use ($half, $who): array {
        $manual = $s['source'] === 'manual';
        $amount = h(money((int) $s['amount_paise']));
        if ((int) $s['refunded_paise'] > 0) {
            $amount .= '<small class="sub tone-warn">' . h(money((int) $s['refunded_paise'])) . ' refunded</small>';
        } elseif ((int) $s['price_paise'] > (int) $s['amount_paise']) {
            $amount .= '<small class="sub">' . h('of ' . money((int) $s['price_paise']) . ', after a discount') . '</small>';
        }
        $part = (int) $s['price_paise'] === TG_LAB_PART;
        return [
            '<strong>' . h($s['name'] !== '' ? $s['name'] : 'No name') . '</strong>' . ($s['email'] !== '' ? '<small class="sub">' . h($s['email']) . '</small>' : '')
                . ($s['phone'] !== '' ? '<small class="sub">' . m_whatsapp((string) $s['phone']) . '</small>' : ''),
            $amount,
            h(when($s['paid_at'], $manual ? 'j M Y' : 'j M Y, g:i A')) . ($s['payment_id'] !== null ? '<small class="sub"><code>' . h($s['payment_id']) . '</code></small>' : ''),
            ($manual ? ui_pill('Paid directly', 'neutral') : ui_pill('Payment page', 'info')) . ($part ? ' ' . ui_pill(isset($half[$who($s)]) ? 'Part payment, one due' : 'Part payment', isset($half[$who($s)]) ? 'warn' : 'neutral') : '')
                . ($s['note'] !== '' ? '<small class="sub">' . h($s['note']) . '</small>' : ''),
            $s['fee_paise'] === null ? '<span class="muted">To come</span>' : ((int) $s['fee_paise'] > 0 ? '−' . h(money((int) $s['fee_paise'])) : '<span class="muted">' . h(money(0)) . '</span>'),
            $actions,
        ];
    };
    $button = static fn(string $action, array $s, string $label, string $kind = 'quiet'): string => ui_post($action, ['id' => $s['id'], '#' => 'payments'], ui_code_input(), $label, $kind, 'inline');
    $look = $list = $out = [];
    foreach ($all as $s) {
        if ($s['source'] === 'manual' && (int) $s['id'] === (int) ($_GET['ask'] ?? 0)) {
            $confirm = ui_confirm('Delete ' . money((int) $s['amount_paise']) . ' from ' . $s['name'] . '?', '<p>It stops counting as L2 money. This cannot be undone, but you can add it again.</p>',
                ui_post('lab_delete', ['id' => $s['id'], '#' => 'payments'], ui_code_input(), 'Delete it', 'primary', 'inline'), $here . '#payments');
        }
        if ($s['state'] === 'look') {
            $look[] = $row($s, '<div class="row-actions">' . $button('lab_count', $s, 'Yes, it is L2', 'primary') . $button('lab_not', $s, 'No, leave it out') . '</div>');
        } elseif ($s['state'] === 'counted') {
            $list[] = $row($s, $s['source'] === 'manual' ? ui_owner('<a class="row-link" href="' . h(admin_url(['view' => 'lab', 'ask' => (int) $s['id']])) . '#confirm">Delete</a>') : $button('lab_not', $s, 'Not L2'));
        } else {
            $out[] = $row($s, $button('lab_count', $s, 'Count as L2'));
        }
    }
    $cols = [['Buyer', 'nowrap'], ['Amount', 'num'], ['Paid', 'muted nowrap'], ['How', ''], ['Razorpay fee', 'num'], ['', 'num']];
    $lookCard = $look ? ui_card('Is this for the Edit Desk Lab?', ui_table($cols, $look, ['note' => 'These came through a Razorpay payment page, but the price or the details don\'t match what we know, so they are not counted yet. After a yes, later payments at the same price count by themselves.']),
        ['wide' => true, 'flush' => true, 'id' => 'look']) : '';
    $listCard = ui_card('Payments', ui_table($cols, $list, ['empty' => 'No L2 payments yet.', 'note' => 'Payment page sales show here by themselves, usually within a minute.']),
        ['wide' => true, 'flush' => true, 'id' => 'payments', 'sub' => 'Newest first. All of these are in Revenue and Profit.']);

    $today = substr(tg_ist($d['now']), 0, 10);
    $add = ui_post('lab_add', ['#' => 'payments'],
        '<div class="form-row">' . ui_field('Who paid?', 'name', 'maxlength="80" required')
        . ui_field('Amount (₹)', 'amount', 'inputmode="decimal" maxlength="14" required placeholder="17000"')
        . ui_field('Day they paid', 'day', 'type="date" required min="' . TG_COSTS_SINCE . '" max="' . h($today) . '" value="' . h($today) . '"')
        . ui_field('Email (if you have it)', 'email', 'type="email" maxlength="120"', 'For a second part, use the email or number of the first.')
        . ui_field('WhatsApp (if you have it)', 'phone', 'type="tel" maxlength="30"')
        . ui_field('Note (if you want)', 'note', 'maxlength="160" placeholder="Paid by UPI"') . '</div>' . ui_code_input(), 'Add payment', 'primary', 'stack');
    $addCard = $add === '' ? '' : ui_card('Add a payment made to you directly', $add, ['wide' => true, 'id' => 'add',
        'sub' => 'For UPI, cash or a bank transfer. Payments on a Razorpay page come in by themselves, so don\'t add those.']);
    $outCard = $out ? ui_card('Left out', ui_table($cols, $out), ['wide' => true, 'flush' => true, 'id' => 'out',
        'sub' => 'Payments from other payment pages, such as the 1:1 setup. Not in Revenue or Profit.']) : '';

    return [
        'body'    => $body . ui_grid(...array_filter([$confirm, $lookCard, $listCard, $addCard, $outCard])),
        'actions' => ui_button('Profit', admin_url(['view' => 'profit']), 'quiet', 'arrow'),
    ];
};
