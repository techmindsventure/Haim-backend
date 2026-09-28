<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

final class PageController extends BaseController
{
    public function show(array $params, array $query): array
    {
        $slug = $params['slug'] === 'home' ? 'home' : $params['slug'];
        $stmt = $this->db()->prepare('SELECT * FROM pages WHERE slug = ?');
        $stmt->execute([$slug]);
        $page = $stmt->fetch();
        if (!$page) {
            http_response_code(404);
            return ['message' => 'Page not found'];
        }
        $page['content'] = \App\Support\MediaUrl::rewriteHtml($this->normalizeHtml($page['content'] ?? null));
        $blocks = $page['blocks'] ? json_decode($page['blocks'], true) : null;
        $page['blocks'] = is_array($blocks) ? \App\Support\MediaUrl::rewriteDeep($blocks) : null;
        $page['blocks'] = $page['blocks'] ? \App\Support\MediaUrl::absolutizeDeep($page['blocks']) : null;
        $page['typography'] = \App\Support\Typography::forApi($page['typography'] ?? null);
        return ['data' => $page];
    }
}
