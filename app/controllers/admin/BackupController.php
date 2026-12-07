<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Models\Backup;

/**
 * Backup and restore. Admin only: this can wipe the live database, so it sits
 * behind `manage_options`, exactly like WordPress's tools screen.
 */
final class BackupController
{
    public function index(): void
    {
        require_cap('manage_options');

        $dir = Backup::dir();
        render_admin('backup', [
            'flash'    => flash_pull(),
            'backups'  => Backup::all(),
            'dir'      => $dir,
            'writable' => is_writable($dir),
            'zip'      => class_exists(\ZipArchive::class),
            'free'     => (int) @disk_free_space($dir),
            'limit'    => $this->uploadLimit(),
            'error'    => null,
            'result'   => null,
        ]);
    }

    public function create(): void
    {
        require_cap('manage_options');
        csrf_verify();

        $withImages = ($_POST['with_images'] ?? '') === '1';
        $result = Backup::create($withImages);

        if (!$result['ok']) {
            flash((string) ($result['error'] ?? 'The backup failed.'), 'error');
        } else {
            flash('Backup created: ' . $result['file'] . ' (' . Backup::human((int) $result['size']) . ')');
        }
        redirect('admin/backups');
    }

    public function download(array $args): void
    {
        require_cap('manage_options');

        $path = Backup::path((string) ($args['file'] ?? ''));
        if ($path === null) {
            flash('That backup was not found.', 'error');
            redirect('admin/backups');
        }

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . basename($path) . '"');
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: no-store');
        readfile($path);
        exit;
    }

    /**
     * Restore from a backup already on the server, or from a zip uploaded here.
     * Either way the user must tick the confirmation box.
     */
    public function restore(): void
    {
        require_cap('manage_options');
        csrf_verify();

        if (($_POST['confirm'] ?? '') !== '1') {
            flash('Tick the confirmation box first - a restore replaces everything in the database.', 'error');
            redirect('admin/backups');
        }

        $source = null;
        $temp   = null;

        if (!empty($_FILES['archive']['tmp_name'])) {
            $upload = $_FILES['archive'];
            if (($upload['error'] ?? 1) !== UPLOAD_ERR_OK) {
                flash('The upload did not arrive completely. Check the file is under ' . $this->uploadLimit() . ' and try again.', 'error');
                redirect('admin/backups');
            }
            if (!preg_match('/\.zip$/i', (string) $upload['name'])) {
                flash('Upload a .zip backup, not another kind of file.', 'error');
                redirect('admin/backups');
            }
            $temp = tempnam(sys_get_temp_dir(), 'sekrestore');
            if ($temp === false || !move_uploaded_file($upload['tmp_name'], $temp)) {
                flash('The uploaded backup could not be read.', 'error');
                redirect('admin/backups');
            }
            $source = $temp;
        } else {
            $source = Backup::path((string) ($_POST['file'] ?? ''));
            if ($source === null) {
                flash('Choose a backup to restore.', 'error');
                redirect('admin/backups');
            }
        }

        $result = Backup::restore($source);
        if ($temp !== null) {
            @unlink($temp);
        }

        if (!$result['ok']) {
            flash((string) ($result['error'] ?? 'The restore failed.'), 'error');
            redirect('admin/backups');
        }

        $parts = [];
        foreach ($result['restored'] ?? [] as $table => $rows) {
            $parts[] = $rows . ' ' . $table;
        }
        flash('Restore complete: ' . implode(', ', $parts) . '. A safety copy of the previous database was saved as ' . ($result['snapshot'] ?? 'a snapshot') . '.');
        redirect('admin/backups');
    }

    public function destroy(array $args): void
    {
        require_cap('manage_options');
        csrf_verify();

        $deleted = Backup::delete((string) ($args['file'] ?? ''));
        flash($deleted ? 'Backup deleted.' : 'That backup could not be deleted.', $deleted ? 'ok' : 'error');
        redirect('admin/backups');
    }

    private function uploadLimit(): string
    {
        $raw = (string) ini_get('upload_max_filesize');
        return $raw !== '' ? $raw : '2M';
    }
}
