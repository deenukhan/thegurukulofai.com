<?php
/**
 * The masterclass dashboard. It shows everything. It changes only a few things:
 * the settings on the Settings page, whether an add-on was delivered, resending
 * a buyer's confirmation email, coupons, recordings, the WhatsApp inbox (answering
 * people from the business number), WhatsApp templates, broadcasts, automation rules
 * and tags on WhatsApp contacts.
 *
 * Not linked from anywhere and kept out of search. Sign-in is a username and password
 * per person (the private config's admin 'users' block, lib/users.php), or, with no
 * users block, the old single password (admin.password_hash). An owner can change
 * things; a viewer sees everything and changes nothing. Two-step sign-in (a code from
 * an authenticator app, lib/totp.php) is off unless the admin block has
 * 'two_step' => true; with it on, each person has their own app key, and every settings
 * change also needs a fresh code. Five wrong tries from one address lock it for
 * 15 minutes. It signs out after 30 minutes idle, except a viewer listed in lib/keep.php,
 * who stays signed in on a browser they signed in on. Sign-ins, downloads and changes are
 * written to the audit table with the person's name.
 *
 * Pages are listed in lib/sections.php; each one is a file in views/.
 */
require dirname(__DIR__) . '/razorpay/lib.php';
require dirname(__DIR__) . '/razorpay/store.php';
require dirname(__DIR__) . '/razorpay/emails.php';
require dirname(__DIR__) . '/razorpay/whatsapp.php';
require dirname(__DIR__) . '/razorpay/recording_sales.php';
require __DIR__ . '/lib/helpers.php';
require __DIR__ . '/lib/users.php';
require __DIR__ . '/lib/ui.php';
require __DIR__ . '/lib/checks.php';
require __DIR__ . '/lib/whatsapp.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/money.php';
require __DIR__ . '/lib/totp.php';
require __DIR__ . '/lib/actions.php';
require __DIR__ . '/lib/keep.php';

$config = rp_config();
date_default_timezone_set('Asia/Kolkata'); // the store keeps IST times

const ADMIN_CSS_VERSION = 33;
const ADMIN_JS_VERSION = 2; // admin.js, the sidebar's scroll keeper and the month menu: bump when it changes

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self'; media-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

$admin = is_array($config['admin'] ?? null) ? $config['admin'] : [];
$hash = (string) ($admin['password_hash'] ?? '');
$users = admin_config_users($admin);
define('ADMIN_NAMED_USERS', admin_users_configured($admin)); // a users key at all: the single password is off
// Stands in for an unknown name when no user is usable, so a wrong name still costs a full check.
const ADMIN_DUMMY_HASH = '$2y$12$E/CX19RQCFy4qzvkbnHfAeKnZnf3KGGorGl5w74EpLvcjGyiAisWy';
if (!ADMIN_NAMED_USERS && ($hash === '' || str_starts_with($hash, 'PASTE'))) {
    http_response_code(503);
    exit('Not available.');
}

define('ADMIN_TWO_STEP', !empty($config['admin']['two_step']));

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
session_name('tg_admin');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/api/admin/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

const ADMIN_IDLE = 30 * 60;
const ADMIN_MAX_FAILS = 5;
const ADMIN_LOCK_SECONDS = 15 * 60;

function admin_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function admin_token_ok(): bool
{
    return is_string($_POST['csrf'] ?? null) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}

/**
 * A one-time code for a form that sends something (a WhatsApp reply or template), so a
 * double click or a resubmitted form sends it once. One code per page load, shared by
 * that page's send forms; the newest 30 are kept in the session. The session file is
 * locked for the whole request, so two clicks at once are handled one after the other.
 */
function admin_once(): string
{
    static $code = null;
    if ($code === null) {
        $code = bin2hex(random_bytes(12));
        $kept = is_array($_SESSION['once'] ?? null) ? $_SESSION['once'] : [];
        $kept[$code] = time();
        $_SESSION['once'] = array_slice($kept, -30, null, true);
    }
    return $code;
}

