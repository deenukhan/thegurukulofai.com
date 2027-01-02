<?php
/**
 * Who is signed in, and what they may do.
 *
 * Named users live in the private config's admin block:
 *   'users' => ['deenu' => ['hash' => '$2y$...', 'role' => 'owner'],
 *               'rishav'     => ['hash' => '$2y$...', 'role' => 'viewer']]
 * An owner can change things. A viewer sees every page exactly as an owner does
 * (emails, numbers, chat text, media, CSV downloads) but changes nothing: every POST
 * except signing out is refused before any action runs (index.php), and the forms
 * and buttons that change things are not drawn (lib/ui.php and a few views).
 *
 * With no 'users' key at all, the old single password signs in, as the owner, exactly
 * as before named users. Once the key exists the single password never signs in, even
 * if every line in it is broken: then the sign-in page says what is wrong (without
 * usernames) and System health says it with names (admin_users_problems).
 * The role is read from the config on every request, so editing the config takes
 * effect at once, and a user removed from it is signed out on their next click.
 */

/** The only changes a viewer may make: their own new backup codes (two-step sign-in). */
const ADMIN_VIEWER_ACTIONS = ['backup_codes_new'];

/**
 * Forms a viewer does not see at all: they make or send something new, or only hold a
 * button. Every other form is shown to a viewer read-only (lib/ui.php ui_post), so the
 * current values inside it (a setting, a rule, a broadcast's choices) stay visible.
 */
const ADMIN_VIEWER_HIDDEN_FORMS = [
    'coupon_create', 'coupon_pause', 'coupon_resume', 'coupon_delete', 'recording_add', 'recording_delete', 'recording_send',
    'recording_later_class', 'recording_later_ok', 'lab_add', 'lab_count', 'lab_not', 'lab_delete', 'cost_add', 'cost_stop', 'cost_delete', 'call_move', 'call_cancel', 'call_block', 'call_unblock',
    'resend_confirm', 'setting_reset', 'setting_undo', 'addon_sent_session', 'wa_reply', 'wa_reply_quick', 'wa_send_template',
    'wa_quick_save', 'wa_quick_delete', 'wa_tag_add', 'wa_tag_remove', 'wa_optout', 'wa_optin', 'bc_test', 'bc_confirm',
    'bc_cancel', 'bc_resend', 'bc_delete', 'rule_on', 'rule_off', 'rule_test', 'rule_delete', 'preset_template', 'wat_submit',
    'wat_duplicate', 'wat_delete', 'wat_sync', 'wa_submit', 'wa_test', 'wa_subscribe', 'wa_register', 'wac_tag',
];

/** A username as typed, made comparable: trimmed and lower case. '' when it can't be a username. */
function admin_username(string $typed): string
{
    $name = strtolower(trim($typed));
    return preg_match('/^[a-z0-9][a-z0-9._-]{0,39}$/', $name) ? $name : '';
}

/** True once the admin block has a 'users' key at all: from then on the single password never signs in. */
function admin_users_configured(array $admin): bool
{
    return array_key_exists('users', $admin);
}

/**
 * The usable named users from the admin block: username => [hash, role]. Names are
 * trimmed and lower-cased; hashes trimmed; roles trimmed and lower-cased. An entry with
 * a bad name or a missing, PASTE or malformed hash is skipped (admin_users_problems says
 * which). Any role but 'owner' is a viewer.
 */
function admin_config_users(array $admin): array
{
    $users = [];
    foreach (is_array($admin['users'] ?? null) ? $admin['users'] : [] as $name => $u) {
        $key = admin_username((string) $name);
        $hash = is_array($u) ? trim((string) ($u['hash'] ?? '')) : '';
        if ($key === '' || isset($users[$key]) || password_get_info($hash)['algo'] === null) {
            continue; // includes PASTE_... placeholders
        }
        $role = is_array($u) ? strtolower(trim((string) ($u['role'] ?? ''))) : '';
        $users[$key] = ['hash' => $hash, 'role' => $role === 'owner' ? 'owner' : 'viewer'];
    }
    return $users;
}

/**
 * What is wrong with the users block, in plain words: [problem, detail with names].
 * The first part is safe for the public sign-in page (no usernames); the second is for
 * System health. Empty when there is no users key or it is fine. Never shows a hash.
 */
