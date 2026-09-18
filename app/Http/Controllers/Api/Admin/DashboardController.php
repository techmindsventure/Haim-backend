<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

final class DashboardController extends AdminController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $db = $this->db();
        $count = static fn (string $sql): int => (int) $db->query($sql)->fetchColumn();

        $recent = $db->query(
            'SELECT id, type, product_id, payload, created_at
             FROM form_submissions
             ORDER BY id DESC
             LIMIT 8'
        )->fetchAll();
        foreach ($recent as &$row) {
            $row['id'] = (int) $row['id'];
            $row['product_id'] = $row['product_id'] !== null ? (int) $row['product_id'] : null;
            $row['payload'] = json_decode($row['payload'] ?: '{}', true) ?: [];
        }
        unset($row);

        return $this->ok([
            'counts' => [
                'products' => $count('SELECT COUNT(*) FROM products'),
                'categories' => $count('SELECT COUNT(*) FROM categories'),
                'artists' => $count('SELECT COUNT(*) FROM artists'),
                'posts' => $count('SELECT COUNT(*) FROM posts'),
                'pages' => $count('SELECT COUNT(*) FROM pages'),
                'menus' => $count('SELECT COUNT(*) FROM menus'),
                'redirects' => $count('SELECT COUNT(*) FROM redirects'),
                'submissions' => $count('SELECT COUNT(*) FROM form_submissions'),
            ],
            'recent_submissions' => $recent,
        ]);
    }
}
