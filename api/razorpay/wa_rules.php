<?php
/**
 * WhatsApp automations (schema version 10): rules that send one approved template, or
 * for a keyword a short text, when something happens. Required by whatsapp.php, so the
 * worker, the webhook and the dashboard share it.
 *
 * A rule is a trigger (someone paid, a checkout was not paid, X hours before or after the
 * class, joined or not, a tag added, a keyword in a message), a wait, a template and an
 * optional audience filter. The worker (step 2c, tg_rules_plan) turns each trigger into
 * one bulk outbox row per person (source 'automation', source_id the rule, booking_id
 * NULL), so the daily limit, quiet hours, pause, the test list, STOP, consent, the
 * template's status, retries and the send log all apply exactly as for broadcasts
 * (tg_outbox_bulk in outbox.php). Keyword rules run in the webhook (tg_rules_keyword).
 *
 * Only things that happen after a rule was switched on count, and only within the last
 * 24 hours: switching a rule on never reaches back. One message per rule per person and
 * event, by the dedupe key.
 *
 * The built-in booking messages (confirmation, reminders, checkout coupon) are not rules:
 * they stay in code and show on the Automations page as locked rows.
 */

/** What can start a rule, in the words the form shows. */
const TG_RULE_TRIGGERS = [
    'paid'           => 'Someone pays for a seat',
    'addon_paid'     => 'Someone pays with the add-on',
    'unpaid'         => 'A checkout is not paid after some minutes',
    'lead_before'    => 'Some hours before the next class: leads who have not paid',
    'before_session' => 'Some hours before the class',
    'after_session'  => 'Some hours after the class ends',
    'joined'         => 'The class ends: people who opened their join link',
    'not_joined'     => 'The class ends: people who did not open their join link',
    'tag_added'      => 'A tag is added to someone in the inbox',
    'keyword'        => 'Someone sends a message with a keyword',
];
/** The class runs 3 hours: "after the class" counts from here. */
const TG_RULE_CLASS_LENGTH = 3 * 3600;
/** A trigger older than this is never acted on (and never before the rule was switched on). */
const TG_RULE_LOOKBACK = 86400;
/** A rule's message may go up to this long after its time, then it is dropped and shown as not sent. */
const TG_RULE_EXPIRY = 86400;
/** One keyword reply per rule per number in this long. */
const TG_RULE_KEYWORD_GAP = 6 * 3600;
/** The longest wait after a trigger: 7 days. */
const TG_RULE_DELAY_MAX = 7 * 1440;
/** Keywords: how many, how long each, and in all. */
const TG_RULE_KEYWORDS_MAX = 10;
const TG_RULE_KEYWORD_MIN = 2;
const TG_RULE_KEYWORD_LEN = 30;
const TG_RULE_VALUE_MAX = 320;
/** The unpaid statuses: a checkout that never became a paid seat (the same as the broadcast audience). */
const TG_RULE_UNPAID = ['started', 'failed', 'order_failed'];
/** A lead (an unpaid checkout) stays in the automatic messages this long after their last try. */
const TG_RULE_LEAD_SECONDS = 7 * 86400;
/** A lead's last message may still go this long after their 7 days (a message due on day 7 gets an hour). */
const TG_RULE_LEAD_GRACE = 3600;
/** The longest wait for "checkout not paid": 7 days, in minutes. */
const TG_RULE_UNPAID_MAX = 7 * 1440;
/** A funnel rule skips someone who got another funnel message this recently. */
const TG_RULE_FUNNEL_GAP = 20 * 3600;

/**
 * The WhatsApp video funnel (plan: docs/whatsapp-video-funnel.md, 1 Dec 2026): ready-made
 * rules, seeded off by store.php (version 14) and deletable. L1 is the built-in checkout
 * coupon (its video version is mc_fv_l1_coupon), so it is not a rule. Times count back from
 * Sunday 3 PM: 125 hours before is Tuesday 10 AM. B1 and A1 are not marked funnel, so the
 * welcome and the thank-you never push the next morning's video out of the 20 hours.
 * "Make its template" writes the step's draft from docs/whatsapp-video-funnel-scripts.md
 * (section 3): name, category, words, variables and buttons, with a video header whose link
 * is added once the video is on Bunny ('video' names the file to record). {site} in a link
 * becomes the site's address. Every link carries utm_source=whatsapp&utm_medium=funnel.
 */
