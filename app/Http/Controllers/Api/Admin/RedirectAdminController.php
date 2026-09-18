<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

final class RedirectAdminController extends AdminController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $rows = $this->db()->query('SELECT * FROM redirects ORDER BY source_path')->fetchAll();
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['status_code'] = (int) $row['status_code'];
        }
        unset($row);
        return $this->ok($rows);
    }

    public function store(array $params, array $query, array $body = []): array
    {
        $errors = $this->required($body, ['source_path', 'target_path']);
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        $source = $this->normalizePath((string) $body['source_path']);
        $target = $this->normalizePath((string) $body['target_path']);
        $code = (int) ($body['status_code'] ?? 301);
        if (!in_array($code, [301, 302, 307, 308], true)) {
            $code = 301;
        }
        try {
            $this->db()->prepare('INSERT INTO redirects (source_path, target_path, status_code) VALUES (?, ?, ?)')
                ->execute([$source, $target, $code]);
        } catch (\PDOException) {
            return $this->fail('Validation failed', 422, ['source_path' => ['A redirect from this path already exists']]);
        }
        return $this->created($this->find((int) $this->db()->lastInsertId()));
    }

    public function update(array $params, array $query, array $body = []): array
    {
        $id = $this->intId($params);
        if (!$this->find($id)) {
            return $this->notFound('Redirect');
        }
        $errors = $this->required($body, ['source_path', 'target_path']);
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        $source = $this->normalizePath((string) $body['source_path']);
        $target = $this->normalizePath((string) $body['target_path']);
        $code = (int) ($body['status_code'] ?? 301);
        try {
            $this->db()->prepare('UPDATE redirects SET source_path=?, target_path=?, status_code=? WHERE id=?')
                ->execute([$source, $target, $code, $id]);
        } catch (\PDOException) {
            return $this->fail('Validation failed', 422, ['source_path' => ['A redirect from this path already exists']]);
        }
        return $this->ok($this->find($id));
    }

    public function destroy(array $params, array $query, array $body = []): array
    {
        $id = $this->intId($params);
        if (!$this->find($id)) {
            return $this->notFound('Redirect');
        }
        $this->db()->prepare('DELETE FROM redirects WHERE id = ?')->execute([$id]);
        return ['message' => 'Redirect deleted'];
    }

    private function find(int $id): ?array
    {
        $stmt = $this->db()->prepare('SELECT * FROM redirects WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['status_code'] = (int) $row['status_code'];
        return $row;
    }

    private function normalizePath(string $path): string
    {
        $path = '/' . ltrim(trim($path), '/');
        if ($path === '/') {
            return '/';
        }
        return rtrim($path, '/') ?: '/';
    }
}
