<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Database\Connection;
use PDO;

abstract class BaseController
{
    protected function db(): PDO
    {
        return Connection::get();
    }

    /** Undo legacy export escaping (`\"` → `"`) so HTML attributes render correctly. */
    protected function normalizeHtml(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }
        return str_replace('\\"', '"', $html);
    }

    protected function paginate(string $sql, array $params, int $page, int $perPage): array
    {
        $countSql = preg_replace('/SELECT .+ FROM/i', 'SELECT COUNT(*) FROM', $sql, 1);
        $countSql = preg_replace('/ORDER BY .+$/i', '', $countSql);

        $stmt = $this->db()->prepare($countSql);
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();

        $offset = ($page - 1) * $perPage;
        $stmt = $this->db()->prepare($sql . " LIMIT $perPage OFFSET $offset");
        $stmt->execute($params);
        $items = $stmt->fetchAll();

        return [
            'data' => $items,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }
}
