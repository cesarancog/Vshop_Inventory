<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    public function test_an_admin_manages_users_and_changes_are_audited_without_passwords(): void
    {
        $this->actingAs($this->admin());
        $role = Role::query()->where('slug', Role::STAFF)->value('id');
        $body = ['name' => 'New Person', 'email' => 'new@example.test', 'password' => 'Strong-Pass-789', 'role_id' => $role, 'is_active' => true];

        $this->postJson('/api/users', ['password' => 'short'] + $body)->assertUnprocessable()->assertJsonValidationErrors('password');
        $id = $this->postJson('/api/users', $body)->assertCreated()->assertJsonMissingPath('data.password')->json('data.id');
        $this->putJson("/api/users/{$id}", ['is_active' => false, 'password' => 'Replaced-Pass-1'] + $body)->assertOk();

        $this->assertDatabaseHas('users', ['id' => $id, 'is_active' => false]);
        $log = $this->getJson('/api/audit-logs?action=user')->assertOk()->getContent();
        $this->assertStringContainsString('user.created', $log);
        $this->assertStringNotContainsString('Strong-Pass-789', $log);
        $this->assertStringNotContainsString('Replaced-Pass-1', $log);
        $this->assertStringNotContainsString('$2y$', $log);
    }

    public function test_the_last_administrator_cannot_be_removed(): void
    {
        $admin = $this->admin();
        $staffRole = Role::query()->where('slug', Role::STAFF)->value('id');

        $this->actingAs($admin)->putJson("/api/users/{$admin->id}", [
            'name' => $admin->name, 'email' => $admin->email, 'role_id' => $staffRole, 'is_active' => true,
        ])->assertUnprocessable();

        $this->assertTrue($admin->fresh()->isAdmin());
    }

    public function test_role_permissions_can_be_changed_but_not_escalated(): void
    {
        $this->actingAs($this->admin());
        $staff = Role::query()->where('slug', Role::STAFF)->first();
        $admin = Role::query()->where('slug', Role::ADMIN)->first();
        $user = $this->staff();

        $this->putJson("/api/roles/{$staff->id}", ['max_discount_percent' => 0, 'permissions' => ['users.manage']])->assertUnprocessable();
        $this->putJson("/api/roles/{$admin->id}", ['max_discount_percent' => 0, 'permissions' => []])->assertUnprocessable();
        $this->putJson("/api/roles/{$staff->id}", ['max_discount_percent' => 5, 'permissions' => ['reports.view']])->assertOk();

        $this->actingAs($user->fresh())->getJson('/api/reports/sales')->assertOk();
        $this->actingAs($user->fresh())->getJson('/api/dashboard')->assertForbidden();
    }

    public function test_settings_are_validated_saved_and_audited(): void
    {
        $this->actingAs($this->admin());
        $body = [
            'store_name' => 'Cloud Corner', 'currency_code' => 'PHP', 'minimum_age' => 18, 'tax_rate' => 12,
            'discounts_enabled' => false, 'expiry_warning_days' => 30,
        ];

        $this->putJson('/api/settings', ['minimum_age' => 10, 'currency_code' => 'peso'] + $body)->assertUnprocessable();
        $this->putJson('/api/settings', $body)->assertOk()->assertJsonPath('data.minimum_age', 18);
        $this->getJson('/api/me')->assertJsonPath('settings.store_name', 'Cloud Corner')->assertJsonPath('settings.discounts_enabled', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated']);
    }

    public function test_categories_in_use_cannot_be_deleted(): void
    {
        $product = $this->product();
        $this->actingAs($this->manager());

        $this->deleteJson("/api/categories/{$product->category_id}")->assertUnprocessable();
        $id = $this->postJson('/api/categories', ['name' => 'Spare Parts', 'age_restricted' => false, 'is_active' => true])
            ->assertCreated()->json('data.id');
        $this->deleteJson("/api/categories/{$id}")->assertNoContent();
    }

    public function test_images_are_validated_re_encoded_and_served(): void
    {
        Storage::fake('public');
        $product = $this->product();
        $this->actingAs($this->manager());
        $url = "/api/products/{$product->id}/image";

        // A script renamed to look like a picture.
        $this->postJson($url, ['image' => UploadedFile::fake()->createWithContent('evil.jpg', '<?php echo 1;')])->assertUnprocessable();
        $this->postJson($url, ['image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])->assertUnprocessable();

        $this->postJson($url, ['image' => UploadedFile::fake()->image('photo.png', 1600, 800)])->assertOk();

        $path = $product->fresh()->image_path;
        $this->assertMatchesRegularExpression('#^products/[0-9a-f\-]{36}\.(webp|png)$#', $path);
        Storage::disk('public')->assertExists($path);
        [$width] = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame(1000, $width);

        $this->get('/media/'.$path)->assertOk();
        $this->get('/media/products/..%2F..%2F.env')->assertDontSee('APP_KEY');

        $this->deleteJson($url)->assertOk()->assertJsonPath('data.image_url', null);
        Storage::disk('public')->assertMissing($path);
    }
}
