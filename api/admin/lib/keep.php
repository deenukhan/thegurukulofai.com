<?php
/**
 * "Stay signed in" for chosen read-only users (Deenu's ask, 18 Dec 2026): Rishav should
 * never be signed out by the dashboard on his own browser. Owners keep the 30-minute
 * idle sign-out.
 *
 * How: when a user in ADMIN_KEEP_USERS is fully signed in, the browser gets a long-lived
 * cookie holding a random token. The database keeps only the token's hash. When the PHP
 * session has gone (idle, the server clearing old sessions, or the browser closed), that
 * cookie signs the same person in again on that browser. The idle sign-out is skipped
 * for these users too.
 *
 * A kept browser stops working when: the person signs out on it; the user leaves the
 * private config's users block or stops being a viewer; their password hash changes;
 * two-step sign-in is switched on (the token was made without a code); it goes unused for
 * ADMIN_KEEP_DAYS. Signing out on a browser removes its token whoever is signed in, so a
 * shared computer is cleared by any sign-out.
 *
 * The table makes itself on first use, so it needs no change to the store's schema version.
 */

/** Usernames (as in the private config's users block) that stay signed in. Viewers only. */
const ADMIN_KEEP_USERS = ['rishav'];
const ADMIN_KEEP_COOKIE = 'tg_admin_keep';
/** Days a kept browser lasts without a visit; each visit starts the count again. Chrome caps cookies at 400. */
const ADMIN_KEEP_DAYS = 400;
/** Kept browsers per person; making one more drops the oldest. */
const ADMIN_KEEP_MAX = 5;

/** True when this user stays signed in: listed, named users on, still in the config, and a viewer. */
function admin_keep_on(string $user, array $users): bool
{
    return $user !== '' && ADMIN_NAMED_USERS && in_array($user, ADMIN_KEEP_USERS, true)
        && isset($users[$user]) && $users[$user]['role'] === 'viewer';
}

