<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\MediaUrl;
use App\Support\Slugger;
use App\Support\Typography;
use App\Services\MediaStorageService;
use PDO;

final class ProductService
{
    public function __construct(private PDO $db) {}

    public function list(array $query, int $maxPerPage = 100): array
    {
        $page = max(1, (int) ($query['page'] ?? 1));
        $maxPerPage = min(2000, max(1, $maxPerPage));
        $perPage = min($maxPerPage, max(1, (int) ($query['per_page'] ?? 40)));
        $search = trim($query['search'] ?? '');
        $category = trim($query['category'] ?? '');
        $artist = trim($query['artist'] ?? '');
        $timePeriod = trim(
            (string) ($query['filter_time-period'] ?? $query['time_period'] ?? '')
        );

        $sql = 'SELECT DISTINCT p.* FROM products p';
        $where = ['1=1'];
        $params = [];

        if ($category) {
            $sql .= ' JOIN product_category pc ON pc.product_id = p.id JOIN categories c ON c.id = pc.category_id';
            // Include direct matches and all descendant categories (WooCommerce-style).
            $catRow = $this->db->prepare('SELECT id FROM categories WHERE slug = ?');
            $catRow->execute([$category]);
            $catId = $catRow->fetchColumn();
            if ($catId) {
                $ids = $this->descendantCategoryIds((int) $catId);
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $where[] = "c.id IN ($placeholders)";
                array_push($params, ...$ids);
            } else {
                $where[] = 'c.slug = ?';
                $params[] = $category;
            }
        }

        if ($artist) {
            $sql .= ' JOIN product_artist pa ON pa.product_id = p.id JOIN artists a ON a.id = pa.artist_id';
            $where[] = 'a.slug = ?';
            $params[] = $artist;
        }

        if ($timePeriod !== '') {
            $sql .= ' JOIN product_attributes pattr ON pattr.product_id = p.id';
            $where[] = 'pattr.taxonomy = ? AND pattr.term_slug = ?';
            $params[] = 'time-period';
            $params[] = $timePeriod;
        }

        if ($search) {
            $where[] = '(p.title LIKE ? OR p.description LIKE ? OR p.excerpt LIKE ?)';
            $term = '%' . $search . '%';
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        $sql .= ' WHERE ' . implode(' AND ', $where) . ' ORDER BY p.menu_order ASC, p.published_at DESC';

        $countSql = preg_replace('/SELECT DISTINCT p\.\* FROM/', 'SELECT COUNT(DISTINCT p.id) FROM', $sql);
        $countSql = preg_replace('/ORDER BY .+$/', '', $countSql);

        $stmt = $this->db->prepare($countSql);
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();

        $offset = ($page - 1) * $perPage;
        $stmt = $this->db->prepare($sql . " LIMIT $perPage OFFSET $offset");
        $stmt->execute($params);
        $products = array_map([$this, 'formatProduct'], $stmt->fetchAll());
        $this->attachListCategories($products);

        return [
            'data' => $products,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM products WHERE slug = ?');
        $stmt->execute([$slug]);
        $product = $stmt->fetch();
        if (!$product) {
            return null;
        }
        return $this->formatProduct($product, true);
    }

    private function formatProduct(array $product, bool $detailed = false): array
    {
        $formatted = [
            'id' => (int) $product['id'],
            'title' => $product['title'],
            'slug' => $product['slug'],
            'excerpt' => MediaUrl::rewriteHtml((string) ($product['excerpt'] ?? '')),
            'price_range' => $product['price_range'] ?? '',
            'status' => $product['status'],
            'status_label' => $product['status'] === 'sold' ? 'Sold' : null,
            'featured_image' => MediaUrl::absolute($product['featured_image'] ?? null),
            'published_at' => $product['published_at'],
            'typography' => Typography::forApi($product['typography'] ?? null),
        ];

        if ($detailed) {
            $formatted['description'] = MediaUrl::rewriteHtml((string) ($product['description'] ?? ''));
            $formatted['seo_title'] = $product['seo_title'] ?? $product['title'];
            $formatted['seo_description'] = $product['seo_description'] ?? $product['excerpt'];

            $stmt = $this->db->prepare('SELECT path, alt, sort_order FROM product_images WHERE product_id = ? ORDER BY sort_order');
            $stmt->execute([$product['id']]);
            $formatted['gallery'] = array_map(static function (array $image): array {
                $image['path'] = MediaUrl::absolute($image['path'] ?? null);
                return $image;
            }, $stmt->fetchAll());

            $stmt = $this->db->prepare(
                'SELECT c.name, c.slug FROM categories c JOIN product_category pc ON pc.category_id = c.id WHERE pc.product_id = ?'
            );
            $stmt->execute([$product['id']]);
            $formatted['categories'] = $stmt->fetchAll();

            $stmt = $this->db->prepare(
                'SELECT a.name, a.slug, a.typography FROM artists a JOIN product_artist pa ON pa.artist_id = a.id WHERE pa.product_id = ?'
            );
            $stmt->execute([$product['id']]);
            $formatted['artists'] = array_map(static function (array $artist): array {
                $artist['typography'] = Typography::forApi($artist['typography'] ?? null);
                return $artist;
            }, $stmt->fetchAll());
        }

        return $formatted;
    }

    /**
     * Attach lightweight category rows to list payloads without N+1 queries.
     *
     * @param list<array<string, mixed>> $products
     */
    private function attachListCategories(array &$products): void
    {
        if ($products === []) {
            return;
        }

        $ids = [];
        foreach ($products as $product) {
            $id = (int) ($product['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT pc.product_id, c.id, c.name, c.slug, c.sort_order
             FROM product_category pc
             JOIN categories c ON c.id = pc.category_id
             WHERE pc.product_id IN ($placeholders)
             ORDER BY c.sort_order ASC, c.name ASC"
        );
        $stmt->execute($ids);
        $byProduct = [];
        foreach ($stmt->fetchAll() as $row) {
            $productId = (int) $row['product_id'];
            $byProduct[$productId][] = [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'slug' => $row['slug'],
            ];
        }

        foreach ($products as &$product) {
            $productId = (int) ($product['id'] ?? 0);
            $product['categories'] = $byProduct[$productId] ?? [];
            $product['category_ids'] = array_map(
                static fn(array $category): int => (int) $category['id'],
                $product['categories']
            );
        }
        unset($product);
    }

    /** @return list<int> */
    private function descendantCategoryIds(int $categoryId): array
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

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM products WHERE id = ?');
        $stmt->execute([$id]);
        $product = $stmt->fetch();
        if (!$product) {
            return null;
        }
        return $this->formatAdminProduct($product);
    }

    public function save(?int $id, array $body): array
    {
        $media = new MediaStorageService($this->db);
        $oldPaths = $id ? $media->collectProductPaths($id) : [];

        $title = trim((string) $body['title']);
        $slugSource = trim((string) ($body['slug'] ?? ''));
        if ($slugSource === '') {
            if ($id) {
                $existingSlug = $this->db->prepare('SELECT slug, published_at, menu_order FROM products WHERE id = ?');
                $existingSlug->execute([$id]);
                $existing = $existingSlug->fetch() ?: null;
                $slugSource = trim((string) ($existing['slug'] ?? '')) ?: $title;
            } else {
                $existing = null;
                $slugSource = $title;
            }
        } else {
            $existing = null;
            if ($id) {
                $existingSlug = $this->db->prepare('SELECT published_at, menu_order FROM products WHERE id = ?');
                $existingSlug->execute([$id]);
                $existing = $existingSlug->fetch() ?: null;
            }
        }

        $status = ($body['status'] ?? 'available') === 'sold' ? 'sold' : 'available';

        $menuOrder = array_key_exists('menu_order', $body)
            ? (int) $body['menu_order']
            : (int) ($existing['menu_order'] ?? 0);

        $publishedRaw = array_key_exists('published_at', $body) ? trim((string) ($body['published_at'] ?? '')) : null;
        if ($publishedRaw === null || $publishedRaw === '') {
            $publishedAt = $id
                ? (string) ($existing['published_at'] ?? date('c'))
                : date('c');
            if ($publishedAt === '') {
                $publishedAt = date('c');
            }
        } else {
            $publishedAt = $publishedRaw;
        }

        $slug = Slugger::unique($this->db, 'products', $slugSource, $id);
        $fields = [
            $title,
            $slug,
            MediaUrl::rewriteHtml((string) ($body['description'] ?? '')),
            MediaUrl::rewriteHtml((string) ($body['excerpt'] ?? '')),
            (string) ($body['price_range'] ?? ''),
            $status,
            $body['featured_image'] ? MediaUrl::toPublicPath((string) $body['featured_image']) : null,
            $menuOrder,
            $body['seo_title'] ?? null,
            $body['seo_description'] ?? null,
            Typography::encode($body['typography'] ?? null),
            $publishedAt,
            date('c'),
        ];

        if ($id) {
            $this->db->prepare(
                'UPDATE products SET title=?, slug=?, description=?, excerpt=?, price_range=?, status=?, featured_image=?, menu_order=?, seo_title=?, seo_description=?, typography=?, published_at=?, updated_at=? WHERE id=?'
            )->execute([...$fields, $id]);
        } else {
            $this->db->prepare(
                'INSERT INTO products (title, slug, description, excerpt, price_range, status, featured_image, menu_order, seo_title, seo_description, typography, published_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
            )->execute($fields);
            $id = (int) $this->db->lastInsertId();
        }

        $this->syncRelations($id, $body);
        $newPaths = $media->collectProductPaths($id);
        $media->cleanupRemovedPaths($oldPaths, $newPaths);
        return $this->findById($id);
    }

    public function delete(int $id): void
    {
        (new MediaStorageService($this->db))->deleteProductWithImages($id);
    }

    private function formatAdminProduct(array $product): array
    {
        $formatted = $this->formatProduct($product, true);
        $formatted['menu_order'] = (int) ($product['menu_order'] ?? 0);
        $formatted['description'] = MediaUrl::rewriteHtml((string) ($product['description'] ?? ''));
        $formatted['excerpt'] = MediaUrl::rewriteHtml((string) ($product['excerpt'] ?? ''));
        $formatted['seo_title'] = $product['seo_title'] ?? '';
        $formatted['seo_description'] = $product['seo_description'] ?? '';

        $stmt = $this->db->prepare('SELECT category_id FROM product_category WHERE product_id = ?');
        $stmt->execute([$product['id']]);
        $formatted['category_ids'] = array_map('intval', array_column($stmt->fetchAll(), 'category_id'));

        $stmt = $this->db->prepare('SELECT artist_id FROM product_artist WHERE product_id = ?');
        $stmt->execute([$product['id']]);
        $formatted['artist_ids'] = array_map('intval', array_column($stmt->fetchAll(), 'artist_id'));

        $stmt = $this->db->prepare(
            'SELECT taxonomy, term_slug, term_name, typography FROM product_attributes WHERE product_id = ? ORDER BY term_name'
        );
        $stmt->execute([$product['id']]);
        $formatted['attributes'] = array_map(static function (array $attribute): array {
            $attribute['typography'] = Typography::forApi($attribute['typography'] ?? null);
            return $attribute;
        }, $stmt->fetchAll());

        return $formatted;
    }

    private function syncRelations(int $productId, array $body): void
    {
        $this->db->prepare('DELETE FROM product_category WHERE product_id = ?')->execute([$productId]);
        $this->db->prepare('DELETE FROM product_artist WHERE product_id = ?')->execute([$productId]);
        $this->db->prepare('DELETE FROM product_images WHERE product_id = ?')->execute([$productId]);
        $this->db->prepare('DELETE FROM product_attributes WHERE product_id = ?')->execute([$productId]);

        $catStmt = $this->db->prepare('INSERT IGNORE INTO product_category (product_id, category_id) VALUES (?, ?)');
        foreach ($this->idList($body['category_ids'] ?? []) as $categoryId) {
            $catStmt->execute([$productId, $categoryId]);
        }

        $artistStmt = $this->db->prepare('INSERT IGNORE INTO product_artist (product_id, artist_id) VALUES (?, ?)');
        foreach ($this->idList($body['artist_ids'] ?? []) as $artistId) {
            $artistStmt->execute([$productId, $artistId]);
        }

        $imgStmt = $this->db->prepare('INSERT INTO product_images (product_id, path, alt, sort_order) VALUES (?, ?, ?, ?)');
        foreach ($this->galleryList($body['gallery'] ?? []) as $i => $image) {
            $imgStmt->execute([$productId, $image['path'], $image['alt'], $i]);
        }

        $attrStmt = $this->db->prepare(
            'INSERT IGNORE INTO product_attributes (product_id, taxonomy, term_slug, term_name, typography) VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($body['attributes'] ?? [] as $attr) {
            if (!is_array($attr)) {
                continue;
            }
            $slug = trim((string) ($attr['term_slug'] ?? ''));
            $name = trim((string) ($attr['term_name'] ?? ''));
            if ($slug === '' && $name === '') {
                continue;
            }
            if ($slug === '') {
                $slug = Slugger::slugify($name);
            }
            if ($name === '') {
                $name = $slug;
            }
            $attrStmt->execute([
                $productId,
                trim((string) ($attr['taxonomy'] ?? 'time-period')) ?: 'time-period',
                $slug,
                $name,
                Typography::encode($attr['typography'] ?? null),
            ]);
        }
    }

    /** @return list<int> */
    private function idList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $ids = [];
        foreach ($value as $item) {
            $id = (int) $item;
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        return array_values(array_unique($ids));
    }

    /** @return list<array{path: string, alt: ?string}> */
    private function galleryList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            if (is_string($item)) {
                $path = trim($item);
                if ($path !== '') {
                    $out[] = ['path' => MediaUrl::toPublicPath($path), 'alt' => null];
                }
                continue;
            }
            if (!is_array($item)) {
                continue;
            }
            $path = trim((string) ($item['path'] ?? ''));
            if ($path === '') {
                continue;
            }
            $out[] = ['path' => MediaUrl::toPublicPath($path), 'alt' => $item['alt'] ?? null];
        }
        return $out;
    }
}
