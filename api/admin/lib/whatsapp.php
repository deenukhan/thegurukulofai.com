<?php
/**
 * The dashboard's WhatsApp parts: what Meta says about the number and the templates
 * (read only, cached 10 minutes), the health checks, and the WhatsApp tab on the
 * Messages page. Sending and the webhook live in api/razorpay/whatsapp.php.
 */

const ADMIN_WA_CACHE = 600;

function admin_wa_cache_key(array $config): string
{
    return 'wa:' . (string) ($config['whatsapp']['phone_number_id'] ?? '') . ':' . (string) ($config['whatsapp']['waba_id'] ?? '');
}

/**
 * Meta's reason for a failed send, with what to do next when Meta did not answer at all
 * (a timeout or no connection), so the flash never ends at "Meta did not answer".
 */
function admin_wa_next_step(string $error): string
{
    if ($error === 'WhatsApp: Meta did not answer') {
        return 'Meta did not answer. Try again in a minute. If it keeps failing, open System health.';
    }
    return $error;
}

/** Forgets the saved answer, so the next page shows Meta's latest after a change. */
function admin_wa_forget(array $config): void
{
    @unlink(tg_wa_dash_cache_file($config));
}

/** The number's fields as plain text: objects such as throughput {level} and quality_score {score} become their one value. */
function admin_wa_phone_fields(array $phone): array
{
    $out = [];
    foreach ($phone as $k => $v) {
        if (is_array($v)) {
            $v = $v['level'] ?? ($v['score'] ?? '');
        }
        $out[(string) $k] = is_scalar($v) ? (string) $v : '';
    }
    // Newer Graph versions rate the number in quality_score; older ones in quality_rating.
    if (($out['quality_rating'] ?? '') === '' && ($out['quality_score'] ?? '') !== '') {
        $out['quality_rating'] = $out['quality_score'];
    }
    return $out;
}

/**
 * The number, the templates and the webhook link as Meta sees them.
 * Returns ok, error, phone (fields), templates (name => state, or null) and subscribed (count, or null).
 * phone also has messaging_limit_tier and throughput when Meta answers them; if Meta refuses
 * those fields, it asks again without them, then for the basics only.
 */
function admin_wa_meta(array $config): array
{
    return admin_cached($config, admin_wa_cache_key($config), ADMIN_WA_CACHE, static function () use ($config): array {
        $id = rawurlencode((string) $config['whatsapp']['phone_number_id']);
        $phone = null;
        $status = 0;
        foreach (['display_phone_number,verified_name,name_status,quality_rating,platform_type,status,messaging_limit_tier,throughput',
                  'display_phone_number,verified_name,name_status,quality_rating,platform_type,status',
                  'display_phone_number,verified_name,quality_rating'] as $fields) {
            // Older or newer Graph versions may not know every field; ask for fewer each time.
            [$status, $phone] = tg_wa_graph($config, 'GET', $id, null, ['fields' => $fields]);
            if ($status === 200 && is_array($phone)) {
                break;
            }
        }
        if ($status !== 200 || !is_array($phone)) {
            return ['ok' => false, 'error' => tg_wa_error_text($config, $status, $phone)];
        }
        [$s2, $subs] = tg_wa_graph($config, 'GET', rawurlencode((string) $config['whatsapp']['waba_id']) . '/subscribed_apps');
        return [
            'ok'         => true,
            'phone'      => admin_wa_phone_fields($phone),
            'templates'  => tg_wa_template_states($config),
            'subscribed' => $s2 === 200 && is_array($subs['data'] ?? null) ? count($subs['data']) : null,
        ];
    });
}

/** True when Meta says the number is not registered for the Cloud API (only when Meta told us). */
function admin_wa_needs_register(array $phone): bool
{
    $platform = strtoupper((string) ($phone['platform_type'] ?? ''));
    $status = strtoupper((string) ($phone['status'] ?? ''));
    return ($platform !== '' && $platform !== 'CLOUD_API') || in_array($status, ['PENDING', 'UNVERIFIED', 'DISCONNECTED'], true);
}

/** When Meta last reached our webhook, or null. */
function admin_wa_heard(array $config): ?int
{
    $data = json_decode((string) @file_get_contents(admin_private($config) . '/whatsapp-webhook.last'), true);
    return is_array($data) && isset($data['at']) ? (int) $data['at'] : null;
}

