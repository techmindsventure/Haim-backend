<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Services\MediaStorageService;
use App\Support\MediaUrl;
use App\Support\Slugger;
use App\Support\Typography;

final class PostAdminController extends AdminController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $page = max(1, (int) ($query['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($query['per_page'] ?? 20)));
        $search = trim((string) ($query['search'] ?? ''));
        $where = '1=1';
        $bind = [];
        if ($search !== '') {
            $where .= ' AND (title LIKE ? OR slug LIKE ? OR excerpt LIKE ?)';
            $term = '%' . $search . '%';
            $bind = [$term, $term, $term];
        }
        $result = $this->paginate(
            "SELECT * FROM posts WHERE {$where} ORDER BY published_at DESC, id DESC",
            $bind,
            $page,
            $perPage
        );
        $result['data'] = array_map([$this, 'format'], $result['data']);
        return $result;
    }

    public function show(array $params, array $query, array $body = []): array
    {
        $row = $this->find($this->intId($params));
        return $row ? $this->ok($this->format($row)) : $this->notFound('Post');
    }

    public function store(array $params, array $query, array $body = []): array
    {
        $errors = $this->required($body, ['title']);
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        return $this->created($this->format($this->save(null, $body)));
    }

    public function update(array $params, array $query, array $body = []): array
    {
        $id = $this->intId($params);
        if (!$this->find($id)) {
            return $this->notFound('Post');
        }
        $errors = $this->required($body, ['title']);
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        return $this->ok($this->format($this->save($id, $body)));
    }

    public function destroy(array $params, array $query, array $body = []): array
    {
        $id = $this->intId($params);
        $row = $this->find($id);
        if (!$row) {
            return $this->notFound('Post');
        }
        $paths = (new MediaStorageService($this->db()))->collectPostPaths($row);
        $this->db()->prepare('DELETE FROM posts WHERE id = ?')->execute([$id]);
        (new MediaStorageService($this->db()))->deleteIfUnreferenced($paths);
        return ['message' => 'Post deleted'];
    }

    private function find(int $id): ?array
    {
        $stmt = $this->db()->prepare('SELECT * FROM posts WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function format(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['content'] = MediaUrl::rewriteHtml($this->normalizeHtml($row['content'] ?? null));
        $row['excerpt'] = MediaUrl::rewriteHtml($this->normalizeHtml($row['excerpt'] ?? null));
        $row['categories'] = $this->decodeList($row['categories'] ?? null);
        $row['tags'] = $this->decodeList($row['tags'] ?? null);
        $row['typography'] = Typography::forApi($row['typography'] ?? null);
        return $row;
    }

    private function decodeList(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (!$raw || !is_string($raw)) {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function encodeList(mixed $value): string
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $value = $decoded;
            } else {
                $value = array_values(array_filter(array_map('trim', explode(',', $value))));
                $value = array_map(static fn ($name) => ['name' => $name, 'slug' => Slugger::slugify($name)], $value);
            }
        }
        if (!is_array($value)) {
            $value = [];
        }
        return json_encode($value, JSON_UNESCAPED_UNICODE);
    }

    private function save(?int $id, array $body): array
    {
        $media = new MediaStorageService($this->db());
        $oldRow = $id ? $this->find($id) : null;
        $oldPaths = $media->collectPostPaths($oldRow);

        $title = trim((string) $body['title']);
        $slugSource = trim((string) ($body['slug'] ?? ''));
        if ($slugSource === '') {
            $slugSource = $id && $oldRow ? (trim((string) ($oldRow['slug'] ?? '')) ?: $title) : $title;
        }
        $slug = Slugger::unique($this->db(), 'posts', $slugSource, $id);
        $featured = !empty($body['featured_image']) ? $media->normalizePath((string) $body['featured_image']) : null;

        $publishedRaw = array_key_exists('published_at', $body) ? trim((string) ($body['published_at'] ?? '')) : null;
        if ($publishedRaw === null || $publishedRaw === '') {
            $publishedAt = $id
                ? (string) ($oldRow['published_at'] ?? $this->now())
                : $this->now();
            if ($publishedAt === '') {
                $publishedAt = $this->now();
            }
        } else {
            $publishedAt = $publishedRaw;
        }

        $fields = [
            $title,
            $slug,
            MediaUrl::rewriteHtml($this->normalizeHtml((string) ($body['content'] ?? ''))),
            MediaUrl::rewriteHtml($this->normalizeHtml((string) ($body['excerpt'] ?? ''))),
            $featured,
            $this->encodeList($body['categories'] ?? []),
            $this->encodeList($body['tags'] ?? []),
            $body['seo_title'] ?? null,
            $body['seo_description'] ?? null,
            Typography::encode($body['typography'] ?? null),
            $publishedAt,
            $this->now(),
        ];
        if ($id) {
            $this->db()->prepare(
                'UPDATE posts SET title=?, slug=?, content=?, excerpt=?, featured_image=?, categories=?, tags=?, seo_title=?, seo_description=?, typography=?, published_at=?, updated_at=? WHERE id=?'
            )->execute([...$fields, $id]);
            $saved = $this->find($id);
        } else {
            $this->db()->prepare(
                'INSERT INTO posts (title, slug, content, excerpt, featured_image, categories, tags, seo_title, seo_description, typography, published_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
            )->execute($fields);
            $saved = $this->find((int) $this->db()->lastInsertId());
        }

        $newPaths = $media->collectPostPaths($saved);
        $media->cleanupRemovedPaths($oldPaths, $newPaths);
        return $saved;
    }
}
