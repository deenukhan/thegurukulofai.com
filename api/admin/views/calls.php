<?php
/**
 * 1:1 calls booked on /one-to-one-call/: what is coming up, moving or cancelling one, closing
 * days and times, and the Google Meet link everyone joins on.
 */
require_once dirname(__DIR__) . '/lib/calls.php';

return static function (array $d): array {
    $config = $d['config'];
    $now = rp_now($config);
    $pdo = tg_calls_db($config);
    try {
        $pdo?->query('SELECT slot_key, noted_at, checked_at FROM calls LIMIT 1')->fetchAll();
    } catch (Throwable $e) {
        error_log('admin: the calls table is not usable: ' . $e->getMessage());
        $pdo = null;
    }
    if ($pdo === null) {
        return ['body' => ui_grid(ui_card('Calls', ui_empty('The database is not answering', 'Try again in a minute.'), ['wide' => true]))];
    }
    $meet = tg_call_meet($config);
    $paused = !empty($config['calls']['paused']);
    $since = tg_ist($now - 45 * 60); // a call that is on right now still counts as coming up

    $coming = rows($pdo, "SELECT * FROM calls WHERE status = 'paid' AND (clash > 0 OR slot_at >= ?) ORDER BY clash > 0 DESC, slot_at", [$since]);
    $past = rows($pdo, "SELECT * FROM calls WHERE status = 'cancelled' OR (status = 'paid' AND clash = 0 AND slot_at < ?) ORDER BY slot_at DESC LIMIT 100", [$since]);
    $unpaid = rows($pdo, "SELECT * FROM calls c WHERE status IN ('held', 'expired') AND created_at >= ?
        AND NOT EXISTS (SELECT 1 FROM calls p WHERE p.status IN ('paid', 'cancelled') AND p.email = c.email AND p.created_at >= c.created_at)
        ORDER BY id DESC LIMIT 30", [tg_ist($now - 30 * 86400)]);
    $sold = row($pdo, "SELECT COUNT(*) AS n, COALESCE(SUM(amount_paise), 0) AS paise FROM calls WHERE status = 'paid'");
    $times = admin_call_times($pdo, $now);

    $person = static fn(array $c): string => '<strong>' . h($c['name']) . '</strong><small class="sub">' . h($c['email']) . '</small><small class="sub">'
        . (($wa = wa_link($c['phone'])) !== null ? '<a class="row-link" href="' . h($wa) . '" target="_blank" rel="noopener noreferrer">' . h(phone_label($c['phone'])) . '</a>' : h($c['phone'])) . '</small>';
    $payment = static fn(array $c): string => h(money((int) $c['amount_paise'])) . '<small class="sub"><code>' . h((string) $c['payment_id']) . '</code></small>';

    // ---------- Cancel asks first ----------
    $confirm = '';
    foreach ($coming as $c) {
        if ((int) $c['id'] === (int) ($_GET['ask'] ?? 0)) {
            $confirm = ui_confirm('Cancel ' . $c['name'] . '\'s call?',
                '<p>' . h($c['name']) . ' gets an email that the call is cancelled, and the time opens up again. '
                . 'No money goes back by itself: refund ' . h(money((int) $c['amount_paise'])) . ' in Razorpay if you want to.</p>',
                ui_post('call_cancel', ['id' => $c['id'], '#' => 'coming'], ui_code_input(), 'Cancel the call', 'primary', 'inline'),
                admin_url(['view' => 'calls']) . '#coming');
        }
    }

    // ---------- Coming up ----------
    $next = null;
    $list = [];
    foreach ($coming as $c) {
        $clash = (int) $c['clash'] > 0;
        $start = tg_call_when($c)['start'];
        $next ??= $clash ? null : $c;
        $state = match (true) {
            $clash && tg_call_double($c) => ui_pill('Paid twice', 'bad') . '<small class="sub">Their first booking stands. Refund this one, then press Cancel.</small>',
            $clash                     => ui_pill('Needs a new time', 'bad') . '<small class="sub">The payment came in late, after the time was gone.</small>',
            $c['mail_sent_at'] === null && (int) $c['mail_tries'] === 0 => ui_pill('Booked', 'good') . '<small class="sub">Email on its way</small>',
            $c['mail_sent_at'] === null && (int) $c['mail_tries'] >= TG_CALL_MAX_TRIES => ui_pill('Email not sent', 'bad') . '<small class="sub">We stopped trying. Message them yourself.</small>',
            $c['mail_sent_at'] === null => ui_pill('Email not sent', 'warn') . '<small class="sub">Tried again every 5 minutes.</small>',
            default                    => ui_pill((int) $c['moves'] > 0 ? 'Moved' : 'Booked', 'good') . ($c['reminded_at'] !== null ? '<small class="sub">Reminder sent</small>' : ''),
        };
        $change = admin_read_only() ? '' : '<details class="sales-of"><summary>Move</summary>'
            . ($times ? ui_post('call_move', ['id' => $c['id'], '#' => 'coming'], ui_select('New time', 'slot', $times, '') . ui_code_input(), 'Move and email them')
                : '<small class="sub">No free times.</small>') . '</details>'
            . '<a class="row-link" href="' . h(admin_url(['view' => 'calls', 'ask' => (int) $c['id']])) . '#confirm">Cancel</a>';
        $list[] = [
            '<strong>' . h(session_label($c['slot_at'])) . '</strong><small class="sub">' . h($clash ? 'The time they wanted' : ($start <= $now ? 'On now' : until($start, $now))) . '</small>',
            $person($c),
            h(tg_call_name($c)),
            $state,
            $payment($c),
            $change,
        ];
    }
    $cols = [['When (IST)', 'nowrap'], ['Who', 'nowrap'], ['Call', ''], ['Status', ''], ['Paid', ''], ['', 'nowrap']];
    if (admin_read_only()) {
        array_pop($cols);
        $list = array_map(static fn(array $r): array => array_slice($r, 0, 5), $list);
    }
    $comingCard = ui_card('Coming up', ui_table($cols, $list, ['empty' => 'No calls booked yet.']),
        ['wide' => true, 'flush' => true, 'id' => 'coming', 'sub' => 'Everyone joins on the same Google Meet link. Each person gets an email when you move or cancel their call.']);

    // ---------- The Meet link and the on/off switch ----------
    $meetCard = ui_card('Google Meet link', ui_facts([
        ['In use', $meet !== null ? '<span class="value-link">' . h($meet) . '</span>' : ui_pill('Not set', 'bad')],
        ['Used by', 'Every call\'s confirmation, calendar file and reminder'],
    ])
        . '<p class="notice">' . icon('info') . ($meet === null ? 'The booking page stays closed until a link is saved here.'
            : 'If you change it, people who already booked get the new link in their reminder, one hour before.') . '</p>'
        . ui_post('setting_save', ['#' => 'meet'],
            ui_field('New Google Meet link', 'values[calls.meet_url]', 'type="text" required maxlength="80" placeholder="https://meet.google.com/abc-defg-hij" autocomplete="off" spellcheck="false"')
            . ui_code_input(), 'Save Meet link', 'primary', 'stack'),
        ['id' => 'meet', 'sub' => 'One link for every call. Let people in one at a time.']);

    $open = $meet !== null && !$paused;
    $switch = ui_card('Bookings', ui_facts([
        ['Status', $open ? ui_pill('Open', 'good') : ui_pill($paused ? 'Paused' : 'Closed: no Meet link', $paused ? 'warn' : 'bad')],
        ['Times', implode(' and ', array_map('admin_call_clock', TG_CALL_TIMES)) . ' IST, every day'],
        ['Free now', num(count($times)) . ' times in the next ' . TG_CALL_DAYS_AHEAD . ' days'],
        ['Page', ui_copy(tg_site($config) . '/one-to-one-call/')],
    ])
        . ui_post('setting_save', ['#' => 'bookings'],
            ui_select('New bookings', 'values[calls.paused]', ['0' => 'On: people can book', '1' => 'Paused: nobody can book'], $paused ? '1' : '0')
            . ui_code_input(), 'Save', 'primary', 'stack'),
        ['id' => 'bookings', 'sub' => 'Calls already booked are not affected.']);

    // ---------- Closed days and times ----------
    $closed = [];
    foreach (admin_call_blocks($pdo, $now) as $b) {
        $closed[] = [
            h(date('D j M Y', strtotime($b['day']))),
            $b['time'] === '' ? 'Whole day' : h(admin_call_clock($b['time'])),
            ui_post('call_unblock', ['day' => $b['day'], 'time' => $b['time'], '#' => 'closed'], ui_code_input(), 'Open again', 'link', 'row-action'),
        ];
    }
    $today = substr(tg_ist($now), 0, 10);
    $closedCard = ui_card('Closed days and times', ui_post('call_block', ['#' => 'closed'],
        '<div class="fields">' . ui_field('Date', 'day', 'type="date" required min="' . h($today) . '"')
        . ui_select('Time', 'time', ['' => 'Whole day'] + array_combine(TG_CALL_TIMES, array_map('admin_call_clock', TG_CALL_TIMES)), '') . '</div>'
        . ui_code_input(), 'Close it', 'primary', 'make')
        . ui_table([['Day', 'nowrap'], ['Time', 'nowrap'], ['', '']], $closed, ['empty' => 'Nothing is closed.']),
        ['wide' => true, 'id' => 'closed', 'sub' => 'For holidays, travel, or a call you agreed somewhere else.']);

    // ---------- Done, cancelled and unfinished ----------
    $pastCard = !$past ? '' : ui_card('Past and cancelled', ui_table([['When (IST)', 'nowrap'], ['Who', ''], ['Call', ''], ['Status', ''], ['Paid', '']],
        array_map(static fn(array $c): array => [h(when($c['slot_at'], 'D j M Y, g A')), $person($c), h(tg_call_name($c)),
            $c['status'] === 'cancelled' ? ui_pill('Cancelled', 'neutral') : ui_pill('Done', 'good'), $payment($c)], $past)), ['wide' => true, 'flush' => true]);
    $unpaidCard = !$unpaid ? '' : ui_card('Did not finish paying', ui_table([['Tried', 'nowrap'], ['Who', ''], ['Call', ''], ['Time they picked', 'nowrap'], ['Amount', 'num']],
        array_map(static fn(array $c): array => [h(when($c['created_at'])), $person($c), h(tg_call_name($c)), h(session_label($c['slot_at'])), h(money((int) $c['amount_paise']))], $unpaid)),
        ['wide' => true, 'flush' => true, 'sub' => 'The last 30 days. Deleted after ' . (int) ($config['db']['keep_unpaid_days'] ?? 90) . ' days.']);

    return ['body' => ui_kpis([
        ['label' => 'Next call', 'value' => $next !== null ? h(when($next['slot_at'], 'j M, g A')) : 'None', 'note' => $next !== null ? $next['name'] . ' · ' . until(tg_call_when($next)['start'], $now) : 'Nothing booked'],
        ['label' => 'Coming up', 'value' => h(num(count($coming))), 'note' => 'paid and not done yet'],
        ['label' => 'Calls sold', 'value' => h(num((int) $sold['n'])), 'note' => 'all time, without cancelled ones'],
        ['label' => 'Paid in', 'value' => h(money((int) $sold['paise'])), 'note' => 'before Razorpay fees, not in Overview or Profit'],
    ]) . ui_grid($confirm, $comingCard, $meetCard, $switch, $closedCard, $pastCard, $unpaidCard)];
};
