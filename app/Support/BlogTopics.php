<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Canonical WordPress blog category (topic) slugs.
 * Admin free-text names must map here so /category/{slug} keeps working.
 */
final class BlogTopics
{
    /** @var array<string, array{name: string, slug: string}> keyed by slug */
    private const TOPICS = [
        'decorative-arts' => ['name' => 'Applied & Decorative Arts', 'slug' => 'decorative-arts'],
        'artdeco' => ['name' => 'Art Deco', 'slug' => 'artdeco'],
        'furniture' => ['name' => 'Furniture', 'slug' => 'furniture'],
        'glass' => ['name' => 'Glass', 'slug' => 'glass'],
        'jewelry' => ['name' => 'Jewelry', 'slug' => 'jewelry'],
        'paintings' => ['name' => 'Paintings', 'slug' => 'paintings'],
        'sculpture' => ['name' => 'Sculpture', 'slug' => 'sculpture'],
        'silver-and-metalwork' => ['name' => 'Silver and metalwork', 'slug' => 'silver-and-metalwork'],
        'ephemera' => ['name' => 'Works on Paper', 'slug' => 'ephemera'],
    ];

    /** Alternate names / broken auto-slugs → canonical slug */
    private const ALIASES = [
        'applied & decorative arts' => 'decorative-arts',
        'applied and decorative arts' => 'decorative-arts',
        'applied-decorative-arts' => 'decorative-arts',
        'applied-amp-decorative-arts' => 'decorative-arts',
        'art deco' => 'artdeco',
        'art-deco' => 'artdeco',
        'works on paper' => 'ephemera',
        'works-on-paper' => 'ephemera',
        'silver and metalwork' => 'silver-and-metalwork',
        'silver-and-metalwork' => 'silver-and-metalwork',
    ];

    public static function normalizeKey(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = strtolower(trim(preg_replace('/\s+/', ' ', $value) ?? ''));
        return $value;
    }

    /**
     * Resolve a free-text topic name (or slug) to canonical {name, slug}.
     * Unknown topics fall back to slugify(name).
     *
     * @return array{name: string, slug: string}
     */
    public static function resolve(string $raw, ?string $preserveSlug = null): array
    {
        $name = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($name === '') {
            return ['name' => '', 'slug' => 'item'];
        }

        $key = self::normalizeKey($name);
        $slugKey = self::normalizeKey(str_replace('-', ' ', $name));

        $canonical = self::ALIASES[$key]
            ?? self::ALIASES[$slugKey]
            ?? (isset(self::TOPICS[$key]) ? $key : null)
            ?? (isset(self::TOPICS[Slugger::slugify($name)]) ? Slugger::slugify($name) : null);

        if ($canonical !== null && isset(self::TOPICS[$canonical])) {
            return self::TOPICS[$canonical];
        }

        if ($preserveSlug !== null && $preserveSlug !== '') {
            return ['name' => $name, 'slug' => $preserveSlug];
        }

        return ['name' => $name, 'slug' => Slugger::slugify($name)];
    }

    /**
     * Slugs that should match when filtering posts by a category URL slug.
     *
     * @return list<string>
     */
    public static function filterSlugs(string $slug): array
    {
        $slug = trim($slug);
        if ($slug === '') {
            return [];
        }

        $resolved = self::resolve($slug);
        $canonical = $resolved['slug'];
        $out = [$slug, $canonical];

        foreach (self::ALIASES as $alias => $target) {
            if ($target === $canonical || $alias === self::normalizeKey($slug)) {
                $out[] = $target;
                $out[] = Slugger::slugify($alias);
                if (str_contains($alias, ' ')) {
                    $out[] = str_replace(' ', '-', $alias);
                }
            }
        }

        return array_values(array_unique(array_filter($out)));
    }
}
