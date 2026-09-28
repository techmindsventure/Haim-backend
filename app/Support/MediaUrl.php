<?php

declare(strict_types=1);

namespace App\Support;

final class MediaUrl
{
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
        $full = self::diskRoot() . '/' . $relative;
        $realRoot = realpath(self::diskRoot());
        $realFile = realpath($full);
        if ($realRoot && $realFile && str_starts_with($realFile, $realRoot) && is_file($realFile)) {
            return $realFile;
        }
        if (is_file($full)) {
            return $full;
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
        // Relative paths
        $html = preg_replace('#([\"\\\'])/(?:wp-content|media)/uploads#', '$1' . $base, $html) ?? $html;

        // Prefer full src over WP srcset (responsive sizes may be missing on storage).
        $html = preg_replace('#\s+srcset="[^"]*"#i', '', $html) ?? $html;
        $html = preg_replace('#\s+sizes="[^"]*"#i', '', $html) ?? $html;

        return $html;
    }
}
