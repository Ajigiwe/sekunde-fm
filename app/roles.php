<?php
declare(strict_types=1);

/**
 * Capability model, mirroring WordPress's own role definitions
 * (wp-admin/includes/schema.php: administrator = 19 caps, editor = 11).
 *
 * The difference that matters here: an editor can write, publish, edit anyone
 * else's story, upload media and manage sections — but cannot reach site
 * settings or the team list. That is exactly WP's editor vs administrator split,
 * minus the plugin/theme capabilities we have no equivalent for.
 */

const SEK_CAPS = [
    'admin' => [
        'edit_posts'          => true,
        'edit_others_posts'   => true,
        'publish_posts'       => true,
        'upload_files'        => true,
        'manage_categories'   => true,
        'view_traffic'        => true,
        'unfiltered_html'     => true,   // WP: administrators may post raw HTML
        'manage_options'      => true,   // WP: settings screen
        'edit_users'          => true,   // WP: team / roles
    ],
    'editor' => [
        'edit_posts'          => true,
        'edit_others_posts'   => true,
        'publish_posts'       => true,
        'upload_files'        => true,
        'manage_categories'   => true,
        'view_traffic'        => true,
        'unfiltered_html'     => false,  // WP: editors are filtered on single site
        'manage_options'      => false,
        'edit_users'          => false,
    ],
];

function can(string $capability): bool
{
    $user = auth_user();
    if ($user === null) {
        return false;
    }
    $role = $user['role'] === 'admin' ? 'admin' : 'editor';
    return (bool) (SEK_CAPS[$role][$capability] ?? false);
}

function is_admin(): bool
{
    return (auth_user()['role'] ?? '') === 'admin';
}

function require_cap(string $capability): void
{
    require_login();
    if (!can($capability)) {
        http_response_code(403);
        render_admin('errors/403', [
            'capability' => $capability,
            'role'       => auth_user()['role'] ?? 'editor',
        ]);
        exit;
    }
}
