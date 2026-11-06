<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\MediaUrl;
use App\Support\UploadedFileType;
use PDO;

final class MediaStorageService
{
    public function __construct(private PDO $db) {}

    /** @return array{path: string, original_name: string|null, mime: string|null, size: int} */
    public function storeUploadedFile(): array
    {
        $file = $_FILES['file'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new \InvalidArgumentException('A file is required');
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Could not receive the file');
        }

        $tmp = (string) $file['tmp_name'];
        $original = (string) ($file['name'] ?? 'upload');
        $ext = UploadedFileType::extension($tmp, $original, (string) ($file['type'] ?? ''));
        if ($ext === null) {
            throw new \InvalidArgumentException('Unsupported file type. Use JPG, PNG, GIF, WebP, AVIF, SVG, MP4, or PDF.');
        }
        $safeBase = preg_replace('/[^a-zA-Z0-9._-]+/', '-', pathinfo($original, PATHINFO_FILENAME)) ?: 'file';
        $filename = strtolower($safeBase) . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $subdir = date('Y/m');
        $relative = '/storage/uploads/' . $subdir . '/' . $filename;

        $root = MediaUrl::uploadsRoot();
        $destDir = $root . '/' . $subdir;
        if (!is_dir($destDir) && !mkdir($destDir, 0755, true) && !is_dir($destDir)) {
            throw new \RuntimeException('Could not create upload directory');
        }
        $dest = $destDir . '/' . $filename;
        if (!move_uploaded_file($tmp, $dest) && !rename($tmp, $dest) && !copy($tmp, $dest)) {
            throw new \RuntimeException('Could not store the uploaded file');
        }

        $size = (int) ($file['size'] ?? (is_file($dest) ? filesize($dest) : 0));

        return [
            'path' => MediaUrl::absolute($relative) ?? $relative,
            'original_name' => $original,
            'mime' => UploadedFileType::mimeForExtension($ext),
            'size' => $size,
        ];
    }

    /**
     * Store an upload at an exact public storage path (e.g. /storage/uploads/2026/04/foo.png).
     * Used to restore missing media that the site already references.
     *
     * @return array{path: string, original_name: string|null, mime: string|null, size: int}
     */
    public function restoreUploadedFile(string $targetPath): array
    {
        $file = $_FILES['file'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new \InvalidArgumentException('A file is required');
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Could not receive the file');
        }

        $normalized = MediaUrl::toPublicPath(trim($targetPath));
        if (!str_starts_with($normalized, '/storage/uploads/')) {
            throw new \InvalidArgumentException('Target path must be under /storage/uploads/');
        }
        if (str_contains($normalized, '..')) {
            throw new \InvalidArgumentException('Invalid target path');
        }

        $tmp = (string) $file['tmp_name'];
        $original = (string) ($file['name'] ?? basename($normalized));
        $ext = UploadedFileType::extension($tmp, $original, (string) ($file['type'] ?? ''));
        if ($ext === null) {
            throw new \InvalidArgumentException('Unsupported file type. Use JPG, PNG, GIF, WebP, AVIF, SVG, MP4, or PDF.');
        }

        $relative = ltrim(substr($normalized, strlen('/storage')), '/');
        $dest = MediaUrl::diskRoot() . '/' . $relative;
        $destDir = dirname($dest);
        if (!is_dir($destDir) && !mkdir($destDir, 0755, true) && !is_dir($destDir)) {
            throw new \RuntimeException('Could not create upload directory');
        }
        if (!move_uploaded_file($tmp, $dest) && !rename($tmp, $dest) && !copy($tmp, $dest)) {
            throw new \RuntimeException('Could not store the uploaded file');
        }

        $size = (int) ($file['size'] ?? (is_file($dest) ? filesize($dest) : 0));

        return [
            'path' => MediaUrl::absolute($normalized) ?? $normalized,
            'original_name' => $original,
            'mime' => UploadedFileType::mimeForExtension($ext),
            'size' => $size,
        ];
    }

    /**
     * @return non-empty-string|null file extension when the upload is allowed
     */
    public function extensionForUpload(string $tmp, string $originalName, string $clientType = ''): ?string
    {
        return UploadedFileType::extension($tmp, $originalName, $clientType);
    }