/** How many of our templates Meta approved, and the ones that need a look. */
function admin_wa_template_summary(array $config, ?array $states): array
{
    $out = ['approved' => 0, 'total' => 0, 'missing' => 0, 'pending' => 0, 'rejected' => 0, 'recategorised' => 0];
    foreach (tg_wa_templates($config) as $key => $t) {
        if (($t['header'] ?? '') === 'VIDEO' && tg_wa_system_video($config, (string) $key) === '' && !isset($states[$t['name']])) {
            continue; // the video coupon counts only once its video is set (or it is with Meta)
        }
        $out['total']++;
        $s = $states[$t['name']] ?? null;
        if ($s === null) {
            $out['missing']++;
            continue;
        }
        $state = strtoupper($s['status']);
        $out['approved'] += $state === 'APPROVED' ? 1 : 0;
        $out['pending'] += in_array($state, ['PENDING', 'IN_APPEAL'], true) ? 1 : 0;
        $off = in_array($state, ['REJECTED', 'PAUSED', 'DISABLED', 'FLAGGED'], true);
        if ($key === 'confirm_video') {
            // The plain confirmation goes while the video one can't, so it is news, not an outage.
            $out['video_off'] = $off;
            $off = false;
        }
        $out['rejected'] += $off ? 1 : 0;
        $out['recategorised'] += $s['category'] !== '' && strtoupper($s['category']) !== strtoupper($t['category'] ?? 'UTILITY') ? 1 : 0;
        $out['nudge_ready'] = ($out['nudge_ready'] ?? false) || ($t['name'] === tg_wa_templates($config)['nudge']['name'] && $state === 'APPROVED');
    }
    return $out;
}

