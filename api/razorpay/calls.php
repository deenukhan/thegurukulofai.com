<?php
/**
 * 1:1 calls with Deenu, booked on /one-to-one-call/ (15 Dec 2026; they used to be on SuperProfile).
 *
 * Two kinds of call share one calendar: 45 minutes on Google Meet, at 10 PM and 11 PM IST
 * every day, bookable up to 30 days ahead. Both cost the same fixed price (TG_CALL_PRICE).
 *
 * How a time is kept safe:
 *   - `calls.slot_key` is UNIQUE and holds the start time while a call is held or paid, so
 *     the database itself refuses a second buyer for the same time.
 *   - Opening the payment window holds the time for 15 minutes. Razorpay's window closes
 *     after 12, so a hold outlives the payment it waits for.
 *   - If money still arrives late and the time is gone (booked, closed or already past), the
 *     call is saved as paid with clash = 1, the buyer is told, and Deenu gets an ACTION email.
 *   - If both the webhook and the browser are lost, the worker asks Razorpay once the hold is
 *     over (tg_calls_recheck), and the nightly check asks again.
 *
 * Nothing sells until a Google Meet link is saved on the dashboard's Calls page.
 * The tables make themselves on first use, like `recordings`, so TG_DB_VERSION stays put.
 * Needs lib.php, store.php and emails.php. All stored times are IST.
 */

/** Goes before the call's key in a Razorpay order's product note, so no other code counts it. */
const TG_CALL_PREFIX = 'call:';

const TG_CALLS = [
    'consultation' => ['name' => 'Personalised 1:1 consultation', 'minutes' => 45],
    'instagram'    => ['name' => 'Grow on Instagram',             'minutes' => 45],
];

/** Start times, IST. Every time must leave room for the call before the next one. */
const TG_CALL_TIMES = ['22:00', '23:00'];
/** Today and this many days after it. */
const TG_CALL_DAYS_AHEAD = 30;
/** The latest anyone can book: this long before the call. */
const TG_CALL_NOTICE = 3600;
const TG_CALL_HOLD = 15 * 60;
/** Razorpay's window closes itself after this. Must stay shorter than the hold. */
const TG_CALL_PAY_WINDOW = 12 * 60;

/** Whole rupees, for either call. Also typed by hand in one-to-one-call/index.html and pricing.html. */
const TG_CALL_PRICE = 2999;

/** The reminder goes out this long before a call, and never in its last ten minutes. */
const TG_CALL_REMIND = 3600;
/** A call paid for later than this before it starts gets no reminder: the confirmation is enough. */
const TG_CALL_REMIND_GAP = 90 * 60;
/** A late payment can still take its time only this long before the call. */
const TG_CALL_LATEST_PAY = 1800;
/** Tries for one email, every 5 minutes: about 3 hours. */
const TG_CALL_MAX_TRIES = 40;

/** The Meet link saved on the dashboard, or null until a real one is there. */
function tg_call_meet(array $config): ?string
{
    $url = $config['calls']['meet_url'] ?? '';
    $url = is_string($url) ? trim($url) : '';
    return preg_match('~^https://meet\.google\.com/[a-z]{3,4}-[a-z]{4}-[a-z]{3,4}$~', $url) ? $url : null;
}

