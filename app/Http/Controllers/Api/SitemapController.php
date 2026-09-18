<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Support\SitemapSettings;

final class SitemapController extends BaseController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $base = rtrim((string) (getenv('APP_URL') ?: getenv('SITE_URL') ?: 'https://primaveragallery.com'), '/');
        // Prefer FRONTEND URL for sitemap locs if set
        $frontend = getenv('FRONTEND_URL') ?: getenv('NEXT_PUBLIC_SITE_URL');
        if (is_string($frontend) && $frontend !== '') {
            $base = rtrim($frontend, '/');
        }

        return [
            'data' => [
                'settings' => SitemapSettings::get(),
                'entries' => SitemapSettings::resolveEntries($base),
            ],
        ];
    }
}
