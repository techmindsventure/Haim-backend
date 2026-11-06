<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Services\MediaStorageService;

final class UploadController extends AdminController
{
    public function store(array $params, array $query, array $body = []): array
    {
        try {
            $service = new MediaStorageService($this->db());
            $target = trim((string) ($_POST['path'] ?? $body['path'] ?? ''));
            $stored = $target !== ''
                ? $service->restoreUploadedFile($target)
                : $service->storeUploadedFile();
            return $this->created(['path' => $stored['path']]);
        } catch (\InvalidArgumentException $e) {
            return $this->fail('Validation failed', 422, ['file' => [$e->getMessage()]]);
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage(), 500);
        }
    }
}
