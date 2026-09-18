<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\BaseController;

abstract class AdminController extends BaseController
{
    protected function ok(mixed $data): array
    {
        return ['data' => $data];
    }

    protected function created(mixed $data): array
    {
        return ['_status' => 201, 'data' => $data];
    }

    protected function fail(string $message, int $status, array $errors = []): array
    {
        $out = ['_status' => $status, 'message' => $message];
        if ($errors) {
            $out['errors'] = $errors;
        }
        return $out;
    }

    protected function notFound(string $what): array
    {
        return $this->fail($what . ' not found', 404);
    }

    protected function required(array $body, array $fields): array
    {
        $errors = [];
        foreach ($fields as $field) {
            if (trim((string) ($body[$field] ?? '')) === '') {
                $errors[$field] = [ucfirst(str_replace('_', ' ', $field)) . ' is required'];
            }
        }
        return $errors;
    }

    protected function now(): string
    {
        return date('c');
    }

    protected function intId(array $params): int
    {
        return (int) ($params['id'] ?? 0);
    }
}