function admin_keep_ready(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_keep (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user VARCHAR(40) NOT NULL,
        token_hash CHAR(64) NOT NULL COMMENT 'sha256 of the cookie token; the token itself is never stored',
        pw_tag CHAR(64) NOT NULL COMMENT 'sha256 of the password hash when it was made: a new password ends it',
        level VARCHAR(8) NOT NULL COMMENT 'pw or mfa: how the person had signed in',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_token (token_hash),
        KEY idx_user (user)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

/**
 * Sets or clears the cookie. Lax, not Strict like the session cookie, so opening the
 * dashboard from a link (WhatsApp, email) still finds it; it only ever signs in a viewer,
 * and every change still needs the page token.
 */
function admin_keep_cookie(string $value, int $expires): void
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    setcookie(ADMIN_KEEP_COOKIE, $value, ['expires' => $expires, 'path' => '/api/admin/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}

/** The cookie's token when it has the right shape, else ''. */
function admin_keep_token(): string
{
    $t = $_COOKIE[ADMIN_KEEP_COOKIE] ?? '';
    return is_string($t) && preg_match('/^[0-9a-f]{64}$/', $t) ? $t : '';
}

/** Gives this browser a kept sign-in for $user. Quietly does nothing when the database is down. */
function admin_keep_issue(array $config, string $user, array $users, string $level): void
{
    $pdo = tg_db($config);
    if ($pdo === null) {
        return;
    }
    try {
        admin_keep_ready($pdo);
        $token = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO admin_keep (user, token_hash, pw_tag, level) VALUES (?, ?, ?, ?)')
            ->execute([$user, hash('sha256', $token), hash('sha256', $users[$user]['hash']), $level]);
        // Old and surplus browsers go: unused too long, or beyond the newest ADMIN_KEEP_MAX.
        $pdo->prepare('DELETE FROM admin_keep WHERE last_used_at < NOW() - INTERVAL ' . ADMIN_KEEP_DAYS . ' DAY')->execute();
        $ids = array_column(rows($pdo, 'SELECT id FROM admin_keep WHERE user = ? ORDER BY id DESC', [$user]), 'id');
        foreach (array_slice($ids, ADMIN_KEEP_MAX) as $id) {
            $pdo->prepare('DELETE FROM admin_keep WHERE id = ?')->execute([$id]);
        }
        admin_keep_cookie($token, time() + ADMIN_KEEP_DAYS * 86400);
        $_SESSION['kept'] = 1;
        $_SESSION['pw_tag'] = hash('sha256', $users[$user]['hash']); // index.php ends this session when the password changes
        tg_audit($config, admin_actor($user), 'keep_on', 'this browser stays signed in');
    } catch (Throwable $e) {
        $_SESSION['kept'] = 1; // not again on every page of this visit
        error_log('admin_keep_issue: ' . $e->getMessage());
    }
}

/**
 * The person this browser's kept sign-in belongs to, with how they had signed in, or null.
 * A token that no longer fits (see the top of this file) is deleted and its cookie cleared.
 */
function admin_keep_check(array $config, array $users): ?array
{
    $token = admin_keep_token();
    if ($token === '') {
        if (isset($_COOKIE[ADMIN_KEEP_COOKIE])) {
            admin_keep_cookie('', 1);
        }
        return null;
    }
    $pdo = tg_db($config);
    if ($pdo === null) {
        return null; // database down: keep the cookie and try again next time
    }
    try {
        admin_keep_ready($pdo);
        $hash = hash('sha256', $token);
        $r = row($pdo, 'SELECT id, user, pw_tag, level, last_used_at FROM admin_keep WHERE token_hash = ?', [$hash]);
        $user = (string) ($r['user'] ?? '');
        $ok = $r && admin_keep_on($user, $users)
            && hash_equals((string) $r['pw_tag'], hash('sha256', $users[$user]['hash']))
            && strtotime((string) $r['last_used_at']) > time() - ADMIN_KEEP_DAYS * 86400
            && (!ADMIN_TWO_STEP || $r['level'] === 'mfa');
        if (!$ok) {
            if ($r) {
                $pdo->prepare('DELETE FROM admin_keep WHERE id = ?')->execute([$r['id']]);
            }
            admin_keep_cookie('', 1);
            return null;
        }
        // Each return starts the 400 days again; a return after 6 hours away is written to Activity.
        $away = time() - strtotime((string) $r['last_used_at']);
        $pdo->prepare('UPDATE admin_keep SET last_used_at = NOW() WHERE id = ?')->execute([$r['id']]);
        $_SESSION['keep_touch'] = time();
        admin_keep_cookie($token, time() + ADMIN_KEEP_DAYS * 86400);
        if ($away > 6 * 3600) {
            tg_audit($config, admin_actor($user), 'login', 'stayed signed in');
        }
        return ['user' => $user, 'level' => (string) $r['level']];
    } catch (Throwable $e) {
        error_log('admin_keep_check: ' . $e->getMessage());
        return null;
    }
}

/**
 * While a kept person keeps using one session, their browser's "last used" moves on once an
 * hour, so the 400 days and the Activity row count from real use, not only from returns.
 */
function admin_keep_touch(array $config): void
{
    $token = admin_keep_token();
    if ($token === '' || time() - (int) ($_SESSION['keep_touch'] ?? 0) < 3600 || ($pdo = tg_db($config)) === null) {
        return;
    }
    $_SESSION['keep_touch'] = time();
    try {
        admin_keep_ready($pdo);
        $pdo->prepare('UPDATE admin_keep SET last_used_at = NOW() WHERE token_hash = ?')->execute([hash('sha256', $token)]);
        admin_keep_cookie($token, time() + ADMIN_KEEP_DAYS * 86400);
    } catch (Throwable $e) {
        error_log('admin_keep_touch: ' . $e->getMessage());
    }
}

/**
 * Signing out, or any password sign-in: this browser's token is deleted (whoever it belonged
 * to) and the cookie cleared. Returns the user it belonged to, or ''.
 */
function admin_keep_forget(array $config): string
{
    $user = '';
    $token = admin_keep_token();
    if ($token !== '' && ($pdo = tg_db($config)) !== null) {
        try {
            admin_keep_ready($pdo);
            $user = (string) (row($pdo, 'SELECT user FROM admin_keep WHERE token_hash = ?', [hash('sha256', $token)])['user'] ?? '');
            $pdo->prepare('DELETE FROM admin_keep WHERE token_hash = ?')->execute([hash('sha256', $token)]);
        } catch (Throwable $e) {
            error_log('admin_keep_forget: ' . $e->getMessage());
        }
    }
    if (isset($_COOKIE[ADMIN_KEEP_COOKIE])) {
        admin_keep_cookie('', 1);
    }
    return $user;
}
