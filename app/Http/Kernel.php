<?php

declare(strict_types=1);

namespace App\Http;

use App\Auth\AdminSession;
use App\Http\Controllers\Api\Admin\ArtistAdminController;
use App\Http\Controllers\Api\Admin\AuthController;
use App\Http\Controllers\Api\Admin\CategoryAdminController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\UploadController;
use App\Http\Controllers\Api\Admin\MenuAdminController;
use App\Http\Controllers\Api\Admin\NotificationAdminController;
use App\Http\Controllers\Api\Admin\PageAdminController;
use App\Http\Controllers\Api\Admin\PostAdminController;
use App\Http\Controllers\Api\Admin\PeriodAdminController;
use App\Http\Controllers\Api\Admin\ProductAdminController;
use App\Http\Controllers\Api\Admin\RedirectAdminController;
use App\Http\Controllers\Api\Admin\SubmissionAdminController;
use App\Http\Controllers\Api\ArtistController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\PageController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\RedirectController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\Admin\SitemapAdminController;
use App\Http\Controllers\Api\SitemapController;

final class Kernel
{
    private array $routes = [
        'GET /api/products' => [ProductController::class, 'index'],
        'GET /api/products/{slug}' => [ProductController::class, 'show'],
        'GET /api/categories' => [CategoryController::class, 'index'],
        'GET /api/categories/{slug}/products' => [CategoryController::class, 'products'],
        'GET /api/artists' => [ArtistController::class, 'index'],
        'GET /api/artists/{slug}' => [ArtistController::class, 'show'],
        'GET /api/posts' => [PostController::class, 'index'],
        'GET /api/posts/{slug}' => [PostController::class, 'show'],
        'GET /api/menus/{location}' => [MenuController::class, 'show'],
        'GET /api/pages/{slug}' => [PageController::class, 'show'],
        'GET /api/search' => [SearchController::class, 'index'],
        'GET /api/redirects' => [RedirectController::class, 'index'],
        'GET /api/sitemap' => [SitemapController::class, 'index'],
        'POST /api/contact' => [ContactController::class, 'contact'],
        'POST /api/product-inquiry' => [ContactController::class, 'productInquiry'],

        'POST /api/admin/login' => [AuthController::class, 'login'],
        'POST /api/admin/logout' => [AuthController::class, 'logout'],
        'GET /api/admin/me' => [AuthController::class, 'me'],
        'PUT /api/admin/profile' => [AuthController::class, 'updateProfile'],
        'PATCH /api/admin/profile' => [AuthController::class, 'updateProfile'],
        'GET /api/admin/dashboard' => [DashboardController::class, 'index'],

        'GET /api/admin/products' => [ProductAdminController::class, 'index'],
        'POST /api/admin/products' => [ProductAdminController::class, 'store'],
        'GET /api/admin/products/{id}' => [ProductAdminController::class, 'show'],
        'PUT /api/admin/products/{id}' => [ProductAdminController::class, 'update'],
        'PATCH /api/admin/products/{id}' => [ProductAdminController::class, 'update'],
        'DELETE /api/admin/products/{id}' => [ProductAdminController::class, 'destroy'],

        'GET /api/admin/categories' => [CategoryAdminController::class, 'index'],
        'POST /api/admin/categories' => [CategoryAdminController::class, 'store'],
        'GET /api/admin/categories/{id}/delete-impact' => [CategoryAdminController::class, 'deleteImpact'],
        'GET /api/admin/categories/{id}' => [CategoryAdminController::class, 'show'],
        'PUT /api/admin/categories/{id}' => [CategoryAdminController::class, 'update'],
        'PATCH /api/admin/categories/{id}' => [CategoryAdminController::class, 'update'],
        'DELETE /api/admin/categories/{id}' => [CategoryAdminController::class, 'destroy'],

        'GET /api/admin/artists' => [ArtistAdminController::class, 'index'],
        'POST /api/admin/artists' => [ArtistAdminController::class, 'store'],
        'GET /api/admin/artists/{id}' => [ArtistAdminController::class, 'show'],
        'PUT /api/admin/artists/{id}' => [ArtistAdminController::class, 'update'],
        'PATCH /api/admin/artists/{id}' => [ArtistAdminController::class, 'update'],
        'DELETE /api/admin/artists/{id}' => [ArtistAdminController::class, 'destroy'],

        'GET /api/admin/periods' => [PeriodAdminController::class, 'index'],
        'POST /api/admin/periods' => [PeriodAdminController::class, 'store'],

        'GET /api/admin/posts' => [PostAdminController::class, 'index'],
        'POST /api/admin/posts' => [PostAdminController::class, 'store'],
        'GET /api/admin/posts/{id}' => [PostAdminController::class, 'show'],
        'PUT /api/admin/posts/{id}' => [PostAdminController::class, 'update'],
        'PATCH /api/admin/posts/{id}' => [PostAdminController::class, 'update'],
        'DELETE /api/admin/posts/{id}' => [PostAdminController::class, 'destroy'],

        'GET /api/admin/pages' => [PageAdminController::class, 'index'],
        'POST /api/admin/pages' => [PageAdminController::class, 'store'],
        'GET /api/admin/pages/{id}' => [PageAdminController::class, 'show'],
        'PUT /api/admin/pages/{id}' => [PageAdminController::class, 'update'],
        'PATCH /api/admin/pages/{id}' => [PageAdminController::class, 'update'],
        'DELETE /api/admin/pages/{id}' => [PageAdminController::class, 'destroy'],

        'GET /api/admin/menus' => [MenuAdminController::class, 'index'],
        'GET /api/admin/menus/{location}' => [MenuAdminController::class, 'show'],
        'PUT /api/admin/menus/{location}' => [MenuAdminController::class, 'update'],
        'PATCH /api/admin/menus/{location}' => [MenuAdminController::class, 'update'],
        'DELETE /api/admin/menus/{location}' => [MenuAdminController::class, 'destroy'],

        'GET /api/admin/redirects' => [RedirectAdminController::class, 'index'],
        'POST /api/admin/redirects' => [RedirectAdminController::class, 'store'],
        'PUT /api/admin/redirects/{id}' => [RedirectAdminController::class, 'update'],
        'PATCH /api/admin/redirects/{id}' => [RedirectAdminController::class, 'update'],
        'DELETE /api/admin/redirects/{id}' => [RedirectAdminController::class, 'destroy'],

        'GET /api/admin/submissions' => [SubmissionAdminController::class, 'index'],
        'GET /api/admin/submissions/{id}' => [SubmissionAdminController::class, 'show'],
        'DELETE /api/admin/submissions/{id}' => [SubmissionAdminController::class, 'destroy'],

        'GET /api/admin/notifications' => [NotificationAdminController::class, 'index'],
        'GET /api/admin/notifications/unread-count' => [NotificationAdminController::class, 'unreadCount'],
        'POST /api/admin/notifications/read-all' => [NotificationAdminController::class, 'markAllRead'],
        'POST /api/admin/notifications/{id}/read' => [NotificationAdminController::class, 'markRead'],

        'POST /api/admin/upload' => [UploadController::class, 'store'],

        'GET /api/admin/sitemap' => [SitemapAdminController::class, 'show'],
        'PUT /api/admin/sitemap' => [SitemapAdminController::class, 'update'],
        'PATCH /api/admin/sitemap' => [SitemapAdminController::class, 'update'],
    ];