/** Uses up the form's one-time code. False if it is missing or was used already. */
function admin_once_take(): bool
{
    $code = is_string($_POST['once'] ?? null) ? $_POST['once'] : '';
    if ($code === '' || !is_array($_SESSION['once'] ?? null) || !isset($_SESSION['once'][$code])) {
        return false;
    }
    unset($_SESSION['once'][$code]);
    return true;
}

/** Wrong-password counter per address, kept in the private folder. Returns [count, window start]. */
function admin_fails(array $config, bool $add = false, bool $clear = false): array
{
    $dir = dirname($config['sent_dir']) . '/razorpay-admin-fails';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $path = $dir . '/' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
    if ($clear) {
        @unlink($path);
        return [0, 0];
    }
    [$count, $start] = array_map('intval', explode(' ', trim((string) @file_get_contents($path)) . ' 0 0'));
    if (time() - $start >= ADMIN_LOCK_SECONDS) {
        [$count, $start] = [0, time()];
    }
    if ($add) {
        $count++;
        @file_put_contents($path, $count . ' ' . $start, LOCK_EX);
    }
    return [$count, $start];
}

/**
 * The page skeleton: fonts, styles and the body. $refresh reloads the page after that
 * many seconds. An auto-refresh adds is-auto to
 * the body, which turns the entry animations off so the reload doesn't flicker.
 */
function admin_document(string $title, string $body, string $bodyClass = '', int $refresh = 0): void
{
    // An auto-refresh marks itself with auto=1, so it does not count as Deenu being active.
    $reload = $refresh > 0
        ? '<meta http-equiv="refresh" content="' . $refresh . ';url=' . h(admin_url(array_diff_key($_GET, ['auto' => 1]) + ['auto' => '1'])) . '">' : '';
    $bodyClass = trim($bodyClass . (($_GET['auto'] ?? '') === '1' ? ' is-auto' : ''));
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">',
        '<meta name="viewport" content="width=device-width, initial-scale=1">', $reload,
        '<meta name="robots" content="noindex, nofollow">',
        '<title>', h($title), ' · Gurukul dashboard</title>',
        '<link rel="icon" href="/assets/images/favicon.png">',
        '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>',
        '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap">',
        '<link rel="stylesheet" href="admin.css?v=', ADMIN_CSS_VERSION, '">',
        '</head><body', $bodyClass !== '' ? ' class="' . h($bodyClass) . '"' : '', '>', $body, '</body></html>';
    exit;
}

// ---------- Who this session belongs to ----------
// A session names its user ('' for the single password). It stays valid only while
// that fits the config: a named user still in the users block, or '' with no users
// block. So a user removed from the config, or the switch to named users, signs out.
$signedOutNote = '';
if (!empty($_SESSION['auth']) || !empty($_SESSION['pw_ok'])) {
    $sessionUser = is_string($_SESSION['user'] ?? null) ? $_SESSION['user'] : '';
    if (!(ADMIN_NAMED_USERS ? isset($users[$sessionUser]) : $sessionUser === '')) {
        $_SESSION = [];
        session_regenerate_id(true);
        $signedOutNote = 'Your sign-in changed. Sign in again.';
    } elseif (isset($_SESSION['pw_tag']) && !hash_equals((string) $_SESSION['pw_tag'], hash('sha256', $users[$sessionUser]['hash'] ?? ''))) {
        // A kept session (lib/keep.php) never idles out, so a new password must end it here.
        admin_keep_forget($config);
        $_SESSION = [];
        session_regenerate_id(true);
        admin_who(['user' => '', 'role' => 'viewer']);
        $signedOutNote = 'Your password changed. Sign in again.';
    } else {
        admin_who(['user' => $sessionUser, 'role' => ADMIN_NAMED_USERS ? $users[$sessionUser]['role'] : 'owner']);
    }
}

