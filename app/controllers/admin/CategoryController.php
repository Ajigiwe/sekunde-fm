<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Models\Category;

final class CategoryController
{
    public function index(): void
    {
        require_cap('manage_categories');
        render_admin('categories', [
            'flash' => flash_pull(),
            'items' => Category::active(),
        ]);
    }

    public function save(): void
    {
        require_cap('manage_categories');
        csrf_verify();

        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $position = (int) ($_POST['position'] ?? 0);
        $active = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '') {
            flash('A section needs a name.', 'error');
            redirect('admin/categories');
        }

        if ($id > 0) {
            db()->prepare('UPDATE categories SET name = :n, description = :d, position = :p, is_active = :a WHERE id = :id')
                ->execute([':n' => $name, ':d' => $description ?: null, ':p' => $position, ':a' => $active, ':id' => $id]);
            flash('Section updated.');
        } else {
            $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
            db()->prepare('INSERT INTO categories (name, slug, description, position, is_active) VALUES (:n, :s, :d, :p, :a)')
                ->execute([':n' => $name, ':s' => $slug, ':d' => $description ?: null, ':p' => $position, ':a' => $active]);
            flash('Section added.');
        }
        cache_flush();
        redirect('admin/categories');
    }
}
