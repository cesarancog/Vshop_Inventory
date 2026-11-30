<?php

namespace Tests\Feature;

use App\Models\Forecast;
use App\Models\Product;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ForecastTest extends TestCase
{
    /** Sell $perDay units every day for the given number of days up to yesterday. */
    private function history(int $days, callable $perDay): Product
    {
        $end = Carbon::now();
        $this->travelTo($end->copy()->subDays($days)->setTime(8, 0));
        $product = $this->product(['min_stock_level' => 5], stock: 2000);
        $this->actingAs($this->admin());

        for ($i = $days; $i >= 1; $i--) {
            $this->travelTo($end->copy()->subDays($i)->setTime(12, 0));
            $quantity = $perDay($i);

            if ($quantity > 0) {
                $this->postJson('/api/sales', $this->salePayload([[$product, $quantity]], $quantity * 10))->assertCreated();
            }
        }

        $this->travelTo($end);

        return $product;
    }

    public function test_no_prediction_is_made_without_enough_history(): void
    {
        $product = $this->history(10, fn () => 2);

        $this->postJson('/api/analytics/generate', ['horizon' => 30])->assertOk();

        $forecast = Forecast::query()->where('product_id', $product->id)->first();
        $this->assertSame('insufficient_data', $forecast->status);
        $this->assertNull($forecast->forecast_quantity);
        $this->assertNull($forecast->suggested_order_quantity);
        $this->assertStringContainsString('Not enough data', $forecast->message);

        $this->getJson('/api/analytics?horizon=30')->assertOk()
            ->assertJsonPath('store.status', 'insufficient_data')
            ->assertJsonCount(0, 'predicted_best_sellers')
            ->assertJsonPath('insufficient_count', 1);
    }

    public function test_steady_demand_is_forecast_close_to_the_actual_rate(): void
    {
        $product = $this->history(60, fn () => 3);

        $this->postJson('/api/analytics/generate', ['horizon' => 30])->assertOk();

        $forecast = Forecast::query()->where('product_id', $product->id)->first();
        $this->assertSame('ok', $forecast->status);
        $this->assertEqualsWithDelta(90, $forecast->forecast_quantity, 3);
        $this->assertEqualsWithDelta(900, $forecast->forecast_revenue, 30);
        $this->assertSame('stable', $forecast->trend);
        $this->assertCount(30, $forecast->daily_forecast);
        $this->assertSame(now()->toDateString(), $forecast->daily_forecast[0]['date']);

        $this->getJson("/api/analytics/products/{$product->id}?horizon=30")->assertOk()->assertJsonCount(60, 'history');
    }

    public function test_declining_demand_is_flagged(): void
    {
        $product = $this->history(70, fn (int $daysAgo) => $daysAgo > 28 ? 6 : 2);

        $this->postJson('/api/analytics/generate', ['horizon' => 7])->assertOk();

        $forecast = Forecast::query()->where('product_id', $product->id)->first();
        $this->assertSame('declining', $forecast->trend);
        $this->assertLessThan(-50, $forecast->change_percent);
        $this->getJson('/api/analytics?horizon=7')->assertJsonCount(1, 'declining');
    }

    public function test_restock_suggestion_covers_lead_time_and_review_period(): void
    {
        $product = $this->history(60, fn () => 3);
        $supplier = $this->supplier(['lead_time_days' => 7]);
        $product->update(['supplier_id' => $supplier->id]);

        $this->postJson('/api/inventory/adjustments', [
            'product_id' => $product->id, 'counted_quantity' => 10, 'reason' => 'count_correction',
        ])->assertCreated();
        $this->postJson('/api/analytics/generate', ['horizon' => 30])->assertOk();

        $forecast = Forecast::query()->where('product_id', $product->id)->first();
        $this->assertTrue($forecast->needs_restock);
        // 21 days at 3 per day = 63 units, less the 10 on hand.
        $this->assertEqualsWithDelta(53, $forecast->suggested_order_quantity, 4);
    }

    public function test_generating_twice_replaces_the_previous_forecast(): void
    {
        $this->history(30, fn () => 1);

        $this->postJson('/api/analytics/generate', ['horizon' => 30])->assertOk();
        $this->postJson('/api/analytics/generate', ['horizon' => 30])->assertOk();

        // One product row and one store row.
        $this->assertDatabaseCount('forecasts', 2);
        $this->postJson('/api/analytics/generate', ['horizon' => 45])->assertUnprocessable();
    }
}
