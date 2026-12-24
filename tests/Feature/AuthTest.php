<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_login_sets_http_only_cookie_and_hides_password(): void
    {
        $this->cashier();
        $response = $this->postJson('/api/auth/login', ['email' => 'kasir@test.id', 'password' => 'rahasia123'])->assertOk();
        $cookie = $response->getCookie('washi_token', false);

        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertStringNotContainsString('rahasia123', $response->getContent());
        $this->assertNotSame('rahasia123', User::where('email', 'kasir@test.id')->value('password'));
    }

    public function test_wrong_password_is_rejected_and_throttled(): void
    {
        $this->cashier();
        foreach (range(1, 5) as $_) {
            $this->postJson('/api/auth/login', ['email' => 'kasir@test.id', 'password' => 'salah'])->assertStatus(422);
        }
        $this->postJson('/api/auth/login', ['email' => 'kasir@test.id', 'password' => 'salah'])->assertStatus(429);
    }

    public function test_guest_and_tampered_token_are_rejected(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->withCredentials()->withUnencryptedCookie('washi_token', 'a.b.c')->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_expired_token_is_rejected(): void
    {
        $this->loginAs($this->cashier());
        $this->getJson('/api/auth/me')->assertOk();
        $this->travel(13)->hours();
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_logout_revokes_the_token_itself(): void
    {
        $this->loginAs($this->cashier());
        $this->postJson('/api/auth/logout')->assertOk();
        $this->getJson('/api/auth/me')->assertUnauthorized(); // Token lama yang sama dipakai ulang.
    }

    public function test_deactivated_account_loses_access_immediately(): void
    {
        $cashier = $this->cashier();
        $this->loginAs($this->admin())->putJson("/api/employees/{$cashier->id}/status", ['is_active' => false])->assertOk();
        $this->loginAs($cashier)->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_password_change_requires_current_password(): void
    {
        $this->loginAs($this->cashier());
        $new = ['password' => 'barubaru99', 'password_confirmation' => 'barubaru99'];
        $this->putJson('/api/auth/password', [...$new, 'current_password' => 'salah'])->assertStatus(422);
        $this->putJson('/api/auth/password', [...$new, 'current_password' => 'rahasia123'])->assertOk();
        $this->getJson('/api/auth/me')->assertUnauthorized(); // Token lama tidak berlaku.
        $this->postJson('/api/auth/login', ['email' => 'kasir@test.id', 'password' => 'barubaru99'])->assertOk();
    }
}