const TG_RULE_FUNNEL_LEAD_FIELDS = ['first_name', 'next_session'];
const TG_RULE_FUNNEL = [
    'funnel_l2' => ['step' => 'L2', 'name' => 'Funnel L2: What you\'ll build', 'trigger' => 'unpaid', 'value' => '1440', 'delay' => 0, 'audience' => [], 'funnel' => true,
        'about' => 'A day after an unpaid checkout: the raw-to-final video, with the next session\'s date. Marketing.',
        'template' => ['name' => 'mc_fv_l2_build', 'category' => 'MARKETING', 'video' => 'mc-fv-l2-v1.mp4',
            'body' => "Hi {{1}}, this is what you will learn in 3 hours: a raw clip turned into a finished reel, edited with Claude while you make every call.\n\nThe next live session is on {{2}}, on Zoom. Tap below to see the full plan for the day.",
            'examples' => ['Priya', 'Sunday 6 Dec, 3 PM IST'], 'fields' => TG_RULE_FUNNEL_LEAD_FIELDS,
            'buttons' => [['type' => 'URL', 'text' => 'See the masterclass', 'url' => '{site}/masterclass/?utm_source=whatsapp&utm_medium=funnel&utm_campaign=l2']]]],
    'funnel_l3' => ['step' => 'L3', 'name' => 'Funnel L3: Never edited before', 'trigger' => 'unpaid', 'value' => '2880', 'delay' => 0, 'audience' => [], 'funnel' => true,
        'about' => 'Two days after an unpaid checkout: beginners welcome, creators\' reels. Marketing. On session day the L4 message goes instead.',
        'template' => ['name' => 'mc_fv_l3_beginners', 'category' => 'MARKETING', 'video' => 'mc-fv-l3-v1.mp4',
            'body' => "Hi {{1}}, never edited a video before? That is fine. You tell Claude what you want in plain English, and it does the cutting, captions and graphics. No Premiere Pro and no coding.\n\nThe next live session is on {{2}}, on Zoom. All you need is a laptop and a paid Claude plan.",
            'examples' => ['Priya', 'Sunday 6 Dec, 3 PM IST'], 'fields' => TG_RULE_FUNNEL_LEAD_FIELDS,
            'buttons' => [['type' => 'URL', 'text' => 'Save my seat', 'url' => '{site}/masterclass/?utm_source=whatsapp&utm_medium=funnel&utm_campaign=l3']]]],
    'funnel_l4' => ['step' => 'L4', 'name' => 'Funnel L4: We start today', 'trigger' => 'lead_before', 'value' => '5', 'delay' => 0, 'audience' => [], 'funnel' => true,
        'about' => 'Session day at 10 AM, to leads from the last 7 days who have not paid: last call, with their ₹200 coupon (the one they have, or a new one). Marketing.',
        'template' => ['name' => 'mc_fv_l4_today', 'category' => 'MARKETING', 'video' => 'mc-fv-l4-v1.mp4',
            'body' => "Hi {{1}}, the masterclass is today, {{2}}, live on Zoom.\n\nYour ₹200 coupon is {{3}}. It works one time. Bookings close 15 minutes before we start. Tap below and your coupon is already applied.",
            'examples' => ['Priya', 'Sunday 6 Dec, 3 PM IST', 'PRIYA200'], 'fields' => ['first_name', 'next_session', 'coupon'],
            'buttons' => [['type' => 'URL', 'text' => 'Save my seat', 'url' => '{site}/masterclass/?utm_source=whatsapp&utm_medium=funnel&utm_campaign=l4&coupon={{1}}',
                'field' => 'coupon', 'value' => 'PRIYA200']]]],
    'funnel_b1' => ['step' => 'B1', 'name' => 'Funnel B1: Welcome to the batch', 'trigger' => 'paid', 'value' => '', 'delay' => 30, 'audience' => [], 'funnel' => false,
        'about' => '30 minutes after paying: welcome, and what happens next. Utility.',
        'template' => ['name' => 'mc_fv_b1_welcome', 'category' => 'UTILITY', 'video' => 'mc-fv-b1-v1.mp4',
            'body' => "Hi {{1}}, welcome to the batch for {{2}}. In this short video Deenu explains what happens between now and the class.\n\nTo join the WhatsApp community for buyers, tap \"WhatsApp community\" in your seat confirmation message.",
            'examples' => ['Priya', 'Sunday 6 Dec, 3 PM IST'], 'fields' => ['first_name', 'session'], 'buttons' => []]],
    'funnel_b2' => ['step' => 'B2', 'name' => 'Funnel B2: 10-minute setup', 'trigger' => 'before_session', 'value' => '125', 'delay' => 0, 'audience' => [], 'funnel' => true,
        'about' => 'Tuesday 10 AM before the class: what to have ready. Utility.',
        'template' => ['name' => 'mc_fv_b2_setup', 'category' => 'UTILITY', 'video' => 'mc-fv-b2-v1.mp4',
            'body' => "Hi {{1}}, here is the 10-minute setup to finish before your masterclass on {{2}}:\n\n1. A paid Claude plan (Pro or higher), signed in on your laptop\n2. The Zoom app on your laptop\n3. A folder with 3 reels you like, plus a raw clip of your own if you have one\n\nWe install Claude Code together during the session, on Mac and Windows.",
            'examples' => ['Priya', 'Sunday 6 Dec, 3 PM IST'], 'fields' => ['first_name', 'session'], 'buttons' => []]],
    'funnel_b3' => ['step' => 'B3', 'name' => 'Funnel B3: 3 hooks with Claude', 'trigger' => 'before_session', 'value' => '101', 'delay' => 0, 'audience' => [], 'funnel' => true,
        'about' => 'Wednesday 10 AM: one thing to try. Utility (Meta may move it to marketing; it still sends).',
        'template' => ['name' => 'mc_fv_b3_hooks', 'category' => 'UTILITY', 'video' => 'mc-fv-b3-v1.mp4',
            'body' => "Hi {{1}}, one thing to try before {{2}}: paste the script of any video into Claude and add this line:\n\n\"Give me 3 hook options for the first line of this video. Each under 12 words.\"\n\nThen ask Claude why its best option beats the other two. The video shows how.",
            'examples' => ['Priya', 'Sunday 6 Dec, 3 PM IST'], 'fields' => ['first_name', 'session'], 'buttons' => []]],
    'funnel_b4' => ['step' => 'B4', 'name' => 'Funnel B4: Creators\' reels', 'trigger' => 'before_session', 'value' => '77', 'delay' => 0, 'audience' => [], 'funnel' => true,
        'about' => 'Thursday 10 AM: reels edited with Claude by creators (a second export of the L3 take). Utility.',
        'template' => ['name' => 'mc_fv_b4_creators', 'category' => 'UTILITY', 'video' => 'mc-fv-b4-v1.mp4',
            'body' => "Hi {{1}}, these reels were edited with Claude by creators who use the workflow you will learn on {{2}}.\n\nYou don't need any editing experience. Bring your laptop and we start from zero.",
            'examples' => ['Priya', 'Sunday 6 Dec, 3 PM IST'], 'fields' => ['first_name', 'session'], 'buttons' => []]],
    'funnel_b5' => ['step' => 'B5', 'name' => 'Funnel B5: Sunday\'s sneak peek', 'trigger' => 'before_session', 'value' => '53', 'delay' => 0, 'audience' => [], 'funnel' => true,
        'about' => 'Friday 10 AM: the edit we build together. Utility.',
        'template' => ['name' => 'mc_fv_b5_preview', 'category' => 'UTILITY', 'video' => 'mc-fv-b5-v1.mp4',
            'body' => "Hi {{1}}, here is a look at the edit we will build together on {{2}}: one video from raw clip to final render, with cuts, captions, B-roll, graphics and sound.\n\nYou will do each step yourself on your own laptop.",
            'examples' => ['Priya', 'Sunday 6 Dec, 3 PM IST'], 'fields' => ['first_name', 'session'], 'buttons' => []]],
    'funnel_b6' => ['step' => 'B6', 'name' => 'Funnel B6: Tomorrow\'s checklist', 'trigger' => 'before_session', 'value' => '29', 'delay' => 0, 'audience' => [], 'funnel' => true,
        'about' => 'Saturday 10 AM: laptop charged, signed in, join 5 minutes early. Utility.',
        'template' => ['name' => 'mc_fv_b6_checklist', 'category' => 'UTILITY', 'video' => 'mc-fv-b6-v1.mp4',
            'body' => "Hi {{1}}, your masterclass is tomorrow, {{2}}. Please check these today:\n\n- Laptop charged, with the charger nearby\n- Signed in to Claude and Zoom\n- Your folder of reels on the desktop\n\nYour personal joining link comes here 15 minutes before we start. Please join 5 minutes early.",
            'examples' => ['Priya', 'Sunday 6 Dec, 3 PM IST'], 'fields' => ['first_name', 'session'], 'buttons' => []]],
    'funnel_a1_addon' => ['step' => 'A1', 'name' => 'Funnel A1: Thank you (add-on)', 'trigger' => 'after_session', 'value' => '2', 'delay' => 0, 'audience' => ['addon' => 'yes'], 'funnel' => false,
        'about' => 'Sunday 8 PM, people with the add-on: thank you, the recording and the Vault are on their way. Marketing.',
        'template' => ['name' => 'mc_fv_a1_thanks_addon', 'category' => 'MARKETING', 'video' => 'mc-fv-a1-v1.mp4',
            'body' => "Hi {{1}}, thank you for spending your Sunday with us at the {{2}}.\n\nYour recording and The AI Editor's Vault are on their way. They will reach you here and by email as soon as the recording is ready.",
            'examples' => ['Priya', 'AI Video Editing Masterclass'], 'fields' => ['first_name', 'event'], 'buttons' => []]],
    'funnel_a1_offer' => ['step' => 'A1', 'name' => 'Funnel A1: Thank you (no add-on)', 'trigger' => 'after_session', 'value' => '2', 'delay' => 0, 'audience' => ['addon' => 'no'], 'funnel' => false,
        'about' => 'Sunday 8 PM, people without the add-on: thank you, and the recording with the Vault. Marketing. Overlaps "Recording offer after class": switch on one of the two.',
        'template' => ['name' => 'mc_fv_a1_thanks_recording', 'category' => 'MARKETING', 'video' => 'mc-fv-a1-v1.mp4',
            'body' => "Hi {{1}}, thank you for spending your Sunday with us at the {{2}}.\n\nWant to watch it again? The full recording comes with The AI Editor's Vault: 125+ ready-to-use styles, skills and prompts, for ₹499.",
            'examples' => ['Priya', 'AI Video Editing Masterclass'], 'fields' => ['first_name', 'event'],
            'buttons' => [['type' => 'URL', 'text' => 'Get the recording', 'url' => '{site}/recording/buy/?utm_source=whatsapp&utm_medium=funnel&utm_campaign=a1']]]],
    'funnel_a2' => ['step' => 'A2', 'name' => 'Funnel A2: Your first challenge', 'trigger' => 'after_session', 'value' => '16', 'delay' => 0, 'audience' => [], 'funnel' => true,
        'about' => 'Monday 10 AM: edit one video, tag @neuraltech.ai, and how was the session (three quick replies). Marketing.',
        'template' => ['name' => 'mc_fv_a2_challenge', 'category' => 'MARKETING', 'video' => 'mc-fv-a2-v1.mp4',
            'body' => "Hi {{1}}, here is your first challenge: edit one video with Claude this week, post it on Instagram and tag @neuraltech.ai. Deenu will share the best ones on his story.\n\nAnd how was the session for you? Tap a button or reply in a line.",
            'examples' => ['Priya'], 'fields' => ['first_name'],
            'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Loved it'], ['type' => 'QUICK_REPLY', 'text' => 'It was good'], ['type' => 'QUICK_REPLY', 'text' => 'I got stuck']]]],
];

