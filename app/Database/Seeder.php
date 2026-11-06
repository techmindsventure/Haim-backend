<?php

declare(strict_types=1);

namespace App\Database;

use App\Services\NotificationService;
use PDO;

final class Seeder
{
    public static function migrate(string $schemaPath): void
    {
        $pdo = Connection::get();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $sql = (string) file_get_contents($schemaPath);
        foreach (preg_split('/;\s*(?=\n|$)/', $sql) as $statement) {
            $statement = trim($statement);
            $statement = preg_replace('/^--.*$/m', '', $statement) ?? $statement;
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }
            $pdo->exec($statement);
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    public static function ensureSchemaPatches(): void
    {
        $pdo = Connection::get();
        $columns = $pdo->query("SHOW COLUMNS FROM categories LIKE 'image'")->fetch();
        if (!$columns) {
            $pdo->exec('ALTER TABLE categories ADD COLUMN image TEXT NULL AFTER description');
        }

        foreach (['categories', 'artists', 'products', 'posts', 'pages', 'product_attributes'] as $table) {
            $column = $pdo->query("SHOW COLUMNS FROM {$table} LIKE 'typography'")->fetch();
            if (!$column) {
                $pdo->exec("ALTER TABLE {$table} ADD COLUMN typography LONGTEXT NULL");
            }
        }

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS notifications (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                type VARCHAR(64) NOT NULL,
                title VARCHAR(191) NOT NULL,
                body TEXT NULL,
                link VARCHAR(500) NULL,
                related_type VARCHAR(64) NULL,
                related_id BIGINT UNSIGNED NULL,
                read_at VARCHAR(64) NULL DEFAULT NULL,
                created_at VARCHAR(64) NULL DEFAULT NULL,
                KEY notifications_read_at_index (read_at),
                KEY notifications_created_at_index (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        self::backfillSubmissionNotifications($pdo);
        self::ensureAboutPageBlocks($pdo);
        self::ensureLegalPages($pdo);
    }

    private static function ensureLegalPages(PDO $pdo): void
    {
        $seedFile = BPATH('database/seed-data/legal_pages.json');
        if (!is_file($seedFile)) {
            return;
        }

        $pages = json_decode((string) file_get_contents($seedFile), true);
        if (!is_array($pages)) {
            return;
        }

        $exists = $pdo->prepare('SELECT id FROM pages WHERE slug = ? LIMIT 1');
        $insert = $pdo->prepare(
            'INSERT INTO pages
                (title, slug, content, template, seo_title, seo_description, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $now = gmdate('c');

        foreach ($pages as $page) {
            if (!is_array($page) || empty($page['title']) || empty($page['slug'])) {
                continue;
            }
            $exists->execute([(string) $page['slug']]);
            if ($exists->fetch()) {
                continue; // Never overwrite content edited in the CMS.
            }
            $insert->execute([
                (string) $page['title'],
                (string) $page['slug'],
                (string) ($page['content'] ?? ''),
                'legal',
                $page['seo_title'] ?? null,
                $page['seo_description'] ?? null,
                $now,
                $now,
            ]);
        }
    }

    private static function ensureAboutPageBlocks(PDO $pdo): void
    {
        $seedFile = BPATH('database/seed-data/about_blocks.json');
        if (!is_file($seedFile)) {
            return;
        }
        $seed = json_decode((string) file_get_contents($seedFile), true);
        if (!is_array($seed) || empty($seed['about']) || !is_array($seed['about'])) {
            return;
        }

        $stmt = $pdo->prepare('SELECT id, blocks FROM pages WHERE slug = ? LIMIT 1');
        $stmt->execute(['about-the-gallery']);
        $row = $stmt->fetch();
        if (!$row) {
            return;
        }

        $existing = $row['blocks'] ? json_decode((string) $row['blocks'], true) : null;
        $about = is_array($existing['about'] ?? null) ? $existing['about'] : [];
        $needsWrite = !is_array($existing) || empty($existing['about']);

        foreach ($seed['about'] as $key => $path) {
            $current = is_string($about[$key] ?? null) ? $about[$key] : '';
            if ($current === '' || str_starts_with($current, '/media/')) {
                $about[$key] = $path;
                $needsWrite = true;
            }
        }

        if (!$needsWrite) {
            return;
        }

        $blocks = is_array($existing) ? $existing : [];
        $blocks['about'] = $about;
        $pdo->prepare('UPDATE pages SET blocks = ?, updated_at = ? WHERE id = ?')->execute([
            json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            gmdate('c'),
            (int) $row['id'],
        ]);
    }

    private static function backfillSubmissionNotifications(PDO $pdo): void
    {
        $count = (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
        if ($count > 0) {
            return;
        }

        $rows = $pdo->query(
            'SELECT id, type, payload, created_at FROM form_submissions ORDER BY id DESC LIMIT 50'
        )->fetchAll();
        if (!$rows) {
            return;
        }

        $service = new NotificationService($pdo);
        // Insert oldest first so newest ends up with higher ids at the top of DESC lists.
        foreach (array_reverse($rows) as $row) {
            $payload = json_decode((string) ($row['payload'] ?? '{}'), true) ?: [];
            $id = $service->createFromSubmission((int) $row['id'], (string) $row['type'], $payload);
            if (!empty($row['created_at'])) {
                $pdo->prepare('UPDATE notifications SET created_at = ? WHERE id = ?')
                    ->execute([(string) $row['created_at'], $id]);
            }
        }
    }

    public static function isEmpty(): bool
    {
        $count = (int) Connection::get()->query('SELECT COUNT(*) FROM users')->fetchColumn();
        return $count === 0;
    }

    public static function seed(string $seedDir): void
    {
        $pdo = Connection::get();

        // Categories
        $categories = json_decode(file_get_contents("$seedDir/categories.json"), true);
        $catSlugToId = [];
        foreach ($categories as $cat) {
            $stmt = $pdo->prepare('INSERT INTO categories (wp_id, name, slug, description, sort_order) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([
                $cat['wp_id'],
                $cat['name'],
                $cat['slug'],
                $cat['description'] ?? '',
                $cat['sort_order'] ?? 0,
            ]);
            $catSlugToId[$cat['slug']] = (int) $pdo->lastInsertId();
        }
        foreach ($categories as $cat) {
            if (!empty($cat['parent_wp_id'])) {
                $parent = array_values(array_filter($categories, fn ($c) => $c['wp_id'] === $cat['parent_wp_id']));
                if ($parent) {
                    $parentId = $catSlugToId[$parent[0]['slug']] ?? null;
                    if ($parentId) {
                        $pdo->prepare('UPDATE categories SET parent_id = ? WHERE slug = ?')->execute([$parentId, $cat['slug']]);
                    }
                }
            }
        }

        // Artists
        $artists = json_decode(file_get_contents("$seedDir/artists.json"), true);
        $artistSlugToId = [];
        foreach ($artists as $artist) {
            $stmt = $pdo->prepare('INSERT INTO artists (wp_id, name, slug, description) VALUES (?, ?, ?, ?)');
            $stmt->execute([$artist['wp_id'], $artist['name'], $artist['slug'], $artist['description'] ?? '']);
            $artistSlugToId[$artist['slug']] = (int) $pdo->lastInsertId();
        }

        // Products
        $products = json_decode(file_get_contents("$seedDir/products.json"), true);
        foreach ($products as $product) {
            $stmt = $pdo->prepare(
                'INSERT INTO products (wp_id, title, slug, description, excerpt, price_range, status, featured_image, menu_order, published_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $featured = self::normalizeMediaUrl($product['featured_image'] ?? null);
            $stmt->execute([
                $product['wp_id'],
                $product['title'],
                $product['slug'],
                $product['description'] ?? '',
                $product['excerpt'] ?? '',
                $product['price_range'] ?? '',
                $product['status'] ?? 'available',
                $featured,
                $product['menu_order'] ?? 0,
                $product['published_at'] ?? null,
            ]);
            $productId = (int) $pdo->lastInsertId();

            foreach ($product['gallery'] ?? [] as $i => $img) {
                $path = self::normalizeMediaUrl($img);
                if ($path) {
                    $pdo->prepare('INSERT INTO product_images (product_id, path, sort_order) VALUES (?, ?, ?)')
                        ->execute([$productId, $path, $i]);
                }
            }

            foreach ($product['categories'] ?? [] as $slug) {
                if (isset($catSlugToId[$slug])) {
                    $pdo->prepare('INSERT IGNORE INTO product_category (product_id, category_id) VALUES (?, ?)')
                        ->execute([$productId, $catSlugToId[$slug]]);
                }
            }

            foreach ($product['artists'] ?? [] as $slug) {
                if (isset($artistSlugToId[$slug])) {
                    $pdo->prepare('INSERT IGNORE INTO product_artist (product_id, artist_id) VALUES (?, ?)')
                        ->execute([$productId, $artistSlugToId[$slug]]);
                }
            }
        }

        // Product attributes (e.g. time-period)
        $attrPath = "$seedDir/product_attributes.json";
        if (is_file($attrPath)) {
            $wpIdToProductId = [];
            foreach ($pdo->query('SELECT id, wp_id FROM products') as $row) {
                $wpIdToProductId[(int) $row['wp_id']] = (int) $row['id'];
            }
            $attributes = json_decode(file_get_contents($attrPath), true) ?: [];
            $stmt = $pdo->prepare(
                'INSERT IGNORE INTO product_attributes (product_id, taxonomy, term_slug, term_name) VALUES (?, ?, ?, ?)'
            );
            foreach ($attributes as $attr) {
                $productId = $wpIdToProductId[(int) ($attr['product_wp_id'] ?? 0)] ?? null;
                if (!$productId) {
                    continue;
                }
                $stmt->execute([
                    $productId,
                    $attr['taxonomy'] ?? 'time-period',
                    $attr['term_slug'] ?? '',
                    $attr['term_name'] ?? '',
                ]);
            }
        }

        // Pages
        $pages = json_decode(file_get_contents("$seedDir/pages.json"), true);
        foreach ($pages as $page) {
            $content = str_replace('\\"', '"', (string) ($page['content'] ?? ''));
            $pdo->prepare('INSERT INTO pages (wp_id, title, slug, content, template) VALUES (?, ?, ?, ?, ?)')
                ->execute([$page['wp_id'], $page['title'], $page['slug'], $content, $page['template'] ?? 'default']);
        }

        // Homepage as page
        $homepage = json_decode(file_get_contents("$seedDir/homepage.json"), true);

        if ($homepage) {
            $blocks = json_decode(file_get_contents("$seedDir/homepage_blocks.json"), true);
            $pdo->prepare('REPLACE INTO pages (wp_id, title, slug, content, template, blocks) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([
                    $homepage['wp_id'],
                    $homepage['title'],
                    'home',
                    $homepage['content'] ?? '',
                    'homepage',
                    json_encode($blocks),
                ]);
        } else {
            $blocks = json_decode(file_get_contents("$seedDir/homepage_blocks.json"), true);
            $pdo->prepare('REPLACE INTO pages (wp_id, title, slug, content, template, blocks) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([6224, 'Welcome to Primavera Gallery', 'home', '', 'homepage', json_encode($blocks)]);
        }
        self::ensureLegalPages($pdo);

        // Blog posts
        self::seedBlogPosts($seedDir);

        // Menus
        $menus = json_decode(file_get_contents("$seedDir/menus.json"), true);
        foreach ($menus as $location => $items) {
            if (!is_array($items)) {
                continue;
            }
            $pdo->prepare('REPLACE INTO menus (location, items) VALUES (?, ?)')
                ->execute([$location, json_encode($items)]);
        }

        // Redirects
        $redirects = json_decode(file_get_contents("$seedDir/redirects.json"), true);
        foreach ($redirects as [$source, $target, $code]) {
            $pdo->prepare('INSERT INTO redirects (source_path, target_path, status_code) VALUES (?, ?, ?)')
                ->execute([$source, $target, $code]);
        }

        self::ensureAdminUser($pdo);
    }

    /** Create the default admin account if missing. */
    public static function ensureAdminUser(?PDO $pdo = null): void
    {
        $pdo ??= Connection::get();
        $exists = $pdo->query("SELECT 1 FROM users WHERE email = 'admin@example.com' LIMIT 1")->fetchColumn();
        if ($exists) {
            return;
        }

        $pdo->prepare(
            'INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)'
        )->execute([
            'Admin',
            'admin@example.com',
            password_hash('Abcd1234', PASSWORD_DEFAULT),
            'admin',
        ]);
    }

    /**
     * Replace posts table contents with seed-data/blog_posts.json
     * (gallery posts extracted from primaveragallery_db.sql).
     */
    public static function syncBlogPosts(string $seedDir): int
    {
        $pdo = Connection::get();
        $pdo->exec('DELETE FROM posts');
        return self::seedBlogPosts($seedDir);
    }

    /**
     * Update only categories + tags from seed (by slug). Never touches content.
     *
     * @return array{updated: int, skipped: int, missing: int}
     */
    public static function backfillBlogTerms(string $seedDir): array
    {
        $pdo = Connection::get();
        $path = "$seedDir/blog_posts.json";
        $posts = json_decode((string) file_get_contents($path), true);
        if (!is_array($posts)) {
            throw new \RuntimeException("Invalid blog posts seed: {$path}");
        }

        $select = $pdo->prepare('SELECT id, categories, tags FROM posts WHERE slug = ? LIMIT 1');
        $update = $pdo->prepare('UPDATE posts SET categories = ?, tags = ? WHERE slug = ?');

        $updated = 0;
        $skipped = 0;
        $missing = 0;

        foreach ($posts as $post) {
            if (!is_array($post) || empty($post['slug'])) {
                continue;
            }
            $slug = (string) $post['slug'];
            $select->execute([$slug]);
            $row = $select->fetch();
            if (!$row) {
                $missing++;
                continue;
            }

            $categories = json_encode($post['categories'] ?? [], JSON_UNESCAPED_UNICODE);
            $tags = json_encode($post['tags'] ?? [], JSON_UNESCAPED_UNICODE);

            $sameCategories = self::jsonListsEqual($row['categories'] ?? null, $categories);
            $sameTags = self::jsonListsEqual($row['tags'] ?? null, $tags);
            if ($sameCategories && $sameTags) {
                $skipped++;
                continue;
            }

            $update->execute([$categories, $tags, $slug]);
            $updated++;
        }

        return compact('updated', 'skipped', 'missing');
    }

    private static function jsonListsEqual(mixed $existing, string $incomingJson): bool
    {
        $a = is_string($existing) ? json_decode($existing, true) : $existing;
        $b = json_decode($incomingJson, true);
        if (!is_array($a)) {
            $a = [];
        }
        if (!is_array($b)) {
            $b = [];
        }
        return json_encode($a, JSON_UNESCAPED_UNICODE) === json_encode($b, JSON_UNESCAPED_UNICODE);
    }

    private static function seedBlogPosts(string $seedDir): int
    {
        $pdo = Connection::get();
        $path = "$seedDir/blog_posts.json";
        $posts = json_decode((string) file_get_contents($path), true);
        if (!is_array($posts)) {
            throw new \RuntimeException("Invalid blog posts seed: {$path}");
        }

        $insert = $pdo->prepare(
            'INSERT INTO posts (wp_id, title, slug, content, excerpt, featured_image, categories, tags, published_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $count = 0;
        foreach ($posts as $post) {
            if (!is_array($post) || empty($post['slug'])) {
                continue;
            }
            $insert->execute([
                $post['wp_id'] ?? null,
                $post['title'] ?? '',
                $post['slug'],
                $post['content'] ?? '',
                $post['excerpt'] ?? '',
                self::normalizeMediaUrl($post['featured_image'] ?? null),
                json_encode($post['categories'] ?? [], JSON_UNESCAPED_UNICODE),
                json_encode($post['tags'] ?? [], JSON_UNESCAPED_UNICODE),
                $post['published_at'] ?? null,
            ]);
            $count++;
        }

        return $count;
    }

    private static function normalizeMediaUrl(?string $url): ?string
    {
        if (!$url) {
            return null;
        }
        if (preg_match('#/wp-content/uploads/(.+)$#', $url, $m)) {
            return '/storage/uploads/' . $m[1];
        }
        if (str_starts_with($url, '/media/uploads/')) {
            return '/storage/uploads/' . substr($url, strlen('/media/uploads/'));
        }
        return $url;
    }
}
