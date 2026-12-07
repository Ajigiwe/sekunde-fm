<?php
declare(strict_types=1);

namespace App\Models;

final class Media
{
    private const MAX_BYTES = 12 * 1024 * 1024;   // 12 MB upload ceiling
    private const WIDTHS = [1600, 800, 400];
    private const QUALITY = 82;

    /** @return array{ok:bool, path?:string, error?:string} */
    public static function storeUpload(array $file): array
    {
        if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Upload failed (code ' . ($file['error'] ?? '?') . ').'];
        }
        if ((int) $file['size'] > self::MAX_BYTES) {
            return ['ok' => false, 'error' => 'That image is larger than 12 MB.'];
        }

        $info = @getimagesize($file['tmp_name']);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            return ['ok' => false, 'error' => 'Only JPEG, PNG, WebP or GIF images are accepted.'];
        }

        $src = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
        if (!$src) {
            return ['ok' => false, 'error' => 'That file could not be read as an image.'];
        }
        if (!imageistruecolor($src)) {
            imagepalettetotruecolor($src);
        }

        $base = self::slug(pathinfo((string) $file['name'], PATHINFO_FILENAME));
        $dir = date('Y/m');
        $absDir = SEK_PUBLIC . '/uploads/' . $dir;
        if (!is_dir($absDir) && !mkdir($absDir, 0775, true) && !is_dir($absDir)) {
            return ['ok' => false, 'error' => 'Could not create the upload folder.'];
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $stamp = substr((string) time(), -5);

        foreach (self::WIDTHS as $width) {
            $target = $absDir . '/' . $base . '-' . $stamp . ($width === max(self::WIDTHS) ? '' : '-' . $width) . '.webp';
            $work = $src;
            if ($w > $width) {
                $nh = (int) round($h * ($width / $w));
                $dst = imagecreatetruecolor($width, $nh);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, $nh, $w, $h);
                $work = $dst;
            }
            imagewebp($work, $target, self::QUALITY);
            if ($work !== $src) {
                imagedestroy($work);
            }
        }
        imagedestroy($src);

        $main = 'uploads/' . $dir . '/' . $base . '-' . $stamp . '-800.webp';
        $full = SEK_PUBLIC . '/' . $main;

        db()->prepare(
            'INSERT INTO media (path, width, height, alt, mime, bytes) VALUES (:p, :w, :h, :alt, :m, :b)'
        )->execute([
            ':p'   => $main,
            ':w'   => 800,
            ':h'   => (int) round($h * (800 / max(1, $w))),
            ':alt' => trim((string) ($file['alt'] ?? '')),
            ':m'   => 'image/webp',
            ':b'   => is_file($full) ? filesize($full) : null,
        ]);

        return ['ok' => true, 'path' => $main];
    }

    public static function recent(int $limit = 24): array
    {
        $stmt = db()->prepare('SELECT * FROM media ORDER BY id DESC LIMIT :lim');
        $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    private static function slug(string $text): string
    {
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        return trim($text, '-') ?: 'image';
    }
}