    public function handle(): void
    {
        $method = $_SERVER['REQUEST_METHOD'];
        $uri = $this->requestPath();

        if ($method === 'GET' && str_starts_with($uri, '/storage/')) {
            $this->serveStorage($uri);
            return;
        }

        $this->sendCorsHeaders();

        if ($method === 'OPTIONS') {
            http_response_code(204);
            return;
        }

        if (str_starts_with($uri, '/api/admin') && $uri !== '/api/admin/login') {
            if (!AdminSession::verify(AdminSession::tokenFromRequest())) {
                $this->json(['message' => 'Unauthorized'], 401);
                return;
            }
        }

        // Nested category paths: /api/categories/fine-art/sculpture/products
        if ($method === 'GET' && preg_match('#^/api/categories/(.+)/products$#', $uri, $nested)) {
            $controller = new CategoryController();
            $response = $controller->products(['slug' => urldecode($nested[1])], $_GET, $this->getJsonBody());
            $this->json($response, $this->statusFrom($response, $method));
            return;
        }

        foreach ($this->routes as $pattern => $handler) {
            [$routeMethod, $routePath] = explode(' ', $pattern, 2);
            if ($routeMethod !== $method) {
                continue;
            }

            $regex = preg_replace('/\{([a-z_]+)\}/', '(?P<$1>[^/]+)', $routePath);
            $regex = '#^' . $regex . '$#';

            if (preg_match($regex, $uri, $matches)) {
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                [$class, $action] = $handler;
                $controller = new $class();
                $response = $controller->$action($params, $_GET, $this->getJsonBody());
                $this->json($response, $this->statusFrom($response, $method));
                return;
            }
        }

        $this->json(['message' => 'Not Found'], 404);
    }

