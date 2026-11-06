<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Support\BlogTopics;

final class PostController extends BaseController
{
    public function index(array $params, array $query): array
    {
        $idsParam = trim((string) ($query['ids'] ?? ''));
        if ($idsParam !== '') {
            return $this->indexByIds($idsParam);
        }

        $page = max(1, (int) ($query['page'] ?? 1));
        $perPage = min(24, max(1, (int) ($query['per_page'] ?? 12)));
        $offset = ($page - 1) * $perPage;

        $order = strtolower((string) ($query['order'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        $category = trim((string) ($query['category'] ?? ''));
        $tag = trim((string) ($query['tag'] ?? ''));

        $where = [];
        $bind = [];
        if ($category !== '') {
            $slugs = BlogTopics::filterSlugs($category);
            $parts = [];
            foreach ($slugs as $s) {
                $parts[] = 'JSON_SEARCH(categories, \'one\', ?, NULL, \'$[*].slug\') IS NOT NULL';
                $bind[] = $s;
            }
            $where[] = '(' . implode(' OR ', $parts) . ')';
        }
        if ($tag !== '') {
            $where[] = 'JSON_SEARCH(tags, \'one\', ?, NULL, \'$[*].slug\') IS NOT NULL';
            $bind[] = $tag;
        }
        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $countStmt = $this->db()->prepare("SELECT COUNT(*) FROM posts {$whereSql}");
        $countStmt->execute($bind);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->db()->prepare(
            "SELECT * FROM posts {$whereSql} ORDER BY published_at {$order} LIMIT ? OFFSET ?"
        );
        $stmt->execute([...$bind, $perPage, $offset]);
        $posts = array_map([$this, 'formatPost'], $stmt->fetchAll());

        return [
            'data' => $posts,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / max(1, $perPage))),
                'category' => $category !== '' ? $category : null,
                'tag' => $tag !== '' ? $tag : null,
            ],
        ];
    }

    /** Fetch posts by explicit IDs, preserving request order (homepage featured slots). */
    private function indexByIds(string $idsParam): array
    {
        $ids = [];
        $seen = [];
        foreach (preg_split('/\s*,\s*/', $idsParam) ?: [] as $raw) {
            $id = (int) $raw;
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $ids[] = $id;
            if (count($ids) >= 12) {
                break;
            }
        }

        if (!$ids) {
            return [
                'data' => [],
                'meta' => [
                    'current_page' => 1,
                    'per_page' => 0,
                    'total' => 0,
                    'last_page' => 1,
                    'ids' => [],
                ],
            ];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db()->prepare("SELECT * FROM posts WHERE id IN ({$placeholders})");
        $stmt->execute($ids);
        $byId = [];
        foreach ($stmt->fetchAll() as $row) {
            $byId[(int) $row['id']] = $this->formatPost($row);
        }

        $posts = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $posts[] = $byId[$id];
            }
        }

        return [
            'data' => $posts,
            'meta' => [
                'current_page' => 1,
                'per_page' => count($posts),
                'total' => count($posts),
                'last_page' => 1,
                'ids' => $ids,
            ],
        ];
    }

    public function show(array $params, array $query): array
    {
        $stmt = $this->db()->prepare('SELECT * FROM posts WHERE slug = ?');
        $stmt->execute([$params['slug']]);
        $post = $stmt->fetch();
        if (!$post) {
            http_response_code(404);
            return ['message' => 'Post not found'];
        }

        $formatted = $this->formatPost($post);

        return [
            'data' => $formatted,
            'related' => $this->relatedPosts($formatted, 2),
        ];
    }

    private function formatPost(array $post): array
    {
        $post['featured_image'] = \App\Support\MediaUrl::absolute($post['featured_image'] ?? null);
        $post['content'] = \App\Support\MediaUrl::rewriteHtml($this->wpautop($this->normalizeHtml($post['content'] ?? null)));
        $post['excerpt'] = \App\Support\MediaUrl::rewriteHtml($this->normalizeHtml($post['excerpt'] ?? null));
        $post['categories'] = $this->decodeList($post['categories'] ?? null);
        $post['tags'] = $this->decodeList($post['tags'] ?? null);
        $post['typography'] = \App\Support\Typography::forApi($post['typography'] ?? null);
        return $post;
    }

    /**
     * Mirror WordPress wpautop() for classic editor posts that store
     * double-newline paragraphs without <p> tags.
     */
    private function wpautop(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        // Already has block-level paragraph markup — leave alone.
        if (preg_match('/<\s*p[\s>]/i', $html)) {
            return $html;
        }

        $html = str_replace(["\r\n", "\r"], "\n", $html);
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        $blocks = preg_split("/\n\s*\n/", $html) ?: [];
        $out = [];

        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }

            if (preg_match('/^<(div|h[1-6]|ul|ol|li|blockquote|table|pre|figure|section|article|header|footer)[\s>]/i', $block)) {
                $out[] = $block;
                continue;
            }

            $block = preg_replace("/\n/", "<br />\n", $block) ?? $block;
            $out[] = '<p>' . $block . '</p>';
        }

        return implode("\n\n", $out);
    }

    /** @return list<array<string, mixed>> */
    private function relatedPosts(array $post, int $limit = 2): array
    {
        $slugs = [];
        foreach ($post['categories'] ?? [] as $cat) {
            if (!empty($cat['slug'])) {
                $slugs[] = (string) $cat['slug'];
            }
        }

        $stmt = $this->db()->prepare(
            'SELECT * FROM posts WHERE slug != ? ORDER BY published_at ASC'
        );
        $stmt->execute([(string) $post['slug']]);
        $candidates = $stmt->fetchAll();

        $related = [];
        foreach ($candidates as $candidate) {
            $cats = $this->decodeList($candidate['categories'] ?? null);
            $candidateSlugs = [];
            foreach ($cats as $c) {
                if (!empty($c['slug'])) {
                    $candidateSlugs[] = (string) $c['slug'];
                }
            }

            if ($slugs) {
                if (!array_intersect($slugs, $candidateSlugs)) {
                    continue;
                }
            }

            $related[] = $this->formatPostListItem($candidate);
            if (count($related) >= $limit) {
                break;
            }
        }

        return $related;
    }

    private function formatPostListItem(array $post): array
    {
        return [
            'id' => $post['id'] ?? null,
            'title' => $post['title'] ?? '',
            'slug' => $post['slug'] ?? '',
            'featured_image' => \App\Support\MediaUrl::absolute($post['featured_image'] ?? null),
            'published_at' => $post['published_at'] ?? null,
            'typography' => \App\Support\Typography::forApi($post['typography'] ?? null),
        ];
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
}
