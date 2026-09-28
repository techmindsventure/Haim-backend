<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Services\MediaStorageService;
use App\Support\MediaUrl;
use App\Support\Slugger;
use App\Support\Typography;

final class CategoryAdminController extends AdminController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $rows = $this->db()->query(
            'SELECT c.*, p.name AS parent_name,
                    (SELECT COUNT(*) FROM product_category pc WHERE pc.category_id = c.id) AS product_count
             FROM categories c
             LEFT JOIN categories p ON p.id = c.parent_id
             ORDER BY c.name'
        )->fetchAll();
        foreach ($rows as &$row) {
            $row = $this->formatRow($row);
        }
        unset($row);
        return $this->ok($rows);
    }

    public function show(array $params, array $query, array $body = []): array
    {
        $row = $this->find($this->intId($params));
        return $row ? $this->ok($row) : $this->notFound('Category');
    }

    public function deleteImpact(array $params, array $query, array $body = []): array
    {
        $id = $this->intId($params);
        $category = $this->find($id);
        if (!$category) {
            return $this->notFound('Category');
        }

        $subtreeIds = $this->subtreeCategoryIds($id);
        $childCount = max(0, count($subtreeIds) - 1);
        $productCount = $this->productCountForCategories($subtreeIds);

        $names = [];
        if ($childCount > 0) {
            $placeholders = implode(',', array_fill(0, count($subtreeIds), '?'));
            $stmt = $this->db()->prepare("SELECT name FROM categories WHERE id IN ($placeholders) AND id != ? ORDER BY name");
            $stmt->execute([...$subtreeIds, $id]);
            $names = array_column($stmt->fetchAll(), 'name');
        }

        return $this->ok([
            'category' => [
                'id' => $category['id'],
                'name' => $category['name'],
                'slug' => $category['slug'],
            ],
            'child_categories' => $childCount,
            'products' => $productCount,
            'nested_names' => array_slice($names, 0, 12),
        ]);
    }

    public function store(array $params, array $query, array $body = []): array
    {
        $errors = $this->required($body, ['name']);
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        return $this->created($this->save(null, $body));
    }

    public function update(array $params, array $query, array $body = []): array
    {
        $id = $this->intId($params);
        if (!$this->findRaw($id)) {
            return $this->notFound('Category');
        }
        $errors = $this->required($body, ['name']);
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        if (!empty($body['parent_id']) && (int) $body['parent_id'] === $id) {
            return $this->fail('Validation failed', 422, ['parent_id' => ['A category cannot be its own parent']]);
        }
        return $this->ok($this->save($id, $body));
    }

    public function destroy(array $params, array $query, array $body = []): array
    {
        $id = $this->intId($params);
        if (!$this->findRaw($id)) {
            return $this->notFound('Category');
        }

        $media = new MediaStorageService($this->db());
        $subtreeIds = $this->subtreeCategoryIds($id);
        $productIds = $this->productIdsForCategories($subtreeIds);

        $categoryPaths = [];
        $placeholders = implode(',', array_fill(0, count($subtreeIds), '?'));
        $stmt = $this->db()->prepare("SELECT id, image FROM categories WHERE id IN ($placeholders)");
        $stmt->execute($subtreeIds);
        foreach ($stmt->fetchAll() as $row) {
            if (!empty($row['image'])) {
                $categoryPaths[] = (string) $row['image'];
            }
        }

        $this->db()->beginTransaction();
        try {
            foreach ($productIds as $productId) {
                $media->deleteProductWithImages($productId);
            }
            $stmt = $this->db()->prepare("DELETE FROM categories WHERE id IN ($placeholders)");
            $stmt->execute($subtreeIds);
            $this->db()->commit();
        } catch (\Throwable $e) {
            $this->db()->rollBack();
            throw $e;
        }

        $media->deleteIfUnreferenced($categoryPaths);

        return ['message' => 'Category deleted'];
    }

    private function find(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT c.*, p.name AS parent_name,
                    (SELECT COUNT(*) FROM product_category pc WHERE pc.category_id = c.id) AS product_count
             FROM categories c
             LEFT JOIN categories p ON p.id = c.parent_id
             WHERE c.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? $this->formatRow($row) : null;
    }

    private function findRaw(int $id): ?array
    {
        $stmt = $this->db()->prepare('SELECT * FROM categories WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function formatRow(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['parent_id'] = $row['parent_id'] !== null ? (int) $row['parent_id'] : null;
        $row['product_count'] = isset($row['product_count']) ? (int) $row['product_count'] : null;
        $row['image'] = !empty($row['image']) ? MediaUrl::absolute((string) $row['image']) : null;
        $row['description'] = MediaUrl::rewriteHtml($this->normalizeHtml($row['description'] ?? null));
        $row['typography'] = Typography::forApi($row['typography'] ?? null);
        return $row;
    }

    private function save(?int $id, array $body): array
    {
        $media = new MediaStorageService($this->db());
        $existing = $id ? ($this->findRaw($id) ?: null) : null;
        $oldImage = $existing['image'] ?? null;

        $name = trim((string) $body['name']);
        $slugSource = trim((string) ($body['slug'] ?? ''));
        if ($slugSource === '') {
            $slugSource = $existing ? (trim((string) ($existing['slug'] ?? '')) ?: $name) : $name;
        }
        $slug = Slugger::unique($this->db(), 'categories', $slugSource, $id);
        $parentId = isset($body['parent_id']) && $body['parent_id'] !== '' && $body['parent_id'] !== null
            ? (int) $body['parent_id']
            : null;
        $image = !empty($body['image']) ? $media->normalizePath((string) $body['image']) : null;
        $sortOrder = array_key_exists('sort_order', $body)
            ? (int) $body['sort_order']
            : (int) ($existing['sort_order'] ?? 0);
        $fields = [
            $name,
            $slug,
            $parentId,
            MediaUrl::rewriteHtml($this->normalizeHtml((string) ($body['description'] ?? ''))),
            $image,
            $sortOrder,
            $body['seo_title'] ?? null,
            $body['seo_description'] ?? null,
            Typography::encode($body['typography'] ?? null),
            $this->now(),
        ];
        if ($id) {
            $this->db()->prepare(
                'UPDATE categories SET name=?, slug=?, parent_id=?, description=?, image=?, sort_order=?, seo_title=?, seo_description=?, typography=?, updated_at=? WHERE id=?'
            )->execute([...$fields, $id]);
            $saved = $this->find($id);
        } else {
            $this->db()->prepare(
                'INSERT INTO categories (name, slug, parent_id, description, image, sort_order, seo_title, seo_description, typography, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)'
            )->execute($fields);
            $saved = $this->find((int) $this->db()->lastInsertId());
        }

        if ($oldImage && $oldImage !== $image) {
            $media->deleteIfUnreferenced([(string) $oldImage]);
        }

        return $saved;
    }

    /** @return list<int> */
    private function subtreeCategoryIds(int $rootId): array
    {
        $ids = [$rootId];
        $queue = [$rootId];
        $stmt = $this->db()->prepare('SELECT id FROM categories WHERE parent_id = ?');
        while ($queue) {
            $parentId = array_shift($queue);
            $stmt->execute([$parentId]);
            foreach ($stmt->fetchAll() as $row) {
                $childId = (int) $row['id'];
                if (!in_array($childId, $ids, true)) {
                    $ids[] = $childId;
                    $queue[] = $childId;
                }
            }
        }
        return $ids;
    }

    /** @param list<int> $categoryIds */
    private function productCountForCategories(array $categoryIds): int
    {
        if (!$categoryIds) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($categoryIds), '?'));
        $stmt = $this->db()->prepare("SELECT COUNT(DISTINCT product_id) FROM product_category WHERE category_id IN ($placeholders)");
        $stmt->execute($categoryIds);
        return (int) $stmt->fetchColumn();
    }

    /** @param list<int> $categoryIds @return list<int> */
    private function productIdsForCategories(array $categoryIds): array
    {
        if (!$categoryIds) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($categoryIds), '?'));
        $stmt = $this->db()->prepare("SELECT DISTINCT product_id FROM product_category WHERE category_id IN ($placeholders)");
        $stmt->execute($categoryIds);
        return array_map('intval', array_column($stmt->fetchAll(), 'product_id'));
    }
}
