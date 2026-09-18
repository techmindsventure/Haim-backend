<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Support\SitemapSettings;

final class SitemapAdminController extends AdminController
{
    public function show(array $params, array $query, array $body = []): array
    {
        $base = $this->frontendBase();
        return $this->ok([
            'settings' => SitemapSettings::get(),
            'entries' => SitemapSettings::resolveEntries($base),
            'sitemap_url' => $base . '/sitemap.xml',
        ]);
    }

    public function update(array $params, array $query, array $body = []): array
    {
        $saved = SitemapSettings::save($body);
        $base = $this->frontendBase();
        return $this->ok([
            'settings' => $saved,
            'entries' => SitemapSettings::resolveEntries($base),
            'sitemap_url' => $base . '/sitemap.xml',
        ]);
    }

    private function frontendBase(): string
    {
        $frontend = getenv('FRONTEND_URL') ?: getenv('NEXT_PUBLIC_SITE_URL');
        if (is_string($frontend) && $frontend !== '') {
            return rtrim($frontend, '/');
        }
        return rtrim((string) (getenv('APP_URL') ?: 'https://primaveragallery.com'), '/');
    }
}
