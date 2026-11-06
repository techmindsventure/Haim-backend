<?php

declare(strict_types=1);

namespace App\Support;

final class MediaUrl
{
    /** @var array<string, string>|null normalized basename stem → uploads-relative path */
    private static ?array $uploadBasenameIndex = null;

    public static function diskRoot(): string
    {
        return rtrim(BPATH('storage/app/public'), '/');
    }

    public static function uploadsRoot(): string
    {
        return self::diskRoot() . '/uploads';
    }

    public static function toPublicPath(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return $path;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            $base = rtrim((string) env('APP_URL', 'http://localhost:8000'), '/');
            if (str_starts_with($path, $base)) {
                $path = substr($path, strlen($base)) ?: '/';
            } else {
                return $path;
            }
        }
        $path = preg_replace('#^/media/uploads/#', '/storage/uploads/', $path) ?? $path;
        if (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }
        return $path;
    }

    public static function absolute(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }
        $path = self::toPublicPath($path);
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        return rtrim((string) env('APP_URL', 'http://localhost:8000'), '/') . $path;
    }

    public static function fileOnDisk(string $publicPath): ?string
    {
        $publicPath = self::toPublicPath($publicPath);
        if (!str_starts_with($publicPath, '/storage/')) {
            return null;
        }
        $relative = ltrim(substr($publicPath, strlen('/storage')), '/');
        $candidates = [self::diskRoot() . '/' . $relative];

        // Same file often still lives under the WordPress uploads tree.
        $wpUploads = rtrim((string) env('WP_UPLOADS_PATH', ''), '/');
        if ($wpUploads !== '' && str_starts_with($relative, 'uploads/')) {
            $candidates[] = $wpUploads . '/' . substr($relative, strlen('uploads/'));
        }

        foreach ($candidates as $full) {
            $probeRoot = self::diskRoot();
            if ($wpUploads !== '' && str_starts_with($full, $wpUploads . '/')) {
                $probeRoot = $wpUploads;
            }
            $realRoot = realpath($probeRoot);
            $realFile = realpath($full);
            if ($realRoot && $realFile && str_starts_with($realFile, $realRoot) && is_file($realFile)) {
                return $realFile;
            }
            if (is_file($full)) {
                return $full;
            }
        }
        return null;
    }

    public static function absolutizeDeep(mixed $value): mixed
    {
        if (is_string($value)) {
            if (
                str_contains($value, '/media/uploads/')
                || str_contains($value, '/storage/uploads/')
                || str_starts_with($value, '/media/')
            ) {
                return self::absolute($value) ?? $value;
            }
            return $value;
        }
        if (!is_array($value)) {
            return $value;
        }
        $out = [];
        foreach ($value as $key => $item) {
            $out[$key] = self::absolutizeDeep($item);
        }
        return $out;
    }

    /**
     * Recursively rewrite upload URLs inside nested CMS structures (page blocks, etc.).
     */
    public static function rewriteDeep(mixed $value): mixed
    {
        if (is_string($value)) {
            // Only touch strings that look like HTML / URLs with upload paths.
            if (
                str_contains($value, 'wp-content/uploads')
                || str_contains($value, 'media/uploads')
                || str_contains($value, '/storage/uploads')
                || str_contains($value, 'bp.blogspot.com')
                || str_contains($value, '<img')
                || str_contains($value, '<a ')
            ) {
                return self::rewriteHtml($value);
            }
            return $value;
        }
        if (!is_array($value)) {
            return $value;
        }
        $out = [];
        foreach ($value as $key => $item) {
            $out[$key] = self::rewriteDeep($item);
        }
        return $out;
    }

    /** Rewrite legacy WP upload URLs inside HTML to backend /storage/uploads. */
    public static function rewriteHtml(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        $base = rtrim((string) env('APP_URL', 'http://localhost:8000'), '/') . '/storage/uploads';

        // Absolute legacy hosts (live site, local WP :8080, etc.)
        $html = preg_replace(
            '#https?://[^/\"\'\s]+/wp-content/uploads#i',
            $base,
            $html
        ) ?? $html;
        $html = preg_replace(
            '#https?://[^/\"\'\s]+/media/uploads#i',
            $base,
            $html
        ) ?? $html;
        // Root-relative and ../-relative upload paths (common in classic blog HTML)
        $html = preg_replace('#([\"\\\'])/(?:wp-content|media)/uploads#', '$1' . $base, $html) ?? $html;
        $html = preg_replace('#([\"\\\'])(?:\./|\.\./)+(?:wp-content|media)/uploads#i', '$1' . $base, $html) ?? $html;

        // Dead Blogspot hotlinks → local upload when the same image was imported
        if (str_contains($html, 'bp.blogspot.com')) {
            $html = preg_replace_callback(
                '#https?://\d+\.bp\.blogspot\.com/[^\"\'\s>]+#i',
                static function (array $m) use ($base): string {
                    $mapped = self::publicPathForBasename(self::basenameFromUrl($m[0]));
                    return $mapped !== null ? $base . '/' . $mapped : $m[0];
                },
                $html
            ) ?? $html;
        }

        // Prefer full src over WP srcset (responsive sizes may be missing on storage).
        $html = preg_replace('#\s+srcset="[^"]*"#i', '', $html) ?? $html;
        $html = preg_replace('#\s+sizes="[^"]*"#i', '', $html) ?? $html;

        return $html;
    }

    private static function basenameFromUrl(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $name = is_string($path) ? rawurldecode(basename($path)) : '';
        return str_replace('+', ' ', $name);
    }

    /** Prefer a full-size upload path for a basename; null when nothing matches. */
    public static function publicPathForBasename(string $filename): ?string
    {
        $filename = trim($filename);
        if ($filename === '') {
            return null;
        }
        $stem = self::normalizeStemKey($filename);
        if ($stem === '') {
            return null;
        }
        $index = self::uploadBasenameIndex();
        if (isset($index[$stem])) {
            return $index[$stem];
        }
        // Blogspot "(2)" / trailing digits — try without them.
        $stripped = preg_replace('/\d+$/', '', $stem) ?? $stem;
        if ($stripped !== $stem && $stripped !== '' && isset($index[$stripped])) {
            return $index[$stripped];
        }
        // Near matches: WP added a short prefix/suffix (…Cele vs …Cele-2, Victorian-…).
        if (strlen($stem) >= 16) {
            foreach ($index as $key => $rel) {
                $key = (string) $key;
                if (str_starts_with($key, $stem) && strlen($key) <= strlen($stem) + 3) {
                    return $rel;
                }
                if (str_contains($key, $stem)) {
                    return $rel;
                }
            }
        } elseif (strlen($stem) >= 12) {
            foreach ($index as $key => $rel) {
                $key = (string) $key;
                if (str_starts_with($key, $stem) && strlen($key) <= strlen($stem) + 3) {
                    return $rel;
                }
            }
        }
        return null;
    }

    /** Alphanumeric stem only — ignores extension so .jpg can resolve to .png. */
    private static function normalizeStemKey(string $filename): string
    {
        $filename = strtolower(str_replace('+', ' ', $filename));
        $filename = preg_replace('#-\d+x\d+(?=\.[a-z0-9]+$)#i', '', $filename) ?? $filename;
        $stem = pathinfo($filename, PATHINFO_FILENAME);
        return preg_replace('/[^a-z0-9]+/', '', strtolower((string) $stem)) ?? '';
    }

    /** @return array<string, string> stem → uploads-relative path */
    private static function uploadBasenameIndex(): array
    {
        if (self::$uploadBasenameIndex !== null) {
            return self::$uploadBasenameIndex;
        }

        $index = [];
        $root = self::uploadsRoot();
        if (!is_dir($root)) {
            self::$uploadBasenameIndex = [];
            return self::$uploadBasenameIndex;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                continue;
            }
            $name = $file->getFilename();
            if (!preg_match('/\.(jpe?g|png|gif|webp)$/i', $name)) {
                continue;
            }
            $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/');
            $key = self::normalizeStemKey($name);
            if ($key === '') {
                continue;
            }
            $isSized = (bool) preg_match('#-\d+x\d+\.[a-z0-9]+$#i', $name);
            if (!isset($index[$key])) {
                $index[$key] = $rel;
                continue;
            }
            // Prefer full-size over -WxH crops.
            $existingSized = (bool) preg_match('#-\d+x\d+\.[a-z0-9]+$#i', basename($index[$key]));
            if ($existingSized && !$isSized) {
                $index[$key] = $rel;
            }
        }

        self::$uploadBasenameIndex = $index;
        return self::$uploadBasenameIndex;
    }
}