    /**
     * Normalize REQUEST_URI for subdirectory deploys
     * (e.g. /custom_live/haim_backend/public/api/products → /api/products).
     */
    private function requestPath(): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $uri = rawurldecode($uri);

        $prefixes = [];

        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $scriptBase = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
        if ($scriptBase !== '' && $scriptBase !== '/' && $scriptBase !== '.' && $scriptBase !== '\\') {
            $prefixes[] = $scriptBase;
        }

        $appPath = rtrim((string) (parse_url((string) env('APP_URL', ''), PHP_URL_PATH) ?: ''), '/');
        if ($appPath !== '' && $appPath !== '/') {
            $prefixes[] = $appPath . '/public';
            $prefixes[] = $appPath;
        }

        $prefixes[] = '/public';
        usort($prefixes, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach (array_unique($prefixes) as $prefix) {
            if ($prefix !== '' && str_starts_with($uri, $prefix)) {
                $uri = substr($uri, strlen($prefix)) ?: '/';
                break;
            }
        }

        if (str_starts_with($uri, '/index.php')) {
            $uri = substr($uri, strlen('/index.php')) ?: '/';
        }

        $uri = '/' . ltrim(rtrim($uri, '/'), '/');
        return $uri === '' ? '/' : $uri;
    }

    private function statusFrom(array $response, string $method): int
    {
        if (isset($response['_status'])) {
            return (int) $response['_status'];
        }
        if (isset($response['errors'])) {
            return 422;
        }
        if (
            $method === 'GET'
            && isset($response['message'])
            && !isset($response['data'])
        ) {
            return 404;
        }
        return 200;
    }

    private function sendCorsHeaders(): void
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? env('FRONTEND_URL', 'http://localhost:3000');
        $allowed = [env('FRONTEND_URL', 'http://localhost:3000'), 'http://localhost:3000'];
        if (in_array($origin, $allowed, true)) {
            header("Access-Control-Allow-Origin: $origin");
        }
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Accept, Cookie');
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Max-Age: 86400');
        header('Vary: Origin');
    }

    private function getJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if (!$raw) {
            return is_array($_POST) ? $_POST : [];
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    private function json(mixed $data, int $status = 200): void
    {
        if (is_array($data) && isset($data['_status'])) {
            unset($data['_status']);
        }
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function serveStorage(string $uri): void
    {
        $file = \App\Support\MediaUrl::fileOnDisk(rawurldecode($uri));
        if (!$file) {
            http_response_code(404);
            header('Content-Type: text/plain');
            echo 'Not Found';
            return;
        }
        $mime = mime_content_type($file) ?: 'application/octet-stream';
        // Allow cross-origin <img> embeds (Vercel / other frontends).
        header('Access-Control-Allow-Origin: *');
        header('Cross-Origin-Resource-Policy: cross-origin');
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($file));
        header('Cache-Control: public, max-age=86400');
        readfile($file);
    }
}
