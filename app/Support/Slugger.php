<?php

declare(strict_types=1);

namespace App\Support;

use PDO;

final class Slugger
{
    /** @var list<string> */
    private const TABLES = ['products', 'categories', 'artists', 'posts', 'pages'];

    public static function slugify(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
        $value = trim($value, '-');
        return $value !== '' ? $value : 'item';
    }

    public static function unique(PDO $db, string $table, string $slug, ?int $exceptId = null): string
    {
        if (!in_array($table, self::TABLES, true)) {
            throw new \InvalidArgumentException('Invalid table');
        }
        $base = self::slugify($slug);
        $candidate = $base;
        $n = 2;
        while (true) {
            $sql = "SELECT id FROM {$table} WHERE slug = ?";
            $params = [$candidate];
            if ($exceptId !== null) {
                $sql .= ' AND id != ?';
                $params[] = $exceptId;
            }
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            if (!$stmt->fetch()) {
                return $candidate;
            }
            $candidate = $base . '-' . $n;
            $n++;
        }
    }
}
