<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

final class MediaAdminController extends AdminController
{
    private const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/svg+xml' => 'svg',
        'video/mp4' => 'mp4',
        'application/pdf' => 'pdf',
    ];

    public function index(array $params, array $query, array $body = []): array
    {
        $page = max(1, (int) ($query['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($query['per_page'] ?? 40)));
        $result = $this->paginate(
            'SELECT * FROM media ORDER BY id DESC',
            [],
            $page,
            $perPage
        );
        $result['data'] = array_map(static function (array $row): array {
            $row['path'] = \App\Support\MediaUrl::absolute($row['path'] ?? null);
            return $row;
        }, $result['data'] ?? []);
        return $result;
    }

    public function store(array $params, array $query, array $body = []): array
    {
        $file = $_FILES['file'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return $this->fail('Validation failed', 422, ['file' => ['A file is required']]);
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return $this->fail('Upload failed', 422, ['file' => ['Could not receive the file']]);
        }

        $tmp = (string) $file['tmp_name'];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp) ?: (string) ($file['type'] ?? '');
        if (!isset(self::ALLOWED[$mime])) {
            return $this->fail('Validation failed', 422, ['file' => ['Unsupported file type']]);
        }

        $ext = self::ALLOWED[$mime];
        $original = (string) ($file['name'] ?? 'upload');
        $safeBase = preg_replace('/[^a-zA-Z0-9._-]+/', '-', pathinfo($original, PATHINFO_FILENAME)) ?: 'file';
        $filename = strtolower($safeBase) . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $subdir = date('Y/m');
        $relative = '/storage/uploads/' . $subdir . '/' . $filename;

        $root = \App\Support\MediaUrl::uploadsRoot();
        $destDir = $root . '/' . $subdir;
        if (!is_dir($destDir) && !mkdir($destDir, 0755, true) && !is_dir($destDir)) {
            return $this->fail('Could not create upload directory', 500);
        }
        $dest = $destDir . '/' . $filename;
        if (!move_uploaded_file($tmp, $dest) && !rename($tmp, $dest) && !copy($tmp, $dest)) {
            return $this->fail('Could not store the uploaded file', 500);
        }

        $size = (int) ($file['size'] ?? filesize($dest) ?: 0);
        $this->db()->prepare(
            'INSERT INTO media (path, original_name, mime, size) VALUES (?, ?, ?, ?)'
        )->execute([$relative, $original, $mime, $size]);

        $id = (int) $this->db()->lastInsertId();
        $stmt = $this->db()->prepare('SELECT * FROM media WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        $row['path'] = \App\Support\MediaUrl::absolute($row['path'] ?? null);
        return $this->created($row);
    }

    public function destroy(array $params, array $query, array $body = []): array
    {
        $id = $this->intId($params);
        $stmt = $this->db()->prepare('SELECT * FROM media WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return $this->notFound('Media');
        }
        $this->db()->prepare('DELETE FROM media WHERE id = ?')->execute([$id]);
        $file = \App\Support\MediaUrl::fileOnDisk((string) $row['path']);
        if ($file) {
            @unlink($file);
        }
        return ['message' => 'Media deleted'];
    }
}
