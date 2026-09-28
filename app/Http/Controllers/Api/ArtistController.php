<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

final class ArtistController extends BaseController
{
    public function index(array $params, array $query): array
    {
        $stmt = $this->db()->query(
            'SELECT a.id, a.name, a.slug, a.description, a.typography,
                    COUNT(pa.product_id) AS product_count
             FROM artists a
             LEFT JOIN product_artist pa ON pa.artist_id = a.id
             GROUP BY a.id
             ORDER BY a.name'
        );
        $artists = $stmt->fetchAll();
        foreach ($artists as &$artist) {
            $artist['description'] = \App\Support\MediaUrl::rewriteHtml($this->normalizeHtml($artist['description'] ?? null));
            $artist['product_count'] = (int) ($artist['product_count'] ?? 0);
            $artist['count'] = $artist['product_count'];
            $artist['typography'] = \App\Support\Typography::forApi($artist['typography'] ?? null);
        }
        unset($artist);

        $grouped = [];
        foreach ($artists as $artist) {
            $letter = strtoupper($artist['name'][0] ?? '#');
            if (!ctype_alpha($letter)) {
                $letter = '#';
            }
            $grouped[$letter][] = $artist;
        }
        ksort($grouped);

        return ['data' => $artists, 'grouped' => $grouped];
    }

    public function show(array $params, array $query): array
    {
        $stmt = $this->db()->prepare('SELECT * FROM artists WHERE slug = ?');
        $stmt->execute([$params['slug']]);
        $artist = $stmt->fetch();
        if (!$artist) {
            http_response_code(404);
            return ['message' => 'Artist not found'];
        }
        $artist['description'] = \App\Support\MediaUrl::rewriteHtml($this->normalizeHtml($artist['description'] ?? null));
        $artist['typography'] = \App\Support\Typography::forApi($artist['typography'] ?? null);

        $query['artist'] = $params['slug'];
        $products = (new ProductController())->index($params, $query);

        return [
            'data' => $artist,
            'products' => $products,
        ];
    }
}
