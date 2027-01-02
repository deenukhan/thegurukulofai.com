<?php
/**
 * L2 sales (The Edit Desk Lab) and the running costs, for the dashboard's money pages
 * (Deenu, 2 Jan 2027). Nothing here writes to a buyer.
 *
 * The Lab is sold on Razorpay Payment Pages, never through our checkout, so its money has no
 * product note. The Lab pages and the 1:1 setup page ask the same three things (email, phone,
 * full_name), and Razorpay does not say which page a payment came from. So the price tells:
 *
 *   a price in TG_LAB_PRICES       counted as L2
 *   TG_SETUP_PRICE                 the 1:1 setup: not L2, left out
 *   any other price                saved as "look": not counted until Deenu says what it is
 *
 * The price is the order's. With no-cost EMI the buyer pays less than that, because the bank's
 * interest comes off as a discount; what they paid is what is counted.
 * **A new Lab price needs a line in TG_LAB_PRICES.** Until then its sales wait as "look", and once
 * Deenu has said yes to one, later ones at the same price count by themselves.
 *
 * Two tables of their own, so Lab buyers never become seats, reminders or WhatsApp audiences:
 *   offer_sales   one row per payment; also payments Deenu adds by hand (source manual)
 *   costs         what is paid every month (Zoom) or once, for L1, L2 or both
 *
 * Three things bring sales in and any of them can run twice: the payment webhook, the worker
 * (every 15 minutes) and the nightly check. The first run goes back to TG_LAB_SINCE.
 */
require_once __DIR__ . '/recording_sales.php';

/** What the Lab's Payment Pages charge, in paise: full price, the surya1500 page, one of two part payments. */
const TG_LAB_PRICES = [1999900, 1849900, 1000000];
/** One of two equal part payments, so two of these are one seat. */
const TG_LAB_PART = 1000000;
/** The 1:1 setup (/masterclass/one-on-one/) asks the same questions on its page. */
const TG_SETUP_PRICE = 1978800;
/** The day the Lab page went live. */
const TG_LAB_SINCE = '2026-12-19';
/** The first day the money pages count (ads and sales started then). Costs start here at the earliest. */
const TG_COSTS_SINCE = '2026-11-08';

