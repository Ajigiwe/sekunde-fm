<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Models\Media;

final class MediaController
{
    public function index(): void
    {
        require_cap('upload_files');
        render_admin('media/index', [
            'flash' => flash_pull(),
            'items' => Media::recent(60),
        ]);
    }

    public function upload(): void
    {
        require_cap('upload_files');
        csrf_verify();

        $result = Media::storeUpload($_FILES['image'] ?? []);
        if (!$result['ok']) {
            flash($result['error'], 'error');
            $return = (string) ($_POST['return'] ?? '');
            redirect($return !== '' && preg_match('#^admin/[a-z0-9/_-]*$#i', $return) ? $return : 'admin/media');
        }

        /* "Use as lead image" - hand the path back to the story editor */
        if (($_POST['use'] ?? '') === 'lead') {
            $_SESSION['sekundefm_last_upload'] = $result['path'];
            flash('Image uploaded and set as the lead image.');
        } else {
            flash('Image uploaded and converted to WebP at three sizes.');
        }

        /* the editor can send the user straight back to the story they were writing */
        $return = (string) ($_POST['return'] ?? '');
        if ($return !== '' && preg_match('#^admin/[a-z0-9/_-]*$#i', $return)) {
            redirect($return);
        }
        redirect('admin/media');
    }
}
