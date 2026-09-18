<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Support\Typography;

final class MenuAdminController extends AdminController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $rows = $this->db()->query('SELECT id, location, items FROM menus ORDER BY location')->fetchAll();
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['items'] = $this->sanitizeItems(json_decode($row['items'] ?: '[]', true) ?: []);
        }
        unset($row);
        return $this->ok($rows);
    }

    public function show(array $params, array $query, array $body = []): array
    {
        $row = $this->findByLocation((string) ($params['location'] ?? ''));
        return $row ? $this->ok($row) : $this->notFound('Menu');
    }

    public function update(array $params, array $query, array $body = []): array
    {
        $location = trim((string) ($params['location'] ?? ''));
        if ($location === '') {
            return $this->fail('Location is required', 422);
        }
        $items = $body['items'] ?? [];
        if (is_string($items)) {
            $items = json_decode($items, true);
        }
        if (!is_array($items)) {
            return $this->fail('Validation failed', 422, ['items' => ['Items must be a list']]);
        }
        $items = $this->sanitizeItems($items);
        $json = json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $existing = $this->findByLocation($location);
        if ($existing) {
            $this->db()->prepare('UPDATE menus SET items = ? WHERE location = ?')->execute([$json, $location]);
        } else {
            $this->db()->prepare('INSERT INTO menus (location, items) VALUES (?, ?)')->execute([$location, $json]);
        }
        return $this->ok($this->findByLocation($location));
    }

    public function destroy(array $params, array $query, array $body = []): array
    {
        $location = (string) ($params['location'] ?? '');
        if (!$this->findByLocation($location)) {
            return $this->notFound('Menu');
        }
        $this->db()->prepare('DELETE FROM menus WHERE location = ?')->execute([$location]);
        return ['message' => 'Menu deleted'];
    }

    private function findByLocation(string $location): ?array
    {
        $stmt = $this->db()->prepare('SELECT id, location, items FROM menus WHERE location = ?');
        $stmt->execute([$location]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['items'] = $this->sanitizeItems(json_decode($row['items'] ?: '[]', true) ?: []);
        return $row;
    }

    private function sanitizeItems(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $clean = [
                'label' => trim((string) ($item['label'] ?? '')),
                'url' => trim((string) ($item['url'] ?? '')),
            ];
            if (isset($item['description'])) {
                $clean['description'] = trim((string) $item['description']);
            }
            if (isset($item['icon'])) {
                $clean['icon'] = trim((string) $item['icon']);
            }
            $typography = Typography::sanitize($item['typography'] ?? null);
            if ($typography !== []) {
                $clean['typography'] = $typography;
            }
            if (is_array($item['children'] ?? null)) {
                $clean['children'] = $this->sanitizeItems($item['children']);
            }
            $out[] = $clean;
        }
        return $out;
    }
}
