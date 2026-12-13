<?php
/**
 * Recordings bought later, on the Razorpay Payment Page (Deenu, 13 Dec 2026).
 *
 * Someone who booked a seat without the recording buys it after the class on the Payment
 * Page (/recording/buy/ forwards there). That sale never goes through our checkout, so its
 * order has no product note. What marks it is the page's own question, "Class date you
 * joined", which Razorpay keeps as the note TG_RECORDING_NOTE.
 *
 * Each such payment becomes one bookings row of its own under tg_recording_product(), with
 * the real amount, fee, refunds and time. So its money is counted on the day it was paid,
 * and it is never counted as a seat. The buyer is then matched to their seat (email first,
 * then phone, then the class date they typed) and that seat gets the recording add-on, so
 * they are in "Send recording to N" like anyone who ticked it at checkout:
 *
 *   for_booking_id   the seat this sale gave the recording to (NULL: none)
 *   addon            1 only when there is no seat to give it to: the row itself is then on
 *                    the send list for session_at, with its own /recording/ link
 *   typed_class      what they typed as their class date
 *   pay_email        the email they paid with, when the seat or person is under another one
 *   look             why Deenu should look at it, or NULL
 *
 * Two things bring the sales in, and either can run twice: the payment webhook at once,
 * and tg_recording_sweep (the 5-minute worker, every 15 minutes, and the nightly check).
 */

/** The Payment Page's "Class date you joined" answer, as Razorpay names it in the notes. */
const TG_RECORDING_NOTE = 'class_date_you_joined';
/** How far back the regular check looks. The nightly check looks as far as it does for orders. */
const TG_RECORDING_LOOKBACK = 3 * 86400;
/** Ends the stand-in address of a buyer Razorpay gave no email for. Nothing is ever sent to it. */
const TG_RECORDING_NO_EMAIL = '@no-email.invalid';

/** The notes of a Payment Page recording sale, or null when this is some other payment. */
function tg_recording_notes($order, $payment): ?array
{
    $notes = [];
    foreach ([$payment, $order] as $from) {
        $n = is_array($from) ? ($from['notes'] ?? []) : [];
        $notes = (is_array($n) ? $n : []) + $notes;
    }
    // Our own checkout always writes a product note, so a seat can never be read as a recording.
    return array_key_exists(TG_RECORDING_NOTE, $notes) && trim((string) ($notes['product'] ?? '')) === '' ? $notes : null;
}

/**
 * The day someone typed as their class date, as Y-m-d, or null when it can't be read.
 * Takes "13-12-2026", "13/12", "13dec", "13th Dec 2026", "Dec 13" and "2026-12-13". Day
 * before month, as in India. Without a year (or with a number that can't be one, such as the
 * time in "13 dec 15:00") it is the year that puts it nearest to $paidAt.
 */
