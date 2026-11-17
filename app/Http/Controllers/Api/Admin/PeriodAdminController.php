<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Support\Slugger;

final class PeriodAdminController extends AdminController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $stmt = $this->db()->query(
            "SELECT term_slug AS slug, term_name AS name, COUNT(DISTINCT product_id) AS product_count
             FROM product_attributes
             WHERE taxonomy = 'time-period'
               AND term_slug <> ''
               AND term_name <> ''
             GROUP BY term_slug, term_name
             ORDER BY term_name"
        );
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['product_count'] = (int) $row['product_count'];
        }
        unset($row);

        return $this->ok($rows);
    }

    public function store(array $params, array $query, array $body = []): array
    {
        $errors = $this->required($body, ['name']);
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }

        $name = trim((string) $body['name']);
        $slug = trim((string) ($body['slug'] ?? ''));
        if ($slug === '') {
            $slug = Slugger::slugify($name);
        }

        return $this->created([
            'slug' => $slug,
            'name' => $name,
            'product_count' => 0,
        ]);
    }
}
