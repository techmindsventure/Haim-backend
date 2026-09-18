<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

final class MenuController extends BaseController
{
    public function show(array $params, array $query): array
    {
        $stmt = $this->db()->prepare('SELECT items FROM menus WHERE location = ?');
        $stmt->execute([$params['location']]);
        $row = $stmt->fetch();
        if (!$row) {
            http_response_code(404);
            return ['message' => 'Menu not found'];
        }
        return ['data' => json_decode($row['items'], true)];
    }
}
