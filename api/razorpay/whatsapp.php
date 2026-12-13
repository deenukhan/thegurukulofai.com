<?php
/**
 * WhatsApp messages, sent straight through Meta's WhatsApp Cloud API (no middleman).
 *
 * Buyers get the same messages on WhatsApp as by email: the seat confirmation and the
 * four reminders. Each one is a template that Meta approved in advance; we only fill
 * in the name, the date and the personal join link. The outbox (outbox.php) plans and
 * sends them with the emails, and ../whatsapp/webhook.php hears back from Meta:
 * delivered, read, failed, a "STOP", or any other reply (shown in the dashboard's
 * inbox, and emailed to Deenu unless he switched that off).
 *
 * Every message in and out is stored in wa_messages (wa_store.php) with its text for
 * 30 days, then the text is removed. STOP and START records in wa_inbound stay for good.
 *
 * Settings live in the private config's `whatsapp` block (see config.sample.php).
 * The access token and app secret never leave the server and never reach a log.
 */
require_once __DIR__ . '/wa_store.php';
require_once __DIR__ . '/wa_custom.php';
require_once __DIR__ . '/wa_bulk.php';
require_once __DIR__ . '/wa_rules.php';

/**
 * The templates, keyed by the outbox's template name. Everything a buyer reads on
 * WhatsApp is here. These are "utility" templates: facts about a booking they paid
 * for, nothing promotional, so Meta keeps them in the cheaper utility category.
 *
 * Changing approved wording: give the template a new name (Meta won't let a name be
 * reused for four weeks after it is deleted), then submit it from the dashboard.
 *
 * body:     the text, with {{1}}, {{2}}... filled in at send time (tg_wa_values).
 * example:  sample values Meta's reviewers see.
 * buttons:  link buttons; the {{1}} at the end of each link is filled in at send time.
 * category: UTILITY (facts about their booking) or MARKETING. Every template has one.
 */
const TG_WA_FOOTER = 'Reply STOP to stop these messages';

/**
 * Checkout coupon (Deenu, 23 Nov 2026): someone who filled the pop-up but has not paid
 * 10 minutes after their last try gets a personal ₹200-off coupon on WhatsApp, named
 * after them (PRIYA200), with the link that applies it. With the video message it lasts
 * until they pay with it once (Deenu, 8 Dec 2026); the older plain message says 2 hours, so
 * its coupon works for 2 hours. One per
 * person per session. Switched on and off on the dashboard's Settings page.
 * The amount and hours are also written into the template's wording, so change both together.
 */
const TG_NUDGE_AFTER = 600;           // seconds after the last unpaid try (10 minutes, Deenu 24 Nov 2026)
const TG_NUDGE_LOOKBACK = 3 * 3600;   // tries older than this are left alone (and the row expires)
const TG_NUDGE_VALID = 7200;          // the plain message's coupon works for this long after it is made
const TG_NUDGE_OFF_PAISE = 20000;     // ₹200 off the seat
const TG_NUDGE_MAX_USES = 3;          // the same one: a use is taken when the payment window opens, so a failed retry doesn't burn it
// TG_NUDGE_BATCH (store.php): every checkout coupon shares it, so they show as one row on Coupons.

/**
 * The video on top of the seat confirmation (Deenu, 12 Dec 2026: one message instead of the
 * confirmation plus the B1 welcome video). The same clip B1 used. `whatsapp.confirm_video`
 * in the private config overrides it; a re-recorded clip needs a new file name (Bunny caches).
 */
const TG_CONFIRM_VIDEO = 'https://tgai-cdn-2.b-cdn.net/whatsapp/mc-seat-confirm-5cfcce1f.mp4';