// ---------- Sign out, and idle timeout ----------
if (($_POST['action'] ?? '') === 'logout' && admin_token_ok()) {
    tg_audit($config, admin_actor(), 'logout');
    admin_keep_forget($config);
    $_SESSION = [];
    session_destroy();
    header('Location: ./');
    exit;
}
// Sign out from a page left open so long that the server dropped its session: the page token
// can no longer match, but a kept browser must still sign out on the first click. The Lax keep
// cookie is not sent with a POST from another site, so no other site can do this.
if (($_POST['action'] ?? '') === 'logout' && !admin_token_ok() && admin_keep_token() !== '') {
    $gone = admin_keep_forget($config);
    if ($gone !== '') {
        tg_audit($config, admin_actor($gone), 'logout');
    }
    $_SESSION = [];
    session_destroy();
    header('Location: ./');
    exit;
}
// A kept viewer (lib/keep.php) is never signed out for being idle.
if (!empty($_SESSION['auth']) && !admin_keep_on((string) ($_SESSION['user'] ?? ''), $users)
    && time() - (int) ($_SESSION['seen'] ?? 0) > ADMIN_IDLE) {
    $_SESSION = [];
    session_regenerate_id(true);
    admin_who(['user' => '', 'role' => 'viewer']);
}

/** The sign-in card: logo, heading, any error, then the form fields (html). */
function admin_login_page(string $heading, string $text, string $error, string $fields): void
{
    admin_document('Sign in', '<main class="login"><div class="login-card">'
        . '<img src="/assets/images/logo-tgai.png" alt="The Gurukul of AI" class="login-logo">'
        . '<h1>' . h($heading) . '</h1><p class="muted">' . $text . '</p>'
        . ($error !== '' ? '<p class="login-error" role="alert">' . h($error) . '</p>' : '')
        . '<form method="post"><input type="hidden" name="csrf" value="' . h(admin_token()) . '">' . $fields . '</form></div>'
        . '<p class="login-foot">The Gurukul of AI · Masterclass dashboard</p></main>', 'is-login');
}

function admin_code_field(string $label = 'Code from your authenticator app'): string
{
    return '<label for="code">' . h($label) . '</label>'
        . '<input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="11" required autofocus>';
}