/** A ready-made rule's definition (the two older presets, or a funnel step), or null. */
function tg_rule_preset(string $key): ?array
{
    return TG_RULE_PRESETS[$key] ?? TG_RULE_FUNNEL[$key] ?? null;
}

/** True for a ready-made funnel rule, which can be deleted (the two older presets can't). */
function tg_rule_is_funnel_preset(?string $key): bool
{
    return $key !== null && isset(TG_RULE_FUNNEL[$key]);
}

/**
 * The ready-made rules (seeded off in store.php by their key). Each suggests a template
 * that "Make its template" writes as a draft, with the link button left empty, so the
 * checks fail until Deenu adds his own page. Nothing is invented: no price, no link.
 */
const TG_RULE_PRESETS = [
    'recording_offer' => [
        'about'    => 'Two hours after the class ends, people who paid without the add-on get one message about the recording and the Vault. A marketing template.',
        'template' => [
            'name'     => 'recording_offer',
            'category' => 'MARKETING',
            'body'     => "Hi {{1}}, thank you for joining the {{2}} today. The full recording and the AI Editor's Vault are ready if you want to watch it again at your own pace. Tap below to get them.",
            'examples' => ['Priya', 'AI Video Editing Masterclass'],
            'fields'   => ['first_name', 'event'],
            'button'   => 'Get the recording',
        ],
    ],
    'feedback' => [
        'about'    => 'A day after the class ends, people who opened their join link are asked how it went. A utility template; Meta may call it marketing.',
        'template' => [
            'name'     => 'class_feedback',
            'category' => 'UTILITY',
            'body'     => "Hi {{1}}, thank you for attending the {{2}}. Could you tell us how it went? It takes two minutes and helps us make the next class better.",
            'examples' => ['Priya', 'AI Video Editing Masterclass'],
            'fields'   => ['first_name', 'event'],
            'button'   => 'Give feedback',
        ],
    ],
];

/** A rule's audience with every value checked: tag_in, tag_out, addon ('', 'yes' or 'no'), offers_box. */
function tg_rule_clean_audience(array $a): array
{
    $tag = static function ($v): string {
        $v = strtolower(trim(is_scalar($v) ? (string) $v : ''));
        return preg_match('/^[a-z0-9][a-z0-9-]{0,29}$/', $v) ? $v : '';
    };
    $addon = is_scalar($a['addon'] ?? null) ? (string) $a['addon'] : '';
    return [
        'tag_in'     => $tag($a['tag_in'] ?? ''),
        'tag_out'    => $tag($a['tag_out'] ?? ''),
        'addon'      => in_array($addon, ['yes', 'no'], true) ? $addon : '',
        'offers_box' => !empty($a['offers_box']),
    ];
}

