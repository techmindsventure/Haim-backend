<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Encode/decode CMS per-field typography JSON (family, size, bold/italic/underline).
 * Mirrors haim/lib/typography.ts allowed families and sanitize rules.
 */
final class Typography
{
    private const FAMILIES = [
        'Arial',
        'Helvetica',
        'Georgia',
        'Times New Roman',
        'Verdana',
        'Tahoma',
        'Trebuchet MS',
        'Courier New',
        'Poppins',
        'Roboto',
    ];

    /** @return array<string, array{fontFamily?: string, fontSize?: int}> */
    public static function decode(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            return self::sanitize($decoded);
        }
        if (is_array($value)) {
            return self::sanitize($value);
        }
        return [];
    }

    /**
     * @return array<string, array{fontFamily?: string, fontSize?: int, bold?: bool, italic?: bool, underline?: bool}>|\stdClass
     */
    public static function forApi(mixed $value): array|\stdClass
    {
        $clean = self::decode($value);
        // Empty PHP arrays encode as JSON [], which breaks object-shaped clients.
        return $clean === [] ? new \stdClass() : $clean;
    }

    /** JSON string for DB, or null when empty. */
    public static function encode(mixed $value): ?string
    {
        $clean = self::sanitize($value);
        if ($clean === []) {
            return null;
        }
        return json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null;
    }

    /**
     * @return array<string, array{fontFamily?: string, fontSize?: int}>
     */
    public static function sanitize(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $out = [];
        foreach ($value as $key => $raw) {
            if (!is_string($key) || !preg_match('/^[a-zA-Z0-9_.-]{1,128}$/', $key)) {
                continue;
            }
            $config = self::sanitizeConfig($raw);
            if ($config !== []) {
                $out[$key] = $config;
            }
        }
        return $out;
    }

    /** @return array{fontFamily?: string, fontSize?: int, bold?: bool, italic?: bool, underline?: bool} */
    private static function sanitizeConfig(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $config = [];
        $family = $value['fontFamily'] ?? null;
        if (is_string($family) && in_array($family, self::FAMILIES, true)) {
            $config['fontFamily'] = $family;
        }

        if (isset($value['fontSize']) && is_numeric($value['fontSize'])) {
            $size = (int) round((float) $value['fontSize']);
            if ($size >= 8 && $size <= 200) {
                $config['fontSize'] = $size;
            }
        }

        foreach (['bold', 'italic', 'underline'] as $flag) {
            if (filter_var($value[$flag] ?? false, FILTER_VALIDATE_BOOL)) {
                $config[$flag] = true;
            }
        }

        return $config;
    }
}