function tg_wa_templates(array $config): array
{
    $site = tg_site($config);
    $join = ['text' => 'Join the class', 'url' => $site . '/join/?t={{1}}', 'example' => $site . '/join/?t=0a1b2c3d4e5f6a7b8c9d0e1f'];
    $event = (string) ($config['event']['name'] ?? 'AI Video Editing Masterclass');
    return [
        'confirm' => [
            'name'    => 'mc_seat_confirmed',
            'label'   => 'Seat confirmed',
            'when'    => 'Right after payment',
            'category' => 'UTILITY',
            'body'    => "Hi {{1}}, your seat for the {{2}} is confirmed.\n\n"
                . "When: {{3}}\nWhere: Live on Zoom\n\n"
                . "Your personal joining link will come here on WhatsApp on the day at {{4}}, 15 minutes before we start.\n\n"
                . "Your receipt and calendar invite are in your email. Tap \"WhatsApp community\" to join the other buyers.",
            'example' => ['Priya', $event, 'Sunday, 22 November, 3 PM to 6 PM IST', '2:45 PM IST'],
            // No join button until 15 minutes before (Deenu, 23 Nov 2026): the link comes with
            // the last two messages only. Meta refuses WhatsApp links in template buttons, so
            // the community button goes through the site (/join/community/), which forwards on.
            'buttons' => [['text' => 'WhatsApp community', 'url' => $site . '/join/community/?t={{1}}', 'example' => $site . '/join/community/?t=0a1b2c3d4e5f6a7b8c9d0e1f']],
        ],
        // The seat confirmation with Deenu's welcome video on top (12 Dec 2026), so a buyer gets
        // one message, not the confirmation and then the B1 welcome. Same values and button as
        // 'confirm', plus B1's laptop line. The worker sends it instead of 'confirm' once Meta has
        // approved it (tg_confirm_template); if Meta refuses it at send time the plain one goes.
        'confirm_video' => [
            'name'    => 'mc_seat_confirmed_video',
            'label'   => 'Seat confirmed with video',
            'when'    => 'Right after payment, instead of Seat confirmed once Meta approves it',
            'category' => 'UTILITY',
            'header'  => 'VIDEO',
            'body'    => "Hi {{1}}, your seat for the {{2}} is confirmed.\n\n"
                . "When: {{3}}\nWhere: Live on Zoom\n\n"
                . "Before the class, please keep a laptop and a paid Claude plan (Pro or higher) ready.\n\n"
                . "Your personal joining link will come here on WhatsApp on the day at {{4}}, 15 minutes before we start.\n\n"
                . "Your receipt and calendar invite are in your email. Tap \"WhatsApp community\" to join the other buyers.",
            'example' => ['Priya', $event, 'Sunday, 22 November, 3 PM to 6 PM IST', '2:45 PM IST'],
            'buttons' => [['text' => 'WhatsApp community', 'url' => $site . '/join/community/?t={{1}}', 'example' => $site . '/join/community/?t=0a1b2c3d4e5f6a7b8c9d0e1f']],
        ],
        'remind24' => [
            // Renamed from mc_reminder_tomorrow when the join button moved to the last two
            // messages: wording sent to Meta can't be changed under the same name.
            'name'    => 'mc_reminder_day_before',
            'label'   => 'Day-before reminder',
            'when'    => '24 hours before the session',
            'category' => 'UTILITY',
            'body'    => "Hi {{1}}, a reminder that your {{2}} is tomorrow, {{3}}, live on Zoom.\n\n"
                . "Before you join:\n"
                . "- Use a laptop. A phone screen is too small for the hands-on parts.\n"
                . "- Keep a paid Claude plan ready (Pro or higher).\n"
                . "- Join 5 minutes early.\n\n"
                . "Your personal joining link will come here tomorrow at {{4}}, 15 minutes before we start.",
            'example' => ['Priya', $event, 'Sunday, 3 PM to 6 PM IST', '2:45 PM IST'],
            'buttons' => [],
        ],
        'remind3' => [
            'name'    => 'mc_reminder_3_hours',
            'label'   => '3-hour reminder',
            'when'    => '3 hours before',
            'category' => 'UTILITY',
            'body'    => "Hi {{1}}, your {{2}} starts today at {{3}}, live on Zoom.\n\n"
                . "Charge your laptop and sign in to Claude before we start. Your personal joining link will come here at {{4}}, 15 minutes before we start.",
            'example' => ['Priya', $event, '3 PM IST', '2:45 PM IST'],
            'buttons' => [],
        ],
        'remind15' => [
            'name'    => 'mc_reminder_15min',
            'label'   => '15-minute reminder',
            'when'    => '15 minutes before',
            'category' => 'UTILITY',
            'body'    => "Hi {{1}}, we start in 15 minutes. Tap the button below to join the masterclass on Zoom.",
            'example' => ['Priya'],
            'buttons' => [$join],
        ],
        // Marketing on purpose: it carries a discount, so Meta would move it there anyway.
        'nudge' => [
            'name'     => 'mc_checkout_coupon',
            'label'    => 'Checkout coupon',
            'when'     => '10 minutes after an unpaid checkout',
            'category' => 'MARKETING',
            'body'     => "Hi {{1}}, your booking for the {{2}} didn't go through, so here is a personal coupon for you: {{3}} for ₹200 off.\n\n"
                . "It works for the next 2 hours, until {{4}}. Tap below and it is already applied.",
            'example'  => ['Priya', $event, 'PRIYA200', '8:40 PM IST'],
            'buttons'  => [['text' => 'Complete my booking', 'url' => $site . '/masterclass/?coupon={{1}}', 'example' => $site . '/masterclass/?coupon=PRIYA200']],
        ],
        // L1 of the video funnel (1 Dec 2026): the checkout coupon with Deenu's video on top,
        // words from docs/whatsapp-video-funnel-scripts.md (video whatsapp/mc-fv-l1-v1.mp4).
        // No end time, unlike 'nudge': its coupon lasts until used once. The worker sends this one instead once Meta has
        // approved it and its video link is set in Settings (whatsapp.coupon_video); until
        // then the plain coupon goes (tg_nudge_template). The page reads coupon anywhere in the link.
        'nudge_video' => [
            'name'     => 'mc_fv_l1_coupon',
            'label'    => 'Checkout coupon with video',
            'when'     => 'Instead of the checkout coupon, once approved and a video is set',
            'category' => 'MARKETING',
            'header'   => 'VIDEO',
            'body'     => "Hi {{1}}, your booking for the {{2}} didn't go through, so here is a personal coupon for you: {{3}} for ₹200 off.\n\n"
                . "It works one time and stays valid until you use it. Tap below and it is already applied.",
            'example'  => ['Priya', $event, 'PRIYA200'],
            'buttons'  => [['text' => 'Finish my booking', 'url' => $site . '/masterclass/?utm_source=whatsapp&utm_medium=funnel&utm_campaign=l1&coupon={{1}}',
                'example' => $site . '/masterclass/?utm_source=whatsapp&utm_medium=funnel&utm_campaign=l1&coupon=PRIYA200']],
        ],
        // mc_class_live was moved to "marketing" by Meta (23 Nov 2026), so this plainer
        // wording goes under a new name. Approved or reviewed wording can't be edited.
        'live' => [
            'name'    => 'mc_class_started',
            'label'   => '"We\'re live" message',
            'when'    => 'When the session starts',
            'category' => 'UTILITY',
            'body'    => "Hi {{1}}, your {{2}} has started on Zoom. Your personal join link is the button below.",
            'example' => ['Priya', $event],
            'buttons' => [$join],
        ],
        // The class recording, sent only when Deenu presses "Send recording" on a class page
        // (30 Nov 2026). The button opens /recording/?t=<token>, which finds the recording
        // saved for their class, so the approved wording never has to change.
        'recording' => [
            'name'     => 'mc_recording_ready',
            'label'    => 'Recording ready',
            'when'     => 'When you press Send recording on a class page',
            'category' => 'UTILITY',
            'body'     => "Hi {{1}}, the recording of your {{2}} from {{3}} is ready. Tap the button below to watch it.",
            'example'  => ['Priya', $event, 'Sunday, 29 November'],
            'buttons'  => [['text' => 'Watch the recording', 'url' => $site . '/recording/?t={{1}}', 'example' => $site . '/recording/?t=0a1b2c3d4e5f6a7b8c9d0e1f']],
        ],
        // A sale alert to the team (Deenu, 4 Dec 2026): sent from the payment webhook the
        // moment a seat is paid, to the numbers under "Sale alerts" in Settings (team.whatsapp).
        // Never to buyers. It doesn't start or end on a variable, so Meta accepts it.
        'team_sale' => [
            'name'     => 'mc_team_sale_alert',
            'label'    => 'Sale alert to your team',
            'when'     => 'The moment a seat is paid, to the team numbers in Settings',
            'category' => 'UTILITY',
            'body'     => "New sale: a masterclass seat was just booked.\n\n"
                . "Buyer: {{1}}\nClass: {{2}}\nAmount paid: {{3}}\nRecording add-on: {{4}}\n\n"
                . "This is an automatic alert for The Gurukul of AI team.",
            'example'  => ['Priya Sharma', 'Sunday, 6 December, 3 PM IST', '₹1,998', 'Yes'],
            'buttons'  => [],
        ],
        // The one template the inbox can always offer once someone's 24-hour window has
        // closed (Phase 1 of the WhatsApp dashboard, 23 Nov 2026). Only their first name.
        'reopen' => [
            'name'     => 'gurukul_follow_up',
            'label'    => 'Follow-up after 24 hours',
            'when'     => 'From the inbox, after the 24-hour window closes',
            'category' => 'UTILITY',
            'body'     => "Hi {{1}}, this is Deenu from The Gurukul of AI, following up on your message. Reply here and we can carry on.",
            'example'  => ['Priya'],
            'buttons'  => [],
        ],
    ];
}

