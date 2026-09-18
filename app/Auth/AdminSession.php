<?php

declare(strict_types=1);

namespace App\Auth;

final class AdminSession
{
    public const COOKIE = 'haim_admin';
    public const TTL = 60 * 60 * 24 * 7;

    public static function secret(): string
    {
        $key = (string) (env('APP_KEY') ?: '');
        if ($key === '') {
            $key = 'insecure-dev-key';
        }
        return $key;
    }

    public static function issue(int $userId): string
    {
        $exp = (string) (time() + self::TTL);
        $payload = $exp . '.' . $userId;
        return $payload . '.' . hash_hmac('sha256', $payload, self::secret());
    }

    public static function verify(?string $token): bool
    {
        return self::userIdFromToken($token) !== null;
    }

    public static function userIdFromToken(?string $token): ?int
    {
        if (!$token || substr_count($token, '.') < 2) {
            return null;
        }
        [$exp, $userId, $mac] = explode('.', $token, 3);
        if ($exp === '' || !ctype_digit($exp) || (int) $exp < time()) {
            return null;
        }
        if ($userId === '' || !ctype_digit($userId)) {
            return null;
        }
        $expected = hash_hmac('sha256', $exp . '.' . $userId, self::secret());
        if (!hash_equals($expected, $mac)) {
            return null;
        }
        return (int) $userId;
    }

    public static function tokenFromRequest(): string
    {
        return (string) ($_COOKIE[self::COOKIE] ?? '');
    }

    public static function cookieHeader(string $token, bool $clear = false): string
    {
        $secure = self::isHttps() ? '; Secure' : '';
        if ($clear) {
            return self::COOKIE . '=deleted; Path=/; HttpOnly; SameSite=Lax; Max-Age=0' . $secure;
        }
        return self::COOKIE . '=' . $token . '; Path=/; HttpOnly; SameSite=Lax; Max-Age=' . self::TTL . $secure;
    }

    private static function isHttps(): bool
    {
        $https = $_SERVER['HTTPS'] ?? '';
        return $https !== '' && $https !== 'off';
    }
}