// ---------- Sign in, step 1: username and password ----------
// Fully signed in means $_SESSION['auth'] is 'mfa' (password and code), or 'pw'
// (password only) while two-step sign-in is off. Turning it on sends 'pw' sessions
// back here. Anything else, such as an old 'admin' session, signs in again too.
$signedIn = ($_SESSION['auth'] ?? '') === 'mfa' || (!ADMIN_TWO_STEP && ($_SESSION['auth'] ?? '') === 'pw');
// Not signed in, but this browser holds a kept sign-in (lib/keep.php): the same person again.
if (!$signedIn && isset($_COOKIE[ADMIN_KEEP_COOKIE]) && ($kept = admin_keep_check($config, $users)) !== null) {
    session_regenerate_id(true);
    $_SESSION = ['auth' => $kept['level'], 'user' => $kept['user'], 'seen' => time(), 'csrf' => bin2hex(random_bytes(16)), 'kept' => 1,
        'pw_tag' => hash('sha256', $users[$kept['user']]['hash'])];
    admin_who(['user' => $kept['user'], 'role' => $users[$kept['user']]['role']]);
    $signedIn = true;
}
if (!$signedIn) {
    $error = $signedOutNote;
    [$fails] = admin_fails($config);
    $passwordOk = !empty($_SESSION['pw_ok']) && time() - (int) $_SESSION['pw_ok'] < 300;
    $action = (string) ($_POST['action'] ?? '');

    if (!$passwordOk) {
        $typed = is_string($_POST['username'] ?? null) ? $_POST['username'] : '';
        if ($action === 'login') {
            if ($fails >= ADMIN_MAX_FAILS) {
                $error = 'Too many wrong tries. Wait 15 minutes.';
            } else {
                // Named users: an unknown name is checked against a real user's hash and then
                // refused, so a wrong name and a wrong password take the same time and give the
                // same message. Without a users block, the single password as before.
                $name = ADMIN_NAMED_USERS ? admin_username($typed) : '';
                $known = !ADMIN_NAMED_USERS || isset($users[$name]);
                $against = ADMIN_NAMED_USERS ? ($users[$name]['hash'] ?? ($users ? reset($users)['hash'] : ADMIN_DUMMY_HASH)) : $hash;
                $passwordMatches = password_verify(is_string($_POST['password'] ?? null) ? $_POST['password'] : '', $against);
                if (!admin_token_ok() || !$known || !$passwordMatches) {
                    [$fails] = admin_fails($config, true);
                    tg_audit($config, ADMIN_NAMED_USERS ? admin_actor(admin_typed_name($typed)) : 'admin', 'login_failed',
                        ADMIN_NAMED_USERS ? ($known ? 'wrong password' : 'no such user') : '');
                    $error = $fails >= ADMIN_MAX_FAILS ? 'Too many wrong tries. Wait 15 minutes.'
                        : (ADMIN_NAMED_USERS ? 'Wrong username or password.' : 'Wrong password.');
                } else {
                    session_regenerate_id(true);
                    admin_keep_forget($config); // any kept sign-in on this browser ends; a kept user gets a new one below
                    if (!ADMIN_TWO_STEP) {
                        admin_fails($config, false, true);
                        $_SESSION = ['auth' => 'pw', 'user' => $name, 'seen' => time(), 'csrf' => bin2hex(random_bytes(16))];
                        tg_audit($config, admin_actor($name), 'login', 'password');
                    } else {
                        $_SESSION = ['pw_ok' => time(), 'user' => $name, 'csrf' => bin2hex(random_bytes(16))];
                    }
                    header('Location: ./');
                    exit;
                }
            }
        }
        // A broken users block says so here, in general words (no usernames on a public page).
        $setup = array_values(array_unique(array_column(admin_users_problems($admin), 0)));
        if ($setup) {
            $error = ($error !== '' ? $error . ' ' : '') . 'Dashboard setup: ' . implode(' ', $setup)
                . ' Fix the admin users block in the private config; System health lists the details once an owner can sign in.';
        }
        admin_login_page('Welcome back', 'Sign in to see sales, people and messages.', $error,
            '<input type="hidden" name="action" value="login">'
            . (ADMIN_NAMED_USERS ? '<label for="user">Username</label>'
                . '<input id="user" name="username" value="' . h(admin_username($typed)) . '" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="40" required'
                . ($typed === '' ? ' autofocus' : '') . '>' : '')
            . '<label for="pw">Password</label>'
            . '<input id="pw" type="password" name="password" autocomplete="current-password" required' . (!ADMIN_NAMED_USERS || $typed !== '' ? ' autofocus' : '') . '>'
            . '<button type="submit" class="btn btn-primary">' . (ADMIN_TWO_STEP ? 'Continue' : 'Sign in') . '</button>');
    }

    // ---------- Step 2: a code from the authenticator app (each person has their own key) ----------
    $who = (string) ($_SESSION['user'] ?? '');
    $pdo = tg_db($config);
    if ($pdo === null) {
        admin_login_page('The database is not answering', 'Check the db block in the private config, then reload this page.', '', '');
    }
    $record = totp_record($pdo, $who);
    $finish = static function (string $how) use ($config, $who): void {
        admin_fails($config, false, true);
        session_regenerate_id(true);
        $_SESSION = ['auth' => 'mfa', 'user' => $who, 'seen' => time(), 'csrf' => bin2hex(random_bytes(16))] + array_intersect_key($_SESSION, ['flash' => 1]);
        tg_audit($config, admin_actor($who), 'login', $how);
        header('Location: ./');
        exit;
    };

    if ($record === null) {
        // First sign-in since two-step sign-in arrived: set it up now.
        $_SESSION['new_secret'] ??= totp_new_secret();
        $secret = $_SESSION['new_secret'];
        if ($action === 'mfa_setup' && admin_token_ok()) {
            if ($fails >= ADMIN_MAX_FAILS) {
                $error = 'Too many wrong tries. Wait 15 minutes.';
            } elseif (($step = totp_match($secret, (string) ($_POST['code'] ?? ''), time())) === null) {
                admin_fails($config, true);
                $error = 'That code did not match. Check the app shows "Gurukul" and try the newest code.';
            } else {
                [$plain, $hashes] = totp_backup_codes();
                $save = $pdo->prepare('INSERT IGNORE INTO admin_auth (user, totp_secret, backup_codes, last_step) VALUES (?, ?, ?, ?)');
                $save->execute([$who, $secret, json_encode($hashes), $step]); // this code is now used up
                if ($save->rowCount() === 1) {
                    tg_audit($config, admin_actor($who), 'mfa_setup');
                    $_SESSION['flash'] = ['tone' => 'good', 'text' => 'Two-step sign-in is on. Save these backup codes somewhere safe, such as your password manager. Each works once, if you ever lose your phone.', 'codes' => $plain];
                    unset($_SESSION['new_secret']);
                    $finish('set up two-step sign-in');
                }
                $error = 'Two-step sign-in was just set up elsewhere. Reload to sign in with that.';
            }
        }
        $grouped = trim(chunk_split($secret, 4, ' '));
        admin_login_page('Set up two-step sign-in', 'One time only. From now on, signing in needs your password and a 6-digit code from your phone.', $error,
            '<input type="hidden" name="action" value="mfa_setup">'
            . '<ol class="setup-steps"><li>Install <strong>Google Authenticator</strong> (or any authenticator app) on your phone.</li>'
            . '<li>On your phone, tap <a href="' . h(totp_uri($secret, $who)) . '">this link</a>. Or in the app tap <strong>+</strong>, then <strong>Enter a setup key</strong>, name it Gurukul, and type this key:</li></ol>'
            . '<p class="setup-key"><code>' . h($grouped) . '</code></p>'
            . '<p class="muted small">Keep this key private. Anyone with it can make your codes.</p>'
            . admin_code_field('3. Type the 6-digit code the app shows')
            . '<button type="submit" class="btn btn-primary">Turn on and sign in</button>');
    }

    if ($action === 'mfa' && admin_token_ok()) {
        if ($fails >= ADMIN_MAX_FAILS) {
            $error = 'Too many wrong tries. Wait 15 minutes.';
        } elseif (($how = totp_sign_in($pdo, $who, (string) ($_POST['code'] ?? ''), time())) !== null) {
            if ($how === 'backup') {
                $left = count(json_decode((string) (totp_record($pdo, $who)['backup_codes'] ?? '[]'), true) ?: []);
                $_SESSION['flash'] = ['tone' => 'warn', 'text' => 'You signed in with a backup code. ' . $left . ' left. Make new ones in Settings if you are running low.'];
            }
            $finish($how === 'backup' ? 'backup code' : 'app code');
        } else {
            [$fails] = admin_fails($config, true);
            tg_audit($config, admin_actor($who), 'code_failed');
            $error = $fails >= ADMIN_MAX_FAILS ? 'Too many wrong tries. Wait 15 minutes.' : 'That code did not work. Codes change every 30 seconds, and each works once.';
        }
    }
    admin_login_page('Enter your code', 'Open your authenticator app and type the 6-digit code for Gurukul. Lost your phone? Use a backup code.', $error,
        '<input type="hidden" name="action" value="mfa">' . admin_code_field('Code')
        . '<button type="submit" class="btn btn-primary">Sign in</button>');
}
// Being active keeps the session alive for 30 minutes. An auto-refresh (the inbox list
// reloads itself) is not activity, so a dashboard left open still signs out. This idle
// timer stays on real time on purpose: it is security, not a business rule.
if (!(($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['auto'] ?? '') === '1')) {
    $_SESSION['seen'] = time();
}
// A kept viewer signed in with their password gets this browser's long-lived cookie now.
if (empty($_SESSION['kept']) && admin_keep_on(admin_who()['user'], $users)) {
    admin_keep_issue($config, admin_who()['user'], $users, (string) $_SESSION['auth']);
} elseif (!empty($_SESSION['kept'])) {
    admin_keep_touch($config);
}

