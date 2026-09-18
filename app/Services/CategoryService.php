<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Typography;
use PDO;

final class CategoryService
{
    public function __construct(private PDO $db) {}

    public function tree(): array
    {
        $stmt = $this->db->query('SELECT * FROM categories ORDER BY name');
        $categories = $stmt->fetchAll();
        $byId = [];
        foreach ($categories as $cat) {
            $cat['id'] = (int) $cat['id'];
            $cat['parent_id'] = $cat['parent_id'] ? (int) $cat['parent_id'] : null;
            $cat['typography'] = Typography::forApi($cat['typography'] ?? null);
            $cat['children'] = [];
            $byId[$cat['id']] = $cat;
        }
        $tree = [];
        foreach ($byId as $id => &$cat) {
            if ($cat['parent_id'] && isset($byId[$cat['parent_id']])) {
                $byId[$cat['parent_id']]['children'][] = &$cat;
            } else {
                $tree[] = &$cat;
            }
        }
        return $tree;
    }

    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM categories WHERE slug = ?');
        $stmt->execute([$slug]);
        $cat = $stmt->fetch();
        return $cat ?: null;
    }

    /**
     * Resolve a WooCommerce-style category path (e.g. fine-art/sculpture) to a category row.
     */
    public function resolvePath(string $path): ?array
    {
        $path = trim($path, '/');
        if ($path === '') {
            return null;
        }

        $segments = explode('/', $path);
        $leafSlug = end($segments);
        $cat = $this->findBySlug($leafSlug);
        if (!$cat) {
            return null;
        }

        if ($this->pathForCategory($cat) === $path) {
            return $cat;
        }

        // Allow single-segment URLs when the slug is unique (e.g. /product-category/jewelry).
        if (count($segments) === 1) {
            return $cat;
        }

        return null;
    }

    public function pathForCategory(array $category): string
    {
        $segments = [$category['slug']];
        $parentId = !empty($category['parent_id']) ? (int) $category['parent_id'] : null;

        while ($parentId) {
            $stmt = $this->db->prepare('SELECT * FROM categories WHERE id = ?');
            $stmt->execute([$parentId]);
            $parent = $stmt->fetch();
            if (!$parent) {
                break;
            }
            array_unshift($segments, $parent['slug']);
            $parentId = !empty($parent['parent_id']) ? (int) $parent['parent_id'] : null;
        }

        return implode('/', $segments);
    }

    public function formatArchive(array $category): array
    {
        $path = $this->pathForCategory($category);
        $categoryId = (int) $category['id'];

        // WooCommerce "shop by piece" uses orderby=name with show_children_only + hide_empty=0.
        $childrenStmt = $this->db->prepare(
            'SELECT c.id, c.wp_id, c.parent_id, c.name, c.slug, c.description, c.typography,
                    (SELECT COUNT(DISTINCT pc.product_id)
                       FROM product_category pc
                      WHERE pc.category_id = c.id) AS count
               FROM categories c
              WHERE c.parent_id = ?
              ORDER BY c.name ASC'
        );
        $childrenStmt->execute([$categoryId]);
        $children = [];
        foreach ($childrenStmt->fetchAll() as $child) {
            $children[] = [
                'id' => (int) $child['id'],
                'wp_id' => $child['wp_id'] ? (int) $child['wp_id'] : null,
                'name' => $child['name'],
                'slug' => $child['slug'],
                'description' => $child['description'] ?? '',
                'typography' => Typography::forApi($child['typography'] ?? null),
                'count' => (int) $child['count'],
                // Include parent_id so pathForCategory builds WP-style nested paths
                // (e.g. furniture/cabinets), not bare leaf slugs.
                'path' => $this->pathForCategory($child),
            ];
        }

        $periodsStmt = $this->db->prepare(
            'SELECT pa.term_slug AS slug, pa.term_name AS name, MAX(pa.typography) AS typography,
                    COUNT(DISTINCT pa.product_id) AS count
               FROM product_attributes pa
               JOIN product_category pc ON pc.product_id = pa.product_id
              WHERE pc.category_id IN (' . implode(',', array_map('intval', $this->descendantIds($categoryId))) . ')
                AND pa.taxonomy = ?
              GROUP BY pa.term_slug, pa.term_name
              HAVING count > 0
              ORDER BY pa.term_name'
        );
        $periodsStmt->execute(['time-period']);
        $periods = array_map(static function (array $row): array {
            return [
                'slug' => $row['slug'],
                'name' => $row['name'],
                'count' => (int) $row['count'],
                'typography' => Typography::forApi($row['typography'] ?? null),
            ];
        }, $periodsStmt->fetchAll());

        return [
            'id' => $categoryId,
            'wp_id' => !empty($category['wp_id']) ? (int) $category['wp_id'] : null,
            'name' => $category['name'],
            'slug' => $category['slug'],
            'description' => $category['description'] ?? '',
            'typography' => Typography::forApi($category['typography'] ?? null),
            'path' => $path,
            'children' => $children,
            'periods' => $periods,
        ];
    }

    /** @return list<int> */
    private function descendantIds(int $categoryId): array
    {
        $ids = [$categoryId];
        $queue = [$categoryId];
        $stmt = $this->db->prepare('SELECT id FROM categories WHERE parent_id = ?');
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
}
