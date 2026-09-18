<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

final class SubmissionAdminController extends AdminController
{
    public function index(array $params, array $query, array $body = []): array
    {
        $page = max(1, (int) ($query['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($query['per_page'] ?? 20)));
        $type = trim((string) ($query['type'] ?? ''));
        $where = '1=1';
        $bind = [];
        if ($type !== '') {
            $where .= ' AND type = ?';
            $bind[] = $type;
        }
        $result = $this->paginate(
            "SELECT * FROM form_submissions WHERE {$where} ORDER BY id DESC",
            $bind,
            $page,
            $perPage
        );
        $result['data'] = array_map([$this, 'format'], $result['data']);
        return $result;
    }

    public function show(array $params, array $query, array $body = []): array
    {
        $stmt = $this->db()->prepare('SELECT * FROM form_submissions WHERE id = ?');
        $stmt->execute([$this->intId($params)]);
        $row = $stmt->fetch();
        return $row ? $this->ok($this->format($row)) : $this->notFound('Submission');
    }

    public function destroy(array $params, array $query, array $body = []): array
    {
        $id = $this->intId($params);
        $stmt = $this->db()->prepare('SELECT id FROM form_submissions WHERE id = ?');
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            return $this->notFound('Submission');
        }
        $this->db()->prepare('DELETE FROM form_submissions WHERE id = ?')->execute([$id]);
        return ['message' => 'Submission deleted'];
    }

    private function format(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['product_id'] = $row['product_id'] !== null ? (int) $row['product_id'] : null;
        $row['payload'] = json_decode($row['payload'] ?: '{}', true) ?: [];
        return $row;
    }
}