/** The store with the two tables in place, or null when it isn't answering. */
function tg_lab_db(array $config): ?PDO
{
    static $ready = false;
    $pdo = tg_db($config);
    if ($pdo === null || $ready) {
        return $pdo;
    }
    try {
        $pdo->query('SELECT 1 FROM costs LIMIT 0')->fetchAll(); // made last, so both are there
        $ready = true;
        return $pdo;
    } catch (Throwable $e) {
        // First use: make them below.
    }
    try {
        $pdo->query("SELECT GET_LOCK('tg_lab_tables', 10)")->fetchAll();
        $pdo->exec("CREATE TABLE IF NOT EXISTS offer_sales (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            offer VARCHAR(10) NOT NULL DEFAULT 'l2',
            state VARCHAR(10) NOT NULL DEFAULT 'counted' COMMENT 'counted, look (waiting for Deenu) or not (another product)',
            source VARCHAR(12) NOT NULL COMMENT 'webhook, sweep or manual',
            payment_id VARCHAR(40) NULL,
            order_id VARCHAR(40) NULL,
            name VARCHAR(80) NOT NULL DEFAULT '',
            email VARCHAR(120) NOT NULL DEFAULT '',
            phone VARCHAR(20) NOT NULL DEFAULT '',
            price_paise INT UNSIGNED NOT NULL COMMENT 'The price on the page; more than amount with no-cost EMI',
            amount_paise INT UNSIGNED NOT NULL COMMENT 'What was paid',
            fee_paise INT UNSIGNED NULL,
            tax_paise INT UNSIGNED NULL,
            refunded_paise INT UNSIGNED NOT NULL DEFAULT 0,
            note VARCHAR(160) NOT NULL DEFAULT '',
            paid_at DATETIME NOT NULL COMMENT 'IST',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_payment (payment_id),
            KEY idx_state_paid (state, paid_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if (!$pdo->query("SHOW TABLES LIKE 'costs'")->fetchAll()) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS costs (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                label VARCHAR(60) NOT NULL,
                kind VARCHAR(10) NOT NULL COMMENT 'monthly or once',
                offer VARCHAR(10) NOT NULL DEFAULT 'both' COMMENT 'l1, l2 or both',
                amount_paise INT UNSIGNED NOT NULL,
                from_day DATE NOT NULL,
                to_day DATE NULL COMMENT 'The last day a monthly cost counts; NULL while it runs',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            // Deenu, 2 Jan 2027: Zoom is ₹12,000 a month. Only once, so deleting it on the dashboard lasts.
            $pdo->prepare("INSERT INTO costs (label, kind, offer, amount_paise, from_day) VALUES ('Zoom', 'monthly', 'both', 1200000, ?)")
                ->execute([TG_COSTS_SINCE]);
        }
        $ready = true;
        return $pdo;
    } catch (Throwable $e) {
        error_log('lab sales: tables not ready: ' . $e->getMessage());
        return null;
    } finally {
        try {
            $pdo->query("SELECT RELEASE_LOCK('tg_lab_tables')")->fetchAll();
        } catch (Throwable $e) {
            // The lock goes with the connection.
        }
    }
}

/**
 * The notes of a Payment Page that asks what the Lab's pages ask, or null when this is some other
 * payment. At a Lab price but with a question missing (renamed on the page, say), 'unsure' is set:
 * it waits for a yes instead of being lost.
 */
function tg_lab_notes($order, $payment): ?array
{
    $notes = [];
    foreach ([$payment, $order] as $from) {
        $n = is_array($from) ? ($from['notes'] ?? []) : [];
        $notes = (is_array($n) ? $n : []) + $notes;
    }
    // Our own checkouts always write a product note, and the recording page asks for the class date.
    if (!is_scalar($notes['product'] ?? '') || trim((string) ($notes['product'] ?? '')) !== '' || array_key_exists(TG_RECORDING_NOTE, $notes)) {
        return null;
    }
    unset($notes['unsure']);
    if (isset($notes['full_name'], $notes['email'], $notes['phone'])) {
        return $notes;
    }
    foreach ([$payment, $order] as $from) {
        if (is_array($from) && is_numeric($from['amount'] ?? null) && in_array((int) $from['amount'], TG_LAB_PRICES, true)) {
            return ['unsure' => true] + $notes;
        }
    }
    return null;
}

/** What a page payment at this price is: counted (L2), look or not. */
function tg_lab_state(PDO $pdo, int $price): string
{
    if ($price === TG_SETUP_PRICE) {
        return 'not';
    }
    if (in_array($price, TG_LAB_PRICES, true)) {
        return 'counted';
    }
    $q = $pdo->prepare("SELECT 1 FROM offer_sales WHERE price_paise = ? AND state = 'counted' AND source <> 'manual' LIMIT 1");
    $q->execute([$price]);
    return $q->fetchColumn() !== false ? 'counted' : 'look';
}

/**
 * Saves one captured page payment. $notes is from tg_lab_notes, $order the order when it is at
 * hand (else Razorpay is asked when the amount alone doesn't say). Returns added, known,
 * skipped or error.
 */
function tg_record_lab(array $config, array $payment, array $notes, ?array $order, string $source): string
{
    $paymentId = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($payment['id'] ?? ''));
    $orderId = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($payment['order_id'] ?? ($order['id'] ?? '')));
    $amount = (int) ($payment['amount'] ?? 0);
    if ($paymentId === '' || $orderId === '' || $amount <= 0) {
        return 'skipped'; // Payment Pages always make an order
    }
    $pdo = tg_lab_db($config);
    if ($pdo === null) {
        return 'error';
    }
    $num = static fn(string $k): ?int => is_numeric($payment[$k] ?? null) ? (int) $payment[$k] : null;
    try {
        $known = $pdo->prepare('SELECT 1 FROM offer_sales WHERE payment_id = ?');
        $known->execute([$paymentId]);
        if ($known->fetchColumn() !== false) {
            tg_lab_money($pdo, $paymentId, $num('fee'), $num('tax'), $num('amount_refunded'));
            return 'known';
        }
        // A price we know needs no second look. Otherwise it may be a discount (no-cost EMI): the order has the price.
        $price = $amount;
        if (!in_array($amount, [...TG_LAB_PRICES, TG_SETUP_PRICE], true)) {
            $order ??= rp_api_get($config, 'orders/' . rawurlencode($orderId));
            if ($order === null) {
                // The next run asks again: for a day, or 30 while the first run goes through old sales. Then it is saved at what was paid.
                $done = $pdo->query("SELECT 1 FROM audit WHERE action = 'lab_first_run' LIMIT 1")->fetchColumn() !== false;
                if ((int) ($payment['created_at'] ?? 0) > rp_now($config) - ($done ? 1 : 30) * 86400) {
                    return 'error';
                }
            }
            $price = max($amount, (int) ($order['amount'] ?? 0));
        }
        $email = mb_strtolower(rp_clean($notes['email'] ?? '', 120));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $email = mb_strtolower(rp_clean($payment['email'] ?? '', 120));
            $email = filter_var($email, FILTER_VALIDATE_EMAIL) && $email !== 'void@razorpay.com' ? $email : '';
        }
        $phone = is_scalar($notes['phone'] ?? null) ? tg_phone_store((string) $notes['phone']) : '';
        $state = tg_lab_state($pdo, $price);
        if (isset($notes['unsure']) && $state === 'counted') {
            $state = 'look';
        }
        $pdo->prepare('INSERT INTO offer_sales (state, source, payment_id, order_id, name, email, phone, price_paise, amount_paise, fee_paise, tax_paise, refunded_paise, paid_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$state, $source, $paymentId, $orderId, rp_clean($notes['full_name'] ?? '', 80), $email,
                $phone !== '' ? $phone : tg_phone_store((string) ($payment['contact'] ?? '')), $price, $amount,
                $num('fee'), $num('tax'), $num('amount_refunded') ?? 0, tg_ist((int) ($payment['created_at'] ?? 0) ?: time())]);
    } catch (Throwable $e) {
        // The webhook and the regular check met on the same payment: the other one saved it.
        if ($e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062) {
            return 'known';
        }
        error_log('lab sale ' . $paymentId . ' not recorded: ' . $e->getMessage());
        return 'error';
    }
    tg_audit($config, 'system', 'lab_sale', 'payment ' . $paymentId . ', ' . ['counted' => 'counted as L2', 'look' => 'needs a look', 'not' => 'the 1:1 setup, not L2'][$state]);
    return 'added';
}

