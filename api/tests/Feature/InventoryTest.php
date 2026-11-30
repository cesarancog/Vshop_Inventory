<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Services\InventoryService;
use LogicException;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    public function test_creating_a_product_records_opening_stock(): void
    {
        $category = $this->product()->category_id;

        $response = $this->actingAs($this->manager())->postJson('/api/products', [
            'sku' => 'NEW-1', 'name' => 'New device', 'category_id' => $category, 'cost_price' => 12.5, 'selling_price' => 25,
            'min_stock_level' => 3, 'status' => 'active', 'tracks_expiry' => false, 'age_restricted' => true, 'initial_quantity' => 8,
        ])->assertCreated()->assertJsonPath('data.quantity', 8);

        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $response->json('data.id'), 'type' => 'opening', 'quantity' => 8, 'quantity_after' => 8,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'product.created']);
    }

    public function test_product_input_is_validated(): void
    {
        $existing = $this->product();

        $this->actingAs($this->manager())->postJson('/api/products', [
            'sku' => $existing->sku, 'name' => '', 'category_id' => 999, 'cost_price' => -1, 'selling_price' => 0,
            'min_stock_level' => -2, 'status' => 'weird',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'sku', 'name', 'category_id', 'cost_price', 'selling_price', 'min_stock_level', 'status',
        ]);
    }

    public function test_quantity_cannot_be_changed_by_editing_a_product(): void
    {
        $product = $this->product(stock: 5);

        $this->actingAs($this->manager())->putJson("/api/products/{$product->id}", [
            'sku' => $product->sku, 'name' => 'Renamed', 'category_id' => $product->category_id, 'cost_price' => 4,
            'selling_price' => 11, 'min_stock_level' => 1, 'status' => 'active', 'tracks_expiry' => false,
            'age_restricted' => true, 'quantity' => 500,
        ])->assertOk()->assertJsonPath('data.quantity', 5)->assertJsonPath('data.name', 'Renamed');
    }

    public function test_products_with_history_are_archived_instead_of_deleted(): void
    {
        $used = $this->product(stock: 1);
        $unused = $this->product();
        $this->actingAs($this->manager());

        $this->deleteJson("/api/products/{$used->id}")->assertOk()->assertJsonPath('archived', true);
        $this->deleteJson("/api/products/{$unused->id}")->assertOk()->assertJsonPath('archived', false);

        $this->assertDatabaseHas('products', ['id' => $used->id, 'status' => 'archived']);
        $this->assertDatabaseMissing('products', ['id' => $unused->id]);
    }

    public function test_search_treats_wildcards_and_quotes_literally(): void
    {
        $this->product(['name' => '100% Cotton']);
        $this->product(['name' => 'Cable']);
        $this->actingAs($this->staff());

        $this->getJson('/api/products?search='.urlencode('%'))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/products?search='.urlencode("' OR 1=1 --"))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/products?sort='.urlencode('name; DROP TABLE products'))->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_stock_in_updates_quantity_and_weighted_average_cost(): void
    {
        $product = $this->product(['cost_price' => 4], stock: 10);

        $this->actingAs($this->manager())->postJson('/api/inventory/stock-in', [
            'product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 6, 'reason' => 'supplier_delivery',
        ])->assertCreated();

        $product->refresh();
        $this->assertSame(20, $product->quantity);
        $this->assertSame('5.00', $product->cost_price);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'stock_in', 'quantity_before' => 10, 'quantity_after' => 20]);
    }

    public function test_stock_cannot_go_negative(): void
    {
        $product = $this->product(stock: 3);

        $this->actingAs($this->manager())->postJson('/api/inventory/stock-out', [
            'product_id' => $product->id, 'quantity' => 4, 'reason' => 'damaged',
        ])->assertUnprocessable()->assertJsonValidationErrors('quantity');

        $this->assertSame(3, $product->fresh()->quantity);
        $this->assertSame(1, InventoryMovement::query()->where('product_id', $product->id)->count());

        $this->postJson('/api/inventory/adjustments', [
            'product_id' => $product->id, 'counted_quantity' => -1, 'reason' => 'count_correction',
        ])->assertUnprocessable();
    }

    public function test_an_adjustment_is_recorded_with_its_difference(): void
    {
        $product = $this->product(stock: 10);

        $this->actingAs($this->manager())->postJson('/api/inventory/adjustments', [
            'product_id' => $product->id, 'counted_quantity' => 7, 'reason' => 'lost',
        ])->assertCreated()->assertJsonPath('data.difference', -3);

        $this->assertSame(7, $product->fresh()->quantity);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'adjustment', 'quantity' => -3]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'stock.adjusted']);
    }

    public function test_the_ledger_is_append_only(): void
    {
        $product = $this->product(stock: 2);

        $this->expectException(LogicException::class);
        $product->movements()->first()->update(['quantity' => 99]);
    }

    public function test_expiring_stock_is_consumed_first_expired_first_out(): void
    {
        $inventory = app(InventoryService::class);
        $user = $this->admin()->id;
        $product = $this->product(['tracks_expiry' => true]);

        $inventory->receive($product->id, 5, ['user_id' => $user, 'type' => 'stock_in', 'batch_code' => 'LATE', 'expiry_date' => now()->addYear()->toDateString()]);
        $inventory->receive($product->id, 3, ['user_id' => $user, 'type' => 'stock_in', 'batch_code' => 'SOON', 'expiry_date' => now()->addMonth()->toDateString()]);

        $movements = $inventory->issue($product->id, 4, ['user_id' => $user, 'type' => 'stock_out']);

        $this->assertCount(2, $movements);
        $this->assertSame(0, $product->batches()->where('batch_code', 'SOON')->value('quantity'));
        $this->assertSame(4, $product->batches()->where('batch_code', 'LATE')->value('quantity'));
        $this->assertSame(4, $product->fresh()->quantity);
    }

    public function test_expired_stock_cannot_be_issued_for_sale_but_can_be_written_off(): void
    {
        $inventory = app(InventoryService::class);
        $user = $this->admin()->id;
        $product = $this->product(stock: 4, expiry: now()->addDays(2)->toDateString());

        $this->travel(5)->days();

        try {
            $inventory->issue($product->id, 1, ['user_id' => $user, 'type' => 'sale']);
            $this->fail('Expired stock was issued.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('not expired', $e->getMessage());
        }

        $inventory->issue($product->id, 4, ['user_id' => $user, 'type' => 'stock_out', 'allow_expired' => true, 'reason' => 'expired']);
        $this->assertSame(0, $product->fresh()->quantity);
    }

    public function test_expiry_date_is_required_and_must_not_be_past(): void
    {
        $product = $this->product(['tracks_expiry' => true]);
        $this->actingAs($this->manager());

        $body = ['product_id' => $product->id, 'quantity' => 1, 'reason' => 'supplier_delivery'];
        $this->postJson('/api/inventory/stock-in', $body)->assertUnprocessable()->assertJsonValidationErrors('expiry_date');
        $this->postJson('/api/inventory/stock-in', $body + ['expiry_date' => now()->subDay()->toDateString()])->assertUnprocessable();
        $this->assertSame(0, $product->fresh()->quantity);
    }

    public function test_alerts_list_low_and_out_of_stock_products(): void
    {
        $low = $this->product(['min_stock_level' => 5], stock: 2);
        $out = $this->product();
        $this->product(['min_stock_level' => 1], stock: 9);

        $this->actingAs($this->staff())->getJson('/api/inventory/alerts')->assertOk()
            ->assertJsonCount(1, 'low_stock')->assertJsonPath('low_stock.0.id', $low->id)
            ->assertJsonCount(1, 'out_of_stock')->assertJsonPath('out_of_stock.0.id', $out->id);
    }

    public function test_the_integrity_command_passes_and_detects_tampering(): void
    {
        $product = $this->product(stock: 5);
        $this->artisan('vshop:verify-stock')->assertSuccessful();

        Product::query()->whereKey($product->id)->update(['quantity' => 9]);
        $this->artisan('vshop:verify-stock')->assertFailed();
    }
}
