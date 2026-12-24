<?php

namespace App\Services;

use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Cookie;
use Throwable;

class JwtService
{
    private const ALGORITHM = 'HS256';

    /** Menerbitkan token dan membungkusnya dalam cookie HTTP-only. */
    public function issueCookie(User $user, bool $remember): Cookie
    {
        $minutes = $remember ? config('jwt.remember_ttl') : config('jwt.ttl');
        $now = now()->timestamp;

        $token = JWT::encode([
            'sub' => (string) $user->id,
            'role' => $user->role->name,
            // Dibaca middleware Next.js hanya untuk navigasi; backend selalu memeriksa ulang dari database.
            'perms' => $user->permissionNames(),
            'tv' => $user->token_version,
            'rmb' => $remember,
            'jti' => (string) Str::uuid(),
            'iat' => $now,
            'exp' => $now + $minutes * 60,
        ], $this->secret(), self::ALGORITHM);

        // Tanpa "Ingat saya", cookie hilang saat browser ditutup (expire = 0).
        return $this->makeCookie($token, $remember ? $now + $minutes * 60 : 0);
    }

    public function forgetCookie(): Cookie
    {
        return $this->makeCookie('', 1);
    }

    public function userFromRequest(Request $request): ?User
    {
        $claims = $this->claims($request);

        if (! $claims || Cache::has($this->revokedKey($claims->jti))) {
            return null;
        }

        $user = User::with('role.permissions')->find($claims->sub);

        return $user && $user->is_active && $user->token_version === $claims->tv ? $user : null;
    }

    public function isRemembered(Request $request): bool
    {
        return (bool) ($this->claims($request)->rmb ?? false);
    }

    /** Memasukkan token ke daftar hitam sampai masa berlakunya habis. */
    public function revoke(Request $request): void
    {
        if ($claims = $this->claims($request)) {
            Cache::put($this->revokedKey($claims->jti), true, max(1, $claims->exp - now()->timestamp));
        }
    }

    private function claims(Request $request): ?object
    {
        $token = $request->cookie(config('jwt.cookie')) ?: $request->bearerToken();

        if (! is_string($token) || $token === '') {
            return null;
        }

        JWT::$timestamp = now()->timestamp;
        $key = new Key($this->secret(), self::ALGORITHM);

        try {
            return JWT::decode($token, $key);
        } catch (Throwable) {
            return null; // Kedaluwarsa, rusak, atau tanda tangan tidak cocok.
        }
    }

    private function makeCookie(string $value, int $expire): Cookie
    {
        return Cookie::create(config('jwt.cookie'), $value, $expire, '/', null, config('jwt.secure'), true, false, Cookie::SAMESITE_LAX);
    }

    private function revokedKey(string $jti): string
    {
        return "jwt:revoked:{$jti}";
    }

    private function secret(): string
    {
        $secret = (string) config('jwt.secret');

        if (strlen($secret) < 32) {
            throw new RuntimeException('JWT_SECRET belum diatur. Jalankan: php artisan jwt:secret');
        }

        return $secret;
    }
}
