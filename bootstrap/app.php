<?php

use App\Http\Middleware\AuthenticateJwt;
use App\Http\Middleware\EnsurePermission;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'auth.jwt' => AuthenticateJwt::class,
            'permission' => EnsurePermission::class,
        ]);
        // Pengguna harus dikenali sebelum route model binding (transaksi difilter per pengguna).
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: AuthenticateJwt::class);
        // Next.js meneruskan permintaan browser dari mesin yang sama.
        $middleware->trustProxies(at: '127.0.0.1');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*'));
        $exceptions->render(function (NotFoundHttpException $e) {
            $message = $e->getPrevious() instanceof ModelNotFoundException ? 'Data tidak ditemukan.' : 'Alamat API tidak ditemukan.';

            return response()->json(['message' => $message, 'code' => 'not_found'], 404);
        });
    })->create();
