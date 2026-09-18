<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Services\ProductService;

final class ProductController extends BaseController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $service = new ProductService($this->db());
        return $service->list($query);
    }

    public function show(array $params, array $query, array $body = []): array
    {
        $service = new ProductService($this->db());
        $product = $service->findBySlug($params['slug']);
        if (!$product) {
            http_response_code(404);
            return ['message' => 'Product not found'];
        }
        return ['data' => $product];
    }
}