/** The WhatsApp health checks. $add is admin_checks' adder. */
function admin_wa_checks(PDO $pdo, array $config, int $now, callable $add): void
{
    $block = $config['whatsapp'] ?? null;
    if (!is_array($block) || array_keys($block) === ['paused']) {
        $add('info', 'WhatsApp', 'WhatsApp messages are not set up', 'Buyers get emails only. The setup steps are in docs/whatsapp-setup.md.');
        return;
    }
    if (!tg_wa_ready($config)) {
        $add('warn', 'WhatsApp', 'The WhatsApp settings are not finished', 'A value in the private config\'s whatsapp block still says PASTE.');
        return;
    }
    // People who wrote 12 to 24 hours ago and got no answer: their free window closes soon.
    $waiting = (int) value($pdo, 'SELECT COUNT(*) FROM wa_contacts wc WHERE ' . admin_inbox_waiting_sql() . ' AND wc.last_in_at < ?',
        [tg_ist($now - TG_WA_WINDOW), tg_ist($now - 12 * 3600)]);
    if ($waiting > 0) {
        $add('warn', 'WhatsApp', $waiting . ($waiting === 1 ? ' person is' : ' people are') . ' waiting for an answer on WhatsApp',
            'They wrote over 12 hours ago. After 24 hours only a template can reach them.', 'inbox');
    }
    $meta = admin_wa_meta($config);
    if (empty($meta['ok'])) {
        $add('bad', 'WhatsApp', 'Meta refused the WhatsApp token', (string) ($meta['error'] ?? ''), 'emails');
        return;
    }
    $t = admin_wa_template_summary($config, $meta['templates']);
    if ($meta['templates'] === null) {
        $add('warn', 'WhatsApp', 'Could not read the WhatsApp templates', 'The token may be missing whatsapp_business_management.', 'emails');
    } elseif ($t['rejected'] > 0) {
        $add('bad', 'WhatsApp', $t['rejected'] . ' WhatsApp template' . ($t['rejected'] === 1 ? ' was' : 's were') . ' rejected or paused', 'Those messages are not going out. See the reason on the WhatsApp tab.', 'emails');
    } elseif (!empty($t['video_off'])) {
        $add('warn', 'WhatsApp', 'The seat confirmation with your video was rejected or paused',
            'Buyers get the plain confirmation instead. See Meta\'s reason on the WhatsApp tab.', 'emails');
    } elseif ($t['missing'] > 0) {
        $add('warn', 'WhatsApp', $t['missing'] . ' WhatsApp template' . ($t['missing'] === 1 ? ' is' : 's are') . ' not with Meta yet', 'Submit them from the WhatsApp tab.', 'emails');
    } elseif ($t['pending'] > 0) {
        $add('info', 'WhatsApp', $t['pending'] . ' WhatsApp template' . ($t['pending'] === 1 ? ' is' : 's are') . ' waiting for Meta\'s review', 'Usually minutes, sometimes a day.', 'emails');
    } else {
        $add('ok', 'WhatsApp', 'All ' . $t['total'] . ' WhatsApp templates are approved');
    }
    try {
        $mine = (int) value($pdo, "SELECT COUNT(*) FROM wa_templates WHERE status IN ('REJECTED', 'PAUSED', 'DISABLED') AND deleted_at IS NULL");
    } catch (Throwable $e) {
        $mine = 0;
    }
    if ($mine > 0) {
        $add('warn', 'WhatsApp', $mine . ' of your WhatsApp templates ' . ($mine === 1 ? 'was' : 'were') . ' rejected or paused',
            'They can\'t be sent. See Meta\'s reason on the Templates page, then duplicate and fix.', 'wa_templates');
    }
    if ($t['recategorised'] > 0) {
        $add('warn', 'WhatsApp', 'Meta moved a template out of "utility"', 'Each of those messages now costs the marketing rate. See the WhatsApp tab.', 'emails');
    }
    if (tg_nudge_on($config) && $meta['templates'] !== null && empty($t['nudge_ready'])) {
        $add('warn', 'WhatsApp', 'The checkout coupon is on, but Meta has not approved its template', 'No coupons go out until it is approved. See the WhatsApp tab.', 'emails');
    }
    if (admin_wa_needs_register($meta['phone'])) {
        $add('bad', 'WhatsApp', 'The WhatsApp number is not registered for the Cloud API', 'Register it once on the WhatsApp tab.', 'emails');
    }
    $name = strtoupper((string) ($meta['phone']['name_status'] ?? ''));
    if ($name !== '' && $name !== 'APPROVED' && $name !== 'AVAILABLE_WITHOUT_REVIEW') {
        $add('warn', 'WhatsApp', 'The WhatsApp display name is not approved yet', 'Meta says: ' . strtolower($name) . '. Check WhatsApp Manager > Phone numbers.');
    }
    $quality = strtoupper((string) ($meta['phone']['quality_rating'] ?? ''));
    if (in_array($quality, ['RED', 'LOW'], true)) {
        $add('bad', 'WhatsApp', 'WhatsApp number quality is low', 'Too many people blocked or reported it. Meta may limit sending.');
    }
    if ($meta['subscribed'] === 0) {
        $add('bad', 'WhatsApp', 'Meta is not sending delivery news to this site', 'Press "Connect webhook" on the WhatsApp tab.', 'emails');
    }
    $heard = admin_wa_heard($config);
    if ($heard === null) {
        $add('warn', 'WhatsApp', 'Meta has not reached the WhatsApp webhook yet', 'Set the callback URL in the Meta app, then send a test message.', 'emails');
    }
    // Broadcast and rule results show on their own pages, so only booking and inbox messages count here.
    $failed = (int) value($pdo, "SELECT COUNT(*) FROM outbox WHERE channel = 'whatsapp' AND status IN ('failed', 'expired')
        AND due_at >= ? AND COALESCE(last_error, '') <> 'WhatsApp was off or paused' AND COALESCE(source, '') NOT IN ('broadcast', 'automation')",
        [tg_ist($now - 7 * 86400)]);
    if ($failed > 0) {
        $add('warn', 'WhatsApp', $failed . ' WhatsApp message' . ($failed === 1 ? '' : 's') . ' failed this week', 'See the send log for who and why.', 'emails');
    }

    // Broadcast rows waiting for room for over a day: the daily limit may be too low.
    $held = (int) value($pdo, "SELECT COUNT(*) FROM outbox WHERE source IS NOT NULL AND status = 'queued' AND last_error = 'Waiting: daily limit reached' AND due_at < ?",
        [tg_ist($now - 86400)]);
    if ($held > 0) {
        $add('warn', 'WhatsApp', $held . ' broadcast message' . ($held === 1 ? ' has' : 's have') . ' waited over a day for room under the daily limit',
            'They are dropped 48 hours after their time. Raise the limit in Settings, or cancel the broadcast.', 'broadcasts');
    }

    // A rule that is on but whose template Meta no longer approves plans nothing.
    try {
        $stuck = rows($pdo, "SELECT r.name FROM wa_rules r LEFT JOIN wa_templates t ON t.id = r.template_id
            WHERE r.enabled = 1 AND r.action = 'template' AND (t.id IS NULL OR t.status <> 'APPROVED' OR t.deleted_at IS NOT NULL) ORDER BY r.id LIMIT 5");
    } catch (Throwable $e) {
        $stuck = [];
    }
    if ($stuck) {
        $add('warn', 'WhatsApp', count($stuck) === 1 ? 'The rule "' . $stuck[0]['name'] . '" is on, but its template is not approved any more'
            : count($stuck) . ' rules are on, but their templates are not approved any more',
            'Nothing goes out from ' . (count($stuck) === 1 ? 'it' : 'them') . ' until the template is approved again. Switch it off, or pick another template.', 'automations');
    }

    if (empty($config['whatsapp']['enabled'])) {
        $add('info', 'WhatsApp', 'WhatsApp sending is switched off in the config', 'Set \'enabled\' => true in the whatsapp block when the templates are approved.');
    } elseif (tg_wa_paused($config)) {
        $add('warn', 'WhatsApp', 'WhatsApp messages are paused', 'Nothing goes out on WhatsApp until you switch it on in Settings.', 'settings');
    } elseif (tg_wa_test_numbers($config) !== []) {
        $n = count(tg_wa_test_numbers($config));
        $add('warn', 'WhatsApp', 'WhatsApp is in test mode', 'Only ' . $n . ' test number' . ($n === 1 ? '' : 's') . ' get messages. Empty test_numbers in the config to send to buyers.');
    } else {
        $add('ok', 'WhatsApp', 'WhatsApp messages are on', 'Buyers get the confirmation and reminders on WhatsApp and by email.');
    }
}

function admin_wa_state_pill(?array $s): string
{
    if ($s === null) {
        return ui_pill('Not submitted', 'neutral');
    }
    return match (strtoupper($s['status'])) {
        'APPROVED'              => ui_pill('Approved', 'good'),
        'PENDING', 'IN_APPEAL'  => ui_pill('In review', 'info'),
        'REJECTED'              => ui_pill('Rejected', 'bad'),
        'PAUSED', 'DISABLED'    => ui_pill(ucfirst(strtolower($s['status'])), 'bad'),
        default                 => ui_pill(ucfirst(strtolower($s['status'])), 'warn'),
    };
}

/**
 * One WhatsApp message as the buyer sees it. $msg: body, and optional header (a bold
 * line on top), footer and buttons (text, and url for a link button; none for a quick reply).
 */
function ui_wa_bubble(array $msg): string
{
    $buttons = '';
    foreach ($msg['buttons'] ?? [] as $b) {
        $url = (string) ($b['url'] ?? '');
        $buttons .= $url !== ''
            ? '<span class="wa-button" title="' . h($url) . '">' . icon('arrow') . h($b['text']) . '</span>'
            : '<span class="wa-button wa-reply">' . icon('back') . h($b['text']) . '</span>';
    }
    $header = (string) ($msg['header'] ?? '');
    $footer = (string) ($msg['footer'] ?? '');
    // A video header shows as a placeholder with the file's name ('-' when no link is set yet).
    $video = (string) ($msg['video'] ?? '');
    $media = $video !== '' ? '<div class="wa-video" role="img" aria-label="Video">' . icon('video') . '<span>'
        . h($video === '-' ? 'Video: add its link' : basename((string) parse_url($video, PHP_URL_PATH))) . '</span></div>' : '';
    return '<div class="wa-chat"><div class="wa-bubble' . ($media !== '' ? ' has-media' : '') . '">' . $media . ($header !== '' ? '<p class="wa-head">' . h($header) . '</p>' : '')
        . '<p class="wa-text">' . h($msg['body']) . '</p>'
        . ($footer !== '' ? '<p class="wa-foot">' . h($footer) . '</p>' : '') . '</div>'
        . ($buttons !== '' ? '<div class="wa-buttons">' . $buttons . '</div>' : '') . '</div>';
}

/** The WhatsApp tab of the Messages page. */
function admin_wa_page(PDO $pdo, array $config, int $now): string
{
    $templates = tg_wa_templates($config);
    $ready = tg_wa_ready($config);
    $meta = $ready ? admin_wa_meta($config) : null;
    $states = $meta['templates'] ?? null;
    $sum = admin_wa_template_summary($config, $states);
    $test = tg_wa_test_numbers($config);

    $mode = !$ready ? ['Not set up', 'neutral', 'Fill in the whatsapp block in the private config']
        : (empty($config['whatsapp']['enabled']) ? ['Off', 'neutral', 'Switched off in the config']
        : (tg_wa_paused($config) ? ['Paused', 'warn', 'Switch it back on in Settings']
        : ($test !== [] ? ['Test mode', 'warn', count($test) . ' test number' . (count($test) === 1 ? '' : 's') . ' only'] : ['On', 'good', 'Every buyer who agreed'])));
    $week = tg_ist($now - 7 * 86400);
    $k = row($pdo, "SELECT COALESCE(SUM(status = 'sent' AND sent_at >= ?), 0) AS sent, COALESCE(SUM(read_at >= ?), 0) AS seen,
            COALESCE(SUM(status IN ('failed', 'expired') AND due_at >= ? AND COALESCE(last_error, '') <> 'WhatsApp was off or paused'), 0) AS failed
        FROM outbox WHERE channel = 'whatsapp' AND COALESCE(source, '') NOT IN ('broadcast', 'automation')", [$week, $week, $week]);
    $stops = (int) value($pdo, 'SELECT COUNT(*) FROM contacts WHERE wa_optout_at IS NOT NULL');
    $html = ui_kpis([
        ['label' => 'WhatsApp', 'value' => ui_pill($mode[0], $mode[1]), 'note' => $mode[2]],
        ['label' => 'Templates approved', 'value' => h($sum['approved'] . ' of ' . $sum['total']),
         'tone' => $sum['rejected'] > 0 ? 'bad' : null, 'note' => $states === null ? 'Not read from Meta' : ($sum['pending'] > 0 ? $sum['pending'] . ' in review' : '')],
        ['label' => 'Sent this week', 'value' => h(num((int) $k['sent'])), 'tone' => (int) $k['failed'] > 0 ? 'bad' : null,
         'note' => num((int) $k['seen']) . ' read' . ((int) $k['failed'] > 0 ? ' · ' . num((int) $k['failed']) . ' failed' : '')],
        ['label' => 'Said STOP', 'value' => h(num($stops)), 'note' => 'They get emails only'],
    ]);

    $connection = admin_wa_connection_card($config, $now, $meta);

    // ---- Templates ----
    $rows = [];
    foreach ($templates as $key => $t) {
        $s = $states[$t['name']] ?? null;
        $note = $s && $s['reason'] !== '' && $s['reason'] !== 'NONE' ? '<small class="sub">' . h($s['reason']) . '</small>' : '';
        if ($s && in_array(strtoupper($s['status']), ['REJECTED', 'PAUSED', 'DISABLED'], true)) {
            $note .= '<small class="sub">Needs new wording under a new name. Ask Claude.</small>';
        }
        $expected = strtoupper($t['category'] ?? 'UTILITY');
        $cat = $s && $s['category'] !== '' && strtoupper($s['category']) !== $expected ? ' ' . ui_pill(ucfirst(strtolower($s['category'])), 'warn')
            : ($expected !== 'UTILITY' ? ' ' . ui_pill(ucfirst(strtolower($expected)), 'neutral') : '');
        $rows[] = [h($t['label']) . '<small class="sub">' . h($t['when']) . ' · <code>' . h($t['name']) . '</code></small>', admin_wa_state_pill($s) . $cat . $note];
    }
    $submit = $ready && !empty($meta['ok']) && $sum['missing'] > 0
        ? ui_post('wa_submit', ['#' => 'wa-templates'], '<p class="muted small">Sends the ' . $sum['missing'] . ' missing template' . ($sum['missing'] === 1 ? '' : 's')
            . ' to Meta for review: booking messages as "utility", the checkout coupon as "marketing". Ones already there are left alone.</p>', 'Submit to Meta', 'primary', 'stack')
        : '';
    $templateCard = ui_card('Templates', ui_table([['Message', ''], ['Status', '']], $rows) . $submit,
        ['id' => 'wa-templates', 'flush' => $submit === '', 'sub' => 'Meta must approve each one before it can be sent.']);

    // ---- Preview ----
    $pick = array_key_exists($_GET['t'] ?? '', $templates) ? (string) $_GET['t'] : 'confirm';
    $next = rp_next_session($now);
    $sample = ['name' => 'Priya Sharma', 'session_at' => $next->format('Y-m-d H:i:s'), 'join_token' => 'sample0000000000000000ab'];
    $sampleConfig = $config;
    if (!preg_match('~^https://chat\.whatsapp\.com/[A-Za-z0-9]{10,40}$~', (string) ($config['community_url'] ?? ''))) {
        $sampleConfig['community_url'] = 'https://chat.whatsapp.com/YourCommunityLink';
    }
    $chips = [];
    foreach ($templates as $key => $t) {
        $chips[$key] = $t['label'];
    }
    $preview = ui_chips($chips, $pick, 't', ['view' => 'emails', 'tab' => 'whatsapp'])
        . '<p class="tpl-note">' . icon('info') . h($templates[$pick]['when'] . '. Shown with a sample buyer; each real message uses that buyer\'s name, session and join link.') . '</p>'
        . ui_wa_bubble(tg_wa_render($config, $pick, tg_wa_values($sampleConfig, $pick, $sample)));
    $previewCard = ui_card('What buyers see', $preview, ['id' => 'wa-preview', 'sub' => 'Sent as well as the email, never instead of it.']);

    // ---- Test send ----
    if ($ready && $test !== []) {
        $options = '';
        foreach ($templates as $key => $t) {
            $options .= '<option value="' . h($key) . '"' . ($key === $pick ? ' selected' : '') . '>' . h($t['label']) . '</option>';
        }
        $numbers = '';
        foreach ($test as $n) {
            $numbers .= '<option value="' . h(tg_wa_keep($n)) . '">' . h(tg_wa_pretty($n)) . '</option>';
        }
        $testCard = ui_card('Send a test', ui_post('wa_test', ['#' => 'wa-test'],
            '<label class="field"><span>Message</span><select name="template">' . $options . '</select></label>'
            . '<label class="field"><span>To</span><select name="to">' . $numbers . '</select></label>'
            . '<p class="muted small">Uses sample details and a join link that goes nowhere. Meta charges about ₹0.15. The template must be approved first.</p>',
            'Send test message', 'quiet', 'stack'), ['id' => 'wa-test', 'sub' => 'Only to the test numbers in the config.']);
    } else {
        $testCard = ui_card('Send a test', ui_empty('No test numbers', 'Add your own number to test_numbers in the whatsapp block of the private config.'), ['id' => 'wa-test']);
    }

    return $html . ui_grid($connection, $templateCard, $previewCard, $testCard, admin_nudge_card($pdo, $config, $now));
}

/** The checkout coupon: is it on, what it brought back, and the latest ones sent. */
function admin_nudge_card(PDO $pdo, array $config, int $now): string
{
    $month = tg_ist($now - 30 * 86400);
    $k = row($pdo, "SELECT COALESCE(SUM(channel = 'whatsapp' AND status = 'sent'), 0) AS sent, COALESCE(SUM(channel = 'whatsapp' AND read_at IS NOT NULL), 0) AS seen,
            COALESCE(SUM(channel = 'email' AND status = 'sent'), 0) AS emailed
        FROM outbox WHERE template = 'nudge' AND due_at >= ?", [$month]);
    $won = row($pdo, "SELECT COUNT(*) AS n, COALESCE(SUM(p.amount_paise), 0) AS paise FROM bookings p JOIN coupons cp ON cp.id = p.coupon_id
        WHERE cp.batch = ? AND p.status = 'paid' AND p.paid_at >= ?", [TG_NUDGE_BATCH, $month]);
    $on = tg_nudge_on($config);
    $facts = ui_facts([
        ['Status', ($on ? ui_pill('On', 'good') : ui_pill('Off', 'neutral')) . ui_owner(' <a class="row-link" href="' . h(admin_url(['view' => 'settings'])) . '#whatsapp">Change in Settings</a>')],
        ['Sent, last 30 days', h(num((int) $k['sent'])) . ' on WhatsApp <span class="muted">· ' . h(num((int) $k['seen'])) . ' read · '
            . h(num((int) $k['emailed'])) . ' by email</span>'],
        ['Paid with the coupon', h(num((int) $won['n'])) . ' <span class="muted">· ' . h(money((int) $won['paise'])) . ' recovered</span>'],
    ]);
    // One row per person (booking): the coupon, then how the WhatsApp message and the email did.
    $list = rows($pdo, "SELECT c.name, cp.code, (SELECT COUNT(*) FROM bookings p WHERE p.coupon_id = cp.id AND p.status = 'paid') AS paid,
            wa.status AS wa_status, wa.read_at AS wa_read, wa.last_error AS wa_error, em.status AS em_status, em.last_error AS em_error,
            COALESCE(wa.sent_at, em.sent_at, wa.due_at, em.due_at) AS at
        FROM (SELECT booking_id, MAX(id) AS last FROM outbox WHERE template = 'nudge' AND booking_id IS NOT NULL
              GROUP BY booking_id ORDER BY last DESC LIMIT 15) n
        JOIN bookings b ON b.id = n.booking_id JOIN contacts c ON c.id = b.contact_id
        LEFT JOIN outbox wa ON wa.booking_id = b.id AND wa.template = 'nudge' AND wa.channel = 'whatsapp'
        LEFT JOIN outbox em ON em.booking_id = b.id AND em.template = 'nudge' AND em.channel = 'email'
        LEFT JOIN coupons cp ON cp.id = (SELECT MAX(x.id) FROM coupons x WHERE x.batch = ? AND x.note = CONCAT('Checkout coupon, booking ', b.id))
        ORDER BY n.last DESC", [TG_NUDGE_BATCH]);
    $result = static function (?string $status, ?string $read, ?string $error): string {
        if ($status === null) {
            return '<span class="muted">—</span>';
        }
        return $read !== null ? ui_pill('Read', 'info') : match ($status) {
            'sent'              => ui_pill('Sent', 'neutral'),
            'queued', 'sending' => ui_pill('Waiting', 'neutral'),
            'cancelled'         => ui_pill('Not sent', 'neutral') . '<small class="sub">' . h((string) $error) . '</small>',
            default             => ui_pill('Failed', 'bad') . '<small class="sub">' . h((string) $error) . '</small>',
        };
    };
    $rows = [];
    foreach ($list as $r) {
        $sent = $r['wa_status'] === 'sent' || $r['em_status'] === 'sent';
        $rows[] = [h(tg_first_name((string) $r['name'])) . '<small class="sub">' . h(when((string) $r['at'])) . '</small>',
            ($r['code'] !== null && $sent ? '<code>' . h($r['code']) . '</code>' : '<span class="muted">—</span>')
                . ((int) $r['paid'] > 0 ? ' ' . ui_pill('Paid', 'good') : ''),
            $result($r['wa_status'], $r['wa_read'], $r['wa_error']),
            $result($r['em_status'], null, $r['em_error'])];
    }
    return ui_card('Checkout coupon', $facts . ui_table([['Person', ''], ['Coupon', ''], ['WhatsApp', ''], ['Email', '']], $rows,
        ['empty' => 'No checkout coupons sent yet.']), ['id' => 'wa-nudge', 'size' => 'full',
        'sub' => 'A personal ₹' . (int) (TG_NUDGE_OFF_PAISE / 100) . '-off coupon on WhatsApp and by email, 10 minutes after an unpaid checkout. Both carry the same code.']);
}

/**
 * The Connection card: the number, display name, quality, messaging limit, webhook and
 * test numbers, as Meta sees them. On the WhatsApp tab and the WhatsApp overview.
 * $meta is admin_wa_meta's answer, or null when WhatsApp is not set up.
 */
function admin_wa_connection_card(array $config, int $now, ?array $meta): string
{
    $test = tg_wa_test_numbers($config);
    if (!tg_wa_ready($config)) {
        return ui_card('Connection', ui_empty('Not connected yet', 'Paste the values from Meta into the whatsapp block of the private config. The steps are in docs/whatsapp-setup.md.'));
    }
    if (empty($meta['ok'])) {
        return ui_card('Connection', '<p class="notice notice-bad">' . icon('alert') . h((string) ($meta['error'] ?? 'Meta did not answer.')) . '</p>'
            . '<p class="notice">' . icon('info') . 'Check the access token and the phone number ID in the private config.</p>');
    }
    $p = $meta['phone'];
    $heard = admin_wa_heard($config);
    $nameStatus = strtoupper($p['name_status'] ?? '');
    return ui_card('Connection', ui_facts([
        ['Number', h($p['display_phone_number'] ?? '') . (!empty($p['verified_name']) ? ' <span class="muted">· ' . h($p['verified_name']) . '</span>' : '')],
        ['Display name', $nameStatus === '' ? '<span class="muted">Meta did not say</span>'
            : ($nameStatus === 'APPROVED' ? ui_pill('Approved', 'good') : ui_pill(ucfirst(strtolower(str_replace('_', ' ', $nameStatus))), 'warn'))],
        ['Quality', admin_wa_quality_pill((string) ($p['quality_rating'] ?? ''))],
        ['Messaging limit', admin_wa_limit_html($config, $p, $now)],
        ['Webhook', ($meta['subscribed'] === 0 ? ui_pill('Not connected', 'bad') : ($meta['subscribed'] === null ? ui_pill('Unknown', 'neutral') : ui_pill('Connected', 'good')))
            . ' <span class="muted">' . ($heard ? 'Meta last called ' . h(ago($heard, $now)) : 'Meta has not called yet') . '</span>'],
        ['Test numbers', $test ? h(implode(', ', array_map('tg_wa_pretty', $test))) : '<span class="muted">None: every buyer who agreed gets messages</span>'],
    ]) . ($meta['subscribed'] === 0 ? ui_post('wa_subscribe', ['#' => 'wa-connection'], '', 'Connect webhook', 'primary', 'stack') : '')
        . (admin_wa_needs_register($p) ? ui_post('wa_register', ['#' => 'wa-connection'],
            '<p class="notice notice-bad">' . icon('alert') . 'Meta says this number is not on the Cloud API yet. Register it once to start sending.</p>'
            . ui_field('Choose a 6-digit PIN', 'pin', 'inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="off"',
                'This becomes the number\'s two-step PIN. Keep it in your password manager. Meta allows 10 tries in 3 days.')
            . ui_code_input(), 'Register number', 'primary', 'stack') : '')
        . '<p class="notice">' . icon('info') . '<span>Replies to this number show in the <a href="' . h(admin_url(['view' => 'inbox'])) . '">Inbox</a>, where you can answer from the business number. A copy is emailed to you unless you switch that off under <a href="' . h(admin_url(['view' => 'inbox', 'manage' => '1'])) . '#emails">Quick replies and emails</a>.</span></p>',
        ['id' => 'wa-connection', 'sub' => 'As Meta sees it. Refreshed every 10 minutes.']);
}

/** Meta's quality rating for the number as a toned pill: green good, yellow warn, red bad. */
function admin_wa_quality_pill(string $rating): string
{
    $r = strtoupper(trim($rating));
    return match ($r) {
        'GREEN', 'HIGH'  => ui_pill('Green', 'good'),
        'YELLOW', 'MEDIUM' => ui_pill('Yellow', 'warn'),
        'RED', 'LOW'     => ui_pill('Red', 'bad'),
        ''               => '<span class="muted">Meta did not say</span>',
        default          => ui_pill(ucfirst(strtolower(str_replace('_', ' ', $r))), 'neutral'),
    };
}

/**
 * The number's messaging limit tier: from Meta's answer, or else from Meta's last
 * webhook news about it. [tier, where from ('meta', 'news' or '')].
 */
function admin_wa_tier(array $config, array $phone): array
{
    $tier = strtoupper((string) ($phone['messaging_limit_tier'] ?? ''));
    if ($tier !== '') {
        return [$tier, 'meta'];
    }
    $news = tg_wa_number_news($config);
    return ($news['limit'] ?? '') !== '' ? [strtoupper((string) $news['limit']), 'news'] : ['', ''];
}

/** The messaging limit in words, with the throughput when Meta gave it. */
function admin_wa_limit_html(array $config, array $phone, int $now): string
{
    [$tier, $from] = admin_wa_tier($config, $phone);
    if ($tier === '') {
        return '<span class="muted">Meta did not say</span>';
    }
    $news = $from === 'news' ? tg_wa_number_news($config) : null;
    $through = strtolower((string) ($phone['throughput'] ?? ''));
    return h(tg_wa_tier_text($tier))
        . ($through !== '' ? ' <span class="muted">· ' . h(ucfirst($through)) . ' speed</span>' : '')
        . ($news !== null ? ' <span class="muted">· from Meta\'s news ' . h(ago((int) $news['at'], $now)) . '</span>' : '');
}