// ---------- Signed in ----------
$pdo = tg_db($config);
if ($pdo === null) {
    admin_document('Dashboard', '<main class="login"><div class="login-card"><h1>The database is not answering</h1>'
        . '<p class="muted">Check the db block in the private config, then reload this page.</p></div></main>', 'is-login');
}

// Changes (settings, add-on delivery, resending an email) arrive as POST and come back as a page.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    admin_handle_post($pdo, $config);
}

// Filters are plain words and numbers. Anything else (such as ?q[]=) is ignored.
$_GET = array_filter($_GET, 'is_string');

$sections = require __DIR__ . '/lib/sections.php';
$key = (string) ($_GET['view'] ?? 'overview');
if (!array_key_exists($key, $sections)) {
    $key = 'overview';
}
$section = $sections[$key];
$now = rp_now($config); // the test clock, when one is set with test keys; otherwise the real time

// Picked dates arrive from the period form as from= and to=. They become one range= value
// (2026-11-20..2026-11-27), so every link that carries the period carries them too.
if (isset($_GET['from']) || isset($_GET['to'])) {
    $pickFrom = (string) ($_GET['from'] ?? '');
    $pickTo = (string) ($_GET['to'] ?? '');
    $picked = admin_range(($pickFrom !== '' ? $pickFrom : $pickTo) . '..' . ($pickTo !== '' ? $pickTo : $pickFrom), $now);
    $params = array_diff_key($_GET, ['from' => 1, 'to' => 1, 'range' => 1, 'p' => 1, 'export' => 1, 'auto' => 1]);
    if ($picked['custom']) {
        $params['range'] = $picked['key'];
    } else {
        $_SESSION['flash'] = ['tone' => 'bad', 'text' => 'Pick a start date and an end date.'];
    }
    header('Location: ' . admin_url($params), true, 303);
    exit;
}
$d = [
    'pdo'     => $pdo,
    'config'  => $config,
    'now'     => $now,
    'product' => $config['product'],
    'view'    => $key,
    'range'   => admin_range((string) ($_GET['range'] ?? ''), $now),
];

