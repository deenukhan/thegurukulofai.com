<?php
/** Activity log: the audit table, newest first, 100 to a page. */
return static function (array $d): array {
    $pdo = $d['pdo'];
    // Who: everything, everyone on the dashboard ('admin', and 'admin:<user>' for named
    // users), one named user, the nightly check or the system.
    $chips = ['' => 'Everything', 'admin' => 'Dashboard'];
    foreach (array_keys(admin_config_users($d['config']['admin'] ?? [])) as $user) {
        $chips['u:' . $user] = '@' . $user;
    }
    $chips += ['reconcile' => 'Nightly check', 'system' => 'System'];
    $raw = (string) ($_GET['who'] ?? '');
    $who = isset($chips[$raw]) ? $raw : '';
    $page = max(1, (int) ($_GET['p'] ?? 1));
    $per = 100;

    [$where, $args] = match (true) {
        $who === ''                 => ['1 = 1', []],
        $who === 'admin'            => ["(actor = 'admin' OR actor LIKE 'admin:%')", []],
        str_starts_with($who, 'u:') => ['actor = ?', ['admin:' . substr($who, 2)]],
        default                     => ['actor = ?', [$who]],
    };
    $total = (int) value($pdo, "SELECT COUNT(*) FROM audit WHERE {$where}", $args);
    $list = rows($pdo, "SELECT at, actor, action, detail, ip FROM audit WHERE {$where} ORDER BY id DESC LIMIT {$per} OFFSET " . (($page - 1) * $per), $args);

    $names = [
        'login'        => ['Signed in', 'good'],
        'login_failed' => ['Sign-in failed', 'bad'],
        'logout'       => ['Signed out', 'neutral'],
        'keep_on'      => ['Stays signed in on this browser', 'info'],
        'export_csv'   => ['Downloaded a CSV', 'info'],
        'run'          => ['Nightly Razorpay check', 'neutral'],
        'code_failed'  => ['Wrong code', 'bad'],
        'mfa_setup'    => ['Two-step sign-in set up', 'good'],
        'setting_changed'  => ['Changed a setting', 'warn'],
        'setting_reset'    => ['Setting back to config', 'warn'],
        'backup_codes_new' => ['New backup codes', 'warn'],
        'addon_sent'     => ['Add-on marked sent', 'info'],
        'addon_unsent'   => ['Add-on unmarked', 'info'],
        'resend_confirm' => ['Resent confirmation', 'info'],
        'resend_failed'  => ['Resend failed', 'bad'],
        'readonly_refused' => ['Refused: read-only', 'warn'],
    ];
    $table = [];
    foreach ($list as $a) {
        [$label, $tone] = $names[$a['action']] ?? [ucfirst(str_replace('_', ' ', $a['action'])), 'neutral'];
        $table[] = [
            h(when($a['at'], 'j M Y, g:i A')),
            h(admin_actor_label((string) $a['actor'], (string) $a['action'])),
            ui_pill($label, $tone),
            '<span class="log">' . h($a['detail']) . '</span>',
            '<span class="muted">' . h((string) $a['ip']) . '</span>',
        ];
    }

    $pages = (int) max(1, ceil($total / $per));
    $pager = '';
    if ($pages > 1) {
        $pager = '<nav class="pager" aria-label="Pages">'
            . ($page > 1 ? ui_button('Newer', admin_url(['view' => 'activity', 'who' => $who, 'p' => $page - 1 > 1 ? $page - 1 : '']) . '#f-who', 'quiet', 'back') : '<span></span>')
            . '<span class="muted">Page ' . $page . ' of ' . $pages . '</span>'
            . ($page < $pages ? ui_button('Older', admin_url(['view' => 'activity', 'who' => $who, 'p' => $page + 1]) . '#f-who', 'quiet', 'arrow') : '<span></span>')
            . '</nav>';
    }

    $body = ui_grid(ui_card('Everything that happened', ui_chips($chips, $who, 'who', ['view' => 'activity'])
        . ui_table([['When', 'muted nowrap'], ['Who', ''], ['What', ''], ['Details', ''], ['Address', 'muted']], $table, ['empty' => 'Nothing logged yet.'])
        . $pager, ['wide' => true, 'flush' => true, 'sub' => num($total) . ' entries']));
    return ['body' => $body];
};
