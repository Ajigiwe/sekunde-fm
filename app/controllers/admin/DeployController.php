<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Models\Deploy;
use App\Models\Environment;
use App\Models\Migration;

/**
 * Pull code changes from GitHub without shell access or cPanel.
 * Administrator only: this writes over the running application.
 */
final class DeployController
{
    public function index(): void
    {
        require_cap('manage_options');

        $head = null;
        $error = null;
        if (($_GET['check'] ?? '') === '1') {
            $head = Deploy::remoteHead();
            if (!$head['ok']) {
                $error = $head['error'] ?? 'Could not read the remote branch.';
                $head = null;
            }
        }

        $state = Deploy::state();
        $cfg = Deploy::config();

        render_admin('deploy', [
            'flash'     => flash_pull(),
            'error'     => $error,
            'head'      => $head,
            'state'     => $state,
            'config'    => $cfg,
            'history'   => Deploy::history(10),
            'snapshots' => Deploy::snapshots(),
            'behind'    => $head !== null && ($state['sha'] ?? '') !== ($head['sha'] ?? ''),
            'tokenSet'  => $cfg['token'] !== '',
            'applied'   => Migration::applied(),
            'pending'   => Migration::pending(),
            'failed'    => Migration::failed(),
            'env'       => Environment::checks(),
        ]);
    }

    public function run(): void
    {
        require_cap('manage_options');
        csrf_verify();

        if (($_POST['confirm'] ?? '') !== '1') {
            flash('Tick the confirmation box first — a deploy overwrites the running code.', 'error');
            redirect('admin/deploy');
        }

        $expect = trim((string) ($_POST['expect_sha'] ?? ''));
        $result = Deploy::run((int) auth_user()['id'], ($_POST['force'] ?? '') === '1', $expect !== '' ? $expect : null);
        if (!$result['ok']) {
            flash('Deploy failed: ' . ($result['error'] ?? 'unknown error'), 'error');
            redirect('admin/deploy');
        }

        flash(sprintf(
            'Deployed %s — %d file(s) written, %d removed. Snapshot kept as %s.',
            substr((string) $result['sha'], 0, 8),
            $result['files']['written'],
            $result['files']['deleted'],
            (string) $result['snapshot']
        ));
        $pending = Migration::pending();
        if ($pending !== []) {
            flash(count($pending) . ' migration(s) are waiting — review them below and press "Run pending".', 'error');
        }
        redirect('admin/deploy');
    }

    public function rollback(): void
    {
        require_cap('manage_options');
        csrf_verify();

        if (($_POST['confirm'] ?? '') !== '1') {
            flash('Tick the confirmation box first — a rollback overwrites the running code.', 'error');
            redirect('admin/deploy');
        }

        $result = Deploy::rollback((int) auth_user()['id']);
        flash($result['ok']
            ? 'Rolled back: ' . $result['files'] . ' file(s) restored from ' . $result['snapshot'] . '.'
            : 'Rollback failed: ' . ($result['error'] ?? 'unknown error'), $result['ok'] ? 'ok' : 'error');
        redirect('admin/deploy');
    }

    /** Apply any migration files shipped since the last deploy. */
    public function migrate(): void
    {
        require_cap('manage_options');
        csrf_verify();

        $result = Migration::runPending();
        if (!$result['ok']) {
            flash('Migration failed: ' . ($result['error'] ?? 'unknown error'), 'error');
            redirect('admin/deploy');
        }
        if ($result['ran'] === []) {
            flash('Nothing to migrate — the schema is up to date.');
        } else {
            flash('Applied ' . count($result['ran']) . ' migration(s): ' . implode(', ', $result['ran']) . '.');
        }
        cache_flush();
        redirect('admin/deploy');
    }

    public function settings(): void
    {
        require_cap('manage_options');
        csrf_verify();

        $repo = trim((string) ($_POST['repo'] ?? ''));
        $branch = trim((string) ($_POST['branch'] ?? 'main'));
        $token = trim((string) ($_POST['token'] ?? ''));

        if (!preg_match('#^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$#', $repo)) {
            flash('Repository must look like owner/name.', 'error');
            redirect('admin/deploy');
        }

        $allowed = [
            'deploy_repo'    => $repo,
            'deploy_branch'  => $branch !== '' ? $branch : 'main',
            'deploy_enabled' => isset($_POST['enabled']) ? '1' : '0',
        ];
        if ($token !== '') {
            $allowed['deploy_token'] = $token;
        } elseif (isset($_POST['clear_token'])) {
            $allowed['deploy_token'] = '';
        }

        $stmt = db()->prepare('INSERT INTO settings (`key`, `value`) VALUES (:k, :v)
                               ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
        foreach ($allowed as $k => $v) {
            $stmt->execute([':k' => $k, ':v' => $v]);
        }
        flash('Deploy settings saved.');
        redirect('admin/deploy');
    }
}