$render = require __DIR__ . '/views/' . $key . '.php';
$page = $render($d) + ['title' => $section['label'], 'intro' => $section['intro'], 'actions' => '', 'back' => null, 'body' => '', 'refresh' => 0, 'heading' => null, 'class' => ''];

// ---------- Menu ----------
$checks = admin_checks($pdo, $config, $now);
$bad = count(array_filter($checks, static fn($c) => $c['level'] === 'bad'));
$warn = count(array_filter($checks, static fn($c) => $c['level'] === 'warn'));
$badges = ['health' => [$bad + $warn, $bad > 0 ? 'bad' : 'warn'], 'inbox' => [admin_inbox_unread($pdo), 'info']];

$nav = '';
$group = null;
foreach ($sections as $k => $s) {
    if ($s['group'] !== $group) {
        $group = $s['group'];
        $nav .= '<p class="nav-group">' . h($group) . '</p>';
    }
    $on = $k === $key;
    $badge = '';
    if (!empty($badges[$k][0])) {
        $badge = '<b class="badge badge-' . $badges[$k][1] . '" aria-label="' . (int) $badges[$k][0] . ($k === 'inbox' ? ' unread' : ' to check') . '">' . (int) $badges[$k][0] . '</b>';
    }
    $range = $s['range'] && $d['range']['key'] !== '30d' ? $d['range']['key'] : '';
    $nav .= '<a class="nav-item' . ($on ? ' on' : '') . '"' . ($on ? ' aria-current="page"' : '') . ' title="' . h($s['label']) . '"'
        . ' href="' . h(admin_url(['view' => $k === 'overview' ? '' : $k, 'range' => $range])) . '">'
        . icon($s['icon']) . '<span>' . h($s['label']) . '</span>' . $badge . '</a>';
}

