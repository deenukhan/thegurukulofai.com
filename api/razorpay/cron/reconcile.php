<?php
/**
 * Nightly safety net for the contact store.
 *
 * Reads Razorpay's own list of orders and fills in anything the store missed:
 * a webhook that never arrived, or a database outage during checkout. Orders for
 * other products on the shared Razorpay account are counted and skipped.
 * Running it twice changes nothing.
 *
 * It also deletes unpaid leads older than `keep_unpaid_days` (db block in the
 * private config), unless they ticked the offers box. Leave the setting out to
 * keep everyone.
 *
 * And it clears the WhatsApp profile name of WhatsApp-only conversations quiet for
 * 90 days (tg_wa_anonymise). Nothing WhatsApp is deleted: the number stays as the key
 * for STOP, and message text is already gone after 30 days.
 *
 * Cron job in hPanel, once a night:
 *   /usr/bin/php /home/u886151741/domains/thegurukulofai.com/public_html/api/razorpay/cron/reconcile.php
 *
 * The very first run backfills everything since the 8 Nov 2026 launch by itself,
 * so no one has to run it by hand. Later runs look back 3 days.
 *
 * Options:
 *   --since=2026-11-08   start date (IST).
 *   --days=3             look back this many days.
 *   --dry-run            count only; write nothing.
 *
 * It prints counts only, never names, emails or numbers, because cron output can be emailed.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/lib.php';
require dirname(__DIR__) . '/store.php';
require_once dirname(__DIR__) . '/emails.php';
require_once dirname(__DIR__) . '/recording_sales.php';
require_once dirname(__DIR__) . '/lab_sales.php';
require_once dirname(__DIR__) . '/wa_store.php';
require_once dirname(__DIR__) . '/calls.php';

$config = rp_config();
$opts = getopt('', ['since:', 'days:', 'dry-run']);
$dry = isset($opts['dry-run']);
$ist = new DateTimeZone('Asia/Kolkata');

if (isset($opts['since'])) {
    $since = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $opts['since'], $ist);
    if ($since === false) {
        fwrite(STDERR, "--since must look like 2026-11-08\n");
        exit(2);
    }
    $from = $since->getTimestamp();
} else {
    $from = time() - max(1, (int) ($opts['days'] ?? 3)) * 86400;
}

if (!$dry && tg_db($config) === null) {
    fwrite(STDERR, "The contact store is off or unreachable. Check the db block in the private config.\n");
    exit(1);
}

// First run ever: go back to launch day, so every earlier order lands in the store.
if (!$dry && !isset($opts['since']) && !isset($opts['days'])) {
    $ran = tg_db($config)->query("SELECT 1 FROM audit WHERE actor = 'reconcile' LIMIT 1")->fetchColumn();
    if (!$ran) {
        $from = (new DateTimeImmutable('2026-11-08 00:00:00', $ist))->getTimestamp();
    }
}

// One run at a time, so a slow backfill and the nightly run never overlap.
$lock = fopen(dirname($config['sent_dir']) . '/razorpay-reconcile.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Another reconcile run is still going.\n");
    exit(1);
}

$keepDays = (int) ($config['db']['keep_unpaid_days'] ?? 0);
$counts = ['added' => 0, 'updated' => 0, 'unchanged' => 0, 'error' => 0];
$byStatus = [];
$others = [];
$callsFound = $callsFailed = 0;
$tooOld = 0;
$seen = 0;
$pdo = $dry ? null : tg_db($config);

for ($skip = 0, $page = 0; $page < 200; $page++, $skip += 100) {
    $list = rp_api_get($config, 'orders', ['from' => $from, 'to' => time(), 'count' => 100, 'skip' => $skip]);
    if ($list === null) {
        fwrite(STDERR, "Razorpay did not answer. Nothing after this point was checked.\n");
        $counts['error']++;
        break;
    }
    $items = is_array($list['items'] ?? null) ? $list['items'] : [];
    foreach ($items as $order) {
        $seen++;
        $product = (string) ($order['notes']['product'] ?? '');
        if ($product === '' && isset($order['notes'][TG_RECORDING_NOTE])) {
            continue; // a recording from the Payment Page, checked below
        }
        if (str_starts_with($product, TG_CALL_PREFIX)) {
            // A paid 1:1 call that neither the webhook nor the buyer's browser saved.
            if (!$dry && ($order['status'] ?? '') === 'paid') {
                try {
                    $callsDb = tg_calls_db($config);
                    $found = $callsDb === null ? null : tg_call_recover($callsDb, $config, rp_now($config), $order);
                    $callsFound += $found === true ? 1 : 0;
                    $callsFailed += $found === null ? 1 : 0;
                } catch (Throwable $e) {
                    error_log('reconcile: call ' . ($order['id'] ?? '') . ' failed: ' . $e->getMessage());
                    $callsFailed++;
                }
            }
            continue;
        }
        if ($product === '' && tg_lab_notes($order, null) !== null) {
            continue; // the Lab or the 1:1 setup, read from its payment below
        }
        if ($product !== $config['product']) {
            $others[$product === '' ? '(no product note)' : $product] = ($others[$product === '' ? '(no product note)' : $product] ?? 0) + 1;
            continue;
        }

        $status = match ((string) ($order['status'] ?? '')) {
            'paid'      => 'paid',
            'attempted' => 'failed',
            default     => 'started',
        };
        $byStatus[$status] = ($byStatus[$status] ?? 0) + 1;

        // Unpaid leads past the keep limit stay deleted.
        if ($status !== 'paid' && $keepDays > 0 && (int) ($order['created_at'] ?? 0) < time() - $keepDays * 86400) {
            $tooOld++;
            continue;
        }
        if ($dry) {
            continue;
        }

        $extra = ['source' => 'reconcile'];
        if ($status === 'failed') {
            $extra['reason'] = 'Tried to pay; payment not completed';
        }
        if ($status === 'paid') {
            // Ask Razorpay for the payment only when the booking still lacks it (or its session date).
            $have = $pdo->prepare("SELECT 1 FROM bookings WHERE order_id = ? AND status = 'paid' AND payment_id IS NOT NULL
                AND session_at IS NOT NULL");
            $have->execute([(string) $order['id']]);
            if ($have->fetchColumn()) {
                $counts['unchanged']++;
                continue;
            }
            $payments = rp_api_get($config, 'orders/' . rawurlencode((string) $order['id']) . '/payments');
            foreach ($payments['items'] ?? [] as $payment) {
                if (($payment['status'] ?? '') === 'captured') {
                    $extra['payment_id'] = (string) $payment['id'];
                    $extra['amount'] = (int) ($payment['amount'] ?? 0);
                    $extra['paid_at'] = (int) ($payment['created_at'] ?? 0);
                    $extra['email'] = (string) ($payment['email'] ?? '');
                    break;
                }
            }
        }
        $counts[tg_record_order($config, $order, $status, $extra)]++;
    }
    if (count($items) < 100) {
        break;
    }
}

// Recordings bought later on the Payment Page that neither the webhook nor the worker saved.
$later = ['added' => 0, 'known' => 0, 'error' => 0];
if (!$dry && $pdo !== null) {
    $later = tg_recording_sweep($config, time(), $from, 300);
    $counts['error'] += $later['error'];
}
// L2 sales (The Edit Desk Lab) from their Payment Pages, the same way.
$lab = ['added' => 0, 'known' => 0, 'error' => 0];
$labDb = $dry ? null : tg_lab_db($config);
if ($labDb !== null) {
    $lab = tg_lab_sweep($config, time(), $from, 120);
    $counts['error'] += $lab['error'];
}

// Fees and refunds for the dashboard. A paid booking with no fee yet gets one.
// A refund on any of our payments in this window refreshes that payment's total.
$money = 0;
if (!$dry && $pdo !== null) {
    $check = [];
    try {
        $missing = $pdo->prepare("SELECT payment_id FROM bookings WHERE product IN (?, ?) AND status = 'paid'
            AND payment_id IS NOT NULL AND fee_paise IS NULL ORDER BY id DESC LIMIT 300");
        $missing->execute([$config['product'], tg_recording_product($config)]);
        $check = $missing->fetchAll(PDO::FETCH_COLUMN);
        if ($labDb !== null) {
            $check = array_merge($check, $labDb->query("SELECT payment_id FROM offer_sales WHERE payment_id IS NOT NULL AND fee_paise IS NULL
                ORDER BY id DESC LIMIT 100")->fetchAll(PDO::FETCH_COLUMN));
        }
    } catch (Throwable $e) {
        error_log('reconcile: fee lookup failed: ' . $e->getMessage());
        $counts['error']++;
    }
    for ($skip = 0, $page = 0; $page < 50; $page++, $skip += 100) {
        $refunds = rp_api_get($config, 'refunds', ['from' => $from, 'to' => time(), 'count' => 100, 'skip' => $skip]);
        $items = is_array($refunds['items'] ?? null) ? $refunds['items'] : [];
        foreach ($items as $refund) {
            $check[] = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($refund['payment_id'] ?? ''));
        }
        if (count($items) < 100) {
            break;
        }
    }
    $known = $pdo->prepare('SELECT 1 FROM bookings WHERE payment_id = ? AND product IN (?, ?)');
    $knownLab = $labDb?->prepare('SELECT 1 FROM offer_sales WHERE payment_id = ?');
    foreach (array_unique(array_filter($check)) as $paymentId) {
        $known->execute([$paymentId, $config['product'], tg_recording_product($config)]);
        $knownLab?->execute([$paymentId]);
        $isLab = $knownLab !== null && $knownLab->fetchColumn() !== false;
        if (!$known->fetchColumn() && !$isLab) {
            continue; // another product's refund on the shared account
        }
        $payment = rp_api_get($config, 'payments/' . rawurlencode($paymentId));
        if ($payment === null) {
            $counts['error']++;
            continue;
        }
        $fee = is_numeric($payment['fee'] ?? null) ? (int) $payment['fee'] : null;
        $tax = is_numeric($payment['tax'] ?? null) ? (int) $payment['tax'] : null;
        if ($isLab) {
            tg_lab_money($labDb, $paymentId, $fee, $tax, (int) ($payment['amount_refunded'] ?? 0));
            $money++;
            continue;
        }
        tg_record_money($config, $paymentId, $fee, $tax, (int) ($payment['amount_refunded'] ?? 0));
        tg_recording_refunded($pdo, $config, $paymentId);
        $money++;
    }
}

// Retention: unpaid leads who never ticked the offers box, older than the limit. Somebody who paid for the
// Edit Desk Lab is a customer, and their form says which ad or reel first brought them, so they stay.
$deleted = 0;
if (!$dry && $keepDays > 0) {
    try {
        $delete = $pdo->prepare("DELETE FROM contacts
            WHERE created_at < NOW() - INTERVAL ? DAY
              AND (marketing_optin = 0 OR email_unsub_at IS NOT NULL)
              AND bought_1on1 = 0
              AND NOT EXISTS (SELECT 1 FROM bookings b WHERE b.contact_id = contacts.id
                              AND (b.status = 'paid' OR b.created_at >= NOW() - INTERVAL ? DAY))"
            . ($labDb === null ? '' : " AND NOT EXISTS (SELECT 1 FROM offer_sales o WHERE o.state <> 'not'
                              AND ((o.email <> '' AND o.email = contacts.email) OR (o.phone <> '' AND o.phone = contacts.phone)))"));
        $delete->execute([$keepDays, $keepDays]);
        $deleted = $delete->rowCount();
    } catch (Throwable $e) {
        error_log('reconcile: retention delete failed: ' . $e->getMessage());
        $counts['error']++;
    }
}

// WhatsApp-only conversations quiet for 90 days lose their profile name. Never deleted.
$forgotten = 0;
if (!$dry && $pdo !== null) {
    try {
        $forgotten = tg_wa_anonymise($pdo, rp_now($config));
    } catch (Throwable $e) {
        error_log('reconcile: WhatsApp names not cleared: ' . $e->getMessage());
        $counts['error']++;
    }
}

$sinceText = (new DateTimeImmutable('@' . $from))->setTimezone($ist)->format('j M Y, g:i A');
$lines = [
    ($dry ? 'DRY RUN. ' : '') . "Checked {$seen} Razorpay orders since {$sinceText} IST.",
    'This product: ' . (array_sum($byStatus) ?: 0) . ' (' . (implode(', ', array_map(
        static fn($k, $v) => "{$v} {$k}", array_keys($byStatus), $byStatus
    )) ?: 'none') . ').',
];
if (!$dry) {
    $lines[] = "Store: {$counts['added']} added, {$counts['updated']} updated, {$counts['unchanged']} already right, {$counts['error']} errors.";
}
if ($later['added'] + $later['known'] > 0) {
    $lines[] = "Recordings bought later: {$later['added']} added, {$later['known']} already there.";
}
if ($lab['added'] + $lab['known'] > 0) {
    $lines[] = "Payment page sales (L2): {$lab['added']} added, {$lab['known']} already there.";
}
if ($callsFound > 0) {
    $lines[] = "1:1 calls whose payment was missed: {$callsFound} added.";
}
if ($callsFailed > 0) {
    $lines[] = "1:1 calls that could not be checked: {$callsFailed}. Tried again tomorrow night.";
}
if ($money > 0) {
    $lines[] = "Fees or refunds refreshed for {$money} payments.";
}
if ($tooOld > 0) {
    $lines[] = "{$tooOld} unpaid orders were older than {$keepDays} days and were not added back.";
}
if ($deleted > 0) {
    $lines[] = "Deleted {$deleted} unpaid leads older than {$keepDays} days.";
}
if ($forgotten > 0) {
    $lines[] = "Cleared the WhatsApp name of {$forgotten} quiet WhatsApp-only conversations.";
}
if ($others) {
    arsort($others);
    $lines[] = 'Skipped other products: ' . implode(', ', array_map(
        static fn($k, $v) => "{$k} ({$v})", array_keys($others), $others
    )) . '.';
}
echo implode("\n", $lines), "\n";

if (!$dry) {
    tg_audit($config, 'reconcile', 'run', implode(' ', $lines));
}
flock($lock, LOCK_UN);
exit($counts['error'] > 0 ? 1 : 0);