/** The message sent back when someone replies STOP, and when they reply START. */
const TG_WA_STOPPED = 'Done. You won\'t get any more WhatsApp messages from us. Your booking emails still come by email. Reply START to turn WhatsApp messages back on.';
const TG_WA_STARTED = 'Welcome back. WhatsApp messages about your booking are on again. Reply STOP anytime to turn them off.';

/** Words that mean "stop messaging me", and "start again". Matched on the whole reply. */
const TG_WA_STOP_WORDS = ['stop', 'stop all', 'stopall', 'unsubscribe', 'opt out', 'optout', 'band', 'band karo', 'mat bhejo', 'बंद', 'बंद करो'];
const TG_WA_START_WORDS = ['start', 'unstop', 'resume', 'opt in', 'optin'];

// ---------------------------------------------------------------------------
// Switches
// ---------------------------------------------------------------------------

/** Every key is filled in (no PASTE left). Enough for the webhook and the dashboard's checks. */
function tg_wa_ready(array $config): bool
{
    $wa = $config['whatsapp'] ?? null;
    if (!is_array($wa)) {
        return false;
    }
    foreach (['phone_number_id', 'waba_id', 'access_token', 'app_secret', 'verify_token'] as $key) {
        $value = (string) ($wa[$key] ?? '');
        if ($value === '' || str_starts_with($value, 'PASTE')) {
            return false;
        }
    }
    return true;
}

/** Sending is on only with every key filled in and `enabled` => true. */
function tg_wa_enabled(array $config): bool
{
    return tg_wa_ready($config) && !empty($config['whatsapp']['enabled']);
}

/** Paused from the dashboard's Settings page: nothing is planned or sent until it is switched back on. */
function tg_wa_paused(array $config): bool
{
    return !empty($config['whatsapp']['paused']);
}

/** The test list: while it has numbers in it, only those numbers get messages. */
function tg_wa_test_numbers(array $config): array
{
    $list = $config['whatsapp']['test_numbers'] ?? [];
    $out = [];
    foreach (is_array($list) ? $list : [] as $n) {
        $n = tg_wa_number((string) $n);
        if ($n !== null) {
            $out[] = $n;
        }
    }
    return array_values(array_unique($out));
}

function tg_wa_allowed(array $config, string $number): bool
{
    $test = tg_wa_test_numbers($config);
    return $test === [] || in_array($number, $test, true);
}

/** The checkout coupon is off until Deenu switches it on (Settings page, or `checkout_coupon` in the config). */
function tg_nudge_on(array $config): bool
{
    return !empty($config['whatsapp']['checkout_coupon']);
}

/** The video for a built-in template with a video header (the checkout coupon's and the seat confirmation's), or '' when none is set or it is not on Bunny. */
function tg_wa_system_video(array $config, string $template): string
{
    if ($template === 'confirm_video') {
        $url = trim((string) ($config['whatsapp']['confirm_video'] ?? '')) ?: TG_CONFIRM_VIDEO;
    } elseif ($template === 'nudge_video') {
        $url = trim((string) ($config['whatsapp']['coupon_video'] ?? ''));
    } else {
        return '';
    }
    return $url !== '' && tg_wa_video_problem($url) === null ? $url : '';
}

/**
 * Which seat confirmation goes: the one with the video once Meta approved it (as last read
 * from Meta or heard by the webhook, tg_wa_known_states) and its video is good, else the plain one.
 */
function tg_confirm_template(array $config): string
{
    if (tg_wa_system_video($config, 'confirm_video') === '') {
        return 'confirm';
    }
    $name = tg_wa_templates($config)['confirm_video']['name'];
    $state = tg_wa_known_states($config)[$name] ?? [];
    // Only as "utility": if Meta files it as marketing, each confirmation would cost more and could
    // fail for someone who turned marketing off (131050) or hit Meta's marketing limit (QA, 12 Dec).
    $category = strtoupper((string) ($state['category'] ?? ''));
    return strtoupper((string) ($state['status'] ?? '')) === 'APPROVED' && ($category === '' || $category === 'UTILITY') ? 'confirm_video' : 'confirm';
}

/**
 * Which checkout coupon goes: the video one once Meta approved it (as last read from Meta,
 * tg_wa_known_states) and its video is set, else the plain one.
 */
function tg_nudge_template(array $config): string
{
    if (tg_wa_system_video($config, 'nudge_video') === '') {
        return 'nudge';
    }
    $name = tg_wa_templates($config)['nudge_video']['name'];
    return strtoupper((string) (tg_wa_known_states($config)[$name]['status'] ?? '')) === 'APPROVED' ? 'nudge_video' : 'nudge';
}

/** Where the last known state of the built-in templates is kept (private, next to sent_dir). */
function tg_wa_states_file(array $config): string
{
    return dirname((string) ($config['sent_dir'] ?? sys_get_temp_dir() . '/x')) . '/whatsapp-template-states.json';
}

/** The built-in templates' states as last read from Meta or heard from the webhook: name => [status, ...]. */
function tg_wa_known_states(array $config): array
{
    $data = json_decode((string) @file_get_contents(tg_wa_states_file($config)), true);
    return is_array($data) ? $data : [];
}

/** Keeps one template's new status, and category when known (from the webhook), in the known states. */
function tg_wa_remember_state(array $config, string $name, string $status, string $category = ''): void
{
    if ($name === '' || ($status === '' && $category === '')) {
        return;
    }
    $all = tg_wa_known_states($config);
    $all[$name] = ($status !== '' ? ['status' => strtoupper($status)] : []) + ($category !== '' ? ['category' => strtoupper($category)] : []) + ($all[$name] ?? []);
    @file_put_contents(tg_wa_states_file($config), json_encode($all, JSON_UNESCAPED_SLASHES), LOCK_EX);
}

/** "PRIYA200" from "Priya Sharma": the first name's English letters, then the rupees off. FRIEND200 if none. */
function tg_nudge_code_base(string $name): string
{
    $first = strtoupper(preg_replace('/[^A-Za-z]/', '', explode(' ', trim($name))[0] ?? '') ?? '');
    if (strlen($first) < 2) {
        $first = 'FRIEND';
    }
    return substr($first, 0, 12) . (int) (TG_NUDGE_OFF_PAISE / 100);
}

/**
 * The personal coupon for one nudge: found again if it was made already (a retry, or the
 * other channel), or made now. A code already taken gets a letter (PRIYA200B, PRIYA200C, ...).
 * $lasting: no end date and one paid use, and the person keeps the same one until they use
 * it (the Sunday message carries it too). Otherwise it works for TG_NUDGE_VALID from now.
 * Returns ['code', 'until' (unix, null when lasting)], or null if it can't be made.
 * $bookingId null is a dashboard test message.
 */
