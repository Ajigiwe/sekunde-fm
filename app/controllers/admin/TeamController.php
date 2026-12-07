<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Models\User;

final class TeamController
{
    public function index(): void
    {
        require_cap('edit_users');

        $rows = db()->query(
            "SELECT u.*, (SELECT COUNT(*) FROM posts p WHERE p.author_id = u.id) AS stories
             FROM users u ORDER BY u.id"
        )->fetchAll();

        render_admin('team', [
            'flash' => flash_pull(),
            'items' => $rows,
            'me'    => (int) auth_user()['id'],
        ]);
    }

    public function store(): void
    {
        require_cap('edit_users');
        csrf_verify();

        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $role = ($_POST['role'] ?? 'editor') === 'admin' ? 'admin' : 'editor';
        $password = (string) ($_POST['password'] ?? '');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('A name and a valid email are required.', 'error');
            redirect('admin/team');
        }
        if (strlen($password) < 10) {
            flash('Give the new account a password of at least 10 characters.', 'error');
            redirect('admin/team');
        }
        if (User::findByEmail($email) !== null) {
            flash('That email is already in use.', 'error');
            redirect('admin/team');
        }

        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-') ?: 'user';
        $exists = db()->prepare('SELECT COUNT(*) FROM users WHERE slug = :s');
        $exists->execute([':s' => $slug]);
        if ((int) $exists->fetchColumn() > 0) {
            $slug .= '-' . substr((string) time(), -3);
        }

        db()->prepare('INSERT INTO users (name, slug, email, password_hash, role) VALUES (:n, :s, :e, :h, :r)')
            ->execute([
                ':n' => $name,
                ':s' => $slug,
                ':e' => $email,
                ':h' => password_hash($password, PASSWORD_DEFAULT),
                ':r' => $role,
            ]);

        flash(ucfirst($role) . ' account created for ' . $name . '.');
        redirect('admin/team');
    }

    public function update(array $args): void
    {
        require_cap('edit_users');
        csrf_verify();

        $id = (int) $args['id'];
        $target = User::find($id);
        if (!$target) {
            flash('That account no longer exists.', 'error');
            redirect('admin/team');
        }

        $role = ($_POST['role'] ?? 'editor') === 'admin' ? 'admin' : 'editor';
        $password = (string) ($_POST['password'] ?? '');

        /* Never allow the last administrator to demote themselves out of the building. */
        if ($id === (int) auth_user()['id'] && $role !== 'admin') {
            $admins = (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
            if ($admins <= 1) {
                flash('You are the only administrator — create another admin before changing your role.', 'error');
                redirect('admin/team');
            }
        }

        db()->prepare('UPDATE users SET role = :r WHERE id = :id')->execute([':r' => $role, ':id' => $id]);

        if ($password !== '') {
            if (strlen($password) < 10) {
                flash('Role updated, but the new password was too short (10+ characters).', 'error');
                redirect('admin/team');
            }
            User::updatePassword($id, $password);
            flash('Role and password updated for ' . $target['name'] . '.');
        } else {
            flash('Role updated for ' . $target['name'] . '.');
        }
        redirect('admin/team');
    }

    public function destroy(array $args): void
    {
        require_cap('edit_users');
        csrf_verify();

        $id = (int) $args['id'];
        if ($id === (int) auth_user()['id']) {
            flash('You cannot delete your own account.', 'error');
            redirect('admin/team');
        }
        $target = User::find($id);
        if (!$target) {
            flash('Account not found.', 'error');
            redirect('admin/team');
        }
        if ($target['role'] === 'admin') {
            $admins = (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
            if ($admins <= 1) {
                flash('That is the only administrator account — promote someone else first.', 'error');
                redirect('admin/team');
            }
        }
        db()->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $id]);
        flash($target['name'] . ' removed. Their stories were kept, with no byline.');
        redirect('admin/team');
    }
}