/** The database, with the two tables made if needed, or null when it is off or down. */
function tg_calls_db(array $config): ?PDO
{
    static $ready = false;
    $pdo = tg_db($config);
    if ($pdo === null || $ready) {
        return $pdo;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS calls (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            kind VARCHAR(20) NOT NULL COMMENT 'A key of TG_CALLS',
            status VARCHAR(10) NOT NULL COMMENT 'held, expired, paid or cancelled',
            slot_at DATETIME NOT NULL COMMENT 'Start, IST',
            slot_key DATETIME NULL COMMENT 'The start while this call owns the time; NULL once it lets go',
            hold_until DATETIME NULL,
            clash TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Paid, but: 1 the time was gone by then, 2 they had already paid for it',
            name VARCHAR(80) NOT NULL,
            email VARCHAR(120) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            amount_paise INT UNSIGNED NOT NULL,
            order_id VARCHAR(40) NULL,
            payment_id VARCHAR(40) NULL,
            utm TEXT NULL COMMENT 'JSON',
            moves TINYINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            paid_at DATETIME NULL,
            mail_claimed_at DATETIME NULL COMMENT 'A run is sending the confirmation now',
            mail_sent_at DATETIME NULL COMMENT 'Confirmation or new-time email sent',
            mail_tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
            noted_at DATETIME NULL COMMENT 'Deenu''s own email about it sent',
            checked_at DATETIME NULL COMMENT 'Razorpay was asked about this unpaid try',
            reminded_at DATETIME NULL,
            UNIQUE KEY uniq_slot (slot_key),
            UNIQUE KEY uniq_order (order_id),
            KEY idx_status_slot (status, slot_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS call_blocks (
            day DATE NOT NULL,
            time CHAR(5) NOT NULL DEFAULT '' COMMENT 'Like 22:00; empty for the whole day',
            PRIMARY KEY (day, time)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $ready = true;
        return $pdo;
    } catch (Throwable $e) {
        error_log('calls: tables not ready: ' . $e->getMessage());
        return null;
    }
}

/** Is the page selling right now? Needs the Meet link, the database and no pause. */
function tg_calls_open(array $config): bool
{
    return tg_call_meet($config) !== null && empty($config['calls']['paused']) && tg_calls_db($config) !== null;
}

/** Every start time inside the booking window, as Unix times, free or not. */
function tg_call_window(int $now): array
{
    $day = (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone('Asia/Kolkata'))->setTime(0, 0);
    $out = [];
    for ($i = 0; $i <= TG_CALL_DAYS_AHEAD; $i++) {
        foreach (TG_CALL_TIMES as $time) {
            [$h, $m] = array_map('intval', explode(':', $time));
            $at = $day->modify('+' . $i . ' days')->setTime($h, $m)->getTimestamp();
            if ($at - $now >= TG_CALL_NOTICE) {
                $out[] = $at;
            }
        }
    }
    return $out;
}

/**
 * The start times someone can book now. An expired hold counts as free, and so does
 * the hold of the buyer asking ($email or $phone: they may have fixed a typo).
 */
function tg_call_free(PDO $pdo, int $now, string $email = '', string $phone = ''): array
{
    $taken = $pdo->prepare("SELECT slot_key FROM calls WHERE slot_key IS NOT NULL
        AND (status = 'paid' OR (hold_until >= ? AND NOT (email = ? OR phone = ?)))");
    $taken->execute([tg_ist($now), $email, $phone]);
    $taken = array_flip($taken->fetchAll(PDO::FETCH_COLUMN));
    $closed = tg_call_closed($pdo);
    return array_values(array_filter(tg_call_window($now),
        static fn(int $at): bool => !isset($taken[tg_ist($at)]) && !$closed(tg_ist($at))));
}

/** A test for the days and times Deenu closed: pass it a start like "2026-12-20 22:00:00". */
function tg_call_closed(PDO $pdo): Closure
{
    $blocked = [];
    foreach ($pdo->query('SELECT day, time FROM call_blocks')->fetchAll() as $b) {
        $blocked[$b['day'] . ' ' . $b['time']] = true;
    }
    return static fn(string $ist): bool => isset($blocked[substr($ist, 0, 10) . ' ']) || isset($blocked[substr($ist, 0, 16)]);
}

/**
 * Holds a time for one buyer. Returns the call's id, or null when the time is not free.
 * A buyer's own earlier hold is let go once the new time is known to be free, so trying
 * again or changing the time works, and asking for a taken time costs them nothing.
 */
function tg_call_hold(PDO $pdo, int $now, array $c): ?int
{
    if (!in_array($c['slot'], tg_call_free($pdo, $now, $c['email'], $c['phone']), true)) {
        return null;
    }
    $pdo->prepare("UPDATE calls SET status = 'expired', slot_key = NULL
        WHERE status = 'held' AND (hold_until < ? OR email = ? OR phone = ?)")
        ->execute([tg_ist($now), $c['email'], $c['phone']]);
    $at = tg_ist($c['slot']);
    try {
        $pdo->prepare("INSERT INTO calls (kind, status, slot_at, slot_key, hold_until, name, email, phone, amount_paise, utm, created_at)
            VALUES (?, 'held', ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$c['kind'], $at, $at, tg_ist($now + TG_CALL_HOLD), $c['name'], $c['email'], $c['phone'],
                $c['amount'], $c['utm'] ? json_encode($c['utm'], JSON_UNESCAPED_UNICODE) : null, tg_ist($now)]);
    } catch (PDOException $e) {
        if (tg_call_duplicate($e)) {
            return null; // another buyer took it a moment ago
        }
        throw $e;
    }
    return (int) $pdo->lastInsertId();
}

function tg_call_duplicate(PDOException $e): bool
{
    return (int) ($e->errorInfo[1] ?? 0) === 1062;
}

/** Lets a hold go, when Razorpay could not make the order. */
function tg_call_release(PDO $pdo, int $id): void
{
    $pdo->prepare("UPDATE calls SET status = 'expired', slot_key = NULL WHERE id = ? AND status = 'held'")->execute([$id]);
}

/**
 * Marks a call paid, from the webhook or the buyer's own browser (whichever is first).
 * Safe to run again: a paid or cancelled call is left as it is. Returns the row, or null
 * when the order is not ours. Throws when the database fails, so the webhook can ask for a retry.
 *
 * $order is Razorpay's order when the webhook has it; its notes rebuild a missing row.
 */
function tg_call_paid(PDO $pdo, int $now, string $orderId, string $paymentId, array $order = [], int $amount = 0): ?array
{
    $find = $pdo->prepare('SELECT * FROM calls WHERE order_id = ?');
    $find->execute([$orderId]);
    $row = $find->fetch() ?: null;
    $notes = is_array($order['notes'] ?? null) ? $order['notes'] : [];

    // The order id is saved just after Razorpay answers. If that save failed, the note finds the row.
    if ($row === null && (int) ($notes['call_ref'] ?? 0) > 0) {
        $pdo->prepare('UPDATE calls SET order_id = ? WHERE id = ? AND order_id IS NULL AND email = ?')
            ->execute([$orderId, (int) $notes['call_ref'], (string) ($notes['email'] ?? '')]);
        $find->execute([$orderId]);
        $row = $find->fetch() ?: null;
    }
    // No row at all (a restored database, say): the buyer paid, so the notes make one.
    $kind = substr((string) ($notes['product'] ?? ''), strlen(TG_CALL_PREFIX));
    if ($row === null && isset(TG_CALLS[$kind]) && (int) ($notes['slot_at'] ?? 0) > 0) {
        $pdo->prepare("INSERT IGNORE INTO calls (kind, status, slot_at, name, email, phone, amount_paise, order_id, created_at)
            VALUES (?, 'expired', ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$kind, tg_ist((int) $notes['slot_at']), rp_clean($notes['name'] ?? '', 80), rp_clean($notes['email'] ?? '', 120),
                rp_clean($notes['phone'] ?? '', 20), $amount, $orderId, tg_ist($now)]);
        $find->execute([$orderId]);
        $row = $find->fetch() ?: null;
    }
    if ($row === null) {
        return null;
    }

    $set = "UPDATE calls SET status = 'paid', payment_id = ?, paid_at = ?, hold_until = NULL, amount_paise = IF(? > 0, ?, amount_paise), ";
    $where = " WHERE id = ? AND status IN ('held', 'expired')";
    $args = [$paymentId, tg_ist($now), $amount, $amount, $row['id']];
    // A hold that ran out must not count as a clash, and neither must this buyer's own second
    // try: with slow UPI people press Pay again, and then the first payment goes through.
    $pdo->prepare("UPDATE calls SET status = 'expired', slot_key = NULL WHERE status = 'held' AND id <> ?
        AND (hold_until < ? OR (slot_key = ? AND (email = ? OR phone = ?)))")
        ->execute([$row['id'], tg_ist($now), $row['slot_at'], $row['email'], $row['phone']]);
    // Too late to join, or Deenu closed it since: the money is kept and a new time is agreed.
    $gone = tg_call_when($row)['start'] - $now < TG_CALL_LATEST_PAY || tg_call_closed($pdo)((string) $row['slot_at']);
    try {
        if (!$gone) {
            $pdo->prepare($set . 'slot_key = slot_at, clash = 0' . $where)->execute($args);
        }
    } catch (PDOException $e) {
        if (!tg_call_duplicate($e)) {
            throw $e;
        }
        $gone = true; // someone else has it
    }
    if ($gone) {
        // Their own booking has it: this is an extra payment, and stays one if that booking moves later.
        $own = $pdo->prepare("SELECT 1 FROM calls WHERE status = 'paid' AND slot_key = ? AND id <> ? AND (email = ? OR (phone = ? AND name = ?))");
        $own->execute([$row['slot_at'], $row['id'], $row['email'], $row['phone'], $row['name']]);
        $pdo->prepare($set . 'slot_key = NULL, clash = ' . ($own->fetchColumn() ? 2 : 1) . $where)->execute($args);
    }
    $find->execute([$orderId]);
    return $find->fetch() ?: null;
}

/** Did this person pay twice for one time? True for the extra payment, never for the call itself. */
function tg_call_double(array $row): bool
{
    return (int) $row['clash'] === 2;
}

/**
 * Asks Razorpay whether an order for a call was paid, and books it if so. For a payment whose
 * webhook and browser were both lost. Null: Razorpay did not answer. True: a booking was made now.
 */
function tg_call_recover(PDO $pdo, array $config, int $now, array $order): ?bool
{
    $id = (string) ($order['id'] ?? '');
    $have = $pdo->prepare("SELECT 1 FROM calls WHERE order_id = ? AND status IN ('paid', 'cancelled')");
    $have->execute([$id]);
    if ($id === '' || $have->fetchColumn()) {
        return false;
    }
    $payments = rp_api_get($config, 'orders/' . rawurlencode($id) . '/payments');
    if ($payments === null) {
        return null;
    }
    foreach (is_array($payments['items'] ?? null) ? $payments['items'] : [] as $payment) {
        if (($payment['status'] ?? '') === 'captured') {
            $row = tg_call_paid($pdo, $now, $id, rp_clean($payment['id'] ?? '', 40), $order, (int) ($payment['amount'] ?? 0));
            if ($row !== null && $row['status'] === 'paid') {
                error_log('calls: found the payment for ' . $id . ' at Razorpay');
                tg_call_confirm($pdo, $config, (int) $row['id']);
                return true;
            }
        }
    }
    return false;
}

/** Each unpaid try is looked up once, when its hold is over. Returns how many were paid after all. */
function tg_calls_recheck(PDO $pdo, array $config, int $now): int
{
    $q = $pdo->prepare("SELECT id, order_id FROM calls WHERE status IN ('held', 'expired') AND order_id IS NOT NULL
        AND checked_at IS NULL AND hold_until < ? AND created_at > ? ORDER BY id LIMIT 10");
    $q->execute([tg_ist($now), tg_ist($now - 86400)]);
    $found = $failed = 0;
    $started = microtime(true);
    foreach ($q->fetchAll() as $row) {
        if ($failed >= 2 || microtime(true) - $started > 25) {
            break; // Razorpay is slow or down: the next run asks again
        }
        $paid = tg_call_recover($pdo, $config, $now, ['id' => $row['order_id']]);
        if ($paid === null) {
            $failed++;
            continue;
        }
        $failed = 0;
        $pdo->prepare('UPDATE calls SET checked_at = ? WHERE id = ?')->execute([tg_ist($now), $row['id']]);
        $found += $paid ? 1 : 0;
    }
    return $found;
}

/** "Wednesday, 16 December 2026" and "10 PM to 10:45 PM IST", from a call's row. */
function tg_call_when(array $row): array
{
    $start = new DateTimeImmutable((string) $row['slot_at'], new DateTimeZone('Asia/Kolkata'));
    $end = $start->modify('+' . (TG_CALLS[$row['kind']]['minutes'] ?? 45) . ' minutes');
    $clock = static fn(DateTimeImmutable $t): string => $t->format($t->format('i') === '00' ? 'g A' : 'g:i A');
    return [
        'day'   => $start->format('l, j F Y'),
        'time'  => $clock($start),
        'span'  => $clock($start) . ' to ' . $clock($end) . ' IST',
        'start' => $start->getTimestamp(),
        'end'   => $end->getTimestamp(),
    ];
}

function tg_call_name(array $row): string
{
    return TG_CALLS[$row['kind']]['name'] ?? '1:1 call';
}

/** The calendar file. One UID per call, so a moved call replaces the old entry. */
function tg_call_ics(array $config, array $row, bool $forDeenu = false): string
{
    $utc = static fn(int $t): string => gmdate('Ymd\THis\Z', $t);
    $when = tg_call_when($row);
    $meet = (string) tg_call_meet($config);
    $title = tg_call_name($row) . ($forDeenu ? ': ' . $row['name'] : ' with Deenu Khan');
    $text = 'Google Meet: ' . $meet . ($forDeenu
        ? "\n\n" . $row['name'] . "\n" . $row['email'] . "\n" . tg_phone_label($row['phone']) . "\nPayment: " . $row['payment_id']
        : "\n\nQuestions? Reply to your confirmation email, or message us on WhatsApp: " . tg_support_whatsapp($config));
    return implode("\r\n", array_map('tg_ics_fold', [
        'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//The Gurukul of AI//Calls//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
        'BEGIN:VEVENT',
        'UID:call-' . (int) $row['id'] . '@thegurukulofai.com',
        'SEQUENCE:' . (int) $row['moves'],
        'DTSTAMP:' . $utc(time()),
        'DTSTART:' . $utc($when['start']),
        'DTEND:' . $utc($when['end']),
        'SUMMARY:' . tg_ics_text($title),
        'LOCATION:' . tg_ics_text($meet),
        'DESCRIPTION:' . tg_ics_text($text),
        'URL:' . $meet,
        'BEGIN:VALARM', 'TRIGGER:-PT15M', 'ACTION:DISPLAY', 'DESCRIPTION:' . tg_ics_text($title . ' starts in 15 minutes'), 'END:VALARM',
        'END:VEVENT', 'END:VCALENDAR',
    ])) . "\r\n";
}

/**
 * The buyer's email. $type: booked, moved, clash (their time was gone), double (they paid twice
 * for one time), remind, cancelled or undouble (the extra payment was taken off). Returns subject and body.
 */
function tg_call_email(array $config, string $type, array $row): array
{
    $when = tg_call_when($row);
    $name = tg_call_name($row);
    $paid = '₹' . number_format((int) $row['amount_paise'] / 100, (int) $row['amount_paise'] % 100 ? 2 : 0);
    $details = [
        'When: ' . $when['day'] . ', ' . $when['span'],
        'Where: Google Meet',
        'Your link: ' . tg_call_meet($config),
    ];
    $lines = ['Hi ' . tg_first_name((string) $row['name']) . ',', ''];
    switch ($type) {
        case 'remind':
            $subject = 'Today at ' . $when['time'] . ': your call with Deenu';
            array_push($lines, 'Your ' . $when['time'] . ' call is coming up.', '', $name, ...$details);
            array_push($lines, '', 'Keep your questions ready, and join from a quiet place with good internet.');
            break;
        case 'clash':
            $subject = 'Payment received. Let\'s pick a new time for your call';
            array_push($lines, 'Your payment of ' . $paid . ' came through, but it reached us late and '
                . $when['day'] . ', ' . $when['time'] . ' IST is no longer free.', '',
                'Your money is safe and your call is still yours. Reply to this email with two or three evenings that suit you (10 PM or 11 PM IST), and we will confirm one.',
                '', $name, 'Payment ID: ' . $row['payment_id']);
            break;
        case 'double':
            $subject = 'You paid twice for the same call';
            array_push($lines, 'We got two payments from you for ' . $when['day'] . ', ' . $when['time'] . ' IST.', '',
                'Your call is booked, and nothing changes there. We will refund the extra ' . $paid . ' to the way you paid.', '',
                'Did you mean to book two calls? Reply to this email and we will pick a second time instead.', '', $name, 'Extra payment ID: ' . $row['payment_id']);
            break;
        case 'undouble':
            $subject = 'Your extra booking is removed. Your call is still on';
            array_push($lines, 'You paid twice for ' . $when['day'] . ', ' . $when['time'] . ' IST, so we removed the extra booking.', '',
                'Your call itself is still on, at the time in its own email. We will refund the extra ' . $paid . ' to the way you paid.', '', $name, 'Extra payment ID: ' . $row['payment_id']);
            break;
        case 'moved':
            $subject = 'New time for your call: ' . $when['day'] . ', ' . $when['time'] . ' IST';
            array_push($lines, 'Your call with Deenu has a new time.', '', $name, ...$details);
            array_push($lines, '', 'The calendar file with this email has the new time. Please delete the old entry if you still see it.');
            break;
        case 'cancelled':
            $subject = 'Your call on ' . $when['day'] . ' is cancelled';
            array_push($lines, 'Your call with Deenu has been cancelled.', '', $name, 'It was: ' . $when['day'] . ', ' . $when['span'],
                'Payment ID: ' . $row['payment_id'], '',
                'If we cancelled it and can\'t offer you a new time, we will refund your ' . $paid . ' to the way you paid.', '',
                'Please delete the call from your calendar. Questions? Reply to this email.');
            break;
        default:
            $subject = 'You\'re booked: ' . $when['day'] . ', ' . $when['time'] . ' IST';
            array_push($lines, 'Your call with Deenu is booked.', '', $name, ...$details);
            array_push($lines, '', 'Paid: ' . $paid, 'Payment ID: ' . $row['payment_id'], '',
                'Open the calendar file with this email to save the time.' . ($when['start'] - strtotime($row['paid_at'] . ' +05:30') > TG_CALL_REMIND_GAP
                    ? ' We will also email you a reminder before the call.' : ''), '',
                'Need to move it? Reply to this email at least 24 hours before the call. You can move it once.');
    }
    array_push($lines, '', ...tg_signoff($config));
    return ['subject' => $subject, 'body' => implode("\r\n", $lines)];
}

function tg_call_attachment(array $config, array $row, bool $forDeenu = false): array
{
    return ['attachments' => [['name' => 'call-with-deenu.ics', 'type' => 'text/calendar; charset=UTF-8; method=PUBLISH',
        'content' => tg_call_ics($config, $row, $forDeenu)]]];
}

/**
 * Sends the confirmation (or new-time) email once. The webhook runs it first; the 5-minute
 * worker runs it again for any that did not go. Returns true when it went now.
 */
function tg_call_confirm(PDO $pdo, array $config, int $id): bool
{
    if (tg_call_meet($config) === null) {
        error_log('calls: email for call ' . $id . ' waits for a Google Meet link');
        return false; // the dashboard shows it, and the worker sends it once a link is saved
    }
    $now = rp_now($config);
    $claim = $pdo->prepare("UPDATE calls SET mail_claimed_at = ?, mail_tries = LEAST(mail_tries + 1, 250)
        WHERE id = ? AND status = 'paid' AND (mail_sent_at IS NULL OR noted_at IS NULL) AND (mail_claimed_at IS NULL OR mail_claimed_at < ?)");
    $claim->execute([tg_ist($now), $id, tg_ist($now - 240)]);
    if ($claim->rowCount() !== 1) {
        return false;
    }
    $q = $pdo->prepare('SELECT * FROM calls WHERE id = ?');
    $q->execute([$id]);
    $row = $q->fetch();
    $type = tg_call_double($row) ? 'double' : ((int) $row['clash'] > 0 ? 'clash' : ((int) $row['moves'] > 0 ? 'moved' : 'booked'));
    // Each is marked only if the call was not moved while this was sending: then the new time still has to go.
    $mark = static fn(string $column) => $pdo->prepare("UPDATE calls SET $column = ? WHERE id = ? AND slot_at = ? AND moves = ?")
        ->execute([tg_ist($now), $id, $row['slot_at'], $row['moves']]);
    $sent = false;
    if ($row['mail_sent_at'] === null) {
        $mail = tg_call_email($config, $type, $row);
        $extra = in_array($type, ['clash', 'double'], true) ? [] : tg_call_attachment($config, $row);
        $sent = rp_mail($config, $row['email'], $mail['subject'], $mail['body'], $route, false, $extra);
        if ($sent) {
            $mark('mail_sent_at');
        } else {
            error_log('calls: email for call ' . $id . ' not sent: ' . $route);
        }
    }
    // Deenu's note goes whether or not the buyer's did, so a mail problem is never silent.
    if ($row['noted_at'] === null && tg_call_note($config, $row, $type, $sent || $row['mail_sent_at'] !== null)) {
        $mark('noted_at');
    }
    return $sent;
}

/** Deenu's own email about a call, with a calendar file. */
function tg_call_note(array $config, array $row, string $type, bool $buyerTold): bool
{
    $when = tg_call_when($row);
    $subject = match ($type) {
        'clash' => 'ACTION: pick a new time for ' . $row['name'] . '\'s call',
        'double' => 'ACTION: ' . $row['name'] . ' paid twice, refund one',
        'moved' => 'Call moved: ' . $row['name'] . ', ' . $when['day'] . ', ' . $when['time'],
        default => 'New call: ' . $row['name'] . ', ' . $when['day'] . ', ' . $when['time'],
    };
    $lines = [
        tg_call_name($row),
        match ($type) {
            'clash'  => 'Wanted: ' . $when['day'] . ', ' . $when['span'] . ' (no longer free)',
            'double' => 'Paid twice for: ' . $when['day'] . ', ' . $when['span'],
            default  => 'When: ' . $when['day'] . ', ' . $when['span'],
        },
        'Meet: ' . tg_call_meet($config),
        '',
        'Name: ' . $row['name'],
        'Email: ' . $row['email'],
        'WhatsApp: ' . tg_phone_label($row['phone']),
        'Paid: ₹' . number_format((int) $row['amount_paise'] / 100),
        'Payment ID: ' . $row['payment_id'],
        '',
        match ($type) {
            'clash'  => 'Their payment arrived late, and by then the time was booked, closed or already past. Pick a new time with them, then press Move on the dashboard.',
            'double' => 'Their first booking stands. Refund this payment in Razorpay, then press Cancel on the extra one on the dashboard (it says "Paid twice").',
            default  => 'Move or cancel it on the dashboard:',
        },
        tg_site($config) . '/api/admin/?view=calls',
    ];
    if (!$buyerTold) {
        array_push($lines, '', 'The buyer\'s email did not go out yet. The system tries again every 5 minutes; if the dashboard still says "Email not sent", message them yourself.');
    }
    $extra = in_array($type, ['clash', 'double'], true) ? [] : tg_call_attachment($config, $row, true);
    $sent = rp_mail($config, $config['mail_notify'], $subject, implode("\r\n", $lines), $route, true, $extra);
    if (!$sent) {
        error_log('calls: note to Deenu for call ' . $row['id'] . ' not sent');
    }
    return $sent;
}

/**
 * The 5-minute run: confirmations that did not go, reminders, and old unpaid holds.
 * Returns how many emails went out. Never throws.
 */
function tg_calls_run(array $config, int $now): int
{
    $pdo = tg_calls_db($config);
    if ($pdo === null) {
        return 0;
    }
    $sent = 0;
    try {
        $sent += tg_calls_recheck($pdo, $config, $now);

        // The webhook had its chance first.
        $late = $pdo->prepare("SELECT id FROM calls WHERE status = 'paid' AND (mail_sent_at IS NULL OR noted_at IS NULL)
            AND mail_tries < ? AND paid_at < ? ORDER BY id LIMIT 20");
        $late->execute([TG_CALL_MAX_TRIES, tg_ist($now - 60)]);
        foreach ($late->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $sent += tg_call_confirm($pdo, $config, (int) $id) ? 1 : 0;
        }

        $due = $pdo->prepare("SELECT * FROM calls WHERE status = 'paid' AND clash = 0 AND reminded_at IS NULL
            AND slot_at BETWEEN ? AND ? AND paid_at < slot_at - INTERVAL " . TG_CALL_REMIND_GAP . ' SECOND');
        $due->execute([tg_ist($now + 600), tg_ist($now + TG_CALL_REMIND)]);
        foreach ($due->fetchAll() as $row) {
            $claim = $pdo->prepare('UPDATE calls SET reminded_at = ? WHERE id = ? AND reminded_at IS NULL AND slot_at = ?');
            $claim->execute([tg_ist($now), $row['id'], $row['slot_at']]);
            if ($claim->rowCount() !== 1) {
                continue;
            }
            $mail = tg_call_email($config, 'remind', $row);
            if (tg_call_meet($config) !== null && rp_mail($config, $row['email'], $mail['subject'], $mail['body'], $route, false)) {
                $sent++;
            } else {
                // Free it again, so the next run tries until ten minutes before the call.
                $pdo->prepare('UPDATE calls SET reminded_at = NULL WHERE id = ? AND slot_at = ?')->execute([$row['id'], $row['slot_at']]);
                error_log('calls: reminder for call ' . $row['id'] . ' not sent');
            }
        }

        $pdo->prepare("UPDATE calls SET status = 'expired', slot_key = NULL WHERE status = 'held' AND hold_until < ?")->execute([tg_ist($now)]);
        // The privacy policy's promise for checkouts that were never paid.
        $days = (int) ($config['db']['keep_unpaid_days'] ?? 90);
        if ($days > 0) {
            $pdo->prepare("DELETE FROM calls WHERE status = 'expired' AND created_at < ?")->execute([tg_ist($now - $days * 86400)]);
        }
    } catch (Throwable $e) {
        error_log('calls: worker run failed: ' . $e->getMessage());
    }
    return $sent;
}
