<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Services\StoreSettings;
use Tests\TestCase;

class SalesTest extends TestCase
{
    public function test_a_sale_calculates_totals_takes_payment_and_deducts_stock(): void
    {
        $a = $this->product(['selling_price' => 19.99, 'cost_price' => 8], stock: 10);
        $b = $this->product(['selling_price' => 0.10, 'cost_price' => 0.04], stock: 10);

        $response = $this->actingAs($this->staff())
            ->postJson('/api/sales', $this->salePayload([[$a, 3], [$b, 3]], 70))
            ->assertCreated()
            ->assertJsonPath('data.subtotal', '60.27')
            ->assertJsonPath('data.total', '60.27')
            ->assertJsonPath('data.age_check_status', 'verified')
            ->assertJsonPath('data.payments.0.change_given', '9.73')
            ->assertJsonPath('data.payments.0.amount', '60.27')
            ->assertJsonCount(2, 'data.items')
            ->assertJsonMissingPath('data.cost_total');

        $this->assertMatchesRegularExpression('/^SAL-\d{8}-0001$/', $response->json('data.transaction_number'));
        $this->assertSame(7, $a->fresh()->quantity);
        $this->assertSame(7, $b->fresh()->quantity);
        $this->assertSame('24.12', Sale::query()->value('cost_total'));
        $this->assertDatabaseHas('inventory_movements', ['type' => 'sale', 'quantity' => -3, 'reference_type' => 'Sale']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sale.created']);
    }

    public function test_client_prices_are_ignored(): void
    {
        $product = $this->product(['selling_price' => 10], stock: 5);
        $payload = $this->salePayload([[$product, 1]], 10);
        $payload['items'][0]['unit_price'] = 0.01;

        $this->actingAs($this->staff())->postJson('/api/sales', $payload)->assertCreated()->assertJsonPath('data.total', '10.00');
    }

    public function test_transaction_numbers_increase(): void
    {
        $product = $this->product(stock: 5);
        $this->actingAs($this->staff());

        $first = $this->postJson('/api/sales', $this->salePayload([[$product, 1]], 10))->json('data.transaction_number');
        $second = $this->postJson('/api/sales', $this->salePayload([[$product, 1]], 10))->json('data.transaction_number');

        $this->assertStringEndsWith('-0001', $first);
        $this->assertStringEndsWith('-0002', $second);
    }

    public function test_nothing_is_saved_when_one_line_lacks_stock(): void
    {
        $enough = $this->product(stock: 5);
        $short = $this->product(stock: 1);

        $this->actingAs($this->staff())->postJson('/api/sales', $this->salePayload([[$enough, 2], [$short, 2]], 40))
            ->assertUnprocessable();

        $this->assertSame(5, $enough->fresh()->quantity);
        $this->assertSame(1, $short->fresh()->quantity);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseMissing('inventory_movements', ['type' => 'sale']);
    }

    public function test_restricted_products_need_age_verification(): void
    {
        $product = $this->product(stock: 5);
        $payload = $this->salePayload([[$product, 1]], 10);
        unset($payload['age_verification']);

        $this->actingAs($this->staff())->postJson('/api/sales', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('age_verification');
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_an_underage_customer_is_refused_and_the_refusal_is_logged(): void
    {
        $product = $this->product(stock: 5);
        $payload = $this->salePayload([[$product, 1]], 10, ['age_verification' => [
            // One day short of the minimum age of 21.
            'date_of_birth' => now()->subYears(21)->addDay()->toDateString(), 'id_type' => 'passport', 'confirmed' => true,
        ]]);

        $this->actingAs($this->admin())->postJson('/api/sales', $payload)->assertUnprocessable();

        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(5, $product->fresh()->quantity);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sale.age_refused']);
    }

    public function test_a_customer_on_their_birthday_is_accepted_and_the_birth_date_is_not_stored(): void
    {
        $product = $this->product(stock: 5);
        $birth = now()->subYears(21)->toDateString();

        $this->actingAs($this->staff())->postJson('/api/sales', $this->salePayload([[$product, 1]], 10, [
            'age_verification' => ['date_of_birth' => $birth, 'id_type' => 'drivers_license', 'confirmed' => true],
        ]))->assertCreated()->assertJsonPath('data.min_age_applied', 21);

        $stored = json_encode([Sale::query()->first()->toArray(), \App\Models\AuditLog::query()->get()->toArray()]);
        $this->assertStringNotContainsString($birth, $stored);
    }

    public function test_unrestricted_products_need_no_verification(): void
    {
        $cable = $this->product(['age_restricted' => false], stock: 3);
        $payload = $this->salePayload([[$cable, 1]], 10);
        unset($payload['age_verification']);

        $this->actingAs($this->staff())->postJson('/api/sales', $payload)
            ->assertCreated()->assertJsonPath('data.age_check_status', 'not_required');
    }

    public function test_discounts_require_permission_reason_and_respect_the_role_limit(): void
    {
        $product = $this->product(['selling_price' => 100], stock: 10);
        $discount = fn (float $value, ?string $reason = 'Loyalty') => [
            'discount' => ['type' => 'percent', 'value' => $value, 'reason' => $reason],
        ];

        $this->actingAs($this->staff())->postJson('/api/sales', $this->salePayload([[$product, 1]], 100, $discount(5)))->assertForbidden();

        $this->actingAs($this->manager());
        $this->postJson('/api/sales', $this->salePayload([[$product, 1]], 100, $discount(25)))->assertUnprocessable();
        $this->postJson('/api/sales', $this->salePayload([[$product, 1]], 100, $discount(10, null)))->assertUnprocessable();
        $this->postJson('/api/sales', $this->salePayload([[$product, 1]], 90, $discount(10)))
            ->assertCreated()->assertJsonPath('data.discount_amount', '10.00')->assertJsonPath('data.total', '90.00');

        app(StoreSettings::class)->update(['discounts_enabled' => false]);
        $this->postJson('/api/sales', $this->salePayload([[$product, 1]], 95, $discount(5)))->assertUnprocessable();
    }

    public function test_discount_is_allocated_to_lines_without_rounding_drift(): void
    {
        $products = [$this->product(['selling_price' => 3.33], 5), $this->product(['selling_price' => 3.33], 5), $this->product(['selling_price' => 3.34], 5)];

        $this->actingAs($this->admin())->postJson('/api/sales', $this->salePayload(
            array_map(fn ($p) => [$p, 1], $products), 9,
            ['discount' => ['type' => 'amount', 'value' => 1, 'reason' => 'Promo']],
        ))->assertCreated()->assertJsonPath('data.total', '9.00');

        $sale = Sale::query()->with('items')->first();
        $this->assertEqualsWithDelta(1.00, $sale->items->sum('discount_amount'), 0.0001);
        $this->assertEqualsWithDelta(9.00, $sale->items->sum('net_total'), 0.0001);
    }

    public function test_tax_is_added_after_the_discount(): void
    {
        app(StoreSettings::class)->update(['tax_rate' => 12.0]);
        $product = $this->product(['selling_price' => 50], stock: 5);

        $this->actingAs($this->admin())->postJson('/api/sales', $this->salePayload([[$product, 2]], 100.8,
            ['discount' => ['type' => 'percent', 'value' => 10, 'reason' => 'Promo']]))
            ->assertCreated()->assertJsonPath('data.tax_amount', '10.80')->assertJsonPath('data.total', '100.80');
    }

    public function test_payments_must_cover_the_total_and_only_cash_gives_change(): void
    {
        $product = $this->product(['selling_price' => 30], stock: 5);
        $this->actingAs($this->staff());

        $this->postJson('/api/sales', $this->salePayload([[$product, 1]], 29.99))->assertUnprocessable();
        $this->postJson('/api/sales', $this->salePayload([[$product, 1]], 31, [
            'payments' => [['method' => 'card', 'amount' => 31]],
        ]))->assertUnprocessable();

        $this->postJson('/api/sales', $this->salePayload([[$product, 1]], 30, [
            'payments' => [['method' => 'card', 'amount' => 20], ['method' => 'cash', 'amount' => 20]],
        ]))->assertCreated()->assertJsonPath('data.payments.1.amount', '10.00')->assertJsonPath('data.payments.1.change_given', '10.00');
    }

    public function test_submitting_the_same_sale_twice_charges_once(): void
    {
        $product = $this->product(stock: 5);
        $payload = $this->salePayload([[$product, 1]], 10);
        $this->actingAs($this->staff());

        $first = $this->postJson('/api/sales', $payload)->assertCreated();
        $this->postJson('/api/sales', $payload)->assertOk()->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertDatabaseCount('sales', 1);
        $this->assertSame(4, $product->fresh()->quantity);
    }

    public function test_inactive_products_cannot_be_sold(): void
    {
        $product = $this->product(['status' => 'inactive'], stock: 5);

        $this->actingAs($this->staff())->postJson('/api/sales', $this->salePayload([[$product, 1]], 10))->assertUnprocessable();
    }

    public function test_voiding_restores_stock_to_the_original_batches_once(): void
    {
        $product = $this->product(stock: 5, expiry: now()->addYear()->toDateString());
        $manager = $this->manager();
        $id = $this->actingAs($manager)->postJson('/api/sales', $this->salePayload([[$product, 2]], 20))->json('data.id');

        $this->actingAs($this->staff())->postJson("/api/sales/{$id}/void", ['reason' => 'Wrong item'])->assertForbidden();
        $this->actingAs($manager)->postJson("/api/sales/{$id}/void", ['reason' => 'Wrong item'])
            ->assertOk()->assertJsonPath('data.status', 'voided');
        $this->postJson("/api/sales/{$id}/void", ['reason' => 'Wrong item'])->assertUnprocessable();

        $this->assertSame(5, $product->fresh()->quantity);
        $this->assertSame(5, $product->batches()->value('quantity'));
        $this->assertDatabaseHas('inventory_movements', ['type' => 'sale_void', 'quantity' => 2]);
        $this->artisan('vshop:verify-stock')->assertSuccessful();
    }

    public function test_staff_only_see_their_own_transactions(): void
    {
        $product = $this->product(stock: 5);
        $other = $this->staff();
        $id = $this->actingAs($other)->postJson('/api/sales', $this->salePayload([[$product, 1]], 10))->json('data.id');

        $this->actingAs($this->staff());
        $this->getJson('/api/sales')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/sales/{$id}")->assertForbidden();
        $this->actingAs($this->manager())->getJson('/api/sales')->assertJsonCount(1, 'data');
    }

    public function test_history_can_be_filtered_by_date_and_method(): void
    {
        $product = $this->product(stock: 5);
        $this->actingAs($this->admin());
        $this->postJson('/api/sales', $this->salePayload([[$product, 1]], 10))->assertCreated();

        $today = now()->toDateString();
        $this->getJson("/api/sales?from={$today}&to={$today}&payment_method=cash")->assertJsonCount(1, 'data')->assertJsonPath('totals.total', 10);
        $this->getJson('/api/sales?payment_method=card')->assertJsonCount(0, 'data');
        $this->getJson('/api/sales?to='.now()->subDay()->toDateString())->assertJsonCount(0, 'data');
    }
}
