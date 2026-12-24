<?php

namespace App\Providers;

use App\Models\Transaction;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        JsonResource::withoutWrapping();

        // Transaksi di luar hak akses pengguna diperlakukan seolah tidak ada (404).
        Route::bind('transaction', fn (string $id) => Transaction::visibleTo(request()->user())->findOrFail($id));

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(strtolower((string) $request->input('email')).'|'.$request->ip())
            ->response(fn () => response()->json(['message' => 'Terlalu banyak percobaan login. Coba lagi dalam 1 menit.', 'code' => 'throttled'], 429)));
    }
}