    public function normalizePath(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }
        return MediaUrl::toPublicPath(trim($path));
    }

    /** @param list<string|null> $paths */
    public function deleteIfUnreferenced(array $paths): void
    {
        foreach ($this->uniquePaths($paths) as $path) {
            if (!$this->isReferenced($path)) {
                $this->deleteFile($path);
            }
        }
    }

    /** @param list<string|null> $oldPaths @param list<string|null> $newPaths */
    public function cleanupRemovedPaths(array $oldPaths, array $newPaths): void
    {
        $old = $this->uniquePaths($oldPaths);
        $new = $this->uniquePaths($newPaths);
        $removed = array_values(array_diff($old, $new));
        $this->deleteIfUnreferenced($removed);
    }

    public function isReferenced(string $path): bool
    {
        $path = $this->normalizePath($path);
        if (!$path) {
            return false;
        }

        $stmt = $this->db->prepare('SELECT 1 FROM products WHERE featured_image = ? LIMIT 1');
        $stmt->execute([$path]);
        if ($stmt->fetchColumn()) {
            return true;
        }

        $stmt = $this->db->prepare('SELECT 1 FROM product_images WHERE path = ? LIMIT 1');
        $stmt->execute([$path]);
        if ($stmt->fetchColumn()) {
            return true;
        }

        $stmt = $this->db->prepare('SELECT 1 FROM categories WHERE image = ? LIMIT 1');
        $stmt->execute([$path]);
        if ($stmt->fetchColumn()) {
            return true;
        }

        $stmt = $this->db->prepare('SELECT 1 FROM posts WHERE featured_image = ? LIMIT 1');
        $stmt->execute([$path]);
        if ($stmt->fetchColumn()) {
            return true;
        }

        $pages = $this->db->query('SELECT blocks FROM pages WHERE blocks IS NOT NULL AND blocks != ""')->fetchAll();
        foreach ($pages as $page) {
            $blocks = json_decode((string) ($page['blocks'] ?? ''), true);
            if (!is_array($blocks)) {
                continue;
            }
            if (in_array($path, $this->pathsFromBlocks($blocks), true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public function collectProductPaths(int $productId): array
    {
        $paths = [];
        $stmt = $this->db->prepare('SELECT featured_image FROM products WHERE id = ?');
        $stmt->execute([$productId]);
        $featured = $stmt->fetchColumn();
        if (is_string($featured) && $featured !== '') {
            $paths[] = $featured;
        }

        $stmt = $this->db->prepare('SELECT path FROM product_images WHERE product_id = ?');
        $stmt->execute([$productId]);
        foreach ($stmt->fetchAll() as $row) {
            if (!empty($row['path'])) {
                $paths[] = (string) $row['path'];
            }
        }

        return $this->uniquePaths($paths);
    }

    public function deleteProductWithImages(int $productId): void
    {
        $paths = $this->collectProductPaths($productId);
        $this->db->prepare('DELETE FROM products WHERE id = ?')->execute([$productId]);
        $this->deleteIfUnreferenced($paths);
    }

    /** @return list<string> */
    public function collectPostPaths(?array $row): array
    {
        if (!$row) {
            return [];
        }
        $path = $row['featured_image'] ?? null;
        return $path ? $this->uniquePaths([(string) $path]) : [];
    }

    /** @return list<string> */
    public function pathsFromBlocks(mixed $blocks): array
    {
        if (!is_array($blocks)) {
            return [];
        }
        return $this->uniquePaths($this->extractPathsFromValue($blocks));
    }

    /** @return list<string> */
    private function extractPathsFromValue(mixed $value): array
    {
        $paths = [];
        if (is_string($value)) {
            $normalized = $this->normalizePath($value);
            if ($normalized && (str_starts_with($normalized, '/storage/') || str_contains($value, '/storage/'))) {
                $paths[] = $normalized;
            }
            return $paths;
        }
        if (!is_array($value)) {
            return $paths;
        }
        foreach ($value as $key => $item) {
            if (is_string($key) && in_array($key, ['image', 'poster', 'image_secondary', 'video', 'featured_image', 'path'], true) && is_string($item)) {
                $normalized = $this->normalizePath($item);
                if ($normalized && str_starts_with($normalized, '/storage/')) {
                    $paths[] = $normalized;
                }
            }
            array_push($paths, ...$this->extractPathsFromValue($item));
        }
        return $paths;
    }

    /** @param list<string|null> $paths @return list<string> */
    private function uniquePaths(array $paths): array
    {
        $out = [];
        foreach ($paths as $path) {
            $normalized = $this->normalizePath(is_string($path) ? $path : null);
            if ($normalized && !in_array($normalized, $out, true)) {
                $out[] = $normalized;
            }
        }
        return $out;
    }

    private function deleteFile(string $path): void
    {
        $file = MediaUrl::fileOnDisk($path);
        if ($file) {
            @unlink($file);
        }
    }
}
