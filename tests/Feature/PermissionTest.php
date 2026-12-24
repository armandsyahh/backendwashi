<?php

namespace Tests\Feature;

use App\Models\Service;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    public static function adminOnly(): array
    {
        return [
            ['get', '/api/employees'], ['post', '/api/employees'], ['get', '/api/reports/daily'], ['get', '/api/reports/monthly'],
            ['get', '/api/purchase-orders'], ['post', '/api/purchase-orders'], ['post', '/api/services'], ['put', '/api/services/1'],
            ['delete', '/api/services/1'], ['put', '/api/settings'], ['post', '/api/gallery'], ['get', '/api/customers'], ['post', '/api/customers'],
        ];
    }

    #[DataProvider('adminOnly')]
    public function test_cashier_is_forbidden_by_backend(string $method, string $url): void
    {
        $this->loginAs($this->cashier())->json($method, $url)->assertForbidden();
    }

    #[DataProvider('adminOnly')]
    public function test_guest_is_unauthorized(string $method, string $url): void
    {
        $this->json($method, $url)->assertUnauthorized();
    }

    public function test_cashier_only_sees_own_transactions(): void
    {
        $id = $this->loginAs($this->cashier())->postJson('/api/transactions', $this->salePayload())->assertCreated()->json('data.id');

        $this->loginAs($this->cashier('lain@test.id'));
        $this->getJson("/api/transactions/{$id}")->assertNotFound();
        $this->postJson("/api/transactions/{$id}/cancel", ['reason' => 'coba batalkan'])->assertNotFound();
        $this->getJson('/api/transactions')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/dashboard/summary')->assertJsonPath('data.today.revenue.value', 0)->assertJsonPath('data.scope', 'own');

        $this->loginAs($this->admin())->getJson("/api/transactions/{$id}")->assertOk();
    }

    public function test_public_site_only_shows_active_services_with_live_price(): void
    {
        $service = Service::first();
        $this->loginAs($this->admin())->putJson("/api/services/{$service->id}", ['name' => $service->name, 'price' => 17000, 'is_active' => true])->assertOk();
        $this->getJson('/api/public/services')->assertOk()->assertJsonPath('data.0.price', 17000)->assertJsonCount(4, 'data');

        $this->putJson("/api/services/{$service->id}", ['name' => $service->name, 'price' => 17000, 'is_active' => false])->assertOk();
        $this->getJson('/api/public/services')->assertJsonCount(3, 'data');
        $this->getJson('/api/public/site')->assertOk()->assertJsonMissingPath('data.receipt');
    }

    public function test_admin_cannot_lock_themselves_out(): void
    {
        $admin = $this->admin();
        $this->loginAs($admin);
        $this->putJson("/api/employees/{$admin->id}/status", ['is_active' => false])->assertStatus(422);
        $this->putJson("/api/employees/{$admin->id}", ['name' => 'A', 'email' => $admin->email, 'role' => 'kasir'])->assertStatus(422);
    }
}