function tg_nudge_coupon(PDO $pdo, string $name, ?int $bookingId, int $now, bool $lasting): ?array
{
    $note = $bookingId === null ? 'Checkout coupon, test message' : 'Checkout coupon, booking ' . $bookingId;
    $made = $lasting ? tg_nudge_coupon_kept($pdo, $bookingId, $note)
        : ($bookingId !== null ? tg_nudge_coupon_made($pdo, $bookingId) : null);
    if ($made !== null) {
        return $made;
    }
    $base = tg_nudge_code_base($name);
    $until = $lasting ? null : $now + TG_NUDGE_VALID;
    $insert = $pdo->prepare("INSERT IGNORE INTO coupons (code, discount_type, discount_value, starts_at, ends_at, max_uses, batch, note)
        VALUES (?, 'amount', ?, NULL, ?, ?, ?, ?)");
    $tries = array_merge([''], range('B', 'Z'));
    for ($i = 0; $i < 6; $i++) {
        $tries[] = strtoupper(substr(bin2hex(random_bytes(2)), 0, 3));
    }
    foreach ($tries as $suffix) {
        $code = $base . $suffix;
        $insert->execute([$code, TG_NUDGE_OFF_PAISE, $until !== null ? tg_ist($until) : null, $lasting ? 1 : TG_NUDGE_MAX_USES, TG_NUDGE_BATCH, $note]);
        if ($insert->rowCount() === 1) {
            return ['code' => $code, 'until' => $until];
        }
    }
    return null;
}

/**
 * The 2-hour coupon already made for one booking (by its WhatsApp message or its email,
 * whichever went first), as ['code', 'until' (unix)], or null if none was made yet.
 * Both share it, so the person gets one code.
 */
function tg_nudge_coupon_made(PDO $pdo, int $bookingId): ?array
{
    $find = $pdo->prepare('SELECT code, ends_at FROM coupons WHERE batch = ? AND note = ? AND ends_at IS NOT NULL ORDER BY id LIMIT 1');
    $find->execute([TG_NUDGE_BATCH, 'Checkout coupon, booking ' . $bookingId]);
    $c = $find->fetch();
    return $c ? ['code' => (string) $c['code'],
        'until' => (new DateTimeImmutable((string) $c['ends_at'], new DateTimeZone('Asia/Kolkata')))->getTimestamp()] : null;
}

/**
 * The lasting coupon this person has and has not used yet (from any of their bookings, by
 * email or phone number), or null. $bookingId null looks for the test message's.
 */
function tg_nudge_coupon_kept(PDO $pdo, ?int $bookingId, string $note): ?array
{
    $notes = [$note];
    if ($bookingId !== null) {
        $q = $pdo->prepare("SELECT b.id FROM bookings me JOIN contacts c ON c.id = me.contact_id
            JOIN contacts pc ON pc.id = c.id OR (c.phone <> '' AND pc.phone = c.phone)
            JOIN bookings b ON b.contact_id = pc.id WHERE me.id = ?");
        $q->execute([$bookingId]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $notes[] = 'Checkout coupon, booking ' . $id;
        }
    }
    $find = $pdo->prepare('SELECT code FROM coupons WHERE batch = ? AND max_uses = 1 AND used = 0 AND paused = 0 AND ends_at IS NULL
        AND note IN (' . implode(',', array_fill(0, count($notes), '?')) . ') ORDER BY id LIMIT 1');
    $find->execute(array_merge([TG_NUDGE_BATCH], $notes));
    $c = $find->fetch();
    return $c ? ['code' => (string) $c['code'], 'until' => null] : null;
}

/**
 * Has this person got a seat since their unpaid try? True if they (by email, or anyone
 * with the same phone number) paid after it, or already hold a seat for a session
 * that hasn't happened yet. Then no coupon.
 */
function tg_nudge_paid_since(PDO $pdo, int $bookingId, int $now): bool
{
    $q = $pdo->prepare("SELECT COUNT(*) FROM bookings b JOIN contacts c ON c.id = b.contact_id
        JOIN contacts pc ON pc.id = c.id OR (c.phone <> '' AND pc.phone = c.phone)
        JOIN bookings p ON p.contact_id = pc.id AND p.status = 'paid' AND p.product = b.product
        WHERE b.id = ? AND (p.paid_at >= b.created_at OR p.session_at > ?)");
    $q->execute([$bookingId, tg_ist($now)]);
    return (int) $q->fetchColumn() > 0;
}

/**
 * A phone number as WhatsApp wants it: country code and digits, no plus.
 * The booking form takes Indian numbers, so 10 digits get 91 in front.
 * Returns null for anything that can't be a WhatsApp number.
 */
function tg_wa_number(string $phone): ?string
{
    $d = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($d) === 11 && $d[0] === '0') {
        $d = substr($d, 1);
    }
    if (strlen($d) === 10) {
        return preg_match('/^[6-9]/', $d) ? '91' . $d : null;
    }
    if (strlen($d) === 12 && str_starts_with($d, '91')) {
        return preg_match('/^91[6-9]/', $d) ? $d : null;
    }
    // Another country: plausible length only.
    return strlen($d) >= 8 && strlen($d) <= 15 && !str_starts_with($d, '0') ? $d : null;
}

/** "+91 98765 43210" for people to read. */
function tg_wa_pretty(string $number): string
{
    return strlen($number) === 12 && str_starts_with($number, '91')
        ? '+91 ' . substr($number, 2, 5) . ' ' . substr($number, 7)
        : '+' . $number;
}

// ---------------------------------------------------------------------------
// Talking to Meta
// ---------------------------------------------------------------------------

/**
 * One call to Meta's Graph API. Returns [HTTP status, decoded body or null].
 * The token goes in a header, never the address, so it can't land in a server log.
 */
function tg_wa_graph(array $config, string $method, string $path, ?array $body = null, array $query = []): array
{
    $wa = $config['whatsapp'];
    $base = rtrim((string) ($wa['graph_base'] ?? 'https://graph.facebook.com'), '/');
    $version = preg_replace('/[^v0-9.]/', '', (string) ($wa['api_version'] ?? 'v25.0')) ?: 'v25.0';
    $url = $base . '/' . $version . '/' . ltrim($path, '/') . ($query ? '?' . http_build_query($query) : '');
    $ch = curl_init($url);
    $opts = [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $wa['access_token'], 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 15,
    ];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    curl_setopt_array($ch, $opts);
    $response = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $decoded = is_string($response) ? json_decode($response, true) : null;
    return [$response === false ? 0 : $status, is_array($decoded) ? $decoded : null];
}

/** Meta's reason in one short line, never the token. */
function tg_wa_error_text(array $config, int $status, ?array $body): string
{
    if ($status === 0) {
        return 'WhatsApp: Meta did not answer';
    }
    $e = $body['error'] ?? null;
    if (!is_array($e)) {
        return 'WhatsApp: HTTP ' . $status;
    }
    // Meta often puts the real reason in error_user_title / error_user_msg, not in message.
    $extra = array_values(array_unique(array_filter(array_map('strval', [
        $e['error_data']['details'] ?? '', $e['error_user_title'] ?? '', $e['error_user_msg'] ?? '',
    ]), static fn($x) => trim($x) !== '')));
    $text = 'WhatsApp ' . (int) ($e['code'] ?? 0) . ': ' . (string) ($e['message'] ?? 'error') . ($extra !== [] ? ' (' . implode('. ', $extra) . ')' : '');
    return mb_substr(str_replace((string) $config['whatsapp']['access_token'], '***', $text), 0, 250);
}

/**
 * Errors worth trying again in 5 minutes: Meta busy or down, rate limits, network.
 * Anything else (a bad number, a template that isn't approved) fails at once.
 */
function tg_wa_retryable(int $status, ?array $body): bool
{
    if ($status === 0 || $status >= 500 || $status === 429) {
        return true;
    }
    $code = (int) ($body['error']['code'] ?? 0);
    return in_array($code, [1, 2, 4, 80007, 130429, 131000, 131016, 131048, 131056, 133016], true);
}

/**
 * The values for one template, from an outbox row joined to its booking.
 * $row needs name, session_at and join_token. Returns ['body' => [...], 'buttons' => [...]].
 */
function tg_wa_values(array $config, string $template, array $row): array
{
    $event = (string) ($config['event']['name'] ?? 'AI Video Editing Masterclass');
    $first = tg_first_name((string) ($row['name'] ?? ''));
    if ($template === 'reopen') {
        return ['body' => [$first], 'buttons' => []];
    }
    if ($template === 'team_sale') {
        // The sale itself (rp_team_values), or a sample for previews and tests.
        $amount = (int) ($row['amount'] ?? 199800);
        return ['body' => [
            tg_wa_param((string) ($row['name'] ?? '') ?: 'Priya Sharma'),
            tg_wa_param((string) ($row['session'] ?? '') ?: 'Not recorded'),
            '₹' . number_format($amount / 100, $amount % 100 === 0 ? 0 : 2),
            !empty($row['addon']) ? 'Yes' : 'No',
        ], 'buttons' => []];
    }
    $when = tg_session_parts((string) $row['session_at']);
    $token = (string) $row['join_token'];
    // When the joining link arrives: the 15-minute reminder, e.g. "2:45 PM IST".
    $early = (new DateTimeImmutable('@' . ($when['unix'] - 900)))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('g:i A') . ' IST';
    switch ($template) {
        case 'confirm':
        case 'confirm_video':
            $invite = (string) ($config['community_url'] ?? '');
            if (!preg_match('~^https://chat\.whatsapp\.com/[A-Za-z0-9]{10,40}$~', $invite)) {
                throw new RuntimeException('The WhatsApp community link is not set. Add it in Settings.');
            }
            return ['body' => [$first, $event, $when['day'] . ', ' . $when['span'], $early], 'buttons' => [$token]];
        case 'remind24':
            return ['body' => [$first, $event, (new DateTimeImmutable('@' . $when['unix']))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('l') . ', ' . $when['span'], $early], 'buttons' => []];
        case 'remind3':
            return ['body' => [$first, $event, $when['time'] . ' IST', $early], 'buttons' => []];
        case 'live':
            return ['body' => [$first, $event], 'buttons' => [$token]];
        case 'recording':
            $day = (new DateTimeImmutable('@' . $when['unix']))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('l, j F');
            return ['body' => [$first, $event, $day], 'buttons' => [$token]];
        case 'nudge':
        case 'nudge_video':
            // The worker puts the real coupon in the row (tg_nudge_coupon); previews use a sample.
            $code = (string) ($row['coupon_code'] ?? tg_nudge_code_base((string) ($row['name'] ?? '')));
            $until = (int) ($row['coupon_until'] ?? (rp_now($config) + TG_NUDGE_VALID));
            $time = (new DateTimeImmutable('@' . $until))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('g:i A') . ' IST';
            return ['body' => $template === 'nudge_video' ? [$first, $event, $code] : [$first, $event, $code, $time], 'buttons' => [$code]];
        default:
            return ['body' => [$first], 'buttons' => [$token]];
    }
}

/** One template value as Meta allows it: no new lines, tabs or runs of spaces, at most 100 characters. */
function tg_wa_param(string $v): string
{
    return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $v)), 0, 100);
}