/** Razorpay's fee and refunds on a page payment we have; null leaves a value as it is. */
function tg_lab_money(PDO $pdo, string $paymentId, ?int $fee, ?int $tax, ?int $refunded): void
{
    $pdo->prepare('UPDATE offer_sales SET fee_paise = COALESCE(?, fee_paise), tax_paise = COALESCE(?, tax_paise), refunded_paise = COALESCE(?, refunded_paise)
        WHERE payment_id = ?')->execute([$fee, $tax, $refunded, $paymentId]);
}

/**
 * Reads Razorpay's recent payments and saves any page payment we don't have. Goes back to
 * TG_LAB_SINCE until that has worked once all the way, then TG_RECORDING_LOOKBACK (or $from).
 */
function tg_lab_sweep(array $config, int $now, ?int $from = null, int $seconds = 30): array
{
    $sum = ['added' => 0, 'known' => 0, 'skipped' => 0, 'error' => 0];
    $pdo = tg_lab_db($config);
    if ($pdo === null) {
        return ['error' => 1] + $sum;
    }
    $from ??= $now - TG_RECORDING_LOOKBACK;
    try {
        $first = $pdo->query("SELECT 1 FROM audit WHERE action = 'lab_first_run' LIMIT 1")->fetchColumn() === false;
    } catch (Throwable $e) {
        error_log('lab sales: ' . $e->getMessage());
        return ['error' => 1] + $sum;
    }
    if ($first) {
        $from = min($from, (new DateTimeImmutable(TG_LAB_SINCE, new DateTimeZone('Asia/Kolkata')))->getTimestamp());
    }
    $started = microtime(true);
    $all = false;
    for ($skip = 0; microtime(true) - $started < $seconds; $skip += 100) {
        $list = rp_api_get($config, 'payments', ['from' => $from, 'to' => $now, 'count' => 100, 'skip' => $skip]);
        if ($list === null) {
            $sum['error']++;
            break;
        }
        $items = is_array($list['items'] ?? null) ? $list['items'] : [];
        foreach ($items as $payment) {
            if (microtime(true) - $started >= $seconds) {
                break 2; // the next run goes on from here
            }
            if (!is_array($payment) || !in_array($payment['status'] ?? '', ['captured', 'refunded'], true)) {
                continue;
            }
            $notes = tg_lab_notes(null, $payment);
            if ($notes !== null) {
                $sum[tg_record_lab($config, $payment, $notes, null, 'sweep')]++;
            }
        }
        if (count($items) < 100) {
            $all = true;
            break;
        }
    }
    if ($first && $all && $sum['error'] === 0) {
        tg_audit($config, 'system', 'lab_first_run', 'payment page sales since ' . TG_LAB_SINCE . ': ' . $sum['added'] . ' added');
    }
    return $sum;
}
