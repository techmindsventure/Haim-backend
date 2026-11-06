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
        $user = $this->currentUser();
        if (!$user) {
            return $this->fail('Unauthenticated', 401);
        }

        return $this->ok([
            'authenticated' => true,
            'user' => $this->publicUser($user),
        ]);
    }

    public function updateProfile(array $params, array $query, array $body = []): array
    {
        $user = $this->currentUser(true);
        if (!$user) {
            return $this->fail('Unauthenticated', 401);
        }

        $name = trim((string) ($body['name'] ?? ''));
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        $password = (string) ($body['password'] ?? '');
        $passwordConfirmation = (string) ($body['password_confirmation'] ?? '');
        $currentPassword = (string) ($body['current_password'] ?? '');

        $errors = [];
        if ($name === '') {
            $errors['name'] = ['Name is required'];
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = ['Valid email is required'];
        } else {
            $dup = $this->db()->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
            $dup->execute([$email, (int) $user['id']]);
            if ($dup->fetch()) {
                $errors['email'] = ['That email is already in use'];
            }
        }

        $changingPassword = $password !== '' || $passwordConfirmation !== '' || $currentPassword !== '';
        if ($changingPassword) {
            if ($currentPassword === '') {
                $errors['current_password'] = ['Current password is required'];
            } elseif (!password_verify($currentPassword, (string) $user['password'])) {
                $errors['current_password'] = ['Current password is incorrect'];
            }
            if (strlen($password) < 8) {
                $errors['password'] = ['New password must be at least 8 characters'];
            }
            if ($password !== $passwordConfirmation) {
                $errors['password_confirmation'] = ['Password confirmation does not match'];
            }
        }

        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }

        $now = $this->now();
        if ($changingPassword) {
            $stmt = $this->db()->prepare(
                'UPDATE users SET name = ?, email = ?, password = ?, updated_at = ? WHERE id = ?'
            );
            $stmt->execute([
                $name,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                $now,
                (int) $user['id'],
            ]);
        } else {
            $stmt = $this->db()->prepare(
                'UPDATE users SET name = ?, email = ?, updated_at = ? WHERE id = ?'
            );
            $stmt->execute([$name, $email, $now, (int) $user['id']]);
        }

        $fresh = $this->currentUser();
        if (!$fresh) {
            return $this->fail('Profile updated but user could not be reloaded', 500);
        }

        return $this->ok([
            'authenticated' => true,
            'user' => $this->publicUser($fresh),
            'message' => 'Profile updated',
        ]);
    }

    /** @return array<string, mixed>|null */
    private function currentUser(bool $withPassword = false): ?array
    {
        $userId = AdminSession::userIdFromToken(AdminSession::tokenFromRequest());
        if (!$userId) {
            return null;
        }

        $cols = $withPassword ? 'id, name, email, password, role' : 'id, name, email, role';
        $stmt = $this->db()->prepare("SELECT {$cols} FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    /** @param array<string, mixed> $user */
    private function publicUser(array $user): array
    {
        return [
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
        ];
    }
}
