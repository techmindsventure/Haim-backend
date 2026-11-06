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
        'Century Gothic',
        'Poppins',
        'Roboto',
    ];

    /** @return array<string, array{fontFamily?: string, fontSize?: int, color?: string, bold?: bool, italic?: bool, underline?: bool}> */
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
     * @return array<string, array{fontFamily?: string, fontSize?: int, color?: string, bold?: bool, italic?: bool, underline?: bool}>|\stdClass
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
     * @return array<string, array{fontFamily?: string, fontSize?: int, color?: string, bold?: bool, italic?: bool, underline?: bool}>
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

    /** @return array{fontFamily?: string, fontSize?: int, color?: string, bold?: bool, italic?: bool, underline?: bool} */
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

        $color = self::sanitizeColor($value['color'] ?? null);
        if ($color !== null) {
            $config['color'] = $color;
        }

        foreach (['bold', 'italic', 'underline'] as $flag) {
            if (filter_var($value[$flag] ?? false, FILTER_VALIDATE_BOOL)) {
                $config[$flag] = true;
            }
        }

        return $config;
    }

    private static function sanitizeColor(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $color = trim($value);
        if ($color === '') {
            return null;
        }

        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $color) === 1) {
            return strtolower($color);
        }

        if (preg_match(
            '/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})(?:\s*,\s*(0|1|0?\.\d+|1\.0))?\s*\)$/i',
            $color,
            $matches
        ) !== 1) {
            return null;
        }

        $r = min(255, max(0, (int) $matches[1]));
        $g = min(255, max(0, (int) $matches[2]));
        $b = min(255, max(0, (int) $matches[3]));
        $a = isset($matches[4]) ? (float) $matches[4] : 1.0;
        $a = max(0.0, min(1.0, $a));
        $a = round($a, 3);

        return sprintf('rgba(%d, %d, %d, %s)', $r, $g, $b, rtrim(rtrim(number_format($a, 3, '.', ''), '0'), '.') ?: '0');
    }
}