/** The message as the buyer sees it, with the values filled in. For previews and notes. */
function tg_wa_render(array $config, string $template, array $values): array
{
    $t = tg_wa_templates($config)[$template];
    $body = preg_replace_callback('/\{\{(\d+)\}\}/', static fn($m) => (string) ($values['body'][(int) $m[1] - 1] ?? $m[0]), $t['body']);
    $buttons = [];
    foreach ($t['buttons'] as $i => $b) {
        $buttons[] = ['text' => $b['text'], 'url' => str_replace('{{1}}', (string) ($values['buttons'][$i] ?? '{{1}}'), $b['url'])];
    }
    $video = ($t['header'] ?? '') === 'VIDEO' ? (tg_wa_system_video($config, $template) ?: '-') : '';
    return ['body' => $body, 'video' => $video, 'footer' => TG_WA_FOOTER, 'buttons' => $buttons];
}

/**
 * Sends one approved template. Returns ok, id (Meta's message id), error and retry
 * (true when trying again later may work).
 */
function tg_wa_send(array $config, string $template, string $to, array $values): array
{
    $t = tg_wa_templates($config)[$template] ?? null;
    if ($t === null) {
        return ['ok' => false, 'id' => null, 'error' => 'Unknown WhatsApp template ' . $template, 'retry' => false];
    }
    $components = [];
    if (($t['header'] ?? '') === 'VIDEO') {
        $link = tg_wa_system_video($config, $template);
        if ($link === '') {
            return ['ok' => false, 'id' => null, 'error' => 'No video set for ' . $t['name'] . ' (Settings)', 'retry' => false];
        }
        $components[] = ['type' => 'header', 'parameters' => [['type' => 'video', 'video' => ['link' => $link]]]];
    }
    $components[] = [
        'type'       => 'body',
        'parameters' => array_map(static fn($v) => ['type' => 'text', 'text' => (string) $v], $values['body']),
    ];
    foreach ($values['buttons'] as $i => $v) {
        $components[] = ['type' => 'button', 'sub_type' => 'url', 'index' => (string) $i, 'parameters' => [['type' => 'text', 'text' => (string) $v]]];
    }
    [$status, $body] = tg_wa_graph($config, 'POST', rawurlencode((string) $config['whatsapp']['phone_number_id']) . '/messages', [
        'messaging_product' => 'whatsapp',
        'recipient_type'    => 'individual',
        'to'                => $to,
        'type'              => 'template',
        'template'          => [
            'name'       => $t['name'],
            'language'   => ['code' => (string) ($config['whatsapp']['language'] ?? 'en')],
            'components' => $components,
        ],
    ]);
    $id = (string) ($body['messages'][0]['id'] ?? '');
    if ($status >= 200 && $status < 300 && $id !== '') {
        return ['ok' => true, 'id' => $id, 'error' => null, 'retry' => false];
    }
    $error = tg_wa_error_text($config, $status, $body);
    error_log('whatsapp ' . $template . ' not sent: ' . $error);
    return ['ok' => false, 'id' => null, 'error' => $error, 'retry' => tg_wa_retryable($status, $body)];
}

