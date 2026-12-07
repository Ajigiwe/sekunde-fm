<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

final class AuthController
{
    public function showLogin(): void
    {
        if (auth_check()) {
            redirect('admin/');
        }
        render_admin('login', ['error' => null, 'email' => '']);
    }

    public function login(): void
    {
        csrf_verify();
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        $error = auth_attempt($email, $password);
        if ($error !== null) {
            http_response_code(422);
            render_admin('login', ['error' => $error, 'email' => $email]);
            return;
        }
        flash('Signed in.');
        redirect('admin/');
    }

    public function logout(): void
    {
        csrf_verify();
        auth_logout();
        redirect('admin/login');
    }
}
