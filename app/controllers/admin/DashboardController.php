<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Models\Backup;
use App\Models\Post;
use App\Models\Visit;

final class DashboardController
{
    public function index(): void
    {
        require_login();

        $backups = can('manage_options') ? Backup::all() : [];

        render_admin('dashboard', [
            'flash'    => flash_pull(),
            'counts'   => Post::countsByStatus(),
            'summary'  => Visit::summary(),
            'daily'    => Visit::daily(14),
            'top'      => array_slice(Post::mostRead(5), 0, 5),
            'recent'   => Post::latest(5),
            'drafts'   => Post::adminList('', 'draft', 1, 5)['items'],
            'lastBackup' => $backups[0] ?? null,
        ]);
    }
}
