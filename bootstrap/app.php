<?php

declare(strict_types=1);

/**
 * Lightweight bootstrap for Primavera Gallery API.
 * Compatible with Laravel structure; runs without vendor when needed.
 */

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/bootstrap/autoload.php';

function BPATH(string $path = ''): string
{
    return BASE_PATH . ($path ? '/' . ltrim($path, '/') : '');
}

$envFile = BASE_PATH . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $_ENV[trim($key)] = trim($value, " \t\"'");
        putenv(trim($key) . '=' . trim($value, " \t\"'"));
    }
}

function env(string $key, mixed $default = null): mixed
{
    if (array_key_exists($key, $_ENV)) {
        return $_ENV[$key];
    }
    $value = getenv($key);
    return $value === false ? $default : $value;
}

App\Database\Connection::configure();
App\Database\Seeder::migrate(BPATH('database/schema.sql'));
App\Database\Seeder::ensureSchemaPatches();
if (App\Database\Seeder::isEmpty()) {
    App\Database\Seeder::seed(BPATH('database/seed-data'));
}
App\Database\Seeder::ensureAdminUser();

return new App\Http\Kernel();
