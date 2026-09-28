<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Services\MediaStorageService;
use App\Support\MediaUrl;
use App\Support\Slugger;
use App\Support\Typography;

final class PageAdminController extends AdminController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $rows = $this->db()->query('SELECT id, wp_id, title, slug, template, seo_title, typography, updated_at FROM pages ORDER BY title')->fetchAll();
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['typography'] = Typography::forApi($row['typography'] ?? null);
        }
        unset($row);
        return $this->ok($rows);
    }

    public function show(array $params, array $query, array $body = []): array
    {
        $row = $this->find($this->intId($params));
        return $row ? $this->ok($this->format($row)) : $this->notFound('Page');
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
            return $this->notFound('Page');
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
            return $this->notFound('Page');
        }
        if (($row['slug'] ?? '') === 'home') {
            return $this->fail('The homepage cannot be deleted.', 409);
        }
        $media = new MediaStorageService($this->db());
        $paths = $media->pathsFromBlocks($row['blocks'] ? json_decode((string) $row['blocks'], true) : null);
        $this->db()->prepare('DELETE FROM pages WHERE id = ?')->execute([$id]);
        $media->deleteIfUnreferenced($paths);
        return ['message' => 'Page deleted'];
    }

    private function find(int $id): ?array
    {
        $stmt = $this->db()->prepare('SELECT * FROM pages WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function format(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['content'] = MediaUrl::rewriteHtml($this->normalizeHtml($row['content'] ?? null));
        $blocks = $row['blocks'] ? json_decode((string) $row['blocks'], true) : null;
        $row['blocks'] = is_array($blocks) ? MediaUrl::rewriteDeep($blocks) : null;
        $row['typography'] = Typography::forApi($row['typography'] ?? null);
        return $row;
    }

    private function save(?int $id, array $body): array
    {
        $media = new MediaStorageService($this->db());
        $oldRow = $id ? $this->find($id) : null;
        $oldPaths = $media->pathsFromBlocks($oldRow && $oldRow['blocks'] ? json_decode((string) $oldRow['blocks'], true) : null);

        $title = trim((string) $body['title']);
        $slugSource = trim((string) ($body['slug'] ?? ''));
        if ($slugSource === '') {
            $slugSource = $id && $oldRow ? (trim((string) ($oldRow['slug'] ?? '')) ?: $title) : $title;
        }
        $slug = Slugger::unique($this->db(), 'pages', $slugSource, $id);
        $content = MediaUrl::rewriteHtml($this->normalizeHtml((string) ($body['content'] ?? '')));
        $blocks = $body['blocks'] ?? null;
        if (is_array($blocks)) {
            $blocks = MediaUrl::rewriteDeep($blocks);
            $blocks = json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif (is_string($blocks) && $blocks !== '') {
            json_decode($blocks, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $blocks = null;
            }
        } else {
            $blocks = null;
        }
        $fields = [
            $title,
            $slug,
            $content,
            (string) ($body['template'] ?? 'default'),
            $blocks,
            $body['seo_title'] ?? null,
            $body['seo_description'] ?? null,
            Typography::encode($body['typography'] ?? null),
            $this->now(),
        ];
        if ($id) {
            $this->db()->prepare(
                'UPDATE pages SET title=?, slug=?, content=?, template=?, blocks=?, seo_title=?, seo_description=?, typography=?, updated_at=? WHERE id=?'
            )->execute([...$fields, $id]);
            $saved = $this->find($id);
        } else {
            $this->db()->prepare(
                'INSERT INTO pages (title, slug, content, template, blocks, seo_title, seo_description, typography, updated_at) VALUES (?,?,?,?,?,?,?,?,?)'
            )->execute($fields);
            $saved = $this->find((int) $this->db()->lastInsertId());
        }

        $newPaths = $media->pathsFromBlocks($saved && $saved['blocks'] ? json_decode((string) $saved['blocks'], true) : null);
        $media->cleanupRemovedPaths($oldPaths, $newPaths);
        return $saved;
    }
}