function admin_users_problems(array $admin): array
{
    if (!admin_users_configured($admin)) {
        return [];
    }
    $raw = $admin['users'];
    if (!is_array($raw) || $raw === []) {
        return [['The users block in the private config is empty.', 'Add at least one user with role owner.']];
    }
    $out = [];
    $seen = [];
    foreach ($raw as $name => $u) {
        $label = '"' . mb_substr((string) $name, 0, 40) . '"';
        $key = admin_username((string) $name);
        if ($key === '') {
            $out[] = ['A username in the users block has characters it cannot have (only letters, numbers, dot, dash and underscore; no spaces).',
                $label . ' is not a usable username: use only letters, numbers, dot, dash and underscore, no spaces.'];
            continue;
        }
        if (isset($seen[$key])) {
            $out[] = ['Two users in the users block have the same name.', $label . ' appears twice (names ignore capitals).'];
            continue;
        }
        $seen[$key] = true;
        $hash = is_array($u) ? trim((string) ($u['hash'] ?? '')) : '';
        if ($hash === '' || str_starts_with($hash, 'PASTE')) {
            $out[] = ['A user in the users block has no password hash yet.', $label . ' has no password hash yet (still PASTE or empty).'];
        } elseif (password_get_info($hash)['algo'] === null) {
            $out[] = ['A password hash in the users block is not a real hash (it should start with $2y$ or $argon2).',
                $label . '\'s hash is not a password hash. Make one with password_hash() and paste all of it.'];
        }
        $role = is_array($u) ? strtolower(trim((string) ($u['role'] ?? ''))) : '';
        if (!in_array($role, ['owner', 'viewer'], true)) {
            $out[] = ['A user in the users block has a role that is not owner or viewer, so they can only look.',
                $label . '\'s role is "' . mb_substr($role, 0, 20) . '", not owner or viewer, so they are read-only.'];
        }
    }
    $usable = admin_config_users($admin);
    if (!in_array('owner', array_column($usable, 'role'), true)) {
        $out[] = ['No one can change anything: the users block has no usable owner.',
            'No user with role owner and a real hash, so nobody can change settings. Give Deenu\'s line \'role\' => \'owner\'.'];
    }
    return $out;
}

/**
 * The signed-in person for this request: user ('' for the old single password) and role.
 * Before sign-in it is a viewer with no name, so nothing can change by accident.
 */
function admin_who(?array $set = null): array
{
    static $who = ['user' => '', 'role' => 'viewer'];
    if ($set !== null) {
        $who = $set;
    }
    return $who;
}

/** True for a read-only account: forms that change things are not drawn, and POSTs are refused. */
function admin_read_only(): bool
{
    return admin_who()['role'] !== 'owner';
}

/** The audit table's actor for this person: 'admin' for the single password, 'admin:<user>' for a named user. */
function admin_actor(?string $user = null): string
{
    $user ??= admin_who()['user'];
    return $user === '' ? 'admin' : 'admin:' . $user;
}

/** A username for a failed sign-in's audit row: only safe characters, at most 40. */
function admin_typed_name(string $typed): string
{
    $clean = substr((string) preg_replace('/[^a-z0-9._-]/', '', strtolower(trim($typed))), 0, 40);
    return $clean !== '' ? $clean : '?';
}

/** A username shown as a name: deenu becomes Deenu, rishav becomes Rishav. '' for the single password. */
function admin_display_name(string $user): string
{
    return ucwords(str_replace(['_', '.', '-'], ' ', $user));
}

/**
 * How an audit actor reads on the Activity log. Named users show as @username, so they
 * can't be mistaken for the system's own actors; a failed sign-in shows the name typed.
 */
function admin_actor_label(string $actor, string $action = ''): string
{
    if ($actor === 'admin') {
        return ADMIN_NAMED_USERS ? 'Shared password' : 'You';
    }
    if (str_starts_with($actor, 'admin:')) {
        $user = substr($actor, 6);
        if ($action === 'login_failed') {
            return 'Typed "' . $user . '"';
        }
        return '@' . $user . ($user === admin_who()['user'] ? ' (you)' : '');
    }
    return ['reconcile' => 'Nightly check', 'system' => 'System'][$actor] ?? $actor;
}