function tg_class_day(string $text, int $paidAt): ?string
{
    $t = mb_strtolower(trim(mb_scrub($text)));
    $t = preg_replace(['/[\x{2010}-\x{2015}\x{2212}\\\\]/u', '/[\s\x{00A0}\x{2000}-\x{200B}\x{202F}]+/u'], ['-', ' '], $t) ?? '';
    $t = preg_replace(['/(\d)\s*(st|nd|rd|th)\b/', '/(\d)\s+of\s+/'], ['$1', '$1 '], $t) ?? '';
    $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
    $word = '(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*';
    $sep = '[\s.,\/-]*';
    $year = null;
    if (preg_match('/(?<!\d)(\d{4})[.\/-](\d{1,2})[.\/-](\d{1,2})(?!\d)/', $t, $m)) {
        [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } elseif (preg_match('/(?<!\d)(\d{1,2})' . $sep . $word . '(?:' . $sep . '(\d{4}|\d{2})(?!\d))?/', $t, $m)) {
        [$day, $month, $year] = [(int) $m[1], $months[$m[2]], isset($m[3]) ? (int) $m[3] : null];
    } elseif (preg_match('/\b' . $word . $sep . '(\d{1,2})(?!\d)(?:' . $sep . '(\d{4}|\d{2})(?!\d))?/', $t, $m)) {
        [$month, $day, $year] = [$months[$m[1]], (int) $m[2], isset($m[3]) ? (int) $m[3] : null];
    } elseif (preg_match('/(?<!\d)(\d{1,2})\s*[.,\/ -]\s*(\d{1,2})(?:\s*[.,\/ -]\s*(\d{4}|\d{2}))?(?!\d)/', $t, $m)) {
        [$day, $month, $year] = [(int) $m[1], (int) $m[2], isset($m[3]) ? (int) $m[3] : null];
        if ($month > 12 && $day <= 12) {
            [$day, $month] = [$month, $day]; // 12/13/2026, month first
        }
    } else {
        return null;
    }
    $paidYear = (int) substr(tg_ist($paidAt), 0, 4);
    if ($year !== null) {
        $year += $year < 100 ? 2000 : 0;
    }
    if ($year !== null && abs($year - $paidYear) <= 1) {
        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }
    $best = null;
    foreach ([$paidYear, $paidYear - 1, $paidYear + 1] as $y) {
        if (checkdate($month, $day, $y)) {
            $date = sprintf('%04d-%02d-%02d', $y, $month, $day);
            $gap = abs((new DateTimeImmutable($date . ' 15:00', new DateTimeZone('Asia/Kolkata')))->getTimestamp() - $paidAt);
            if ($best === null || $gap < $best[0]) {
                $best = [$gap, $date];
            }
        }
    }
    return $best[1] ?? null;
}

/** "Sunday, 13 Dec" for a session time. */
function tg_recording_class_text(string $at): string
{
    return (new DateTimeImmutable($at, new DateTimeZone('Asia/Kolkata')))->format('j M Y');
}

/** The class (session time) held or booked on a day, or null when no one has a seat on that day. */
function tg_class_on(PDO $pdo, array $config, string $day): ?string
{
    $q = $pdo->prepare("SELECT session_at FROM bookings WHERE product = ? AND status = 'paid' AND session_at >= ? AND session_at < ? + INTERVAL 1 DAY
        GROUP BY session_at ORDER BY COUNT(*) DESC, session_at LIMIT 1");
    $q->execute([$config['product'], $day . ' 00:00:00', $day . ' 00:00:00']);
    $at = $q->fetchColumn();
    return $at === false ? null : (string) $at;
}

/** One recording sale is matched or moved at a time, so two payments in the same instant can't both give the recording. */
function tg_recording_lock(PDO $pdo, bool $take): void
{
    try {
        $pdo->query($take ? "SELECT GET_LOCK('tg_recording', 10)" : "SELECT RELEASE_LOCK('tg_recording')")->fetchAll();
    } catch (Throwable $e) {
        error_log('recording sale lock: ' . $e->getMessage()); // the unique payment id still stops doubles
    }
}

/**
 * The people a payment may belong to: [ids found by its email, ids found by the email or the
 * phone (last 10 digits)]. The email is the surer sign, because families share a phone.
 */
function tg_recording_people(PDO $pdo, array $emails, array $phones): array
{
    $own = [];
    foreach (array_unique($emails) as $e) {
        $q = $pdo->prepare('SELECT id FROM contacts WHERE email = ?');
        $q->execute([$e]);
        $own = array_merge($own, $q->fetchAll(PDO::FETCH_COLUMN));
    }
    $all = $own;
    foreach (array_unique($phones) as $p) {
        $ten = strlen($p) >= 10 ? substr($p, -10) : '';
        if ($ten !== '') {
            $q = $pdo->prepare('SELECT id FROM contacts WHERE phone IN (?, ?, ?) ORDER BY id DESC');
            $q->execute([$ten, '91' . $ten, '+91' . $ten]);
            $all = array_merge($all, $q->fetchAll(PDO::FETCH_COLUMN));
        }
    }
    return [array_values(array_unique(array_map('intval', $own))), array_values(array_unique(array_map('intval', $all)))];
}

/** Paid seats of these people, newest class first; on one class the email's own seats first, and refunded ones last. */
function tg_recording_seats(PDO $pdo, array $config, array $own, array $people): array
{
    if (!$people) {
        return [];
    }
    $q = $pdo->prepare("SELECT b.id, b.contact_id, b.session_at, b.addon, (b.amount_paise > 0 AND b.refunded_paise >= b.amount_paise) AS refunded, c.name, c.email FROM bookings b JOIN contacts c ON c.id = b.contact_id
        WHERE b.product = ? AND b.status = 'paid' AND b.session_at IS NOT NULL
        AND b.contact_id IN (" . implode(',', array_map('intval', $people)) . ') ORDER BY b.session_at DESC, b.id DESC FOR UPDATE');
    $q->execute([$config['product']]);
    $seats = $q->fetchAll();
    usort($seats, static fn(array $a, array $b): int => [$b['session_at'], in_array((int) $b['contact_id'], $own, true), -$b['refunded'], $b['id']]
        <=> [$a['session_at'], in_array((int) $a['contact_id'], $own, true), -$a['refunded'], $a['id']]);
    return $seats;
}

/** True when this person already has the recording of a class, with a seat or from another recording sale. */
function tg_recording_has(PDO $pdo, array $config, int $contactId, string $class, int $butSale = 0): bool
{
    $q = $pdo->prepare("SELECT 1 FROM bookings WHERE contact_id = ? AND session_at = ? AND product IN (?, ?) AND status = 'paid' AND (addon = 1 OR for_booking_id IS NOT NULL) AND id <> ?
        AND NOT (amount_paise > 0 AND refunded_paise >= amount_paise) LIMIT 1");
    $q->execute([$contactId, $class, $config['product'], tg_recording_product($config), $butSale]);
    return $q->fetchColumn() !== false;
}

/**
 * The seat of one class to give the recording to, or null when none of these people has one.
 * The paying email's own seats win over seats found only by phone. Between people, the first
 * who does not have the recording yet. A seat whose ticket was refunded still counts here
 * (never as having the recording), so nobody is on the send list twice for one class.
 */
function tg_recording_seat_on(PDO $pdo, array $config, array $seats, array $own, string $class): ?array
{
    $on = array_values(array_filter($seats, static fn(array $s): bool => (string) $s['session_at'] === $class));
    $mine = array_values(array_filter($on, static fn(array $s): bool => in_array((int) $s['contact_id'], $own, true)));
    $on = $mine ?: $on;
    foreach ($on as $s) {
        if ((int) $s['addon'] === 0 && !tg_recording_has($pdo, $config, (int) $s['contact_id'], $class)) {
            return $s;
        }
    }
    return $on[0] ?? null;
}

/**
 * Which class and seat a sale is for. Returns [class time or null, the seat or null, why to
 * look or null]. A typed date that is a real class always wins, because that is the
 * recording they asked for; a seat decides only when the date says nothing useful.
 */
function tg_recording_match(PDO $pdo, array $config, array $seats, array $own, string $typed, int $paidAt): array
{
    $mine = array_values(array_filter($seats, static fn(array $s): bool => in_array((int) $s['contact_id'], $own, true)));
    $pool = $mine ?: $seats;
    $day = tg_class_day($typed, $paidAt);
    $said = $typed !== '' ? 'They typed "' . $typed . '"' : 'They left the class date empty';
    if ($day !== null) {
        foreach ($seats as $s) {
            if (str_starts_with((string) $s['session_at'], $day)) {
                return [(string) $s['session_at'], tg_recording_seat_on($pdo, $config, $seats, $own, (string) $s['session_at']), null];
            }
        }
        $class = tg_class_on($pdo, $config, $day);
        if ($class !== null) {
            return [$class, null, $pool
                ? 'Their seat is for ' . tg_recording_class_text((string) $pool[0]['session_at']) . ', but they asked for the ' . tg_recording_class_text($class) . ' recording.'
                : 'No seat found under this email or number. They will get the class they typed.'];
        }
    }
    if ($pool) {
        // The newest class that had started when they paid, else the next one they are booked for.
        $at = tg_ist($paidAt);
        $pick = null;
        foreach ($pool as $s) {
            if ($pick === null || (string) $pick['session_at'] > $at) {
                $pick = $s;
            }
        }
        $class = (string) $pick['session_at'];
        $classes = count(array_unique(array_column($pool, 'session_at')));
        return [$class, tg_recording_seat_on($pdo, $config, $seats, $own, $class), $classes > 1
            ? $said . ', which is not one of their classes. We picked ' . tg_recording_class_text($class) . '.' : null];
    }
    return [null, null, $said . ', and no seat was found under this email or number. Pick their class so they get the recording.'];
}

/** True when two names share no word, so a seat found only by phone may be someone else's. */
function tg_recording_names_differ(string $a, string $b): bool
{
    $words = static fn(string $n): array => array_filter(preg_split('/[^\p{L}\p{M}]+/u', mb_strtolower($n)) ?: [], static fn(string $w): bool => mb_strlen($w) > 1);
    return $words($a) && $words($b) && !array_intersect($words($a), $words($b));
}

/** Ties a sale to its class and seat: the seat gets the recording, or the sale's own row does. Returns why to look, or null. */
function tg_recording_apply(PDO $pdo, array $config, int $saleId, int $contactId, ?string $class, ?array $seat, ?string $look): ?string
{
    $for = null;
    $own = 0;
    if ($class !== null && tg_recording_has($pdo, $config, $seat !== null ? (int) $seat['contact_id'] : $contactId, $class, $saleId)) {
        $look = 'They already had the recording for ' . tg_recording_class_text($class) . ', so this looks like paying twice. A refund may be due.';
    } elseif ($seat !== null) {
        // addon_sent_at stays: it is only set here when this recording already reached them once.
        $pdo->prepare('UPDATE bookings SET addon = 1 WHERE id = ?')->execute([$seat['id']]);
        $for = (int) $seat['id'];
    } elseif ($class !== null) {
        $q = $pdo->prepare('SELECT email, phone FROM contacts WHERE id = ?');
        $q->execute([$contactId]);
        $person = $q->fetch() ?: ['email' => '', 'phone' => ''];
        if (str_ends_with((string) $person['email'], TG_RECORDING_NO_EMAIL)) {
            $look = 'Razorpay has no email for them, so the recording cannot go out by itself. '
                . ($person['phone'] !== '' ? 'Send it to them on ' . $person['phone'] . '.' : 'Look up the payment in Razorpay.');
        } else {
            $own = 1;
        }
    }
    $pdo->prepare('UPDATE bookings SET session_at = ?, for_booking_id = ?, addon = ?, addon_sent_at = NULL, look = ? WHERE id = ?')
        ->execute([$class, $for, $own, $look !== null ? mb_substr($look, 0, 255) : null, $saleId]);
    return $look;
}

/** Lets Send recording write to a booking again: frees the once-only keys of its earlier recording messages, and cancels any still waiting. */
function tg_recording_free_keys(PDO $pdo, int $bookingId): void
{
    $pdo->prepare("UPDATE outbox SET dedupe_key = CONCAT('moved:', id), status = IF(status = 'queued', 'cancelled', status)
        WHERE booking_id = ? AND template = 'recording' AND dedupe_key NOT LIKE 'moved:%'")->execute([$bookingId]);
}

/**
 * Takes the recording back from what a sale gave it to, after a refund or before a move.
 * If the same person paid for the same class a second time, that other payment now stands
 * for it, so a paying buyer never loses it. After a move the seat keeps its sent mark, so
 * moving a sale back does not ask Deenu to send the same recording again.
 */
function tg_recording_release(PDO $pdo, array $config, array $sale, bool $moved): void
{
    if ($sale['for_booking_id'] === null && (int) $sale['addon'] === 0) {
        return;
    }
    $pdo->prepare('UPDATE bookings SET for_booking_id = NULL, addon = 0 WHERE id = ?')->execute([$sale['id']]);
    $q = $pdo->prepare("SELECT id FROM bookings WHERE contact_id = ? AND session_at = ? AND product = ? AND status = 'paid' AND refunded_paise < amount_paise
        AND for_booking_id IS NULL AND addon = 0 AND id <> ? ORDER BY id LIMIT 1");
    $q->execute([$sale['contact_id'], $sale['session_at'], tg_recording_product($config), $sale['id']]);
    $other = (int) $q->fetchColumn();
    if ($other > 0) {
        $pdo->prepare('UPDATE bookings SET for_booking_id = ?, addon = ?, addon_sent_at = ?, look = NULL WHERE id = ?')
            ->execute([$sale['for_booking_id'], (int) $sale['addon'], $sale['addon_sent_at'], $other]);
        if ((int) $sale['addon'] === 1) {
            // No seat: the link in their email belongs to this row, so it moves across and keeps working.
            $q = $pdo->prepare('SELECT join_token FROM bookings WHERE id = ?');
            $q->execute([$sale['id']]);
            $token = (string) $q->fetchColumn();
            $set = $pdo->prepare('UPDATE bookings SET join_token = ? WHERE id = ?');
            $set->execute([tg_new_token(), $sale['id']]);
            $set->execute([$token, $other]);
            $pdo->prepare("UPDATE outbox SET booking_id = ? WHERE booking_id = ? AND template = 'recording'")->execute([$other, $sale['id']]);
        }
    } elseif ($sale['for_booking_id'] !== null) {
        $pdo->prepare('UPDATE bookings SET addon = 0' . ($moved ? '' : ', addon_sent_at = NULL') . ' WHERE id = ?')->execute([$sale['for_booking_id']]);
        if (!$moved) {
            tg_recording_free_keys($pdo, (int) $sale['for_booking_id']);
        }
    } elseif (!$moved) {
        tg_recording_free_keys($pdo, (int) $sale['id']); // cancels a message still waiting to go out
    }
}

/** A sale paid back in full no longer counts towards the send list. Safe to call for any payment, any number of times. */
function tg_recording_refunded(PDO $pdo, array $config, string $paymentId): void
{
    $q = $pdo->prepare("SELECT id, contact_id, session_at, for_booking_id, addon, addon_sent_at FROM bookings WHERE payment_id = ? AND product = ?
        AND refunded_paise >= amount_paise AND amount_paise > 0 AND (for_booking_id IS NOT NULL OR addon = 1 OR look IS NOT NULL)");
    $q->execute([$paymentId, tg_recording_product($config)]);
    $sale = $q->fetch();
    if ($sale) {
        tg_recording_release($pdo, $config, $sale, false);
        $pdo->prepare('UPDATE bookings SET look = NULL WHERE id = ?')->execute([$sale['id']]);
        tg_audit($config, 'system', 'recording_refunded', 'recording sale ' . $sale['id'] . ', payment ' . $paymentId);
    }
}

/**
 * Saves one captured Payment Page payment. $notes is from tg_recording_notes. Returns
 * ['result' => added | known | other | skipped | error, 'id' => row id, 'look' => why or null].
 */
function tg_record_recording(array $config, array $payment, array $notes, string $source): array
{
    $none = static fn(string $result): array => ['result' => $result, 'id' => 0, 'look' => null];
    $pdo = tg_db($config);
    if ($pdo === null) {
        return $none('error');
    }
    $paymentId = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($payment['id'] ?? ''));
    $orderId = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($payment['order_id'] ?? ''));
    $amount = (int) ($payment['amount'] ?? 0);
    $refunded = (int) ($payment['amount_refunded'] ?? 0);
    $paidAt = (int) ($payment['created_at'] ?? 0) ?: time();
    $fee = is_numeric($payment['fee'] ?? null) ? (int) $payment['fee'] : null;
    $tax = is_numeric($payment['tax'] ?? null) ? (int) $payment['tax'] : null;
    // Payment Pages always make an order. A payment without one did not come from the page.
    if ($paymentId === '' || $orderId === '' || $amount <= 0) {
        return $none('skipped');
    }
    $product = tg_recording_product($config);
    try {
        $known = $pdo->prepare('SELECT id, product FROM bookings WHERE payment_id = ? OR order_id = ? LIMIT 1');
        $known->execute([$paymentId, $orderId]);
        if ($row = $known->fetch()) {
            if ($row['product'] !== $product) {
                return $none('other');
            }
            tg_record_money($config, $paymentId, $fee, $tax, isset($payment['amount_refunded']) ? $refunded : null);
            tg_recording_refunded($pdo, $config, $paymentId);
            return ['result' => 'known', 'id' => (int) $row['id'], 'look' => null];
        }
        if ($refunded >= $amount) {
            return $none('skipped'); // paid back before we ever saw it
        }

        $emails = [];
        foreach ([$notes['email'] ?? '', $payment['email'] ?? ''] as $e) {
            $e = mb_strtolower(rp_clean($e, 120));
            if (filter_var($e, FILTER_VALIDATE_EMAIL) && $e !== 'void@razorpay.com') {
                $emails[] = $e;
            }
        }
        $phones = [];
        foreach ([$notes['phone'] ?? '', $payment['contact'] ?? ''] as $p) {
            $p = preg_replace('/\D+/', '', (string) (is_scalar($p) ? $p : ''));
            if (strlen($p) >= 10 && strlen($p) <= 15) {
                $phones[] = strlen($p) === 12 && str_starts_with($p, '91') ? substr($p, 2) : $p;
            }
        }
        $typed = rp_clean($notes[TG_RECORDING_NOTE] ?? '', 60);

        tg_recording_lock($pdo, true);
        $pdo->beginTransaction();
        [$own, $people] = tg_recording_people($pdo, $emails, $phones);
        [$class, $seat, $look] = tg_recording_match($pdo, $config, tg_recording_seats($pdo, $config, $own, $people), $own, $typed, $paidAt);
        $name = rp_clean($notes['full_name'] ?? ($notes['name'] ?? ''), 80);
        $payEmail = null;
        if ($seat !== null && !in_array((int) $seat['contact_id'], $own, true) && $emails) {
            $payEmail = $emails[0];
            if ($look === null && tg_recording_names_differ($name, (string) $seat['name'])) {
                $look = 'Matched by phone number only. The seat is ' . $seat['name'] . ' (' . $seat['email'] . '), the payer is ' . $name . '. Check it is the same person.';
            }
        }

        // The sale sits with the person who holds the seat, else the paying email, else the number when there is no email.
        $contactId = $seat !== null ? (int) $seat['contact_id'] : ($own[0] ?? ($emails ? 0 : ($people[0] ?? 0)));
        if ($contactId === 0) {
            $contactId = tg_upsert_contact($pdo, [
                'email' => $emails[0] ?? strtolower($paymentId) . TG_RECORDING_NO_EMAIL,
                'name' => $name, 'phone' => $phones[0] ?? '',
                'consent_version' => null, 'marketing' => false, 'at' => tg_ist($paidAt),
            ]);
        }
        $pdo->prepare("INSERT INTO bookings (contact_id, order_id, payment_id, product, status, amount_paise, fee_paise, tax_paise, refunded_paise,
                source, created_at, paid_at, join_token, typed_class, pay_email)
            VALUES (?, ?, ?, ?, 'paid', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$contactId, $orderId, $paymentId, $product, $amount, $fee, $tax, $refunded, $source, tg_ist($paidAt), tg_ist($paidAt), tg_new_token(), $typed, $payEmail]);
        $id = (int) $pdo->lastInsertId();
        $look = tg_recording_apply($pdo, $config, $id, $contactId, $class, $seat, $look);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // The webhook and the regular check met on the same payment: the other one saved it.
        if ($e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062) {
            return $none('known');
        }
        error_log('recording sale ' . $paymentId . ' not recorded: ' . $e->getMessage());
        return $none('error');
    } finally {
        tg_recording_lock($pdo, false);
    }
    tg_audit($config, 'system', 'recording_sale', 'payment ' . $paymentId . ', ' . ($seat !== null ? 'seat booking ' . $seat['id'] : 'no seat')
        . ', class ' . ($class !== null ? substr($class, 0, 10) : 'not known') . ($look !== null ? ', needs a look' : ''));
    return ['result' => 'added', 'id' => $id, 'look' => $look];
}

/**
 * Reads Razorpay's recent payments and saves any recording sale we don't have yet, so a
 * missed webhook never loses one. Known ones get their fee and refund refreshed. It stops
 * asking after $seconds, so a slow Razorpay never holds up the reminders.
 */
function tg_recording_sweep(array $config, int $now, ?int $from = null, int $seconds = 60): array
{
    $sum = ['added' => 0, 'known' => 0, 'error' => 0];
    $look = [];
    $started = microtime(true);
    for ($page = 0, $skip = 0; $page < 100 && microtime(true) - $started < $seconds; $page++, $skip += 100) {
        $list = rp_api_get($config, 'payments', ['from' => $from ?? $now - TG_RECORDING_LOOKBACK, 'to' => $now, 'count' => 100, 'skip' => $skip]);
        if ($list === null) {
            $sum['error']++;
            break;
        }
        $items = is_array($list['items'] ?? null) ? $list['items'] : [];
        foreach ($items as $payment) {
            if (!is_array($payment) || !in_array($payment['status'] ?? '', ['captured', 'refunded'], true)) {
                continue;
            }
            $notes = tg_recording_notes(null, $payment);
            if ($notes === null) {
                continue;
            }
            $r = tg_record_recording($config, $payment, $notes, 'reconcile');
            if (isset($sum[$r['result']])) {
                $sum[$r['result']]++;
            }
            if ($r['look'] !== null) {
                $look[] = $r['id'];
            }
        }
        if (count($items) < 100) {
            break;
        }
    }
    tg_recording_alert($config, $look);
    return $sum;
}

/** Emails Deenu the sales that need a look. The money is counted either way. */
function tg_recording_alert(array $config, array $ids): void
{
    $pdo = $ids ? tg_db($config) : null;
    if ($pdo === null) {
        return;
    }
    try {
        $sales = $pdo->query('SELECT b.amount_paise, b.paid_at, b.typed_class, b.pay_email, b.look, b.payment_id, c.name, c.email, c.phone FROM bookings b
            JOIN contacts c ON c.id = b.contact_id WHERE b.id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY b.paid_at')->fetchAll();
    } catch (Throwable $e) {
        error_log('recording sale alert: ' . $e->getMessage());
        return;
    }
    $lines = [(count($sales) === 1 ? 'A recording sale from the payment page needs' : count($sales) . ' recording sales from the payment page need') . ' a look. The money is already counted on the dashboard.', ''];
    foreach ($sales as $s) {
        array_push($lines, '- ' . ($s['name'] !== '' ? $s['name'] : 'No name') . ', Rs ' . number_format($s['amount_paise'] / 100) . ', ' . $s['payment_id'],
            '  ' . (str_ends_with($s['email'], TG_RECORDING_NO_EMAIL) ? 'No email' : $s['email']) . ($s['pay_email'] !== null ? ', paid with ' . $s['pay_email'] : '') . ($s['phone'] !== '' ? ', ' . $s['phone'] : ''), '  ' . $s['look'], '');
    }
    array_push($lines, 'Check the class, or mark it OK, here:', tg_site($config) . '/api/admin/?view=recordings#later');
    rp_mail($config, $config['mail_notify'], 'Please check: ' . count($sales) . ' recording sale' . (count($sales) === 1 ? '' : 's'), implode("\r\n", $lines));
}

/**
 * Moves a sale to another class (Deenu, on the Recordings page): the recording is taken back
 * from the old seat and given to their seat in the new class, or to the sale's own row when
 * they have none. Returns false when the sale or the class is gone.
 */
function tg_recording_move(PDO $pdo, array $config, int $id, string $class): bool
{
    tg_recording_lock($pdo, true);
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare("SELECT b.id, b.session_at, b.for_booking_id, b.addon, b.addon_sent_at, b.pay_email, b.contact_id, c.name, c.email, c.phone FROM bookings b JOIN contacts c ON c.id = b.contact_id
            WHERE b.id = ? AND b.product = ? AND b.status = 'paid' AND b.refunded_paise < b.amount_paise FOR UPDATE");
        $q->execute([$id, tg_recording_product($config)]);
        $sale = $q->fetch();
        if (!$sale || tg_class_on($pdo, $config, substr($class, 0, 10)) !== $class) {
            $pdo->rollBack();
            return false;
        }
        tg_recording_release($pdo, $config, $sale, true);
        tg_recording_free_keys($pdo, $id);
        // Looked up again by the email they paid with, then the phone, as when the sale came in.
        $noEmail = str_ends_with((string) $sale['email'], TG_RECORDING_NO_EMAIL);
        $payer = (string) ($sale['pay_email'] ?? $sale['email']);
        [$own, $people] = tg_recording_people($pdo, [$payer], [(string) $sale['phone']]);
        $people = array_values(array_unique([...$people, (int) $sale['contact_id']]));
        $seat = tg_recording_seat_on($pdo, $config, tg_recording_seats($pdo, $config, $own, $people), $own, $class);
        $contactId = $seat !== null ? (int) $seat['contact_id'] : ($own[0] ?? tg_upsert_contact($pdo, [
            'email' => $payer, 'name' => $sale['pay_email'] !== null ? '' : (string) $sale['name'], // not the seat holder's name
            'phone' => (string) $sale['phone'],
            'consent_version' => null, 'marketing' => false, 'at' => tg_ist(time()),
        ]));
        $pdo->prepare('UPDATE bookings SET contact_id = ?, pay_email = ? WHERE id = ?')
            ->execute([$contactId, $seat !== null && !$noEmail && mb_strtolower((string) $seat['email']) !== mb_strtolower($payer) ? $payer : null, $id]);
        tg_recording_apply($pdo, $config, $id, $contactId, $class, $seat, null);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    } finally {
        tg_recording_lock($pdo, false);
    }
}
