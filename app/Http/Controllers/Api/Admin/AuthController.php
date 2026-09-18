<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Auth\AdminSession;

final class AuthController extends AdminController
{
    public function login(array $params, array $query, array $body = []): array
    {
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        $password = (string) ($body['password'] ?? '');

        if ($email === '' || $password === '') {
            return $this->fail('Email and password are required', 422, [
                'email' => $email === '' ? ['Email is required'] : [],
                'password' => $password === '' ? ['Password is required'] : [],
            ]);
        }

        $stmt = $this->db()->prepare('SELECT id, name, email, password, role FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string) $user['password'])) {
            return $this->fail('Invalid email or password', 401);
        }

        header('Set-Cookie: ' . AdminSession::cookieHeader(AdminSession::issue((int) $user['id'])));

        return $this->ok([
            'authenticated' => true,
            'user' => [
                'id' => (int) $user['id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'role' => $user['role'],
            ],
        ]);
    }

    public function logout(array $params, array $query, array $body = []): array
    {
        header('Set-Cookie: ' . AdminSession::cookieHeader('', true));
        return ['message' => 'Logged out'];
    }

    public function me(array $params, array $query, array $body = []): array
    {
        $userId = AdminSession::userIdFromToken(AdminSession::tokenFromRequest());
        if (!$userId) {
            return $this->fail('Unauthenticated', 401);
        }

        $stmt = $this->db()->prepare('SELECT id, name, email, role FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        if (!$user) {
            return $this->fail('Unauthenticated', 401);
        }

        return $this->ok([
            'authenticated' => true,
            'user' => [
                'id' => (int) $user['id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'role' => $user['role'],
            ],
        ]);
    }
}
