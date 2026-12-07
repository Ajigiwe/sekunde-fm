<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Models\Category;
use App\Models\Media;
use App\Models\Post;

final class PostController
{
    public function index(): void
    {
        require_cap('edit_posts');
        $q = trim((string) ($_GET['q'] ?? ''));
        $status = (string) ($_GET['status'] ?? '');
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $list = Post::adminList($q, $status, $page, 20);

        render_admin('posts/index', [
            'flash'   => flash_pull(),
            'list'    => $list,
            'q'       => $q,
            'status'  => $status,
            'counts'  => Post::countsByStatus(),
        ]);
    }

    public function create(): void
    {
        require_cap('edit_posts');
        render_admin('posts/form', $this->formData(null));
    }

    public function edit(array $args): void
    {
        require_cap('edit_posts');
        $post = Post::find((int) $args['id']);
        if (!$post) {
            abort(404);
        }
        render_admin('posts/form', $this->formData($post));
    }

    public function store(): void
    {
        require_cap('edit_posts');
        csrf_verify();
        $this->persist(null);
    }

    public function update(array $args): void
    {
        require_cap('edit_posts');
        csrf_verify();
        $this->persist((int) $args['id']);
    }

    public function destroy(array $args): void
    {
        require_cap('edit_others_posts');
        csrf_verify();
        Post::delete((int) $args['id']);
        cache_flush();
        flash('Story deleted.');
        redirect('admin/posts');
    }

    private function formData(?array $post): array
    {
        return [
            'flash'      => flash_pull(),
            'post'       => $post,
            'categories' => Category::active(),
            'media'      => Media::recent(24),
            'error'      => null,
        ];
    }

    private function persist(?int $id): void
    {
        $title = trim((string) ($_POST['title'] ?? ''));
        $body = (string) ($_POST['body'] ?? '');
        $status = in_array($_POST['status'] ?? '', ['draft', 'published', 'scheduled'], true)
            ? $_POST['status'] : 'draft';

        $error = null;
        if ($title === '') {
            $error = 'A headline is required.';
        } elseif (trim(strip_tags($body)) === '') {
            $error = 'The story body cannot be empty.';
        }

        $slug = trim((string) ($_POST['slug'] ?? ''));
        $slug = $slug !== '' ? $this->slugify($slug) : $this->slugify($title);

        $published = trim((string) ($_POST['published_at'] ?? ''));
        $publishedSql = $published !== '' ? date('Y-m-d H:i:s', strtotime($published)) : null;
        if ($status === 'published' && $publishedSql === null) {
            $publishedSql = gmdate('Y-m-d H:i:s');
        }
        if ($status === 'draft') {
            $publishedSql = $publishedSql ?? gmdate('Y-m-d H:i:s');
        }

        if ($error === null && Post::slugExists($slug, $publishedSql, $id)) {
            $slug .= '-' . substr((string) time(), -4);
        }

        /* Never store a lead image path that cannot resolve to a real file. */
        $image = trim((string) ($_POST['image'] ?? ''));
        $imageNotice = null;
        if ($image !== '' && !media_exists($image)) {
            $repaired = media_repair($image);
            if ($repaired !== null) {
                $imageNotice = 'Lead image path corrected to ' . $repaired . '.';
                $image = $repaired;
            } else {
                $imageNotice = 'The lead image “' . $image . '” was not found, so the story was saved without one. Pick an image from the library.';
                $image = '';
            }
        }

        if ($error !== null) {
            $existing = $id !== null ? Post::find($id) : null;
            http_response_code(422);
            render_admin('posts/form', [
                'flash'      => null,
                'post'       => $existing,
                'categories' => Category::active(),
                'media'      => Media::recent(24),
                'error'      => $error,
                'old'        => $_POST,
            ]);
            return;
        }

        $savedId = Post::save([
            'slug'            => $slug,
            'title'           => $title,
            'dek'             => trim((string) ($_POST['dek'] ?? '')),
            'body'            => $body,
            'category_id'     => $this->validCategory((int) ($_POST['category_id'] ?? 0)),
            'author_id'       => (int) (auth_user()['id'] ?? 0) ?: null,
            'image'           => $image,
            'image_credit'    => trim((string) ($_POST['image_credit'] ?? '')),
            'status'          => $status,
            'is_breaking'     => $_POST['is_breaking'] ?? null,
            'is_featured'     => $_POST['is_featured'] ?? null,
            'seo_title'       => trim((string) ($_POST['seo_title'] ?? '')),
            'seo_description' => trim((string) ($_POST['seo_description'] ?? '')),
            'published_at'    => $publishedSql,
        ], $id);

        cache_flush();
        flash($id === null ? 'Story created.' : 'Story updated.');
        if ($imageNotice !== null) {
            flash($imageNotice, 'error');
        }
        redirect('admin/posts/edit/' . $savedId);
    }

    private function validCategory(int $id): ?int
    {
        if ($id <= 0) {
            return null;
        }
        static $valid = null;
        if ($valid === null) {
            $valid = array_map('intval', array_column(Category::active(), 'id'));
        }
        return in_array($id, $valid, true) ? $id : null;
    }

    private function slugify(string $text): string
    {
        $text = strtolower(trim($text));
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        return trim($text, '-') ?: 'story-' . time();
    }
}
