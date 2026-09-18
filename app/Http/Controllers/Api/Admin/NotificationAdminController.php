<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Services\NotificationService;

final class NotificationAdminController extends AdminController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $service = new NotificationService($this->db());
        $unread = null;
        if (isset($query['unread'])) {
            $flag = strtolower((string) $query['unread']);
            $unread = in_array($flag, ['1', 'true', 'yes'], true);
        }
        $limit = (int) ($query['per_page'] ?? $query['limit'] ?? 30);

        return [
            'data' => $service->list($limit, $unread),
            'meta' => [
                'unread_count' => $service->unreadCount(),
            ],
        ];
    }

    public function unreadCount(array $params, array $query, array $body = []): array
    {
        $service = new NotificationService($this->db());
        return [
            'data' => [
                'unread_count' => $service->unreadCount(),
            ],
        ];
    }

    public function markRead(array $params, array $query, array $body = []): array
    {
        $id = $this->intId($params);
        $service = new NotificationService($this->db());
        if (!$service->markRead($id)) {
            return $this->notFound('Notification');
        }
        return [
            'message' => 'Notification marked as read',
            'data' => [
                'unread_count' => $service->unreadCount(),
            ],
        ];
    }

    public function markAllRead(array $params, array $query, array $body = []): array
    {
        $service = new NotificationService($this->db());
        $updated = $service->markAllRead();
        return [
            'message' => 'All notifications marked as read',
            'data' => [
                'updated' => $updated,
                'unread_count' => 0,
            ],
        ];
    }
}