/** The audience in a few words: "Everyone it applies to", or "without the add-on, tag vip". */
function tg_rule_audience_text(array $a): string
{
    $a = tg_rule_clean_audience($a);
    $parts = [];
    if ($a['addon'] !== '') {
        $parts[] = $a['addon'] === 'yes' ? 'with the add-on' : 'without the add-on';
    }
    if ($a['tag_in'] !== '') {
        $parts[] = 'tag ' . $a['tag_in'];
    }
    if ($a['tag_out'] !== '') {
        $parts[] = 'not tag ' . $a['tag_out'];
    }
    if ($a['offers_box']) {
        $parts[] = 'ticked the offers box';
    }
    return $parts ? ucfirst(implode(', ', $parts)) : 'Everyone it applies to';
}

/** A rule row with its JSON decoded, or null. */
function tg_rule_get(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    try {
        $q = $pdo->prepare('SELECT * FROM wa_rules WHERE id = ?');
        $q->execute([$id]);
        $r = $q->fetch();
    } catch (Throwable $e) {
        return null;
    }
    return $r ? tg_rule_decode($r) : null;
}

function tg_rule_decode(array $r): array
{
    $fields = json_decode((string) ($r['fields'] ?? ''), true);
    $r['fields'] = [
        'fields' => is_array($fields['fields'] ?? null) ? $fields['fields'] : [],
        'fixed'  => is_array($fields['fixed'] ?? null) ? $fields['fixed'] : [],
    ];
    $aud = json_decode((string) ($r['audience'] ?? ''), true);
    $r['audience'] = tg_rule_clean_audience(is_array($aud) ? $aud : []);
    foreach (['id', 'delay_minutes', 'enabled', 'sent', 'funnel'] as $k) {
        $r[$k] = (int) ($r[$k] ?? 0);
    }
    $r['template_id'] = $r['template_id'] !== null ? (int) $r['template_id'] : null;
    return $r;
}

/** The rule's template with its fields applied, or null when it has none or it is gone. */
function tg_rule_template(PDO $pdo, array $r): ?array
{
    if (empty($r['template_id'])) {
        return null;
    }
    $t = tg_wat_get($pdo, (int) $r['template_id']);
    return $t === null ? null : tg_bc_apply_fields($t, $r['fields']['fields']);
}

/** The keywords in a stored value: lowercase, single spaces, no repeats. */
function tg_rule_keywords(string $value): array
{
    $out = [];
    foreach (explode(',', $value) as $k) {
        $k = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $k) ?? ''));
        if ($k !== '') {
            $out[$k] = true;
        }
    }
    return array_map('strval', array_keys($out));
}

/** The keyword a message matches (the whole message, or a whole word or phrase in it, any case), or null. */
function tg_rule_match(array $keywords, string $text): ?string
{
    $text = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? ''));
    if ($text === '') {
        return null;
    }
    foreach ($keywords as $k) {
        if ($text === $k || preg_match('/(?<![\p{L}\p{M}\p{N}])' . preg_quote($k, '/') . '(?![\p{L}\p{M}\p{N}])/u', $text)) {
            return $k;
        }
    }
    return null;
}

/** A word as the STOP check compares it: letters, numbers and single spaces, lowercase. */
function tg_rule_stop_form(string $k): string
{
    $k = trim(mb_strtolower(preg_replace('/[^\p{L}\p{N}\s]/u', '', $k) ?? ''));
    return preg_replace('/\s+/', ' ', $k) ?? '';
}

/**
 * Checks a trigger's value. Returns [clean value, null] or [null, the reason in plain English].
 * unpaid: minutes 10 to 10,080 (7 days). before/after/lead_before: hours 1 to 168. tag_added: a tag.
 * keyword: 1 to 10 keywords of 2 to 30 characters, 320 in all, never a STOP or START word.
 * The others take no value.
 */
function tg_rule_check_value(string $type, string $raw): array
{
    $raw = trim($raw);
    switch ($type) {
        case 'unpaid':
            return ctype_digit($raw) && (int) $raw >= 10 && (int) $raw <= TG_RULE_UNPAID_MAX ? [(string) (int) $raw, null]
                : [null, 'For a checkout not paid, type the minutes to wait: 10 to 10,080 (7 days).'];
        case 'before_session':
        case 'after_session':
        case 'lead_before':
            return ctype_digit($raw) && (int) $raw >= 1 && (int) $raw <= 168 ? [(string) (int) $raw, null]
                : [null, 'Type the hours ' . ($type === 'after_session' ? 'after the class ends' : 'before the class') . ': 1 to 168.'];
        case 'tag_added':
            $tag = strtolower($raw);
            return preg_match('/^[a-z0-9][a-z0-9-]{0,29}$/', $tag) ? [$tag, null]
                : [null, 'Type the tag: up to 30 letters, numbers and hyphens, starting with a letter or number.'];
        case 'keyword':
            if (mb_strlen($raw) > TG_RULE_VALUE_MAX) {
                return [null, 'The keywords are too long: 320 characters in all at most.'];
            }
            $words = tg_rule_keywords($raw);
            if ($words === [] || count($words) > TG_RULE_KEYWORDS_MAX) {
                return [null, 'Type 1 to 10 keywords, separated by commas.'];
            }
            foreach ($words as $w) {
                if (mb_strlen($w) < TG_RULE_KEYWORD_MIN || mb_strlen($w) > TG_RULE_KEYWORD_LEN) {
                    return [null, 'Each keyword is 2 to 30 characters. "' . $w . '" is not.'];
                }
                if (!preg_match('/^[\p{L}\p{M}\p{N}][\p{L}\p{M}\p{N} \'-]*$/u', $w)) {
                    return [null, 'Keywords are letters, numbers, spaces and hyphens. "' . $w . '" has something else.'];
                }
                $stop = tg_rule_stop_form($w);
                if (in_array($stop, TG_WA_STOP_WORDS, true) || in_array($stop, TG_WA_START_WORDS, true)) {
                    return [null, '"' . $w . '" is a STOP or START word. Those always turn messages off or on, so they can\'t start a rule.'];
                }
            }
            $value = implode(', ', $words);
            return mb_strlen($value) <= TG_RULE_VALUE_MAX ? [$value, null] : [null, 'The keywords are too long: 320 characters in all at most.'];
        default:
            return ['', null];
    }
}

/** "2 hours", "1 hour", "45 minutes", "1 day". */
function tg_rule_span(int $minutes): string
{
    if ($minutes > 0 && $minutes % 1440 === 0) {
        $d = intdiv($minutes, 1440);
        return $d . ' day' . ($d === 1 ? '' : 's');
    }
    if ($minutes > 0 && $minutes % 60 === 0) {
        $h = intdiv($minutes, 60);
        return $h . ' hour' . ($h === 1 ? '' : 's');
    }
    return $minutes . ' minute' . ($minutes === 1 ? '' : 's');
}

