<?php
declare(strict_types=1);

require_once __DIR__ . '/models/User.php';
require_once __DIR__ . '/models/Visit.php';

const SEK_LOGIN_MAX_ATTEMPTS = 6;    // per account, in the window below
const SEK_LOGIN_MAX_PER_ADDRESS = 24; // per address: a desk shares one IP, so leave room
const SEK_LOGIN_WINDOW_MIN  = 15;

function auth_user(): ?array
{
    static $user = null;
    if ($user !== null) {
        return $user ?: null;
    }
    $id = (int) ($_SESSION['uid'] ?? 0);
    if (!$id) {
        $user = false;
        return null;
    }
    $found = App\Models\User::find($id);
    $user = $found ?: false;
    if (!$found) {
        unset($_SESSION['uid']);
        return null;
    }
    return $found;
}

function auth_check(): bool
{
    return auth_user() !== null;
}

function require_login(): void
{
    if (!auth_check()) {
        header('Location: ' . url('admin/login'));
        exit;
    }
}

/**
 * Attempt a login. Returns null on success, or an error message.
 * Throttled per IP hash: 6 failures inside 15 minutes locks the door.
 */
function auth_attempt(string $email, string $password): ?string
{
    $ip = App\Models\Visit::ipHash();

    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE ip_hash = :ip AND success = 0 AND attempted_at >= UTC_TIMESTAMP() - INTERVAL :w MINUTE'
    );
    $stmt->bindValue(':ip', $ip);
    $stmt->bindValue(':w', SEK_LOGIN_WINDOW_MIN, PDO::PARAM_INT);
    $stmt->execute();
    if ((int) $stmt->fetchColumn() >= SEK_LOGIN_MAX_PER_ADDRESS) {
        return 'Too many attempts from this network. Try again in ' . SEK_LOGIN_WINDOW_MIN . ' minutes.';
    }

    /* Also count failures against the account. An attacker with many addresses
       can dodge the per-address limit, but not this one. */
    $byEmail = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE email = :email AND success = 0 AND attempted_at >= UTC_TIMESTAMP() - INTERVAL :w MINUTE'
    );
    $byEmail->bindValue(':email', substr($email, 0, 190));
    $byEmail->bindValue(':w', SEK_LOGIN_WINDOW_MIN, PDO::PARAM_INT);
    $byEmail->execute();
    if ((int) $byEmail->fetchColumn() >= SEK_LOGIN_MAX_ATTEMPTS * 2) {
        return 'Too many attempts on this account. Try again in ' . SEK_LOGIN_WINDOW_MIN . ' minutes.';
    }

    $user = App\Models\User::findByEmail($email);
    $ok = $user !== null && password_verify($password, $user['password_hash']);

    db()->prepare('INSERT INTO login_attempts (ip_hash, email, success) VALUES (:ip, :email, :ok)')
        ->execute([':ip' => $ip, ':email' => substr($email, 0, 190), ':ok' => $ok ? 1 : 0]);

    if (!$ok) {
        return 'Email or password is incorrect.';
    }

    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
    App\Models\User::touchLogin((int) $user['id']);
    return null;
}

function auth_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">';
}

function csrf_verify(): void
{
    $token = (string) ($_POST['_token'] ?? '');
    if ($token === '' || !hash_equals(csrf_token(), $token)) {
        /* 403 rather than 419: Apache/LiteSpeed both pass it through unmapped. */
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>Session expired</title>'
            . '<div style="font:15px/1.6 system-ui,sans-serif;max-width:34rem;margin:12vh auto;padding:0 20px;color:#111">'
            . '<h1 style="font-size:1.15rem;margin:0 0 .5rem">Session expired</h1>'
            . '<p style="margin:0;color:#555">That change was not saved because your sign-in timed out. '
            . 'Go back, reload the page and try again.</p></div>';
        exit;
    }
}

/** Render an admin view inside the admin layout. */
function render_admin(string $view, array $data = []): void
{
    $data['user'] = auth_user();
    $data['settings'] = App\Models\Setting::all();
    extract($data, EXTR_SKIP);

    ob_start();
    require SEK_APP . '/views/admin/' . $view . '.php';
    $content = ob_get_clean();

    require SEK_APP . '/views/layouts/admin.php';
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function flash(string $message, string $type = 'ok'): void
{
    $_SESSION['flash'] = ['msg' => $message, 'type' => $type];
}

function flash_pull(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}
