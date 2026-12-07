<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Models\Setting;
use App\Models\User;

final class SettingController
{
    public function index(): void
    {
        require_cap('manage_options');
        render_admin('settings', [
            'flash'    => flash_pull(),
            'settings' => Setting::all(),
            'error'    => null,
        ]);
    }

    public function save(): void
    {
        require_cap('manage_options');
        csrf_verify();

        $allowed = ['site_name', 'tagline', 'stream_url', 'primary_color', 'alert_color', 'navy', 'accent_gold',
                    'social_facebook', 'social_x', 'social_instagram', 'social_youtube', 'social_tiktok', 'social_whatsapp'];
        $stmt = db()->prepare('INSERT INTO settings (`key`, `value`) VALUES (:k, :v)
                               ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
        foreach ($allowed as $key) {
            if (array_key_exists($key, $_POST)) {
                $stmt->execute([':k' => $key, ':v' => trim((string) $_POST[$key])]);
            }
        }
        cache_flush();
        flash('Settings saved.');
        redirect('admin/settings');
    }

    public function password(): void
    {
        require_login();
        csrf_verify();

        $current = (string) ($_POST['current'] ?? '');
        $new = (string) ($_POST['new'] ?? '');
        $confirm = (string) ($_POST['confirm'] ?? '');

        $user = auth_user();
        if ($user === null || !password_verify($current, $user['password_hash'])) {
            flash('Your current password is not correct.', 'error');
            redirect('admin/settings');
        }
        if (strlen($new) < 10) {
            flash('Use at least 10 characters for the new password.', 'error');
            redirect('admin/settings');
        }
        if ($new !== $confirm) {
            flash('The two new passwords do not match.', 'error');
            redirect('admin/settings');
        }
        User::updatePassword((int) $user['id'], $new);
        flash('Password changed.');
        redirect('admin/settings');
    }
}
