<?php

namespace App\Http\Middleware;

use App\Services\JwtService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateJwt
{
    public function __construct(private readonly JwtService $jwt) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->jwt->userFromRequest($request);

        if (! $user) {
            // Hapus cookie usang agar frontend tidak menganggap sesi masih aktif.
            return response()
                ->json(['message' => 'Sesi berakhir. Silakan login kembali.', 'code' => 'unauthenticated'], 401)
                ->withCookie($this->jwt->forgetCookie());
        }

        Auth::setUser($user);

        return $next($request);
    }
}
