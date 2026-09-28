<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Support\MediaUrl;
use App\Support\Slugger;
use App\Support\Typography;

final class ArtistAdminController extends AdminController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $search = trim((string) ($query['search'] ?? ''));
        $sql = 'SELECT a.*, COUNT(pa.product_id) AS product_count
                FROM artists a
                LEFT JOIN product_artist pa ON pa.artist_id = a.id';
        $paramsSql = [];
        if ($search !== '') {
            $sql .= ' WHERE a.name LIKE ? OR a.slug LIKE ?';
            $term = '%' . $search . '%';
            $paramsSql = [$term, $term];
        }
        $sql .= ' GROUP BY a.id ORDER BY a.name';
        $stmt = $this->db()->prepare($sql);
        $stmt->execute($paramsSql);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['product_count'] = (int) $row['product_count'];
            $row['typography'] = Typography::forApi($row['typography'] ?? null);
        }
        unset($row);
        return $this->ok($rows);
    }

    public function show(array $params, array $query, array $body = []): array
    {
        $row = $this->find($this->intId($params));
        return $row ? $this->ok($row) : $this->notFound('Artist');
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
        if (!$this->find($id)) {
            return $this->notFound('Artist');
        }
        $errors = $this->required($body, ['name']);
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        return $this->ok($this->save($id, $body));
    }

    public function destroy(array $params, array $query, array $body = []): array
    {
        $id = $this->intId($params);
        if (!$this->find($id)) {
            return $this->notFound('Artist');
        }
        $this->db()->prepare('DELETE FROM artists WHERE id = ?')->execute([$id]);
        return ['message' => 'Artist deleted'];
    }

    private function find(int $id): ?array
    {
        $stmt = $this->db()->prepare('SELECT * FROM artists WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['description'] = MediaUrl::rewriteHtml($this->normalizeHtml($row['description'] ?? null));
        $row['typography'] = Typography::forApi($row['typography'] ?? null);
        return $row;
    }

    private function save(?int $id, array $body): array
    {
        $name = trim((string) $body['name']);
        $existing = null;
        if ($id) {
            $stmt = $this->db()->prepare('SELECT slug FROM artists WHERE id = ?');
            $stmt->execute([$id]);
            $existing = $stmt->fetch() ?: null;
        }
        $slugSource = trim((string) ($body['slug'] ?? ''));
        if ($slugSource === '') {
            $slugSource = $existing ? (trim((string) ($existing['slug'] ?? '')) ?: $name) : $name;
        }
        $slug = Slugger::unique($this->db(), 'artists', $slugSource, $id);
        $fields = [
            $name,
            $slug,
            MediaUrl::rewriteHtml($this->normalizeHtml((string) ($body['description'] ?? ''))),
            $body['attribute_url'] ?? null,
            $body['seo_title'] ?? null,
            $body['seo_description'] ?? null,
            Typography::encode($body['typography'] ?? null),
            $this->now(),
        ];
        if ($id) {
            $this->db()->prepare(
                'UPDATE artists SET name=?, slug=?, description=?, attribute_url=?, seo_title=?, seo_description=?, typography=?, updated_at=? WHERE id=?'
            )->execute([...$fields, $id]);
            return $this->find($id);
        }
        $this->db()->prepare(
            'INSERT INTO artists (name, slug, description, attribute_url, seo_title, seo_description, typography, updated_at) VALUES (?,?,?,?,?,?,?,?)'
        )->execute($fields);
        return $this->find((int) $this->db()->lastInsertId());
    }
}
