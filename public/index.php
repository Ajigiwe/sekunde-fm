<?php
declare(strict_types=1);

/*
 * Front controller. Every request enters here: public site first, then the admin.
 */

/* The document root is normally public/, one level below the application root.
   On hosts where the code sits inside the document root (cPanel staging), app/
   is a sibling instead, so resolve both layouts. */
$sekApp = is_file(__DIR__ . '/../app/bootstrap.php')
    ? __DIR__ . '/../app'
    : __DIR__ . '/app';

require $sekApp . '/bootstrap.php';
require $sekApp . '/auth.php';
require $sekApp . '/roles.php';
require_once $sekApp . '/cache.php';

use App\Controllers\Admin\AuthController;
use App\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\DeployController;
use App\Controllers\Admin\MediaController;
use App\Controllers\Admin\PostController as AdminPostController;
use App\Controllers\Admin\BackupController;
use App\Controllers\Admin\SettingController;
use App\Controllers\Admin\TeamController;
use App\Controllers\Admin\TrafficController;
use App\Controllers\Front\ArticleController;
use App\Controllers\Front\AuthorController;
use App\Controllers\Front\CategoryController;
use App\Controllers\Front\HomeController;
use App\Controllers\Front\ListenController;
use App\Controllers\Front\PageController;
use App\Controllers\Front\SearchController;
use App\Controllers\Front\SitemapController;
use App\Models\Visit;
use App\Router;

$router = new Router();

/* ---------- public ---------- */
$router->get('/', [HomeController::class, 'index']);
$router->get('/listen', [ListenController::class, 'index']);

$router->get('/category/{slug}', [CategoryController::class, 'show']);
$router->get('/category/{slug}/page/{page}', [CategoryController::class, 'show'], ['page' => '\d+']);

$router->get('/search', [SearchController::class, 'index']);
$router->get('/search/page/{page}', [SearchController::class, 'index'], ['page' => '\d+']);

$router->get('/author/{slug}', [AuthorController::class, 'show']);
$router->get('/author/{slug}/page/{page}', [AuthorController::class, 'show'], ['page' => '\d+']);

$router->get('/page/{slug}', [PageController::class, 'show']);

$router->get('/sitemap.xml', [SitemapController::class, 'index']);
$router->get('/news-sitemap.xml', [SitemapController::class, 'news']);
$router->get('/robots.txt', [SitemapController::class, 'robots']);
$router->get('/feed/', [SitemapController::class, 'feed']);
$router->get('/feed', [SitemapController::class, 'feed']);

/* ---------- admin ---------- */
$router->get('/admin/login', [AuthController::class, 'showLogin']);
$router->post('/admin/login', [AuthController::class, 'login']);
$router->post('/admin/logout', [AuthController::class, 'logout']);

$router->get('/admin', [DashboardController::class, 'index']);
$router->get('/admin/posts', [AdminPostController::class, 'index']);
$router->get('/admin/posts/create', [AdminPostController::class, 'create']);
$router->post('/admin/posts/store', [AdminPostController::class, 'store']);
$router->get('/admin/posts/edit/{id}', [AdminPostController::class, 'edit'], ['id' => '\d+']);
$router->post('/admin/posts/update/{id}', [AdminPostController::class, 'update'], ['id' => '\d+']);
$router->post('/admin/posts/delete/{id}', [AdminPostController::class, 'destroy'], ['id' => '\d+']);

$router->get('/admin/media', [MediaController::class, 'index']);
$router->post('/admin/media/upload', [MediaController::class, 'upload']);

$router->get('/admin/categories', [AdminCategoryController::class, 'index']);
$router->post('/admin/categories/save', [AdminCategoryController::class, 'save']);

$router->get('/admin/traffic', [TrafficController::class, 'index']);

