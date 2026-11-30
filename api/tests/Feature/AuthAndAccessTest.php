<?php

namespace Tests\Feature;

use App\Models\Role;
use Tests\TestCase;

class AuthAndAccessTest extends TestCase
{
    private const SPA = ['Referer' => 'http://localhost:5173/', 'Origin' => 'http://localhost:5173'];

    public function test_a_user_can_sign_in_and_out(): void
    {
        $user = $this->admin();

        $this->withHeaders(self::SPA)->postJson('/api/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonPath('user.role.slug', Role::ADMIN)
            ->assertJsonMissingPath('user.password');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'user_id' => $user->id]);

        $this->withHeaders(self::SPA)->postJson('/api/logout')->assertNoContent();
        $this->assertGuest('web');
    }

    public function test_passwords_are_hashed(): void
    {
        $user = $this->admin();

        $this->assertNotSame(self::PASSWORD, $user->password);
        $this->assertTrue(password_verify(self::PASSWORD, $user->password));
    }

    public function test_wrong_password_and_inactive_accounts_are_rejected(): void
    {
        $user = $this->admin();
        $inactive = $this->user(Role::STAFF, ['is_active' => false]);

        $this->withHeaders(self::SPA)->postJson('/api/login', ['email' => $user->email, 'password' => 'nope'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->withHeaders(self::SPA)->postJson('/api/login', ['email' => $inactive->email, 'password' => self::PASSWORD])
            ->assertUnprocessable();
        $this->assertGuest('web');
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.failed']);
    }

    public function test_sign_in_is_rate_limited(): void
    {
        $user = $this->admin();

        foreach (range(1, 5) as $attempt) {
            $this->withHeaders(self::SPA)->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
        }

        $this->withHeaders(self::SPA)->postJson('/api/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertStatus(429);
    }

    public function test_the_api_requires_authentication(): void
    {
        foreach (['/api/me', '/api/dashboard', '/api/products', '/api/sales', '/api/users'] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }
    }

    public function test_a_deactivated_user_loses_access_immediately(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff)->getJson('/api/me')->assertOk();

        $staff->forceFill(['is_active' => false])->save();

        $this->actingAs($staff)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_staff_are_limited_to_their_permissions(): void
    {
        $product = $this->product(stock: 5);
        $this->actingAs($this->staff());

        $this->getJson('/api/users')->assertForbidden();
        $this->getJson('/api/audit-logs')->assertForbidden();
        $this->getJson('/api/reports/sales')->assertForbidden();
        $this->getJson('/api/analytics')->assertForbidden();
        $this->postJson('/api/products', [])->assertForbidden();
        $this->deleteJson("/api/products/{$product->id}")->assertForbidden();
        $this->postJson('/api/inventory/adjustments', [])->assertForbidden();
        $this->postJson('/api/suppliers', [])->assertForbidden();
        $this->putJson('/api/settings', [])->assertForbidden();
    }

    public function test_costs_are_hidden_from_staff(): void
    {
        $product = $this->product(stock: 5);

        $this->actingAs($this->staff())->getJson("/api/products/{$product->id}")
            ->assertOk()->assertJsonMissingPath('data.cost_price');
        $this->actingAs($this->staff())->getJson('/api/dashboard')
            ->assertOk()->assertJsonPath('stats.inventory_value', null);
        $this->actingAs($this->manager())->getJson("/api/products/{$product->id}")
            ->assertJsonPath('data.cost_price', 4);
    }

    public function test_managers_cannot_administer_users(): void
    {
        $this->actingAs($this->manager());

        $this->getJson('/api/users')->assertForbidden();
        $this->getJson('/api/roles')->assertForbidden();
        $this->getJson('/api/reports/sales')->assertOk();
    }

    public function test_a_user_can_change_their_password(): void
    {
        $user = $this->staff();

        $this->actingAs($user)->putJson('/api/password', [
            'current_password' => 'wrong', 'password' => 'Another-Pass-456', 'password_confirmation' => 'Another-Pass-456',
        ])->assertUnprocessable();

        $this->actingAs($user)->putJson('/api/password', [
            'current_password' => self::PASSWORD, 'password' => 'Another-Pass-456', 'password_confirmation' => 'Another-Pass-456',
        ])->assertOk();

        $this->assertTrue(password_verify('Another-Pass-456', $user->fresh()->password));
    }

    public function test_security_headers_are_sent(): void
    {
        $this->actingAs($this->admin())->getJson('/api/me')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');
    }
}
