<?php
/**
 * 1:1 calls on the dashboard: move one, cancel one, and close days or times.
 * The booking itself, the emails and the tables live in api/razorpay/calls.php.
 * Every change goes through actions.php (POST, page token, audit, message).
 */
require_once dirname(__DIR__, 2) . '/razorpay/calls.php';

/** Free times as a drop-down: Unix time => "Wed 16 Dec, 10 PM". */
function admin_call_times(PDO $pdo, int $now): array
{
    $out = [];
    foreach (tg_call_free($pdo, $now) as $at) {
        $out[(string) $at] = session_label(tg_ist($at));
    }
    return $out;
}

/** "22:00" as "10 PM". */
function admin_call_clock(string $time): string
{
    return (new DateTimeImmutable($time, ist()))->format('g A');
}

/** Closed days and times from today on. */
function admin_call_blocks(PDO $pdo, int $now): array
{
    return rows($pdo, 'SELECT * FROM call_blocks WHERE day >= ? ORDER BY day, time', [substr(tg_ist($now), 0, 10)]);
}

function admin_call_action(PDO $pdo, array $config, string $action): void
{
    if (tg_calls_db($config) === null) {
        admin_flash('bad', 'The database is not answering. Nothing changed.');
        return;
    }
    $now = rp_now($config);

    if ($action === 'call_block' || $action === 'call_unblock') {
        $day = is_string($_POST['day'] ?? null) ? $_POST['day'] : '';
        $time = is_string($_POST['time'] ?? '') ? ($_POST['time'] ?? '') : 'x'; // 'x' is refused below
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day, ist());
        if ($date === false || $date->format('Y-m-d') !== $day || ($time !== '' && !in_array($time, TG_CALL_TIMES, true))) {
            admin_flash('bad', 'Pick a date. Nothing changed.');
            return;
        }
        if ($action === 'call_block' && $day < substr(tg_ist($now), 0, 10)) {
            admin_flash('bad', 'That day has passed. Nothing changed.');
            return;
        }
        if (!admin_code_ok($pdo, $config)) {
            return;
        }
        $label = $date->format('D j M') . ($time !== '' ? ', ' . admin_call_clock($time) : '');
        if ($action === 'call_unblock') {
            $pdo->prepare('DELETE FROM call_blocks WHERE day = ? AND time = ?')->execute([$day, $time]);
            tg_audit($config, admin_actor(), 'call_time_opened', $label);
            admin_flash('good', $label . ' can be booked again.');
            return;
        }
        $pdo->prepare('INSERT IGNORE INTO call_blocks (day, time) VALUES (?, ?)')->execute([$day, $time]);
        tg_audit($config, admin_actor(), 'call_time_closed', $label);
        $booked = (int) value($pdo, "SELECT COUNT(*) FROM calls WHERE status = 'paid' AND slot_key BETWEEN ? AND ?",
            $time !== '' ? ["$day $time:00", "$day $time:00"] : ["$day 00:00:00", "$day 23:59:59"]);
        $paying = (int) value($pdo, "SELECT COUNT(*) FROM calls WHERE status = 'held' AND hold_until >= ? AND slot_key BETWEEN ? AND ?",
            [tg_ist($now), ...($time !== '' ? ["$day $time:00", "$day $time:00"] : ["$day 00:00:00", "$day 23:59:59"])]);
        admin_flash($booked + $paying > 0 ? 'warn' : 'good', $label . ' is closed for new bookings.'
            . ($booked > 0 ? ' ' . $booked . ($booked === 1 ? ' call is' : ' calls are') . ' already booked then and still on. Move or cancel ' . ($booked === 1 ? 'it' : 'them') . ' if you need to.' : '')
            . ($paying > 0 ? ' ' . $paying . ($paying === 1 ? ' person is' : ' people are') . ' paying for a time then right now. If the payment goes through, the call shows here as "Needs a new time".' : ''));
        return;
    }

    $call = row($pdo, "SELECT * FROM calls WHERE id = ? AND status = 'paid'", [(int) ($_POST['id'] ?? 0)]);
    if (!$call) {
        admin_flash('bad', 'That call was not found, or it is already cancelled. Nothing changed.');
        return;
    }
    $who = 'call ' . $call['id'] . ' (' . $call['email'] . ')';

    if ($action === 'call_cancel') {
        if (!admin_code_ok($pdo, $config)) {
            return;
        }
        // "Your call is still on" is only true while their own booking is.
        $double = tg_call_double($call)
            && (bool) value($pdo, "SELECT 1 FROM calls WHERE status = 'paid' AND clash = 0 AND (email = ? OR phone = ?) LIMIT 1", [$call['email'], $call['phone']]);
        $done = $pdo->prepare("UPDATE calls SET status = 'cancelled', slot_key = NULL WHERE id = ? AND status = 'paid'");
        $done->execute([$call['id']]);
        if ($done->rowCount() !== 1) {
            return;
        }
        $mail = tg_call_email($config, $double ? 'undouble' : 'cancelled', $call);
        $sent = rp_mail($config, $call['email'], $mail['subject'], $mail['body'], $route, false);
        tg_audit($config, admin_actor(), 'call_cancelled', $who . ', ' . session_label($call['slot_at']) . ($sent ? '' : ', email not sent'));
        admin_flash($sent ? 'good' : 'warn', 'Cancelled. ' . ($sent ? $call['name'] . ' got an email.' : 'The email to ' . $call['name'] . ' did not go out, so tell them yourself.')
            . ' No money was sent back by itself. ' . ($double ? 'The email says the extra payment is refunded, so do that in Razorpay now.' : 'Refund it in Razorpay if you are not giving them a new time.'));
        return;
    }

    // ---------- Move ----------
    $slot = (int) ($_POST['slot'] ?? 0);
    $at = tg_ist($slot);
    if ((int) $call['clash'] === 0 && $at === $call['slot_at']) {
        admin_flash('warn', 'The call is already at that time. Nothing changed.');
        return;
    }
    if (tg_call_meet($config) === null) {
        admin_flash('bad', 'Save your Google Meet link first. Nothing changed.');
        return;
    }
    if (!in_array($slot, tg_call_free($pdo, $now), true)) {
        admin_flash('bad', 'That time is no longer free. Nothing changed.');
        return;
    }
    if (!admin_code_ok($pdo, $config)) {
        return;
    }
    // A hold that ran out still carries the time until someone clears it.
    try {
        $pdo->prepare("UPDATE calls SET status = 'expired', slot_key = NULL WHERE status = 'held' AND hold_until < ?")->execute([tg_ist($now)]);
        $moved = $pdo->prepare("UPDATE calls SET slot_at = ?, slot_key = ?, clash = 0, moves = moves + 1, reminded_at = NULL,
            mail_sent_at = NULL, noted_at = NULL, mail_claimed_at = NULL, mail_tries = 0 WHERE id = ? AND status = 'paid' AND slot_at = ? AND moves = ?");
        $moved->execute([$at, $at, $call['id'], $call['slot_at'], $call['moves']]);
    } catch (PDOException $e) {
        if ((int) ($e->errorInfo[1] ?? 0) === 1213) { // two changes met in the database; this one was undone
            admin_flash('bad', 'Someone was booking at the same moment. Nothing changed. Try again.');
            return;
        }
        if (!tg_call_duplicate($e)) {
            throw $e;
        }
        admin_flash('bad', 'Someone booked that time a moment ago. Nothing changed.');
        return;
    }
    if ($moved->rowCount() !== 1) {
        admin_flash('bad', 'The call changed while you were looking at it. Nothing changed. Try again.');
        return;
    }
    tg_audit($config, admin_actor(), 'call_moved', $who . ', ' . session_label($call['slot_at']) . ' to ' . session_label($at));
    $sent = tg_call_confirm($pdo, $config, (int) $call['id']);
    admin_flash($sent ? 'good' : 'warn', 'Moved to ' . session_label($at) . '. '
        . ($sent ? $call['name'] . ' got an email with the new time.' : 'The email to ' . $call['name'] . ' did not go out yet. It is tried again every 5 minutes.'));
}

