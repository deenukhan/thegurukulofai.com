<?php
/**
 * Sale alerts to the team (Deenu, 4 Dec 2026). The moment a seat is paid, the payment
 * webhook sends each team email address a copy of Deenu's "New seat" note, and each team
 * WhatsApp number the short `team_sale` template (mc_team_sale_alert).
 *
 * The addresses and numbers are set on the dashboard's Settings page ("Sale alerts":
 * team.emails and team.whatsapp), or in a `team` block in the private config. Empty
 * lists send nothing. Buyers never get these.
 *
 * WhatsApp follows the usual switches: it goes only while WhatsApp is enabled and not
 * paused, to numbers on the test list while that list is set, and never to a number that
 * said STOP. Each send is one final outbox row (source 'team', dedupe wa:team:<payment>:<number>),
 * so it shows in the send log with its ticks, and Razorpay's retries can't send it twice.
 */
require_once __DIR__ . '/whatsapp.php';

const TG_TEAM_MAX = 5; // addresses or numbers in each list

/**
 * Splits a list on commas, semicolons or new lines (and spaces too when $spaces, for
 * email addresses; numbers are often typed with spaces in them).
 */
function tg_team_split($list, bool $spaces = true): array
{
    if (is_array($list)) {
        return array_values(array_filter(array_map(static fn($v) => trim((string) $v), $list), 'strlen'));
    }
    return array_values(array_filter(array_map('trim', preg_split($spaces ? '/[\s,;]+/' : '/[,;\n]+/', trim((string) $list)) ?: []), 'strlen'));
}

/** The team's email addresses, checked, lower case, once each. Deenu's own address is left out: he has his note. */
function tg_team_emails(array $config): array
{
    $mine = strtolower(trim((string) ($config['mail_notify'] ?? '')));
    $out = [];
    foreach (tg_team_split($config['team']['emails'] ?? []) as $e) {
        $e = strtolower($e);
        if (filter_var($e, FILTER_VALIDATE_EMAIL) && strlen($e) <= 120 && $e !== $mine && !in_array($e, $out, true)) {
            $out[] = $e;
        }
    }
    return array_slice($out, 0, TG_TEAM_MAX);
}

/** The team's WhatsApp numbers, in Meta's form (918368982612), once each. */
function tg_team_numbers(array $config): array
{
    $out = [];
    foreach (tg_team_split($config['team']['whatsapp'] ?? [], false) as $n) {
        $n = tg_wa_number($n);
        if ($n !== null && !in_array($n, $out, true)) {
            $out[] = $n;
        }
    }
    return array_slice($out, 0, TG_TEAM_MAX);
}

/** What fills the team template, from the webhook's $sale. */
function rp_team_values(array $config, array $sale): array
{
    return tg_wa_values($config, 'team_sale', [
        'name'    => (string) ($sale['name'] ?? ''),
        'session' => preg_replace('/\s+\d{4},/', ',', (string) ($sale['session'] ?? '')), // "Sunday, 6 December, 3 PM to 6 PM IST"
        'amount'  => (int) ($sale['amount'] ?? 0),
        'addon'   => !empty($sale['addon']),
    ]);
}

/**
 * Tells the team about a paid seat: the email copy first, then WhatsApp. Called from the
 * webhook after Razorpay has its answer, so nothing here can cause a retry. Never throws.
 */
function rp_send_team_alerts(array $config, array $sale, string $route, int $tries): void
{
    try {
        $emails = tg_team_emails($config);
        if ($emails !== []) {
            $note = rp_sale_note($sale, $route, $tries);
            foreach ($emails as $to) {
                if (!rp_mail($config, $to, $note['subject'], $note['body'])) {
                    error_log('team alert: email to ' . $to . ' not sent for ' . $sale['payment_id']);
                }
            }
        }
        $numbers = tg_team_numbers($config);
        if ($numbers !== []) {
            rp_send_team_whatsapp($config, $sale, $numbers, rp_now($config));
        }
    } catch (Throwable $e) {
        error_log('team alert failed: ' . $e->getMessage());
    }
}

/** The WhatsApp half. Returns [number => 'sent' | 'failed: why' | 'skipped: why'] for tests and logs. */
function rp_send_team_whatsapp(array $config, array $sale, array $numbers, int $now): array
{
    $out = [];
    $off = !tg_wa_enabled($config) ? 'WhatsApp is off' : (tg_wa_paused($config) ? 'WhatsApp is paused' : null);
    $pdo = $off === null ? tg_db($config) : null;
    if ($off === null && $pdo === null) {
        $off = 'the contact store is down';
    }
    $values = rp_team_values($config, $sale);
    $t = tg_wa_templates($config)['team_sale'];
    foreach ($numbers as $n) {
        if ($off !== null) {
            $out[$n] = 'skipped: ' . $off;
            continue;
        }
        if (!tg_wa_allowed($config, $n)) {
            $out[$n] = 'skipped: not on the test list';
            continue;
        }
        if (tg_wa_stop_at($pdo, $n) !== null) {
            $out[$n] = 'skipped: said STOP';
            continue;
        }
        $at = tg_ist($now);
        // Claimed first: a second delivery of the same payment finds the row and sends nothing.
        $claim = $pdo->prepare("INSERT IGNORE INTO outbox (dedupe_key, channel, template, booking_id, to_addr, due_at, expires_at, status, tries, next_try_at, source)
            VALUES (?, 'whatsapp', 'team_sale', NULL, ?, ?, ?, 'sending', 0, ?, 'team')");
        $claim->execute(['wa:team:' . $sale['payment_id'] . ':' . $n, $n, $at, $at, $at]);
        if ($claim->rowCount() !== 1) {
            $out[$n] = 'skipped: already sent';
            continue;
        }
        $rowId = (int) $pdo->lastInsertId();
        $result = tg_wa_send($config, 'team_sale', $n, $values);
        // A failure stays unalerted (alerted_at NULL), so the next worker run tells Deenu.
        $pdo->prepare('UPDATE outbox SET status = ?, tries = 1, last_error = ?, sent_at = ?, provider_id = ? WHERE id = ?')
            ->execute([$result['ok'] ? 'sent' : 'failed', $result['ok'] ? null : mb_substr((string) $result['error'], 0, 255),
                $result['ok'] ? $at : null, $result['id'], $rowId]);
        $shown = tg_wa_render($config, 'team_sale', $values);
        tg_wa_log_out($pdo, $n, ['kind' => 'template', 'body' => $shown['body'], 'buttons' => [], 'template' => $t['name'],
            'category' => $t['category'], 'sent_by' => 'system', 'wa_id' => $result['id'], 'outbox_id' => $rowId,
            'status' => $result['ok'] ? 'sent' : 'failed', 'error' => $result['error']], $now);
        $out[$n] = $result['ok'] ? 'sent' : 'failed: ' . $result['error'];
    }
    return $out;
}