// ---------- Period picker: keeps the page's other filters ----------
$tools = '';
if ($section['range']) {
    $keep = array_diff_key($_GET, ['range' => 1, 'p' => 1, 'export' => 1]);
    $tools .= '<nav class="segmented" aria-label="Period">';
    foreach (ADMIN_RANGES as $rk => $r) {
        $on = $rk === $d['range']['key'];
        $tools .= '<a' . ($on ? ' class="on" aria-current="true"' : '') . ' href="'
            . h(admin_url(['range' => $rk === '30d' ? '' : $rk] + $keep)) . '">' . h($r['label']) . '</a>';
    }
    $tools .= '</nav>';
    // Or one month: a menu of months, with arrows to the month before and after once one is picked.
    $months = admin_months($now);
    $at = array_search($d['range']['month'], $months, true);
    $thisMonth = (new DateTimeImmutable('@' . $now))->setTimezone(ist())->format('Y-m-d');
    $step = static function (?string $month, string $label, string $arrow) use ($keep): string {
        return $month === null ? '<span class="month-step off" aria-hidden="true">' . $arrow . '</span>'
            : '<a class="month-step" href="' . h(admin_url(['range' => $month] + $keep)) . '" aria-label="' . h($label . ', ' . (new DateTimeImmutable($month . '-01', ist()))->format('F Y')) . '">' . $arrow . '</a>';
    };
    $menu = '';
    foreach ($months as $m) {
        $on = $m === $d['range']['month'];
        $menu .= '<a' . ($on ? ' class="on" aria-current="true"' : '') . ' href="' . h(admin_url(['range' => $m] + $keep)) . '">' . h(admin_month_label($m, $thisMonth)) . '</a>';
    }
    $tools .= '<nav class="month-pick' . ($at !== false ? ' on' : '') . '" aria-label="Month">' . ($at !== false ? $step($months[$at + 1] ?? null, 'Month before', '‹') : '')
        . '<details><summary>' . h($at !== false ? (new DateTimeImmutable($months[$at] . '-01', ist()))->format('F Y') : 'By month') . '</summary><div class="month-menu">' . $menu . '</div></details>'
        . ($at !== false ? $step($months[$at - 1] ?? null, 'Month after', '›') : '') . '</nav>';
    // Or any dates: a plain form (no script). Empty "from" for all time; "to" is today unless picked.
    $r = $d['range'];
    $todayYmd = (new DateTimeImmutable('@' . $now))->setTimezone(ist())->format('Y-m-d');
    $hidden = '';
    foreach (array_diff_key($keep, ['from' => 1, 'to' => 1, 'auto' => 1]) as $name => $value) {
        $hidden .= '<input type="hidden" name="' . h((string) $name) . '" value="' . h((string) $value) . '">';
    }
    $tools .= '<form class="range-pick' . ($r['custom'] && $r['month'] === null ? ' on' : '') . '" method="get" action="./" aria-label="Pick dates">' . $hidden
        . '<label class="visually-hidden" for="range-from">From</label>'
        . '<input type="date" id="range-from" name="from" value="' . h((string) ($r['day'] ?? '')) . '" max="' . h($todayYmd) . '" required>'
        . '<span aria-hidden="true">–</span>'
        . '<label class="visually-hidden" for="range-to">To</label>'
        . '<input type="date" id="range-to" name="to" value="' . h((string) ($r['until'] ?? $todayYmd)) . '" max="' . h($todayYmd) . '" required>'
        . '<button type="submit">Show</button></form>';
}
$tools .= $page['actions'];

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$flashHtml = '';
if (is_array($flash)) {
    $codes = '';
    if (!empty($flash['codes'])) {
        $codes = '<ol class="codes">' . implode('', array_map(static fn($c) => '<li><code>' . h($c) . '</code></li>', $flash['codes'])) . '</ol>';
    }
    // Backup codes stay in the page so they can't fade away. Other messages float at
    // the bottom of the screen, so they are seen even when the page reopens part-way down.
    // Good news fades on its own; a problem stays until closed (a CSS-only checkbox).
    $flashHtml = $codes !== ''
        ? '<div class="flash flash-' . h($flash['tone']) . '" role="status">' . icon('alert')
            . '<div><p>' . h($flash['text']) . '</p>' . $codes . '</div></div>'
        : '<input type="checkbox" id="toast-close" class="toast-close" hidden>'
            . '<div class="flash toast flash-' . h($flash['tone']) . '" role="' . ($flash['tone'] === 'good' ? 'status' : 'alert') . '">'
            . icon($flash['tone'] === 'good' ? 'check' : 'alert') . '<div><p>' . h($flash['text']) . '</p></div>'
            . '<label for="toast-close" class="toast-x" aria-label="Close">' . icon('x') . '</label></div>';
}

