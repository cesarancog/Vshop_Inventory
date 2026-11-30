<?php

namespace Tests\Feature;

use Tests\TestCase;

class PurchaseAndSupplierTest extends TestCase
{
    public function test_a_supplier_can_be_registered_and_edited(): void
    {
        $this->actingAs($this->manager());
        $body = ['name' => 'Acme Supply', 'email' => 'a@acme.example', 'lead_time_days' => 4, 'is_active' => true];

        $id = $this->postJson('/api/suppliers', $body)->assertCreated()->json('data.id');
        $this->postJson('/api/suppliers', $body)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->putJson("/api/suppliers/{$id}", ['name' => 'Acme Wholesale'] + $body)->assertOk();
        $this->assertDatabaseHas('suppliers', ['id' => $id, 'name' => 'Acme Wholesale']);
    }

    public function test_deliveries_update_stock_cost_status_and_history(): void
    {
        $supplier = $this->supplier();
        $product = $this->product(['cost_price' => 2], stock: 10);
        $manager = $this->manager();

        $order = $this->actingAs($manager)->postJson('/api/purchases', [
            'supplier_id' => $supplier->id, 'order_date' => now()->toDateString(), 'status' => 'draft',
            'items' => [['product_id' => $product->id, 'quantity' => 30, 'unit_cost' => 4]],
        ])->assertCreated()->assertJsonPath('data.total', '120.00');

        $id = $order->json('data.id');
        $item = $order->json('data.items.0.id');
        $receive = fn (int $quantity) => $this->postJson("/api/purchases/{$id}/receive", [
            'items' => [['purchase_item_id' => $item, 'quantity' => $quantity]],
        ]);

        // Drafts cannot be received.
        $receive(1)->assertUnprocessable();
        $this->postJson("/api/purchases/{$id}/order")->assertOk()->assertJsonPath('data.status', 'ordered');

        // Staff may receive goods but do not see costs.
        $this->actingAs($this->staff());
        $receive(10)->assertOk()->assertJsonPath('data.status', 'partial')->assertJsonMissingPath('data.items.0.unit_cost');

        $this->actingAs($manager);
        $receive(21)->assertUnprocessable();
        $this->assertSame(20, $product->fresh()->quantity);
        $this->assertSame('3.00', $product->fresh()->cost_price);

        $receive(20)->assertOk()->assertJsonPath('data.status', 'received')->assertJsonCount(2, 'deliveries');
        $this->assertSame(40, $product->fresh()->quantity);
        $receive(1)->assertUnprocessable();
        $this->postJson("/api/purchases/{$id}/cancel")->assertUnprocessable();

        $this->getJson("/api/suppliers/{$supplier->id}")->assertOk()
            ->assertJsonPath('summary.units_delivered', 30)
            ->assertJsonCount(2, 'deliveries')
            ->assertJsonCount(1, 'purchases');

        $this->deleteJson("/api/suppliers/{$supplier->id}")->assertUnprocessable();
    }

    public function test_a_failing_delivery_line_rolls_back_the_whole_delivery(): void
    {
        $supplier = $this->supplier();
        $plain = $this->product();
        $dated = $this->product(['tracks_expiry' => true]);

        $order = $this->actingAs($this->manager())->postJson('/api/purchases', [
            'supplier_id' => $supplier->id, 'order_date' => now()->toDateString(), 'status' => 'ordered',
            'items' => [
                ['product_id' => $plain->id, 'quantity' => 5, 'unit_cost' => 1],
                ['product_id' => $dated->id, 'quantity' => 5, 'unit_cost' => 1],
            ],
        ])->assertCreated();

        $lines = collect($order->json('data.items'))->map(fn ($i) => ['purchase_item_id' => $i['id'], 'quantity' => 5])->all();

        // The expiry date for the second product is missing.
        $this->postJson('/api/purchases/'.$order->json('data.id').'/receive', ['items' => $lines])->assertUnprocessable();

        $this->assertSame(0, $plain->fresh()->quantity);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseHas('purchases', ['status' => 'ordered']);
    }
}