/** A plain reply inside the 24 hours after someone wrote to us. True if Meta took it. See tg_wa_send_text_result. */
function tg_wa_send_text(array $config, string $to, string $text): bool
{
    return tg_wa_send_text_result($config, $to, $text)['ok'];
}

/**
 * What Meta says about each template in our language: name => status, category, reason,
 * quality (GREEN, YELLOW, RED or UNKNOWN) and id. Every page is read (tg_wa_template_list).
 * Null if Meta can't be read.
 */
function tg_wa_template_states(array $config): ?array
{
    $list = tg_wa_template_list($config);
    if ($list === null) {
        return null;
    }
    $language = (string) ($config['whatsapp']['language'] ?? 'en');
    $out = [];
    foreach ($list as $t) {
        if (($t['language'] ?? '') !== $language) {
            continue;
        }
        $out[(string) $t['name']] = [
            'status'   => (string) ($t['status'] ?? ''),
            'category' => (string) ($t['category'] ?? ''),
            'reason'   => (string) ($t['rejected_reason'] ?? ''),
            'quality'  => tg_wat_quality($t['quality_score'] ?? ''),
            'id'       => (string) ($t['id'] ?? ''),
        ];
    }
    // The worker can't ask Meta every 5 minutes, so the built-in ones are kept for it (tg_nudge_template).
    $mine = [];
    foreach (tg_wa_templates($config) as $t) {
        if (isset($out[$t['name']])) {
            $mine[$t['name']] = ['status' => strtoupper($out[$t['name']]['status']), 'category' => strtoupper($out[$t['name']]['category'])];
        }
    }
    if (!empty($config['sent_dir'])) {
        @file_put_contents(tg_wa_states_file($config), json_encode($mine, JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
    return $out;
}

/** Meta's request body for one template, as it is submitted for review. */
function tg_wa_template_request(array $config, array $t, ?string $handle = null): array
{
    $buttons = [];
    foreach ($t['buttons'] as $b) {
        $buttons[] = ['type' => 'URL', 'text' => $b['text'], 'url' => $b['url'], 'example' => [$b['example']]];
    }
    return [
        'name'       => $t['name'],
        'language'   => (string) ($config['whatsapp']['language'] ?? 'en'),
        'category'   => (string) ($t['category'] ?? 'UTILITY'),
        'components' => [
            ...(($t['header'] ?? '') === 'VIDEO' ? [['type' => 'HEADER', 'format' => 'VIDEO', 'example' => ['header_handle' => [(string) $handle]]]] : []),
            ['type' => 'BODY', 'text' => $t['body'], 'example' => ['body_text' => [$t['example']]]],
            ['type' => 'FOOTER', 'text' => TG_WA_FOOTER],
            ...($buttons !== [] ? [['type' => 'BUTTONS', 'buttons' => $buttons]] : []),
        ],
    ];
}

/**
 * Sends every template Meta doesn't have yet for review. Ones already there are left
 * alone. Returns a list of [label, outcome] for the dashboard, or null if Meta can't be read.
 */
function tg_wa_submit_templates(array $config): ?array
{
    $have = tg_wa_template_states($config);
    if ($have === null) {
        return null;
    }
    $out = [];
    foreach (tg_wa_templates($config) as $key => $t) {
        if (isset($have[$t['name']])) {
            $out[] = [$t['label'], 'already with Meta (' . strtolower($have[$t['name']]['status']) . ')'];
            continue;
        }
        $handle = null;
        if (($t['header'] ?? '') === 'VIDEO') {
            // Needs its video first: set in Settings, then uploaded to Meta as the sample.
            $video = tg_wa_system_video($config, (string) $key);
            if ($video === '') {
                $out[] = [$t['label'], 'waiting: set its video link in Settings first'];
                continue;
            }
            $up = tg_wa_upload_sample($config, $video);
            if ($up['handle'] === null) {
                $out[] = [$t['label'], 'not submitted: ' . $up['error']];
                continue;
            }
            $handle = $up['handle'];
        }
        [$status, $body] = tg_wa_graph($config, 'POST', rawurlencode((string) $config['whatsapp']['waba_id']) . '/message_templates', tg_wa_template_request($config, $t, $handle));
        $out[] = [$t['label'], $status >= 200 && $status < 300
            ? 'submitted (' . strtolower((string) ($body['status'] ?? 'pending')) . ')'
            : 'refused: ' . tg_wa_error_text($config, $status, $body)];
    }
    return $out;
}

// ---------------------------------------------------------------------------
// What Meta tells us (called by ../whatsapp/webhook.php)
// ---------------------------------------------------------------------------

/** Delivery news for one message we sent: sent, delivered, read or failed. */
function tg_wa_status(PDO $pdo, array $s): void
{
    $id = (string) ($s['id'] ?? '');
    $state = (string) ($s['status'] ?? '');
    if ($id === '' || strlen($id) > 128) {
        return;
    }
    $at = tg_ist((int) ($s['timestamp'] ?? time()));
    if ($state === 'delivered') {
        $pdo->prepare("UPDATE outbox SET delivered_at = COALESCE(delivered_at, ?) WHERE provider_id = ?")->execute([$at, $id]);
        $pdo->prepare("UPDATE wa_messages SET delivered_at = COALESCE(delivered_at, ?), status = IF(status = 'sent', 'delivered', status)
            WHERE wa_id = ? AND direction = 'out'")->execute([$at, $id]);
    } elseif ($state === 'read') {
        $pdo->prepare("UPDATE outbox SET delivered_at = COALESCE(delivered_at, ?), read_at = COALESCE(read_at, ?) WHERE provider_id = ?")
            ->execute([$at, $at, $id]);
        $pdo->prepare("UPDATE wa_messages SET delivered_at = COALESCE(delivered_at, ?), read_at = COALESCE(read_at, ?), status = 'read', error = NULL
            WHERE wa_id = ? AND direction = 'out'")->execute([$at, $at, $id]);
    } elseif ($state === 'failed') {
        $e = $s['errors'][0] ?? [];
        $details = (string) ($e['error_data']['details'] ?? '');
        $why = 'WhatsApp ' . (int) ($e['code'] ?? 0) . ': ' . (string) ($e['title'] ?? ($e['message'] ?? 'not delivered'))
            . ($details !== '' ? ' (' . $details . ')' : '');
        // Only a message that wasn't delivered can fail; a late "failed" never undoes "read".
        $pdo->prepare("UPDATE outbox SET status = 'failed', last_error = ? WHERE provider_id = ? AND read_at IS NULL")
            ->execute([mb_substr($why, 0, 255), $id]);
        // In a broadcast, a failure about one person shows on its page, not in an alert email.
        $code = (int) ($e['code'] ?? 0);
        if (isset(TG_WA_PERSON_ERRORS[$code])) {
            $pdo->prepare("UPDATE outbox SET alerted_at = COALESCE(alerted_at, ?), last_error = ? WHERE provider_id = ? AND source IS NOT NULL AND read_at IS NULL")
                ->execute([$at, TG_WA_PERSON_ERRORS[$code], $id]);
        }
        if ($code === 131050) {
            $to = tg_wa_value($pdo, 'SELECT to_addr FROM outbox WHERE provider_id = ? AND read_at IS NULL LIMIT 1', [$id]);
            if (is_string($to) && $to !== '') {
                tg_wa_set_marketing_off($pdo, $to, (int) ($s['timestamp'] ?? time()));
            }
        }
        $pdo->prepare("UPDATE wa_messages SET status = 'failed', error = ? WHERE wa_id = ? AND direction = 'out' AND read_at IS NULL")
            ->execute([mb_substr($why, 0, 255), $id]);
        tg_wa_confirm_fallback($pdo, $id, (int) ($s['timestamp'] ?? time()));
    }
}

/**
 * The seat confirmation with the video failed after Meta took it (say the video could not be
 * fetched, 131053): the plain confirmation is queued for the next worker run, once per booking
 * (dedupe wa:confirm:b<id>:plain), so the buyer still gets one. Its row carries {"plain":1}.
 */
function tg_wa_confirm_fallback(PDO $pdo, string $waId, int $ts): void
{
    $q = $pdo->prepare("SELECT o.id, o.booking_id, o.to_addr, b.session_at FROM outbox o JOIN wa_messages m ON m.wa_id = o.provider_id AND m.direction = 'out'
        JOIN bookings b ON b.id = o.booking_id
        WHERE o.provider_id = ? AND o.template = 'confirm' AND o.booking_id IS NOT NULL AND o.status = 'failed' AND m.template = ? LIMIT 1");
    $q->execute([$waId, 'mc_seat_confirmed_video']);
    $row = $q->fetch();
    // Never once the class has started: "joining link at 2:45 PM" would be wrong by then (QA, 12 Dec).
    // Like the first one, it may go for 6 hours at most, and never after the start.
    // (tg_unix lives in outbox.php, which the webhook doesn't load.)
    $start = $row ? (new DateTimeImmutable((string) $row['session_at'], new DateTimeZone('Asia/Kolkata')))->getTimestamp() : 0;
    if (!$row || $ts >= $start) {
        return;
    }
    $ins = $pdo->prepare("INSERT INTO outbox (dedupe_key, channel, template, booking_id, to_addr, due_at, expires_at, params)
        VALUES (?, 'whatsapp', 'confirm', ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id");
    $ins->execute(['wa:confirm:b' . (int) $row['booking_id'] . ':plain', (int) $row['booking_id'], (string) $row['to_addr'],
        tg_ist($ts), tg_ist(min($ts + 6 * 3600, $start)), json_encode(['plain' => 1])]);
    // Every time, as Meta may repeat the news and each repeat rewrites last_error above.
    $pdo->prepare("UPDATE outbox SET last_error = CONCAT(LEFT(COALESCE(last_error, ''), 200), ' · the plain confirmation goes instead')
        WHERE id = ? AND COALESCE(last_error, '') NOT LIKE '%plain confirmation goes instead%'")->execute([(int) $row['id']]);
}

/** True if this number's latest word to us was STOP (and not START since). */
function tg_wa_opted_out(PDO $pdo, string $number): bool
{
    $q = $pdo->prepare("SELECT kind FROM wa_inbound WHERE phone = ? AND kind IN ('stop', 'start') ORDER BY id DESC LIMIT 1");
    $q->execute([$number]);
    return $q->fetchColumn() === 'stop';
}

/** The buyers and leads with this number (the form keeps 10 digits, Meta sends 91 in front). */
function tg_wa_contacts(PDO $pdo, string $number): array
{
    $ten = substr($number, -10);
    $q = $pdo->prepare('SELECT id, name, email, phone FROM contacts WHERE phone = ? OR phone = ? ORDER BY id DESC LIMIT 5');
    $q->execute([$number, $ten]);
    return $q->fetchAll();
}

/**
 * Records a STOP or START for a number, from WhatsApp or from the dashboard: the opt-out
 * on every contact with that number, and their queued WhatsApp messages. STOP cancels
 * them (broadcast and rule messages too, by number); START brings back only booking
 * messages STOP cancelled whose time has not passed. Returns the contact ids touched.
 */
function tg_wa_apply_stop(PDO $pdo, array $config, string $number, string $kind, int $now): array
{
    $ids = array_map('intval', array_column(tg_wa_contacts($pdo, $number), 'id'));
    if ($kind === 'stop') {
        // Broadcast and rule messages waiting for this number never go. They keep their own
        // reason, so a later START does not bring them back (only booking messages return).
        $pdo->prepare("UPDATE outbox SET status = 'cancelled', last_error = 'Said STOP before it was sent'
            WHERE channel = 'whatsapp' AND status = 'queued' AND source IS NOT NULL AND to_addr = ?")->execute([$number]);
    }
    if ($ids) {
        $in = implode(',', $ids);
        if ($kind === 'stop') {
            $pdo->prepare("UPDATE contacts SET wa_optout_at = COALESCE(wa_optout_at, ?) WHERE id IN ({$in})")->execute([tg_ist($now)]);
            $pdo->exec("UPDATE outbox o JOIN bookings b ON b.id = o.booking_id SET o.status = 'cancelled', o.last_error = 'Replied STOP on WhatsApp'
                WHERE o.channel = 'whatsapp' AND o.status = 'queued' AND b.contact_id IN ({$in})");
        } else {
            $pdo->exec("UPDATE contacts SET wa_optout_at = NULL WHERE id IN ({$in})");
            // Reminders still ahead of them come back; ones whose time passed stay stopped.
            $pdo->prepare("UPDATE outbox o JOIN bookings b ON b.id = o.booking_id SET o.status = 'queued', o.last_error = NULL
                WHERE o.channel = 'whatsapp' AND o.status = 'cancelled' AND o.last_error = 'Replied STOP on WhatsApp'
                AND o.source IS NULL AND o.expires_at > ? AND b.contact_id IN ({$in})")->execute([tg_ist(rp_now($config))]);
        }
    }
    return $ids;
}

/**
 * One message someone sent us. It is recorded once by its id (wa_inbound, no text) and
 * stored with its text in the inbox (wa_messages). Returns what to do once Meta has its
 * answer: ['kind' => stop|start|reply|skip, 'from', 'name', 'text', 'contacts',
 * 'wa_contact_id', 'wa_id'], or null for a repeat.
 */
function tg_wa_inbound(PDO $pdo, array $config, array $m, array $profiles): ?array
{
    $id = (string) ($m['id'] ?? '');
    $from = tg_wa_number((string) ($m['from'] ?? ''));
    if ($id === '' || strlen($id) > 128 || $from === null) {
        return null;
    }
    $type = (string) ($m['type'] ?? '');
    $text = match ($type) {
        'text'        => (string) ($m['text']['body'] ?? ''),
        'button'      => (string) ($m['button']['text'] ?? ''),
        'interactive' => (string) ($m['interactive']['button_reply']['title'] ?? ($m['interactive']['list_reply']['title'] ?? '')),
        default       => '',
    };
    $word = trim(mb_strtolower(preg_replace('/[^\p{L}\p{N}\s]/u', '', $text) ?? ''));
    $word = preg_replace('/\s+/', ' ', $word);
    $kind = in_array($word, TG_WA_STOP_WORDS, true) ? 'stop'
        : (in_array($word, TG_WA_START_WORDS, true) ? 'start'
        : (in_array($type, ['reaction', 'system', 'unsupported', 'ephemeral', 'request_welcome'], true) ? 'skip' : 'reply'));
    $sentAt = (int) ($m['timestamp'] ?? time());

    // The message id makes Meta's repeats harmless.
    $add = $pdo->prepare('INSERT INTO wa_inbound (wa_id, phone, kind, received_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id');
    $add->execute([$id, $from, $kind, tg_ist($sentAt)]);
    if ($add->rowCount() !== 1) {
        return null;
    }

    $contacts = tg_wa_contacts($pdo, $from);
    if ($kind === 'stop' || $kind === 'start') {
        $ids = tg_wa_apply_stop($pdo, $config, $from, $kind, time());
        tg_audit($config, 'system', 'whatsapp_' . $kind, tg_wa_pretty($from) . ($ids ? ' (contact ' . implode(', ', $ids) . ')' : ' (not a contact)'));
    }

    $profile = '';
    foreach ($profiles as $p) {
        if (is_array($p) && tg_wa_number((string) ($p['wa_id'] ?? '')) === $from) {
            $profile = rp_clean($p['profile']['name'] ?? '', 80);
        }
    }
    $caption = in_array($type, ['image', 'video', 'document'], true) ? trim((string) ($m[$type]['caption'] ?? '')) : '';
    $label = $text !== '' ? $text : match ($type) {
        'image' => '[a photo]', 'video' => '[a video]', 'audio' => '[a voice note]', 'document' => '[a document]',
        'sticker' => '[a sticker]', 'location' => '[a location]', 'contacts' => '[a contact card]', default => '[' . $type . ' message]',
    } . ($caption !== '' ? ' ' . $caption : '');

    // The inbox keeps the words for 30 days. Reactions and system notices are left out.
    $waContactId = tg_wa_contact_id($pdo, $from, rp_now($config), $profile);
    if ($kind !== 'skip') {
        $logKind = $kind === 'stop' || $kind === 'start' ? $kind
            : (in_array($type, ['text', 'image', 'video', 'audio', 'document', 'sticker', 'location', 'contacts', 'button', 'interactive'], true) ? $type : 'other');
        $messageId = tg_wa_log_in($pdo, $waContactId, ['id' => $id, 'timestamp' => $sentAt], $logKind, $label, tg_wa_extra_in($m));
    }
    // words: what they typed (or a caption), for keyword rules; never a label such as "[a photo]".
    return ['kind' => $kind, 'from' => $from, 'name' => $profile, 'text' => mb_substr($label, 0, 2000), 'contacts' => $contacts,
        'wa_contact_id' => $waContactId, 'wa_id' => $id, 'words' => mb_substr($text !== '' ? $text : $caption, 0, 2000),
        'message_id' => $messageId ?? 0, 'sent_at' => $sentAt];
}

/** The email Deenu gets for a WhatsApp message, because this number has no app to read it in. */
function tg_wa_reply_email(array $config, array $r, array $bookings): array
{
    $who = $r['name'] !== '' ? $r['name'] : 'Someone';
    $lines = [
        $who . ' wrote to the business WhatsApp (' . tg_wa_pretty($r['from']) . '):', '',
        $r['text'], '',
    ];
    if ($bookings) {
        $lines[] = 'Who this is:';
        foreach ($bookings as $b) {
            $lines[] = '- ' . $b['name'] . ' <' . $b['email'] . '>, ' . ($b['status'] === 'paid' ? 'paid' : 'not paid')
                . ($b['session_at'] ? ', session ' . (new DateTimeImmutable($b['session_at']))->format('D j M') : '');
        }
        $lines[] = '';
    } else {
        $lines[] = 'This number is not a buyer or lead. It may be a portfolio enquiry.';
        $lines[] = '';
    }
    $lines[] = 'This number runs on the WhatsApp API only, so the message is not on any phone.';
    if (!empty($r['wa_contact_id'])) {
        // Our own row id, never the phone number, so the link says nothing about who it is.
        $lines[] = 'Answer in the dashboard: ' . tg_site($config) . '/api/admin/?view=inbox&c=' . (int) $r['wa_contact_id'];
    }
    $lines[] = 'Reply from your own WhatsApp: https://wa.me/' . $r['from'];
    return ['subject' => 'WhatsApp from ' . $who . ' (' . tg_wa_pretty($r['from']) . ')', 'body' => implode("\n", $lines)];
}

/** Bookings for the contacts behind a number, newest first, for the reply email. */
function tg_wa_bookings(PDO $pdo, array $contacts): array
{
    $ids = array_map('intval', array_column($contacts, 'id'));
    if (!$ids) {
        return [];
    }
    return $pdo->query('SELECT c.name, c.email, b.status, b.session_at FROM bookings b JOIN contacts c ON c.id = b.contact_id
        WHERE b.contact_id IN (' . implode(',', $ids) . ") AND b.product NOT LIKE '" . TG_RECORDING_PREFIX . "%' ORDER BY b.id DESC LIMIT 3")->fetchAll();
}
