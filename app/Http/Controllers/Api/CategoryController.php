<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Services\CategoryService;

final class CategoryController extends BaseController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $service = new CategoryService($this->db());
        return ['data' => $service->tree()];
    }

    public function products(array $params, array $query, array $body = []): array
    {
        $service = new CategoryService($this->db());
        $category = $service->resolvePath($params['slug']);
        if (!$category) {
            return ['message' => 'Category not found'];
        }

        $query['category'] = $category['slug'];
        $controller = new ProductController();
        $result = $controller->index($params, $query, $body);
        $result['category'] = $service->formatArchive($category);
        return $result;
    }
}
