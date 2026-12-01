<?php
/**
 * Class recordings: the Zoom (or any) link and passcode for each Sunday session,
 * kept in the database so they never sit in this public repo. Add and delete go
 * through actions.php (POST, page token, audit, message).
 *
 * The table makes itself on first use, so it needs no change to the store's
 * schema version.
 */

function admin_recordings_ready(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS recordings (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        session_date DATE NOT NULL COMMENT 'The Sunday the class ran, IST',
        title VARCHAR(120) NOT NULL DEFAULT '',
        url VARCHAR(600) NOT NULL,
        passcode VARCHAR(80) NOT NULL DEFAULT '',
        note VARCHAR(200) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_date (session_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

/** Newest class first. */
function admin_recordings(PDO $pdo): array
{
    admin_recordings_ready($pdo);
    return rows($pdo, 'SELECT * FROM recordings ORDER BY session_date DESC, id DESC');
}

function admin_recording_action(PDO $pdo, array $config, string $action): void
{
    admin_recordings_ready($pdo);

    if ($action === 'recording_add') {
        $date = (string) ($_POST['session_date'] ?? '');
        $url = trim((string) ($_POST['url'] ?? ''));
        $passcode = trim((string) ($_POST['passcode'] ?? ''));
        $title = trim((string) ($_POST['title'] ?? ''));
        $note = trim((string) ($_POST['note'] ?? ''));
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, ist());
        if ($day === false || $day->format('Y-m-d') !== $date) {
            admin_flash('bad', 'Pick the date of the class. Nothing was saved.');
            return;
        }
        if (!preg_match('~^https://[^\s<>"]+$~i', $url) || strlen($url) > 600 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            admin_flash('bad', 'The link must start with https:// and have no spaces. Nothing was saved.');
            return;
        }
        if (mb_strlen($passcode) > 80 || mb_strlen($title) > 120 || mb_strlen($note) > 200) {
            admin_flash('bad', 'One of the boxes is too long. Nothing was saved.');
            return;
        }
        if (!admin_code_ok($pdo, $config)) {
            return;
        }
        $pdo->prepare('INSERT INTO recordings (session_date, title, url, passcode, note) VALUES (?, ?, ?, ?, ?)')
            ->execute([$date, $title, $url, $passcode, $note]);
        $id = (int) $pdo->lastInsertId();
        tg_audit($config, admin_actor(), 'recording_added', $date . ($title !== '' ? ', ' . $title : ''));
        admin_flash('good', 'Saved the recording for ' . $day->format('j M Y') . '. To send it to the add-on buyers, open that class under Sessions and press Send recording.');
        $_POST['back'] = './?view=recordings#r' . $id;
        return;
    }

    if ($action === 'recording_delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $rec = $id > 0 ? row($pdo, 'SELECT session_date, title FROM recordings WHERE id = ?', [$id]) : [];
        if (!$rec) {
            admin_flash('bad', 'That recording is already gone.');
            return;
        }
        if (!admin_code_ok($pdo, $config)) {
            return;
        }
        $pdo->prepare('DELETE FROM recordings WHERE id = ?')->execute([$id]);
        tg_audit($config, admin_actor(), 'recording_deleted', $rec['session_date'] . ($rec['title'] !== '' ? ', ' . $rec['title'] : ''));
        admin_flash('good', 'Deleted the recording for ' . date('j M Y', strtotime($rec['session_date'])) . '.');
        $_POST['back'] = './?view=recordings#list';
    }
}

/** The newest recording saved for a class day ('Y-m-d', IST), or null. */
function admin_recording_for(PDO $pdo, string $day): ?array
{
    admin_recordings_ready($pdo);
    $r = row($pdo, 'SELECT * FROM recordings WHERE session_date = ? ORDER BY id DESC LIMIT 1', [$day]);
    return $r ?: null;
}

/**
 * Whether the recording can go on WhatsApp too: WhatsApp on and not paused, and Meta has
 * approved mc_recording_ready. null when Meta did not answer (then it goes by email only).
 */
function admin_recording_wa_ready(array $config): ?bool
{
    if (!tg_wa_enabled($config) || tg_wa_paused($config)) {
        return false;
    }
    $states = tg_wa_template_states($config);
    if ($states === null) {
        return null;
    }
    $name = tg_wa_templates($config)['recording']['name'];
    return strtoupper((string) ($states[$name]['status'] ?? '')) === 'APPROVED';
}

/** Paid add-on buyers of one class who have not been sent the recording yet. */
function admin_recording_waiting(PDO $pdo, array $config, string $at): array
{
    return rows($pdo, "SELECT b.id, b.session_at, b.join_token, c.name, c.email, c.phone, c.consent_version, c.wa_optout_at
        FROM bookings b JOIN contacts c ON c.id = b.contact_id
        WHERE b.product = ? AND b.status = 'paid' AND b.addon = 1 AND b.addon_sent_at IS NULL AND b.session_at = ?
        ORDER BY c.name", [$config['product'], $at]);
}

/**
 * "Send recording" on a class page (Deenu presses it once the recording is saved, 30 Nov
 * 2026). Each waiting add-on buyer gets the recording email and, where they agreed to
 * WhatsApp and Meta has approved the template, the WhatsApp message. Both are outbox
 * rows due now, so the 5-minute worker sends them with its usual retries, and the
 * dedupe keys mean a second press never sends anything twice. Each booking is then
 * marked "add-on sent". The messages carry /recording/?t=<token>, never the real link.
 */
function admin_recording_send(PDO $pdo, array $config, string $at): void
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $at)) {
        admin_flash('bad', 'That class could not be found. Nothing was sent.');
        return;
    }
    $_POST['back'] = admin_url(['view' => 'sessions', 'at' => $at]) . '#buyers';
    $rec = admin_recording_for($pdo, substr($at, 0, 10));
    if ($rec === null) {
        admin_flash('bad', 'Save this class\'s recording on the Recordings page first. Nothing was sent.');
        return;
    }
    if (!admin_code_ok($pdo, $config)) {
        return;
    }
    $buyers = admin_recording_waiting($pdo, $config, $at);
    if (!$buyers) {
        admin_flash('good', 'Everyone with the recording add-on for this class already has it. Nothing was sent.');
        return;
    }
    $now = rp_now($config);
    $due = tg_ist($now);
    $expires = tg_ist($now + 2 * 86400);
    $wa = admin_recording_wa_ready($config) === true;
    $email = $pdo->prepare("INSERT INTO outbox (dedupe_key, template, booking_id, to_addr, due_at, expires_at)
        VALUES (?, 'recording', ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id");
    $whatsapp = $pdo->prepare("INSERT INTO outbox (dedupe_key, channel, template, booking_id, to_addr, due_at, expires_at)
        VALUES (?, 'whatsapp', 'recording', ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id");
    $mark = $pdo->prepare('UPDATE bookings SET addon_sent_at = ? WHERE id = ? AND addon_sent_at IS NULL');
    $emails = $messages = 0;
    foreach ($buyers as $b) {
        $email->execute(['email:recording:b' . $b['id'], $b['id'], $b['email'], $due, $expires]);
        $emails += $email->rowCount() === 1 ? 1 : 0;
        $number = $wa ? tg_wa_number((string) $b['phone']) : null;
        if ($number !== null && $b['consent_version'] !== null && $b['wa_optout_at'] === null
            && tg_wa_allowed($config, $number) && !tg_wa_opted_out($pdo, $number)) {
            $whatsapp->execute(['wa:recording:b' . $b['id'], $b['id'], $number, $due, $expires]);
            $messages += $whatsapp->rowCount() === 1 ? 1 : 0;
        }
        $mark->execute([$due, $b['id']]);
    }
    $n = count($buyers);
    tg_audit($config, admin_actor(), 'recording_sent', $n . ' buyers (' . $emails . ' emails, ' . $messages . ' WhatsApp), session ' . $at);
    admin_flash('good', 'Recording on its way to ' . $n . ' add-on buyer' . ($n === 1 ? '' : 's') . ': ' . $emails . ' email' . ($emails === 1 ? '' : 's')
        . ' and ' . $messages . ' WhatsApp message' . ($messages === 1 ? '' : 's') . '. They go out within 5 minutes. Each is marked "add-on sent".');
}

