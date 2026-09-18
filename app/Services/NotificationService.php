<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class NotificationService
{
    public function __construct(private PDO $db) {}

    public function create(
        string $type,
        string $title,
        string $body = '',
        string $link = '/admin/inquiries',
        ?string $relatedType = null,
        ?int $relatedId = null
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO notifications (type, title, body, link, related_type, related_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $type,
            $title,
            $body,
            $link,
            $relatedType,
            $relatedId,
            date('c'),
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function createFromSubmission(int $submissionId, string $type, array $payload): int
    {
        $name = trim((string) ($payload['name'] ?? ''));
        $email = trim((string) ($payload['email'] ?? ''));
        $from = $name !== '' ? $name : ($email !== '' ? $email : 'Someone');

        if ($type === 'product_inquiry') {
            $product = trim((string) ($payload['product_title'] ?? 'a product'));
            $title = 'New product inquiry';
            $body = "{$from} asked about {$product}.";
        } else {
            $subject = trim((string) ($payload['subject'] ?? 'Contact form'));
            $title = 'New contact message';
            $body = "{$from}: {$subject}";
        }

        return $this->create(
            $type,
            $title,
            $body,
            '/admin/inquiries',
            'form_submission',
            $submissionId
        );
    }

    /** @return list<array<string, mixed>> */
    public function list(int $limit = 30, ?bool $unreadOnly = null): array
    {
        $limit = max(1, min(100, $limit));
        $sql = 'SELECT * FROM notifications';
        if ($unreadOnly === true) {
            $sql .= ' WHERE read_at IS NULL';
        } elseif ($unreadOnly === false) {
            $sql .= ' WHERE read_at IS NOT NULL';
        }
        $sql .= ' ORDER BY id DESC LIMIT ' . $limit;

        return array_map([$this, 'format'], $this->db->query($sql)->fetchAll());
    }

    public function unreadCount(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM notifications WHERE read_at IS NULL')->fetchColumn();
    }

    public function markRead(int $id): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE notifications SET read_at = ? WHERE id = ? AND read_at IS NULL'
        );
        $stmt->execute([date('c'), $id]);
        return $stmt->rowCount() > 0 || $this->exists($id);
    }

    public function markAllRead(): int
    {
        $stmt = $this->db->prepare(
            'UPDATE notifications SET read_at = ? WHERE read_at IS NULL'
        );
        $stmt->execute([date('c')]);
        return $stmt->rowCount();
    }

    private function exists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM notifications WHERE id = ?');
        $stmt->execute([$id]);
        return (bool) $stmt->fetchColumn();
    }

    /** @param array<string, mixed> $row */
    private function format(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'type' => (string) $row['type'],
            'title' => (string) $row['title'],
            'body' => (string) ($row['body'] ?? ''),
            'link' => (string) ($row['link'] ?? '/admin/inquiries'),
            'related_type' => $row['related_type'] ?? null,
            'related_id' => $row['related_id'] !== null ? (int) $row['related_id'] : null,
            'read' => !empty($row['read_at']),
            'read_at' => $row['read_at'] ?? null,
            'created_at' => $row['created_at'] ?? null,
        ];
    }
}