/** The trigger and its wait in words: "2 hours after the class ends", "30 minutes after someone pays". */
function tg_rule_trigger_text(array $r): string
{
    $v = (string) ($r['trigger_value'] ?? '');
    $delay = (int) ($r['delay_minutes'] ?? 0);
    $after = static fn(string $event): string => $delay > 0 ? tg_rule_span($delay) . ' after ' . $event : 'When ' . $event;
    switch ((string) $r['trigger_type']) {
        case 'paid':
            return $after('someone pays for a seat');
        case 'addon_paid':
            return $after('someone pays with the add-on');
        case 'unpaid':
            return tg_rule_span((int) $v + $delay) . ' after a checkout that is still not paid';
        case 'before_session':
            return tg_rule_span(max(0, (int) $v * 60 - $delay)) . ' before the class';
        case 'after_session':
            return tg_rule_span((int) $v * 60 + $delay) . ' after the class ends';
        case 'lead_before':
            return tg_rule_span(max(0, (int) $v * 60 - $delay)) . ' before the next class, to leads who have not paid (checked out in the last 7 days)';
        case 'joined':
            return ($delay > 0 ? tg_rule_span($delay) . ' after the class ends' : 'When the class ends') . ', to people who opened their join link';
        case 'not_joined':
            return ($delay > 0 ? tg_rule_span($delay) . ' after the class ends' : 'When the class ends') . ', to people who did not open their join link';
        case 'tag_added':
            return $after('the tag ' . $v . ' is added in the inbox');
        case 'keyword':
            return 'When a message has ' . implode(' or ', array_map(static fn($k) => '"' . $k . '"', tg_rule_keywords($v)));
    }
    return (string) $r['trigger_type'];
}

/** True when the trigger is about a paid booking (its row carries the booking, checked again when it goes). */
function tg_rule_is_booking(string $type): bool
{
    return in_array($type, ['paid', 'addon_paid', 'before_session', 'after_session', 'joined', 'not_joined'], true);
}

/**
 * Does this number pass the rule's audience filter? $addon is the booking's add-on for a
 * booking trigger; otherwise any paid seat with the add-on under this number counts.
 */
