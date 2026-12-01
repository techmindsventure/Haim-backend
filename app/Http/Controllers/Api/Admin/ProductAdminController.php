<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Services\ProductService;

final class ProductAdminController extends AdminController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $service = new ProductService($this->db());
        // Admin catalog is grouped by category; allow a high page size so the
        // panel can load the full matching set instead of a misleading first page.
        $maxPerPage = 1000;
        $query['per_page'] = min($maxPerPage, max(1, (int) ($query['per_page'] ?? 100)));
        return $service->list($query, $maxPerPage);
    }

    public function show(array $params, array $query, array $body = []): array
    {
        $product = (new ProductService($this->db()))->findById($this->intId($params));
        if (!$product) {
            return $this->notFound('Product');
        }
        return $this->ok($product);
    }

    public function store(array $params, array $query, array $body = []): array
    {
        $errors = $this->required($body, ['title']);
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        $product = (new ProductService($this->db()))->save(null, $body);
        return $this->created($product);
    }

    public function update(array $params, array $query, array $body = []): array
    {
        $service = new ProductService($this->db());
        $existing = $service->findById($this->intId($params));
        if (!$existing) {
            return $this->notFound('Product');
        }
        $errors = $this->required($body, ['title']);
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        return $this->ok($service->save((int) $existing['id'], $body));
    }

    public function destroy(array $params, array $query, array $body = []): array
    {
        $service = new ProductService($this->db());
        if (!$service->findById($this->intId($params))) {
            return $this->notFound('Product');
        }
        $service->delete($this->intId($params));
        return ['message' => 'Product deleted'];
    }
}