$router->get('/admin/team', [TeamController::class, 'index']);
$router->post('/admin/team/store', [TeamController::class, 'store']);
$router->post('/admin/team/update/{id}', [TeamController::class, 'update'], ['id' => '\d+']);
$router->post('/admin/team/delete/{id}', [TeamController::class, 'destroy'], ['id' => '\d+']);

$router->get('/admin/settings', [SettingController::class, 'index']);
$router->post('/admin/settings', [SettingController::class, 'save']);
$router->post('/admin/settings/password', [SettingController::class, 'password']);

$router->get('/admin/deploy', [DeployController::class, 'index']);
$router->post('/admin/deploy/run', [DeployController::class, 'run']);
$router->post('/admin/deploy/rollback', [DeployController::class, 'rollback']);
$router->post('/admin/deploy/settings', [DeployController::class, 'settings']);
$router->post('/admin/deploy/migrate', [DeployController::class, 'migrate']);

$router->get('/admin/backups', [BackupController::class, 'index']);
$router->post('/admin/backups/create', [BackupController::class, 'create']);
$router->get('/admin/backups/download/{file}', [BackupController::class, 'download'], ['file' => '[A-Za-z0-9._-]+']);
$router->post('/admin/backups/restore', [BackupController::class, 'restore']);
$router->post('/admin/backups/delete/{file}', [BackupController::class, 'destroy'], ['file' => '[A-Za-z0-9._-]+']);

/* ---------- articles: WordPress permalink shape preserved ---------- */
$router->get('/{yyyy}/{mm}/{dd}/{slug}', [ArticleController::class, 'show'], [
    'yyyy' => '\d{4}',
    'mm'   => '\d{2}',
    'dd'   => '\d{2}',
]);

$path = sek_path();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/* ---------- rendered page cache ---------- */
$cacheable = cache_allowed($method, $path);
if ($cacheable) {
    $cached = cache_get($path);
    if ($cached !== null) {
        header('X-Sek-Cache: hit');
        echo $cached;
        try {
            Visit::record($path, $GLOBALS['sek_visit_post_id'] ?? null);
        } catch (Throwable $e) {
            error_log('visit log failed: ' . $e->getMessage());
        }
        exit;
    }
    header('X-Sek-Cache: miss');
    ob_start();
}

$handled = $router->dispatch($method, $path);

if (!$handled) {
    /* legacy URL? consult the redirect table before giving up */
    $stmt = db()->prepare('SELECT to_path, code FROM redirects WHERE from_path = :p LIMIT 1');
    $stmt->execute([':p' => $path]);
    $redirect = $stmt->fetch();
    if ($redirect) {
        if ($cacheable) { ob_end_clean(); }
        header('Location: ' . (str_starts_with($redirect['to_path'], 'http') ? $redirect['to_path'] : url($redirect['to_path'])), true, (int) $redirect['code']);
        exit;
    }
    if ($cacheable) { ob_end_clean(); }
    abort(404);
}

if ($cacheable) {
    $html = ob_get_clean();
    if (http_response_code() === 200) {
        cache_put($path, $html);
    }
    echo $html;
}

/* ---------- traffic log (public pages only) ---------- */
if (!str_starts_with($path, '/admin')
    && !preg_match('#^/(sitemap\.xml|news-sitemap\.xml|robots\.txt|feed)#', $path)) {
    try {
        Visit::record($path, $GLOBALS['sek_visit_post_id'] ?? null);
    } catch (Throwable $e) {
        error_log('visit log failed: ' . $e->getMessage());
    }
}

/**
 * Strip the install sub-directory (e.g. /sekundefm/public locally) before
 * routing, so the same route table works at the domain root on the server.
 */
function sek_path(): string
{
    $uri  = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $base = parse_url((string) config('site.base_url'), PHP_URL_PATH) ?: '/';
    $base = rtrim($base, '/');
    if ($base !== '' && str_starts_with($uri, $base)) {
        $uri = substr($uri, strlen($base));
    }
    return $uri === '' ? '/' : $uri;
}