/** What the health checks say about calls: [level, title, detail] each. */
function admin_call_checks(array $config, int $now): array
{
    $pdo = tg_calls_db($config);
    if ($pdo === null) {
        return [['bad', 'The calls page cannot reach the database', 'Nobody can book a 1:1 call until it is back.']];
    }
    $out = [];
    $clash = (int) value($pdo, "SELECT COUNT(*) FROM calls WHERE status = 'paid' AND clash > 0");
    if ($clash > 0) {
        $out[] = ['bad', $clash . ' paid call' . ($clash === 1 ? ' has' : 's have') . ' no time', 'Their payment came in late, after the time was booked, closed or past. Agree a new one, then press Move. If it says "Paid twice", refund it and press Cancel.'];
    }
    $stuck = (int) value($pdo, "SELECT COUNT(*) FROM calls WHERE status = 'paid' AND mail_sent_at IS NULL AND paid_at < ?", [tg_ist($now - 900)]);
    if ($stuck > 0) {
        $out[] = ['bad', $stuck . ' call email' . ($stuck === 1 ? '' : 's') . ' not sent', 'Message ' . ($stuck === 1 ? 'this buyer' : 'these buyers') . ' yourself.'];
    }
    if (tg_call_meet($config) === null) {
        $booked = (int) value($pdo, "SELECT COUNT(*) FROM calls WHERE status = 'paid' AND slot_at >= ?", [tg_ist($now)]);
        $out[] = [$booked > 0 ? 'bad' : 'info', 'No Google Meet link for 1:1 calls', 'The booking page stays closed until you save one on the Calls page.'];
    } elseif (!empty($config['calls']['paused'])) {
        $out[] = ['info', '1:1 call bookings are paused', 'Switch them back on from the Calls page.'];
    }
    return $out ?: [['ok', '1:1 calls can be booked', '']];
}
