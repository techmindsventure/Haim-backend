<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

final class RedirectController extends BaseController
{
    public function index(array $params, array $query): array
    {
        $stmt = $this->db()->query('SELECT source_path, target_path, status_code FROM redirects');
        return ['data' => $stmt->fetchAll()];
    }
}
