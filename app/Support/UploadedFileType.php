<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Identify an uploaded file from its bytes.
 * libmagic on many hosts labels AVIF as application/octet-stream or image/heif.
 */
final class UploadedFileType
{
    /** @var array<string, string> */
    private const BY_MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
        'image/avif-sequence' => 'avif',
        'image/svg+xml' => 'svg',
        'video/mp4' => 'mp4',
        'application/pdf' => 'pdf',
    ];

    /**
     * @return non-empty-string|null stored extension, or null when the file is not allowed
     */
    public static function extension(string $tmp, string $originalName = '', string $clientType = ''): ?string
    {
        $sniffed = self::sniff($tmp);
        if ($sniffed !== null) {
            return $sniffed;
        }

        $mime = self::normalizeMime(self::fileMime($tmp));
        if (isset(self::BY_MIME[$mime])) {
            return self::BY_MIME[$mime];
        }

        // cPanel libmagic often labels AVIF as image/heif or octet-stream.
        $client = self::normalizeMime($clientType);
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $namedAvif = $ext === 'avif' || $client === 'image/avif';
        if ($namedAvif && in_array($mime, ['image/heif', 'image/heif-sequence', 'application/octet-stream', ''], true)) {
            return 'avif';
        }

        return null;
    }

    public static function mimeForExtension(string $ext): string
    {
        return match ($ext) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            'svg' => 'image/svg+xml',
            'mp4' => 'video/mp4',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };
    }

    private static function sniff(string $tmp): ?string
    {
        $head = file_get_contents($tmp, false, null, 0, 512);
        if (!is_string($head) || $head === '') {
            return null;
        }

        if (str_starts_with($head, "\xFF\xD8\xFF")) {
            return 'jpg';
        }
        if (str_starts_with($head, "\x89PNG\r\n\x1A\n")) {
            return 'png';
        }
        if (str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a')) {
            return 'gif';
        }
        if (strlen($head) >= 12 && substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP') {
            return 'webp';
        }
        if (str_starts_with($head, '%PDF-')) {
            return 'pdf';
        }
        if (self::isAvif($head)) {
            return 'avif';
        }
        if (self::isMp4($head)) {
            return 'mp4';
        }
        if (self::isSvg($head)) {
            return 'svg';
        }

        return null;
    }

    /** AVIF is an ISO BMFF file whose ftyp box lists the avif or avis brand. */
    private static function isAvif(string $head): bool
    {
        if (strlen($head) < 12 || substr($head, 4, 4) !== 'ftyp') {
            return false;
        }

        $boxSize = unpack('N', substr($head, 0, 4))[1] ?? 0;
        $end = (is_int($boxSize) && $boxSize >= 16 && $boxSize <= strlen($head)) ? $boxSize : strlen($head);
        $brands = substr($head, 8, $end - 8);

        return str_contains($brands, 'avif') || str_contains($brands, 'avis');
    }

    private static function isMp4(string $head): bool
    {
        if (strlen($head) < 12 || substr($head, 4, 4) !== 'ftyp' || self::isAvif($head)) {
            return false;
        }
        $brand = substr($head, 8, 4);
        return in_array($brand, ['isom', 'iso2', 'mp41', 'mp42', 'avc1', 'dash', 'MSNV'], true);
    }

    private static function isSvg(string $head): bool
    {
        $start = ltrim(substr($head, 0, 256), "\xEF\xBB\xBF \t\r\n");
        if ($start === '' || ($start[0] !== '<' && !str_starts_with($start, '<?xml'))) {
            return false;
        }
        $sample = strtolower(substr($start, 0, 400));
        return str_contains($sample, '<svg');
    }

    private static function fileMime(string $tmp): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp);
        return is_string($mime) ? $mime : '';
    }

    private static function normalizeMime(string $mime): string
    {
        $mime = strtolower(trim($mime));
        if ($mime === '') {
            return '';
        }
        $semi = strpos($mime, ';');
        return $semi === false ? $mime : trim(substr($mime, 0, $semi));
    }
}
