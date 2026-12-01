<?php
/**
 * Who is signed in, and what they may do.
 *
 * Named users live in the private config's admin block:
 *   'users' => ['deenu_khan' => ['hash' => '$2y$...', 'role' => 'owner'],
 *               'rishav'     => ['hash' => '$2y$...', 'role' => 'viewer']]
 * An owner can change things. A viewer sees every page exactly as an owner does
 * (emails, numbers, chat text, media, CSV downloads) but changes nothing: every POST
 * except signing out is refused before any action runs (index.php), and the forms
 * and buttons that change things are not drawn (lib/ui.php and a few views).
 *
 * With no usable users block (missing, or every hash still a PASTE placeholder) the
 * old single password signs in, as the owner, exactly as before named users.
 * The role is read from the config on every request, so editing the config takes
 * effect at once, and a user removed from it is signed out on their next click.
 */

/** A username as typed, made comparable: trimmed and lower case. '' when it can't be a username. */
function admin_username(string $typed): string
{
    $name = strtolower(trim($typed));
    return preg_match('/^[a-z0-9][a-z0-9._-]{0,39}$/', $name) ? $name : '';
}

/**
 * The usable named users from the admin block: username => [hash, role]. Entries with a
 * bad name or a missing or PASTE hash are skipped. Any role but 'owner' is a viewer.
 */
function admin_config_users(array $admin): array
{
    $users = [];
    foreach (is_array($admin['users'] ?? null) ? $admin['users'] : [] as $name => $u) {
        $key = admin_username((string) $name);
        $hash = is_array($u) ? (string) ($u['hash'] ?? '') : '';
        if ($key === '' || $hash === '' || !str_starts_with($hash, '$')) {
            continue; // includes PASTE_... placeholders
        }
        $users[$key] = ['hash' => $hash, 'role' => ($u['role'] ?? '') === 'owner' ? 'owner' : 'viewer'];
    }
    return $users;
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

/** A username shown as a name: deenu_khan becomes Deenu Khan. '' for the single password. */
function admin_display_name(string $user): string
{
    return ucwords(str_replace(['_', '.', '-'], ' ', $user));
}

/** How an audit actor reads on the Activity log. */
function admin_actor_label(string $actor): string
{
    if ($actor === 'admin') {
        return ADMIN_NAMED_USERS ? 'Shared password' : 'You';
    }
    if (str_starts_with($actor, 'admin:')) {
        $user = substr($actor, 6);
        return admin_display_name($user) . ($user === admin_who()['user'] ? ' (you)' : '');
    }
    return ['reconcile' => 'Nightly check', 'system' => 'System'][$actor] ?? $actor;
}
