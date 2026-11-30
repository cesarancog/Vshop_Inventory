<?php

namespace Tests;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected const PASSWORD = 'Test-Password-123';

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // Only Feature tests touch the database; roles are required reference data.
        $this->seed(RolePermissionSeeder::class);
    }

    protected function user(string $role = Role::ADMIN, array $attributes = []): User
    {
        $n = ++$this->sequence;
        $user = new User(['name' => ucfirst($role)." {$n}", 'email' => "{$role}{$n}@example.test", 'password' => self::PASSWORD]);
        $user->role_id = Role::query()->where('slug', $role)->value('id');
        $user->is_active = $attributes['is_active'] ?? true;
        $user->save();

        return $user;
    }

    protected function admin(): User
    {
        return $this->user(Role::ADMIN);
    }

    protected function manager(): User
    {
        return $this->user(Role::MANAGER);
    }

    protected function staff(): User
    {
        return $this->user(Role::STAFF);
    }

    /** A product with optional opening stock created through the inventory service. */
    protected function product(array $attributes = [], int $stock = 0, ?string $expiry = null): Product
    {
        $n = ++$this->sequence;
        $category = Category::firstOrCreate(['slug' => 'devices'], ['name' => 'Vape Devices', 'age_restricted' => true]);

        $product = Product::create($attributes + [
            'sku' => "SKU-{$n}",
            'name' => "Product {$n}",
            'category_id' => $category->id,
            'cost_price' => 4,
            'selling_price' => 10,
            'min_stock_level' => 2,
            'status' => 'active',
            'tracks_expiry' => $expiry !== null,
            'age_restricted' => true,
        ]);

        if ($stock > 0) {
            app(InventoryService::class)->receive($product->id, $stock, [
                'user_id' => $this->admin()->id,
                'type' => 'opening',
                'expiry_date' => $expiry,
            ]);
        }

        return $product->refresh();
    }

    protected function supplier(array $attributes = []): Supplier
    {
        return Supplier::create($attributes + ['name' => 'Supplier '.(++$this->sequence), 'lead_time_days' => 5]);
    }

    /** A valid sale request body for [product, quantity] pairs. */
    protected function salePayload(array $lines, float $paid, array $overrides = []): array
    {
        return array_replace([
            'idempotency_key' => (string) Str::uuid(),
            'items' => array_map(fn ($line) => ['product_id' => $line[0]->id, 'quantity' => $line[1]], $lines),
            'payments' => [['method' => 'cash', 'amount' => $paid]],
            'age_verification' => ['date_of_birth' => '1990-05-01', 'id_type' => 'passport', 'confirmed' => true],
        ], $overrides);
    }
}
