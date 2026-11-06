<?php

use App\Http\Controllers\Api\ArtistController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\PageController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\RedirectController;
use App\Http\Controllers\Api\SearchController;

/*
|--------------------------------------------------------------------------
| API Routes (Laravel-compatible reference)
|--------------------------------------------------------------------------
| Runtime routing is handled by App\Http\Kernel.
| When Laravel vendor is installed, wire these in bootstrap/app.php.
*/

return [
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
    'POST /api/contact' => [ContactController::class, 'contact'],
    'POST /api/product-inquiry' => [ContactController::class, 'productInquiry'],
    'POST /api/admin/login' => 'admin login (email/password from users table, cookie session)',
    'GET /api/admin/me' => 'current admin profile',
    'PUT /api/admin/profile' => 'update current admin name/email/password',
    'GET /api/admin/*' => 'authenticated content CRUD (products, categories, artists, posts, pages, menus, redirects, submissions, notifications, media)',
];
