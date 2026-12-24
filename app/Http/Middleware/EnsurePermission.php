<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    /** Pemakaian di route: ->middleware('permission:services.manage') */
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        if (! $request->user()->hasPermission($permission)) {
            return response()->json(['message' => 'Anda tidak memiliki izin untuk tindakan ini.', 'code' => 'forbidden'], 403);
        }

        return $next($request);
    }
}
