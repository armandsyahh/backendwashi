<?php

namespace Tests;

use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use App\Services\JwtService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    protected function admin(): User
    {
        return User::whereRelation('role', 'name', Role::ADMIN)->firstOrFail();
    }

    protected function cashier(string $email = 'kasir@test.id'): User
    {
        return User::firstOrCreate(['email' => $email], [
            'name' => 'Kasir', 'password' => 'rahasia123', 'role_id' => Role::where('name', Role::CASHIER)->value('id'),
        ]);
    }

    /** Login sebagai pengguna melalui cookie JWT yang sesungguhnya. */
    protected function loginAs(User $user): static
    {
        $cookie = app(JwtService::class)->issueCookie($user->load('role'), false);

        return $this->withCredentials()->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
    }

    protected function salePayload(array $override = []): array
    {
        $service = Service::orderBy('id')->first();

        return [
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['service_id' => $service->id, 'quantity' => 2]],
            'expected_total' => $service->price * 2,
            'payment_method' => 'tunai',
            'cash_received' => 50000,
            'plate_number' => 'l1234ab',
            ...$override,
        ];
    }
}
