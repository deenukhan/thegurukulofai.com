<?php
/**
 * Recordings: one row per class, with the link, passcode and a ready-to-paste
 * message for WhatsApp. Only signed-in admins see this page.
 */
require_once dirname(__DIR__) . '/lib/recordings.php';

return static function (array $d): array {
    $pdo = $d['pdo'];
    $config = $d['config'];
    $recs = admin_recordings($pdo);

    // ---------- Delete asks first ----------
    $confirm = '';
    $deleteId = (int) ($_GET['delete'] ?? 0);
    foreach ($recs as $r) {
        if ((int) $r['id'] === $deleteId) {
            $confirm = ui_card('Delete the recording for ' . date('j M Y', strtotime($r['session_date'])) . '?',
                '<p>The link and passcode leave this dashboard. The recording itself stays on Zoom. This cannot be undone.</p>'
                . '<div class="confirm-actions">' . ui_post('recording_delete', ['id' => $r['id'], '#' => 'list'], ui_code_input(), 'Delete it', 'primary', 'inline')
                . ui_button('Cancel', admin_url(['view' => 'recordings']) . '#r' . (int) $r['id'], 'quiet') . '</div>',
                ['wide' => true, 'id' => 'confirm']);
        }
    }

    // ---------- The list ----------
    $list = [];
    foreach ($recs as $r) {
        $id = (int) $r['id'];
        $date = date('D j M Y', strtotime($r['session_date']));
        $share = 'Recording: ' . $r['url'] . ($r['passcode'] !== '' ? ' · Passcode: ' . $r['passcode'] : '');
        $list[] = [
            '<span class="anchor" id="r' . $id . '"></span><strong>' . h($date) . '</strong>'
                . ($r['title'] !== '' ? '<small class="sub">' . h($r['title']) . '</small>' : '')
                . ($r['note'] !== '' ? '<small class="sub">' . h($r['note']) . '</small>' : '')
                . ui_owner('<a class="row-link" href="' . h(admin_url(['view' => 'recordings', 'delete' => $id])) . '#confirm">Delete</a>'),
            '<a class="row-link" href="' . h($r['url']) . '" target="_blank" rel="noopener noreferrer">Open recording</a>'
                . ui_copy($r['url'])
                . ($r['passcode'] !== '' ? '<small class="sub">Passcode</small>' . ui_copy($r['passcode']) : '<small class="sub">No passcode</small>'),
            ui_copy($share),
        ];
    }
    $cols = [['Class', 'nowrap'], ['Link and passcode', ''], ['Message to paste', '']];
    $table = ui_card('Your recordings', '<div class="rec-list">' . ui_table($cols, $list, ['empty' => admin_read_only() ? 'No recordings yet.' : 'No recordings yet. Add the first one below.']) . '</div>',
        ['wide' => true, 'flush' => true, 'id' => 'list', 'sub' => 'Click a box once to select all of it, then copy.']);

    // ---------- Bought later on the Payment Page ----------
    $later = admin_recordings_later($pdo, $config);
    $classes = $later ? admin_recording_classes($pdo, $config) : [];
    $laterRows = [];
    $looks = $sum = 0;
    foreach ($later as $s) {
        $refunded = (int) $s['refunded_paise'] >= (int) $s['amount_paise'];
        $looks += $s['look'] !== null ? 1 : 0;
        $sum += (int) $s['amount_paise'] - (int) $s['refunded_paise'];
        $state = match (true) {
            $refunded                                      => ui_pill('Refunded', 'neutral'),
            $s['look'] !== null                            => ui_pill('Needs a look', 'warn') . '<small class="sub">' . h($s['look']) . '</small>',
            (int) $s['has_it'] === 1 && $s['sent_at'] !== null => ui_pill('Sent', 'good') . '<small class="sub">' . h(when($s['sent_at'], 'j M, g:i A')) . '</small>',
            (int) $s['has_it'] === 1                       => ui_pill('On the send list', 'info'),
            default                                        => ui_pill('Checked', 'neutral'),
        };
        if (!$refunded) {
            $options = ($s['session_at'] === null ? ['' => 'Pick the class'] : []) + $classes;
            if (!admin_read_only()) {
                $state .= '<details class="sales-of"><summary>Change class</summary>'
                    . ui_post('recording_later_class', ['id' => $s['id'], '#' => 'later'], ui_select('Class', 'class', $options, (string) $s['session_at']), 'Save class')
                    . '</details>';
            }
            if ($s['look'] !== null && $s['session_at'] !== null) {
                $state .= ui_post('recording_later_ok', ['id' => $s['id'], '#' => 'later'], '', 'It\'s fine', 'link', 'row-action');
            }
        }
        $laterRows[] = [
            m_person($s) . '<small class="sub">' . h(str_ends_with($s['email'], TG_RECORDING_NO_EMAIL) ? 'No email' : $s['email']) . '</small>'
                . ($s['pay_email'] !== null ? '<small class="sub">Paid with ' . h($s['pay_email']) . '</small>' : ''),
            $state,
            ($s['session_at'] !== null ? '<a class="row-link" href="' . h(admin_url(['view' => 'sessions', 'at' => $s['session_at']])) . '">' . h(session_label($s['session_at'])) . '</a>' : '<span class="muted">Not known</span>')
                . '<small class="sub">Typed: ' . h((string) $s['typed_class'] !== '' ? (string) $s['typed_class'] : 'nothing') . '</small>',
            h(when($s['paid_at'])) . '<small class="sub"><code>' . h((string) $s['payment_id']) . '</code></small>',
            h(money((int) $s['amount_paise'])),
        ];
    }
    $laterCard = ui_card('Bought later', '<div class="rec-later">' . ui_table([['Buyer', ''], ['Recording', ''], ['Class', ''], ['Paid', 'nowrap'], ['Amount', 'num']], $laterRows,
        ['empty' => 'No one has bought a recording on the payment page yet.']) . '</div>',
        ['wide' => true, 'flush' => true, 'id' => 'later', 'sub' => $later
            ? num(count($later)) . ' sold · ' . money($sum) . ' · counted in revenue' . ($looks > 0 ? ' · ' . $looks . ' need' . ($looks === 1 ? 's' : '') . ' a look' : '')
            : 'Sales from the Razorpay payment page show up here by themselves.']);

    // ---------- Add one ----------
    $today = (new DateTimeImmutable('@' . rp_now($config)))->setTimezone(ist());
    $lastSunday = $today->format('w') === '0' ? $today : $today->modify('last sunday');
    $form = '<div class="fields">'
        . ui_field('Class date', 'session_date', 'type="date" required value="' . h($lastSunday->format('Y-m-d')) . '"')
        . ui_field('Title (optional)', 'title', 'maxlength="120" placeholder="Sunday masterclass" autocomplete="off"')
        . '</div>'
        . ui_field('Recording link', 'url', 'type="url" required maxlength="600" placeholder="https://zoom.us/rec/share/..." autocomplete="off" spellcheck="false"')
        . '<div class="fields">'
        . ui_field('Passcode (optional)', 'passcode', 'maxlength="80" autocomplete="off" spellcheck="false"')
        . ui_field('Note for you (optional)', 'note', 'maxlength="200" placeholder="Shared in the community on 22 Nov" autocomplete="off"')
        . '</div>'
        . ui_code_input();
    $add = ui_card('Add a recording', ui_post('recording_add', ['#' => 'add'], $form, 'Save recording', 'primary', 'make'),
        ['id' => 'add', 'size' => 'two-thirds', 'sub' => 'Paste the share link and passcode from Zoom after each class.']);

    $how = ui_card('Good to know', ui_facts([
        ['Who sees this', 'Only you, after signing in'],
        ['Stored in', 'The database, never in the website code'],
        ['Zoom keeps', 'The recording itself. Deleting here only removes the link.'],
    ]), ['size' => 'third']);

    return [
        'body' => ui_grid($confirm, $table, $laterCard, $add, $how),
    ];
};