$me = admin_display_name(admin_who()['user']);
$back = $page['back'] ? '<a class="back" href="' . h($page['back'][1]) . '">' . icon('back') . h($page['back'][0]) . '</a>' : '';

// The sidebar: brand, the menu by group, then who is signed in. Below 860px wide it folds
// into a top bar; the menu button is a checkbox (#nav-open) styled in admin.css, no script.
// admin.js runs right after the sidebar (whole, so the menu has its final height) and scrolls
// the menu to where it was on the last page.
$side = '<input type="checkbox" id="nav-open" class="nav-open" aria-label="Menu" aria-controls="side-menu">'
    . '<aside class="side" id="side-menu"><div class="side-top"><a class="brand" href="./"><img src="/assets/images/favicon.png" alt="" width="34" height="34">'
    . '<span><strong>Gurukul</strong><small>Masterclass dashboard</small></span></a>'
    . '<label for="nav-open" class="menu-btn" aria-hidden="true">' . icon('menu') . '<span class="when-shut">Menu</span><span class="when-open">Close</span></label></div>'
    . '<nav class="nav" aria-label="Dashboard">' . $nav . '</nav>'
    . '<div class="side-bottom">'
    . '<div class="side-user"><span class="avatar" aria-hidden="true">' . h(strtoupper(substr($me !== '' ? $me : 'Y', 0, 1))) . '</span>'
    . '<span class="side-user-text"><span class="side-user-name">' . h($me !== '' ? $me : 'You') . '</span>'
    . (admin_read_only() ? ui_pill('Read-only', 'info') : '') . '</span>'
    . '<form class="side-foot" method="post"><input type="hidden" name="action" value="logout">'
    . '<input type="hidden" name="csrf" value="' . h(admin_token()) . '">'
    . '<button type="submit" class="icon-btn" title="Sign out" aria-label="Sign out">' . icon('logout') . '</button></form></div></div></aside>'
    . '<script src="admin.js?v=' . ADMIN_JS_VERSION . '"></script>';

admin_document($page['title'], '<a class="skip" href="#main">Skip to content</a><div class="app">' . $side
    . '<main id="main" class="main"><header class="page-head"><div class="page-title">' . $back
    . '<h1>' . ($page['heading'] ?? h($page['title'])) . '</h1><p>' . h($page['intro']) . '</p></div>'
    . ($tools !== '' ? '<div class="page-tools">' . $tools . '</div>' : '') . '</header>'
    . $flashHtml . $page['body']
    . '<footer class="page-foot">All times IST · Every change is logged · Loaded ' . h(date('j M, g:i A', $now)) . '</footer></main></div>',
    // is-past: the picked days ended before today, so no chart bar is today's.
    // is-after: a page after a change (it has a message) skips the entry motion. The page class never says
    // "ads": ad blockers hide a body classed view-ads (2 Dec 2026), so the Ads page is page-campaigns.
    trim('page-' . str_replace('ads', 'campaigns', $key) . ' ' . $page['class'] . ($flashHtml !== '' ? ' is-after' : '')
        . ($section['range'] && $d['range']['until'] !== null && $d['range']['until'] < (new DateTimeImmutable('@' . $now))->setTimezone(ist())->format('Y-m-d') ? ' is-past' : '')), (int) $page['refresh']);
