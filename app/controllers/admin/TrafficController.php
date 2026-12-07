<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Models\Visit;

final class TrafficController
{
    public function index(): void
    {
        require_cap('view_traffic');

        $days = (int) ($_GET['days'] ?? 30);
        $days = in_array($days, [1, 7, 30, 90], true) ? $days : 30;

        render_admin('traffic', [
            'flash'      => flash_pull(),
            'days'       => $days,
            'summary'    => Visit::summary(),
            'daily'      => Visit::daily($days > 14 ? 14 : $days),
            'topPages'   => Visit::topPages($days, 10),
            'referrers'  => Visit::topReferrers($days, 8),
            'devices'    => Visit::devices($days),
            'recent'     => Visit::recent(25),
        ]);
    }
}
