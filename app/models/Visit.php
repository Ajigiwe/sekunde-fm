<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Page-view logging. Deliberately privacy-light: the IP is stored only as a
 * salted 16-char hash (enough to count uniques, useless for identifying anyone),
 * the user agent is trimmed, and the referrer is reduced to its host.
 */
final class Visit
{
    public static function record(string $path, ?int $postId = null): void
    {
        $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 190);
        $device = self::device($ua);

        // Do not log bots as readers - they would drown the numbers.
        if ($device === 'bot') {
            return;
        }

        $referrer = null;
        $rawRef = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        if ($rawRef !== '') {
            $host = parse_url($rawRef, PHP_URL_HOST);
            $self = parse_url((string) config('site.base_url'), PHP_URL_HOST);
            if ($host && !str_ends_with($host, (string) $self)) {
                $referrer = substr($host, 0, 190);
            }
        }

        $stmt = db()->prepare(
            'INSERT INTO visits (path, post_id, referrer, device, ua, ip_hash)
             VALUES (:path, :post, :ref, :device, :ua, :ip)'
        );
        $stmt->execute([
            ':path'   => substr($path, 0, 255),
            ':post'   => $postId,
            ':ref'    => $referrer,
            ':device' => $device,
            ':ua'     => $ua,
            ':ip'     => self::ipHash(),
        ]);
    }

    /**
     * The address we throttle and log against.
     *
     * X-Forwarded-For is set by the client and can be anything, so it is only
     * believed when the request actually arrived from a proxy we configured.
     * Keying the login throttle on it let an attacker stay unlocked simply by
     * sending a new header value on every attempt.
     */
    public static function clientIp(): string
    {
        $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        $trusted = (array) config('site.trusted_proxies', []);
        if ($trusted !== [] && in_array($remote, $trusted, true)) {
            $forwarded = trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
            if (filter_var($forwarded, FILTER_VALIDATE_IP) !== false) {
                return $forwarded;
            }
        }
        return $remote;
    }

    public static function ipHash(): string
    {
        $ip = self::clientIp();
        $salt = (string) config('site.ip_salt', 'sekunde-local');
        return substr(hash('sha256', $salt . '|' . $ip), 0, 16);
    }

    private static function device(string $ua): string
    {
        $u = strtolower($ua);
        if ($u === '' || preg_match('/bot|crawl|spider|slurp|bingpreview|headless|monitor|curl|wget|python-requests|facebookexternalhit/', $u)) {
            return 'bot';
        }
        if (preg_match('/ipad|tablet|playbook|silk|(android(?!.*mobile))/', $u)) {
            return 'tablet';
        }
        if (preg_match('/mobile|iphone|ipod|android|blackberry|iemobile|opera mini/', $u)) {
            return 'mobile';
        }
        return 'desktop';
    }

    /** Headline numbers for the dashboard and traffic screen. */
    public static function summary(): array
    {
        $row = db()->query(
            "SELECT
                SUM(visited_at >= UTC_DATE())                                   AS today,
                SUM(visited_at >= UTC_DATE() - INTERVAL 1 DAY)                  AS yesterday,
                SUM(visited_at >= UTC_DATE() - INTERVAL 7 DAY)                  AS week,
                SUM(visited_at >= UTC_DATE() - INTERVAL 30 DAY)                 AS month,
                COUNT(*)                                                        AS total,
                COUNT(DISTINCT ip_hash)                                         AS uniques
             FROM visits"
        )->fetch();

        $todayUniques = (int) db()->query(
            'SELECT COUNT(DISTINCT ip_hash) FROM visits WHERE visited_at >= UTC_DATE()'
        )->fetchColumn();

        return [
            'today'         => (int) ($row['today'] ?? 0),
            'yesterday'     => (int) ($row['yesterday'] ?? 0),
            'week'          => (int) ($row['week'] ?? 0),
            'month'         => (int) ($row['month'] ?? 0),
            'total'         => (int) ($row['total'] ?? 0),
            'uniques'       => (int) ($row['uniques'] ?? 0),
            'today_uniques' => $todayUniques,
        ];
    }

    /** Last N days, zero-filled, for the mini chart. */
    public static function daily(int $days = 14): array
    {
        $stmt = db()->prepare(
            "SELECT DATE(visited_at) d, COUNT(*) n
             FROM visits
             WHERE visited_at >= UTC_DATE() - INTERVAL :days DAY
             GROUP BY DATE(visited_at)"
        );
        $stmt->bindValue(':days', $days - 1, PDO::PARAM_INT);
        $stmt->execute();
        $have = array_column($stmt->fetchAll(), 'n', 'd');

        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = gmdate('Y-m-d', strtotime("-$i day"));
            $out[$day] = (int) ($have[$day] ?? 0);
        }
        return $out;
    }

    public static function topPages(int $days = 30, int $limit = 10): array
    {
        $stmt = db()->prepare(
            "SELECT v.path, COUNT(*) n, COUNT(DISTINCT v.ip_hash) uniques,
                    MAX(p.title) title, MAX(p.published_at) published_at, MAX(p.slug) slug
             FROM visits v
             LEFT JOIN posts p ON p.id = v.post_id
             WHERE v.visited_at >= UTC_DATE() - INTERVAL :days DAY
             GROUP BY v.path
             ORDER BY n DESC
             LIMIT :lim"
        );
        $stmt->bindValue(':days', $days, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function topReferrers(int $days = 30, int $limit = 10): array
    {
        $stmt = db()->prepare(
            "SELECT referrer, COUNT(*) n
             FROM visits
             WHERE referrer IS NOT NULL AND visited_at >= UTC_DATE() - INTERVAL :days DAY
             GROUP BY referrer
             ORDER BY n DESC
             LIMIT :lim"
        );
        $stmt->bindValue(':days', $days, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function devices(int $days = 30): array
    {
        $stmt = db()->prepare(
            "SELECT device, COUNT(*) n FROM visits
             WHERE visited_at >= UTC_DATE() - INTERVAL :days DAY
             GROUP BY device ORDER BY n DESC"
        );
        $stmt->bindValue(':days', $days, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function recent(int $limit = 20): array
    {
        $stmt = db()->prepare(
            'SELECT v.*, p.title
             FROM visits v LEFT JOIN posts p ON p.id = v.post_id
             ORDER BY v.id DESC LIMIT :lim'
        );
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
