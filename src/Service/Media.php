<?php
declare(strict_types=1);
namespace Enwires\Service;

use Enwires\{Config, Util};

/** Image uploads: real MIME check, size limit, re-encoded with GD (strips metadata), random suffix in the name. */
final class Media
{
    public const MAX_BYTES = 10 * 1024 * 1024;
    public const MAX_SIDE = 2400;
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public static function dir(): string { return Config::get('public_dir') . '/assets/img'; }

    /** @return array{ok:bool, file?:string, error?:string} */
    public static function upload(array $f): array
    {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return ['ok' => false, 'error' => 'The upload failed (code ' . ($f['error'] ?? '?') . ').'];
        if (($f['size'] ?? 0) > self::MAX_BYTES) return ['ok' => false, 'error' => 'The image is larger than 10 MB.'];
        $tmp = (string) $f['tmp_name'];
        if (!is_uploaded_file($tmp) && !(defined('ENW_TESTING') && is_file($tmp))) return ['ok' => false, 'error' => 'Not an uploaded file.'];
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!isset(self::TYPES[$mime])) return ['ok' => false, 'error' => 'Only JPEG, PNG and WebP images are accepted.'];
        $data = (string) file_get_contents($tmp);
        $img = @imagecreatefromstring($data);
        if (!$img) return ['ok' => false, 'error' => 'The file is not a readable image.'];
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($tmp);
            $rot = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
            if ($rot) { $r = imagerotate($img, $rot, 0); if ($r) $img = $r; }
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        if (max($w, $h) > self::MAX_SIDE) {
            $s = self::MAX_SIDE / max($w, $h);
            $r = imagescale($img, (int) round($w * $s), (int) round($h * $s));
            if ($r) $img = $r;
        }
        $ext = self::TYPES[$mime];
        $base = Util::slug(pathinfo((string) ($f['name'] ?? 'image'), PATHINFO_FILENAME)) ?: 'image';
        $name = 'uploads/' . substr($base, 0, 60) . '-' . Util::token(2) . '.' . $ext;
        $path = self::dir() . '/' . $name;
        @mkdir(dirname($path), 0775, true);
        if ($ext === 'png') { imagesavealpha($img, true); $ok = imagepng($img, $path, 8); }
        elseif ($ext === 'webp') { $ok = imagewebp($img, $path, 85); }
        else { $ok = imagejpeg($img, $path, 85); }
        return $ok ? ['ok' => true, 'file' => $name] : ['ok' => false, 'error' => 'Could not save the image.'];
    }

    /** Image files that can be used in blocks (relative to assets/img). */
    public static function list(): array
    {
        $out = []; $root = self::dir();
        if (!is_dir($root)) return $out;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && preg_match('/\.(jpe?g|png|webp|gif|svg)$/i', $f->getFilename())) $out[] = ltrim(substr($f->getPathname(), strlen($root)), '/');
        }
        sort($out);
        return $out;
    }
}