function tg_rule_audience_ok(PDO $pdo, array $config, string $phone, array $a, ?bool $addon): bool
{
    $ten = substr($phone, -10);
    if ($a['tag_in'] !== '' || $a['tag_out'] !== '') {
        $q = $pdo->prepare('SELECT t.tag FROM wa_tags t JOIN wa_contacts wc ON wc.id = t.wa_contact_id WHERE wc.phone = ?');
        $q->execute([$phone]);
        $tags = array_fill_keys(array_map('strval', $q->fetchAll(PDO::FETCH_COLUMN)), true);
        if (($a['tag_in'] !== '' && !isset($tags[$a['tag_in']])) || ($a['tag_out'] !== '' && isset($tags[$a['tag_out']]))) {
            return false;
        }
    }
    if ($a['addon'] !== '') {
        if ($addon === null) {
            $q = $pdo->prepare("SELECT 1 FROM bookings b JOIN contacts c ON c.id = b.contact_id
                WHERE (c.phone = ? OR c.phone = ?) AND b.status = 'paid' AND b.addon = 1 AND b.product = ? LIMIT 1");
            $q->execute([$phone, $ten, (string) $config['product']]);
            $addon = (bool) $q->fetchColumn();
        }
        if ($addon !== ($a['addon'] === 'yes')) {
            return false;
        }
    }
    if ($a['offers_box']) {
        $q = $pdo->prepare('SELECT 1 FROM contacts WHERE (phone = ? OR phone = ?) AND marketing_optin = 1 AND email_unsub_at IS NULL LIMIT 1');
        $q->execute([$phone, $ten]);
        if (!$q->fetchColumn()) {
            return false;
        }
    }
    return true;
}

/**
 * Worker step 2c: every enabled template rule (not keyword) turns what happened since it
 * was switched on, within the last 24 hours, into outbox rows. Returns how many were planned.
 * Called only while WhatsApp is on and not paused. A rule whose template is no longer
 * approved plans nothing (a health warning says so).
 */
function tg_rules_plan(PDO $pdo, array $config, int $now): int
{
    try {
        $rules = $pdo->query("SELECT * FROM wa_rules WHERE enabled = 1 AND action = 'template' AND trigger_type <> 'keyword' AND enabled_at IS NOT NULL ORDER BY id")->fetchAll();
    } catch (Throwable $e) {
        return 0; // before version 10
    }
    $planned = 0;
    foreach ($rules as $raw) {
        $r = tg_rule_decode($raw);
        try {
            $planned += tg_rule_plan_one($pdo, $config, $r, $now);
        } catch (Throwable $e) {
            error_log('whatsapp rules: rule ' . $r['id'] . ' not planned: ' . $e->getMessage());
        }
    }
    return $planned;
}

/**
 * The people a rule's trigger reached in (lower, now]: each with key (the dedupe key),
 * phone (as stored), moment (when it happened), until (the hard end, or null), booking
 * (id or null), session_at (for the "session" field), addon (the booking's, or null),
 * check ('paid' for booking triggers, 'unpaid' for checkouts).
 */
function tg_rule_subjects(PDO $pdo, array $config, array $r, int $lower, int $now): array
{
    $type = (string) $r['trigger_type'];
    $id = (int) $r['id'];
    $hours = (int) $r['trigger_value'] * 3600;
    $product = (string) $config['product'];
    $out = [];
    $paid = static function (string $where, array $args) use ($pdo, $product): array {
        $q = $pdo->prepare("SELECT b.id, b.session_at, b.addon, b.join_clicks, b.first_join_at, COALESCE(b.paid_at, b.created_at) AS paid_at, c.phone
            FROM bookings b JOIN contacts c ON c.id = b.contact_id
            WHERE b.status = 'paid' AND b.product = ? AND {$where} ORDER BY b.id");
        $q->execute(array_merge([$product], $args));
        return $q->fetchAll();
    };
    // The trigger is part of the key: after an edit to the trigger (say, 1 day before
    // becomes 3 hours before) the rule keeps its id, and the new moment is a new message.
    $trigger = $type . (string) $r['trigger_value'];
    $add = static function (array $b, int $moment, ?int $until) use (&$out, $id, $trigger): void {
        $out[] = ['key' => 'wa:r' . $id . ':' . $trigger . ':b' . $b['id'], 'phone' => (string) $b['phone'], 'moment' => $moment, 'until' => $until,
            'booking' => (int) $b['id'], 'session_at' => $b['session_at'], 'addon' => (int) $b['addon'] === 1, 'check' => 'paid'];
    };
    switch ($type) {
        case 'paid':
        case 'addon_paid':
            $rows = $paid('COALESCE(b.paid_at, b.created_at) > ? AND COALESCE(b.paid_at, b.created_at) <= ?' . ($type === 'addon_paid' ? ' AND b.addon = 1' : ''),
                [tg_ist($lower), tg_ist($now)]);
            foreach ($rows as $b) {
                $add($b, tg_wa_ts((string) $b['paid_at']), null);
            }
            break;
        case 'before_session':
            // The moment is the session minus X hours; never after the class has started,
            // and only for someone who had paid by then (like the booking reminders).
            foreach ($paid('b.session_at > ? AND b.session_at <= ? AND b.session_at > ?', [tg_ist($lower + $hours), tg_ist($now + $hours), tg_ist($now)]) as $b) {
                $start = tg_wa_ts((string) $b['session_at']);
                $moment = $start - $hours;
                if (tg_wa_ts((string) $b['paid_at']) <= $moment) {
                    $add($b, $moment, $start);
                }
            }
            break;
        case 'after_session':
        case 'joined':
        case 'not_joined':
            $offset = TG_RULE_CLASS_LENGTH + ($type === 'after_session' ? $hours : 0);
            $where = 'b.session_at > ? AND b.session_at <= ?'
                . ($type === 'joined' ? ' AND (b.join_clicks > 0 OR b.first_join_at IS NOT NULL)' : '')
                . ($type === 'not_joined' ? ' AND b.join_clicks = 0 AND b.first_join_at IS NULL' : '');
            foreach ($paid($where, [tg_ist($lower - $offset), tg_ist($now - $offset)]) as $b) {
                $start = tg_wa_ts((string) $b['session_at']);
                // Only seats bought before the class ended.
                if (tg_wa_ts((string) $b['paid_at']) <= $start + TG_RULE_CLASS_LENGTH) {
                    $add($b, $start + $offset, null);
                }
            }
            break;
        case 'unpaid':
            // Each person's latest checkout, still not paid, X minutes after it was made.
            $wait = (int) $r['trigger_value'] * 60;
            $in = "'" . implode("', '", TG_RULE_UNPAID) . "'";
            $q = $pdo->prepare("SELECT b.id, b.contact_id, b.created_at, b.session_at, c.phone FROM bookings b JOIN contacts c ON c.id = b.contact_id
                WHERE b.product = ? AND b.status IN ({$in}) AND b.created_at > ? AND b.created_at <= ?
                  AND NOT EXISTS (SELECT 1 FROM bookings n WHERE n.contact_id = b.contact_id AND n.product = b.product AND n.id > b.id) ORDER BY b.id");
            $q->execute([$product, tg_ist($lower - $wait), tg_ist($now - $wait)]);
            foreach ($q->fetchAll() as $b) {
                if (tg_nudge_paid_since($pdo, (int) $b['id'], $now)) {
                    continue;
                }
                // The lead follows on to the next session (the "next session" field fills at
                // planning time), so the session they tried for is only part of the key. They
                // leave the automatic messages 7 days after their last try (plus an hour's grace).
                $session = $b['session_at'] !== null ? tg_wa_ts((string) $b['session_at']) : null;
                $out[] = ['key' => 'wa:r' . $id . ':' . $trigger . ':c' . $b['contact_id'] . ':' . ($session !== null ? gmdate('YmdHi', $session) : 'none'),
                    'phone' => (string) $b['phone'], 'moment' => tg_wa_ts((string) $b['created_at']) + $wait,
                    'until' => tg_wa_ts((string) $b['created_at']) + TG_RULE_LEAD_SECONDS + TG_RULE_LEAD_GRACE,
                    'booking' => (int) $b['id'], 'session_at' => null, 'addon' => null, 'check' => 'unpaid'];
            }
            break;
        case 'lead_before':
            // The next session whose "X hours before" falls in (lower, now]. Weekly sessions
            // and a 24-hour look-back mean there is at most one.
            $start = rp_next_session($lower + $hours - 900)->getTimestamp();
            if ($start - $hours <= $lower || $start - $hours > $now) {
                break;
            }
            $moment = $start - $hours;
            // Leads: each person's latest checkout, not paid, made in the 7 days before the moment.
            $in = "'" . implode("', '", TG_RULE_UNPAID) . "'";
            $q = $pdo->prepare("SELECT b.id, b.contact_id, c.phone FROM bookings b JOIN contacts c ON c.id = b.contact_id
                WHERE b.product = ? AND b.status IN ({$in}) AND b.created_at > ? AND b.created_at <= ?
                  AND NOT EXISTS (SELECT 1 FROM bookings n WHERE n.contact_id = b.contact_id AND n.product = b.product AND n.id > b.id) ORDER BY b.id");
            $q->execute([$product, tg_ist($moment - TG_RULE_LEAD_SECONDS), tg_ist($moment)]);
            foreach ($q->fetchAll() as $b) {
                if (tg_nudge_paid_since($pdo, (int) $b['id'], $now)) {
                    continue;
                }
                // Sales close 15 minutes before the start, so the message is useless after that.
                $out[] = ['key' => 'wa:r' . $id . ':' . $trigger . ':c' . $b['contact_id'] . ':' . gmdate('YmdHi', $start),
                    'phone' => (string) $b['phone'], 'moment' => $moment, 'until' => $start - 900,
                    'booking' => (int) $b['id'], 'session_at' => tg_ist($start), 'addon' => null, 'check' => 'unpaid'];
            }
            break;
        case 'tag_added':
            // Only a tag added to one person (from their chat). Tags added in bulk from the
            // contact list (added_by 'list') never start a rule: that would message a whole
            // page of people with no test and no typed confirmation, unlike a broadcast.
            $q = $pdo->prepare("SELECT t.wa_contact_id, t.added_at, wc.phone FROM wa_tags t JOIN wa_contacts wc ON wc.id = t.wa_contact_id
                WHERE t.tag = ? AND t.added_by <> 'list' AND t.added_at > ? AND t.added_at <= ? ORDER BY t.added_at");
            $q->execute([(string) $r['trigger_value'], tg_ist($lower), tg_ist($now)]);
            foreach ($q->fetchAll() as $t) {
                $out[] = ['key' => 'wa:r' . $id . ':t' . $t['wa_contact_id'] . ':' . $r['trigger_value'], 'phone' => (string) $t['phone'],
                    'moment' => tg_wa_ts((string) $t['added_at']), 'until' => null, 'booking' => null, 'session_at' => null, 'addon' => null, 'check' => null];
            }
            break;
    }
    return $out;
}

/**
 * Plans one rule's messages. Someone who may not get it (STOP, no consent, the test list,
 * a field that can't be filled) gets a row already cancelled with the reason, so the
 * rule's page says why and the same event never plans again. Returns rows added.
 */
function tg_rule_plan_one(PDO $pdo, array $config, array $r, int $now): int
{
    $t = tg_rule_template($pdo, $r);
    if ($t === null || $t['deleted_at'] !== null || !in_array($t['status'], ['APPROVED', 'PAUSED'], true)) {
        return 0;
    }
    $lower = max(tg_wa_ts((string) $r['enabled_at']), $now - TG_RULE_LOOKBACK);
    if ($lower >= $now) {
        return 0;
    }
    $subjects = tg_rule_subjects($pdo, $config, $r, $lower, $now);
    if (!$subjects) {
        return 0;
    }
    $category = tg_wat_category($t);
    $fixed = array_map('strval', array_filter($r['fields']['fixed'], 'is_scalar'));
    $exists = $pdo->prepare('SELECT 1 FROM outbox WHERE dedupe_key = ?');
    $insert = $pdo->prepare("INSERT IGNORE INTO outbox (dedupe_key, channel, template, booking_id, to_addr, due_at, expires_at, status, last_error, alerted_at, params, source, source_id)
        VALUES (?, 'whatsapp', ?, NULL, ?, ?, ?, ?, ?, ?, ?, 'automation', ?)");
    $at = tg_ist($now);
    $planned = 0;
    foreach ($subjects as $s) {
        $phone = tg_wa_number($s['phone']);
        if ($phone === null) {
            continue;
        }
        $exists->execute([$s['key']]);
        if ($exists->fetchColumn()) {
            continue;
        }
        if (!tg_rule_audience_ok($pdo, $config, $phone, $r['audience'], $s['addon'])) {
            continue;
        }
        $due = $s['moment'] + $r['delay_minutes'] * 60;
        $expires = $due + TG_RULE_EXPIRY;
        if ($s['until'] !== null) {
            $expires = min($expires, (int) $s['until']);
        }
        if ($expires <= $now) {
            continue; // its time has passed
        }
        $person = tg_wat_person($pdo, $config, $phone);
        if (!empty($s['session_at'])) {
            $person['session_at'] = (string) $s['session_at'];
        }
        // Who may get it, checked now and again when it goes. Quiet hours and the daily limit only hold it.
        $why = tg_wa_can_message($pdo, $config, $phone, 'template', $now);
        if ($why === null && $category === 'MARKETING' && tg_wa_marketing_off($pdo, $phone)) {
            $why = 'They turned off marketing from you in WhatsApp';
        }
        // A lead's personal coupon: the one they have not used yet, or a new one. Only for someone who will get the message.
        if ($why === null && $s['check'] === 'unpaid' && $s['booking'] !== null && in_array('coupon', tg_wat_slots($t), true)) {
            $person['coupon'] = tg_nudge_coupon($pdo, (string) $person['name'], (int) $s['booking'], $now, true)['code'] ?? null;
        }
        $values = tg_wat_values($config, $t, $person, $fixed, $now);
        if ($why === null && $values['missing']) {
            $why = 'Nothing to fill ' . implode(', ', $values['missing']);
        }
        unset($values['missing']);
        $params = ['body' => $values['body'], 'buttons' => (object) $values['buttons'], 'name' => tg_first_name((string) $person['name'])];
        if ($s['booking'] !== null) {
            $params['booking'] = $s['booking'];
            $params[$s['check'] === 'unpaid' ? 'check_paid' : 'need_paid'] = 1;
        }
        $insert->execute([$s['key'], 'c:' . $t['id'], $phone, tg_ist($due), tg_ist($expires), $why === null ? 'queued' : 'cancelled',
            $why !== null ? mb_substr($why, 0, 255) : null, $why !== null ? $at : null,
            json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $r['id']]);
        $planned += $insert->rowCount();
    }
    return $planned;
}

/**
 * A message someone sent us ($r from tg_wa_inbound, kind reply), checked against the
 * enabled keyword rules, in the webhook after Meta has its answer. The first rule that
 * matches decides: a short text (free, inside the 24-hour window they just opened) or a
 * template planned for the worker. Never to a STOP number, at most one reply per rule
 * per number in 6 hours, only while WhatsApp is on, not paused and the number allowed.
 * Returns the rule id that acted, or null.
 */
function tg_rules_keyword(PDO $pdo, array $config, array $r, int $now): ?int
{
    $words = trim((string) ($r['words'] ?? ''));
    $phone = (string) ($r['from'] ?? '');
    if ($words === '' || $phone === '' || ($r['kind'] ?? '') !== 'reply') {
        return null;
    }
    try {
        $rules = $pdo->query("SELECT * FROM wa_rules WHERE enabled = 1 AND trigger_type = 'keyword' AND enabled_at IS NOT NULL ORDER BY id")->fetchAll();
    } catch (Throwable $e) {
        return null;
    }
    $sentAt = (int) ($r['sent_at'] ?? $now);
    foreach ($rules as $raw) {
        $rule = tg_rule_decode($raw);
        if ($sentAt <= tg_wa_ts((string) $rule['enabled_at']) || tg_rule_match(tg_rule_keywords((string) $rule['trigger_value']), $words) === null) {
            continue;
        }
        // The first rule that matches decides, so one message never gets two automatic answers.
        if (!tg_wa_enabled($config) || tg_wa_paused($config) || !tg_wa_allowed($config, $phone) || tg_wa_stop_at($pdo, $phone) !== null) {
            return null;
        }
        if (!tg_rule_audience_ok($pdo, $config, $phone, $rule['audience'], null)) {
            return null;
        }
        $recent = tg_wa_value($pdo, "SELECT 1 FROM outbox WHERE source = 'automation' AND source_id = ? AND to_addr = ? AND due_at > ?
            AND status IN ('queued', 'sending', 'sent') LIMIT 1", [$rule['id'], $phone, tg_ist($now - TG_RULE_KEYWORD_GAP)]);
        if ($recent !== null) {
            return null;
        }
        $key = 'wa:r' . $rule['id'] . ':m' . (!empty($r['message_id']) ? (int) $r['message_id'] : substr(hash('sha256', (string) ($r['wa_id'] ?? '')), 0, 16));
        $at = tg_ist($now);
        if ($rule['action'] === 'text') {
            $text = trim((string) $rule['reply_text']);
            if ($text === '' || tg_wa_can_message($pdo, $config, $phone, 'reply', $now) !== null) {
                return null;
            }
            $claim = $pdo->prepare("INSERT IGNORE INTO outbox (dedupe_key, channel, template, booking_id, to_addr, due_at, expires_at, status, tries, next_try_at, source, source_id)
                VALUES (?, 'whatsapp', 'text', NULL, ?, ?, ?, 'sending', 0, ?, 'automation', ?)");
            $claim->execute([$key, $phone, $at, $at, $at, $rule['id']]);
            if ($claim->rowCount() !== 1) {
                return null; // already answered
            }
            $outboxId = (int) $pdo->lastInsertId();
            $sent = tg_wa_send_text_result($config, $phone, $text);
            // A keyword reply that fails concerns one person: it shows on the rule's page, not in an alert email.
            $pdo->prepare('UPDATE outbox SET status = ?, tries = 1, sent_at = ?, provider_id = ?, last_error = ?, alerted_at = ? WHERE id = ?')
                ->execute([$sent['ok'] ? 'sent' : 'failed', $sent['ok'] ? $at : null, $sent['id'], $sent['ok'] ? null : mb_substr((string) $sent['error'], 0, 255),
                    $sent['ok'] ? null : $at, $outboxId]);
            tg_wa_log_out($pdo, $phone, ['kind' => 'text', 'body' => $text, 'sent_by' => 'auto', 'wa_id' => $sent['id'], 'outbox_id' => $outboxId,
                'status' => $sent['ok'] ? 'sent' : 'failed', 'error' => $sent['ok'] ? null : $sent['error'], 'billable' => false], $now);
            if ($sent['ok']) {
                $pdo->prepare('UPDATE wa_rules SET sent = sent + 1 WHERE id = ?')->execute([$rule['id']]);
            }
            return $rule['id'];
        }
        // A template: planned now, sent by the worker within 5 minutes with every send-time check.
        $t = tg_rule_template($pdo, $rule);
        if ($t === null || $t['deleted_at'] !== null || $t['status'] !== 'APPROVED') {
            return null;
        }
        if (tg_wa_can_message($pdo, $config, $phone, 'template', $now) !== null) {
            return null;
        }
        $person = tg_wat_person($pdo, $config, $phone);
        $values = tg_wat_values($config, $t, $person, array_map('strval', array_filter($rule['fields']['fixed'], 'is_scalar')), $now);
        if ($values['missing']) {
            return null;
        }
        $params = ['body' => $values['body'], 'buttons' => (object) $values['buttons'], 'name' => tg_first_name((string) $person['name'])];
        $q = $pdo->prepare("INSERT IGNORE INTO outbox (dedupe_key, channel, template, booking_id, to_addr, due_at, expires_at, params, source, source_id)
            VALUES (?, 'whatsapp', ?, NULL, ?, ?, ?, ?, 'automation', ?)");
        $q->execute([$key, 'c:' . $t['id'], $phone, $at, tg_ist($now + TG_RULE_EXPIRY),
            json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $rule['id']]);
        return $q->rowCount() === 1 ? $rule['id'] : null;
    }
    return null;
}

/**
 * Why a funnel rule's message should not go to this person now, or null when it may:
 * - on session day (before the class), a lead message from a "checkout not paid" rule
 *   gives way to the session-day message, when a funnel rule for leads before the class is on;
 * - another funnel message (another funnel rule's, or the checkout coupon) went to them in
 *   the last 20 hours. For a paid seat, only messages since they paid count, so a lead's
 *   last message never holds back the buyer's ones.
 * The built-in booking messages (confirmation, reminders) never count.
 */
function tg_rule_funnel_block(PDO $pdo, array $config, array $rule, string $to, ?array $params, int $now): ?string
{
    $ruleId = (int) $rule['id'];
    if ((string) $rule['trigger_type'] === 'unpaid') {
        $start = rp_next_session($now);
        $ist = new DateTimeZone('Asia/Kolkata');
        $today = (new DateTimeImmutable('@' . $now))->setTimezone($ist)->format('Y-m-d');
        if ($start->setTimezone($ist)->format('Y-m-d') === $today
            && tg_wa_value($pdo, "SELECT 1 FROM wa_rules WHERE enabled = 1 AND funnel = 1 AND trigger_type = 'lead_before' AND id <> ? LIMIT 1", [$ruleId]) !== null) {
            return 'Session day: the session-day message goes instead';
        }
    }
    $since = $now - TG_RULE_FUNNEL_GAP;
    if (!empty($params['need_paid']) && !empty($params['booking'])) {
        $paid = tg_wa_value($pdo, 'SELECT COALESCE(paid_at, created_at) FROM bookings WHERE id = ?', [(int) $params['booking']]);
        if (is_string($paid) && $paid !== '') {
            $since = max($since, tg_wa_ts($paid));
        }
    }
    $other = tg_wa_value($pdo, "SELECT o.id FROM outbox o LEFT JOIN wa_rules r ON o.source = 'automation' AND r.id = o.source_id
        WHERE o.channel = 'whatsapp' AND o.to_addr = ? AND o.status = 'sent' AND o.sent_at >= ?
          AND ((o.source = 'automation' AND r.funnel = 1 AND o.source_id <> ?) OR (o.source IS NULL AND o.template = 'nudge'))
        LIMIT 1", [$to, tg_ist($since), $ruleId]);
    return $other !== null ? 'Had another funnel message in the last 20 hours' : null;
}

/** Cancels a rule's waiting messages, with the reason. Returns how many. */
function tg_rule_cancel_queued(PDO $pdo, int $id, string $why): int
{
    $q = $pdo->prepare("UPDATE outbox SET status = 'cancelled', last_error = ? WHERE source = 'automation' AND source_id = ? AND status = 'queued'");
    $q->execute([$why, $id]);
    return $q->rowCount();
}
