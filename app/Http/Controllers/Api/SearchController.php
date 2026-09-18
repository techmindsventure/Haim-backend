<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Services\ProductService;

final class SearchController extends BaseController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $q = trim((string) ($query['q'] ?? $query['s'] ?? ''));
        if ($q === '') {
            return [
                'data' => [],
                'meta' => [
                    'current_page' => 1,
                    'per_page' => 40,
                    'total' => 0,
                    'last_page' => 1,
                ],
            ];
        }
        $query['search'] = $q;
        if (!isset($query['per_page'])) {
            $query['per_page'] = 40;
        }
        $service = new ProductService($this->db());
        return $service->list($query);
    }
}
