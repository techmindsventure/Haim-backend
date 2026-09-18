<?php

declare(strict_types=1);

namespace App\Support;

use App\Database\Connection;
use PDO;

final class SitemapSettings
{
    public const KEY = 'sitemap';

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'include_products' => true,
            'include_posts' => true,
            'include_artists' => true,
            'include_categories' => false,
            'pages' => [
                self::page('home', 'Homepage', '/', true, 'high'),
                self::page('catalog', 'Shop / Catalog', '/catalog', true, 'high'),
                self::page('about', 'About the Gallery', '/about-the-gallery', true, 'high'),
                self::page('designers', 'Designers & Artists', '/designers', true, 'high'),
                self::page('blog', 'Our Blog', '/our-blog', true, 'normal'),
                self::page('contact', 'Contact Us', '/contact-us', true, 'normal'),
                self::page('events', 'Events', '/events', true, 'normal'),
                self::page('press', 'Press', '/press', true, 'normal'),
                self::page('press-2', 'Press (archive)', '/press-2', false, 'low'),
                self::page('privacy', 'Privacy Policy', '/privacy-policy', true, 'low'),
                self::page('terms', 'Terms & Conditions', '/terms-and-conditions', true, 'low'),
                self::page('search', 'Search', '/search', false, 'low'),
            ],
            'custom' => [],
        ];
    }

    /** @return array{id: string, label: string, path: string, enabled: bool, importance: string} */
    private static function page(string $id, string $label, string $path, bool $enabled, string $importance): array
    {
        return compact('id', 'label', 'path', 'enabled', 'importance');
    }

    public static function ensureTable(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS site_settings (
                setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
                setting_value LONGTEXT NOT NULL,
                updated_at VARCHAR(64) NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    /** @return array<string, mixed> */
    public static function get(): array
    {
        $pdo = Connection::get();
        self::ensureTable($pdo);
        $stmt = $pdo->prepare('SELECT setting_value FROM site_settings WHERE setting_key = ? LIMIT 1');
        $stmt->execute([self::KEY]);
        $row = $stmt->fetch();
        if (!$row) {
            return self::defaults();
        }
        $decoded = json_decode((string) $row['setting_value'], true);
        if (!is_array($decoded)) {
            return self::defaults();
        }
        return self::mergeWithDefaults($decoded);
    }

    /** @param array<string, mixed> $input */
    public static function save(array $input): array
    {
        $clean = self::sanitize($input);
        $pdo = Connection::get();
        self::ensureTable($pdo);
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $now = date('c');
        $pdo->prepare(
            'INSERT INTO site_settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at)'
        )->execute([self::KEY, $json, $now]);
        return $clean;
    }

    /**
     * Resolved URL entries for /sitemap.xml
     * @return list<array{url: string, lastModified: string, changeFrequency: string, priority: float, label: string, group: string}>
     */
    public static function resolveEntries(string $baseUrl): array
    {
        $config = self::get();
        $base = rtrim($baseUrl, '/');
        $entries = [];
        $seen = [];

        $add = static function (string $path, string $label, string $group, string $importance, ?string $lastModified = null) use (&$entries, &$seen, $base): void {
            $path = self::normalizePath($path);
            if ($path === null || isset($seen[$path])) {
                return;
            }
            $seen[$path] = true;
            $entries[] = [
                'url' => $path === '/' ? $base . '/' : $base . $path,
                'path' => $path,
                'label' => $label,
                'group' => $group,
                'lastModified' => $lastModified ?: date('c'),
                'changeFrequency' => self::frequencyFor($group),
                'priority' => self::priorityFor($importance, $group, $path),
            ];
        };

        foreach (($config['pages'] ?? []) as $page) {
            if (!($page['enabled'] ?? false)) {
                continue;
            }
            $add(
                (string) ($page['path'] ?? ''),
                (string) ($page['label'] ?? $page['path'] ?? 'Page'),
                'main',
                (string) ($page['importance'] ?? 'normal')
            );
        }

        foreach (($config['custom'] ?? []) as $custom) {
            if (!($custom['enabled'] ?? false)) {
                continue;
            }
            $add(
                (string) ($custom['path'] ?? ''),
                (string) ($custom['label'] ?? $custom['path'] ?? 'Custom'),
                'custom',
                (string) ($custom['importance'] ?? 'normal')
            );
        }

        $pdo = Connection::get();

        if (!empty($config['include_products'])) {
            $rows = $pdo->query('SELECT title, slug, published_at, updated_at FROM products ORDER BY menu_order ASC, id DESC')->fetchAll();
            foreach ($rows as $row) {
                $slug = trim((string) ($row['slug'] ?? ''));
                if ($slug === '') {
                    continue;
                }
                $add(
                    '/product/' . $slug,
                    (string) ($row['title'] ?? $slug),
                    'products',
                    'normal',
                    (string) ($row['updated_at'] ?? $row['published_at'] ?? date('c'))
                );
            }
        }

        if (!empty($config['include_posts'])) {
            $rows = $pdo->query('SELECT title, slug, published_at, updated_at FROM posts ORDER BY published_at DESC, id DESC')->fetchAll();
            foreach ($rows as $row) {
                $slug = trim((string) ($row['slug'] ?? ''));
                if ($slug === '') {
                    continue;
                }
                $add(
                    '/' . $slug,
                    (string) ($row['title'] ?? $slug),
                    'posts',
                    'normal',
                    (string) ($row['updated_at'] ?? $row['published_at'] ?? date('c'))
                );
            }
        }

        if (!empty($config['include_artists'])) {
            $rows = $pdo->query('SELECT name, slug, updated_at FROM artists ORDER BY name ASC')->fetchAll();
            foreach ($rows as $row) {
                $slug = trim((string) ($row['slug'] ?? ''));
                if ($slug === '') {
                    continue;
                }
                $add(
                    '/artist/' . $slug,
                    (string) ($row['name'] ?? $slug),
                    'artists',
                    'low',
                    (string) ($row['updated_at'] ?? date('c'))
                );
            }
        }

        if (!empty($config['include_categories'])) {
            $service = new \App\Services\CategoryService($pdo);
            $rows = $pdo->query('SELECT * FROM categories ORDER BY sort_order ASC, name ASC')->fetchAll();
            foreach ($rows as $row) {
                $pathSlug = $service->pathForCategory($row);
                if ($pathSlug === '') {
                    continue;
                }
                $add(
                    '/product-category/' . ltrim($pathSlug, '/'),
                    (string) ($row['name'] ?? $pathSlug),
                    'categories',
                    'low',
                    (string) ($row['updated_at'] ?? date('c'))
                );
            }
        }

        return $entries;
    }

    /** @param array<string, mixed> $input */
    private static function sanitize(array $input): array
    {
        $defaults = self::defaults();
        $out = [
            'include_products' => !empty($input['include_products']),
            'include_posts' => !empty($input['include_posts']),
            'include_artists' => !empty($input['include_artists']),
            'include_categories' => !empty($input['include_categories']),
            'pages' => [],
            'custom' => [],
        ];

        $defaultPagesById = [];
        foreach ($defaults['pages'] as $page) {
            $defaultPagesById[$page['id']] = $page;
        }

        $pagesIn = is_array($input['pages'] ?? null) ? $input['pages'] : [];
        $byId = [];
        foreach ($pagesIn as $page) {
            if (!is_array($page)) {
                continue;
            }
            $id = preg_replace('/[^a-z0-9_-]/i', '', (string) ($page['id'] ?? '')) ?: '';
            if ($id === '' || !isset($defaultPagesById[$id])) {
                continue;
            }
            $base = $defaultPagesById[$id];
            $byId[$id] = [
                'id' => $id,
                'label' => $base['label'],
                'path' => $base['path'],
                'enabled' => !empty($page['enabled']),
                'importance' => self::sanitizeImportance($page['importance'] ?? $base['importance']),
            ];
        }
        foreach ($defaults['pages'] as $page) {
            $out['pages'][] = $byId[$page['id']] ?? $page;
        }

        $customIn = is_array($input['custom'] ?? null) ? $input['custom'] : [];
        foreach ($customIn as $item) {
            if (!is_array($item)) {
                continue;
            }
            $path = self::normalizePath((string) ($item['path'] ?? ''));
            if ($path === null || $path === '/') {
                continue;
            }
            $label = trim((string) ($item['label'] ?? ''));
            if ($label === '') {
                $label = $path;
            }
            $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($item['id'] ?? '')) ?: ('c' . substr(md5($path), 0, 10));
            $out['custom'][] = [
                'id' => $id,
                'label' => mb_substr($label, 0, 120),
                'path' => $path,
                'enabled' => array_key_exists('enabled', $item) ? !empty($item['enabled']) : true,
                'importance' => self::sanitizeImportance($item['importance'] ?? 'normal'),
            ];
        }

        return $out;
    }

    /** @param array<string, mixed> $stored */
    private static function mergeWithDefaults(array $stored): array
    {
        $defaults = self::defaults();
        $merged = self::sanitize(array_merge($defaults, $stored));
        // Preserve custom from stored after sanitize already ran via pages merge —
        // re-apply custom from stored input through sanitize again with pages from merge.
        if (isset($stored['custom']) && is_array($stored['custom'])) {
            $merged = self::sanitize([
                ...$merged,
                'custom' => $stored['custom'],
            ]);
        }
        return $merged;
    }

    private static function sanitizeImportance(mixed $value): string
    {
        $v = strtolower(trim((string) $value));
        return in_array($v, ['high', 'normal', 'low'], true) ? $v : 'normal';
    }

    private static function normalizePath(string $path): ?string
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $path)) {
            $parts = parse_url($path);
            $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        }
        if ($path === '') {
            $path = '/';
        }
        if ($path[0] !== '/') {
            $path = '/' . $path;
        }
        // Disallow admin / api
        if (preg_match('#^/(admin|backend-api|api)(/|$)#i', $path)) {
            return null;
        }
        if (strlen($path) > 500) {
            return null;
        }
        return $path === '/' ? '/' : rtrim($path, '/');
    }

    private static function priorityFor(string $importance, string $group, string $path = ''): float
    {
        if ($path === '/') {
            return 1.0;
        }
        if ($group === 'products') {
            return 0.6;
        }
        if ($group === 'posts') {
            return 0.5;
        }
        if ($group === 'artists' || $group === 'categories') {
            return 0.4;
        }
        return match ($importance) {
            'high' => 0.9,
            'low' => 0.3,
            default => 0.7,
        };
    }

    private static function frequencyFor(string $group): string
    {
        return match ($group) {
            'products', 'posts', 'artists', 'categories' => 'monthly',
            default => 'weekly',
        };
    }
}
