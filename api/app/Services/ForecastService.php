<?php

namespace App\Services;

use App\Models\Forecast;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Services\Forecasting\DemandForecaster;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns sales history into stored forecasts and restock suggestions.
 *
 * History ends yesterday (today is incomplete). A product with too little
 * history gets an "insufficient_data" record and no predicted numbers.
 */
class ForecastService
{
    public const HORIZONS = [7, 30, 90];

    public function __construct(private readonly DemandForecaster $forecaster) {}

    /** Recalculate forecasts for every active product and for the store total. */
    public function generate(int $horizon): int
    {
        $config = config('vshop.forecasting');
        $end = now()->subDay()->startOfDay();
        $start = $end->copy()->subDays($config['max_history_days'] - 1);
        $generatedAt = now();

        $products = Product::query()->with('supplier')->where('status', 'active')->get();
        $sales = $this->dailyProductSales($start, $end);
        $movements = $this->dailyMovements($start);
        $firstSeen = InventoryMovement::query()->groupBy('product_id')
            ->selectRaw('product_id, MIN(occurred_at) as first_at')->pluck('first_at', 'product_id');

        $onOrder = PurchaseItem::query()
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereIn('purchases.status', ['ordered', 'partial'])
            ->groupBy('purchase_items.product_id')
            ->selectRaw('purchase_items.product_id, SUM(quantity_ordered - quantity_received) as units')
            ->pluck('units', 'product_id');

        $expired = StockBatch::query()->where('quantity', '>', 0)
            ->whereDate('expiry_date', '<', now()->toDateString())
            ->groupBy('product_id')->selectRaw('product_id, SUM(quantity) as units')->pluck('units', 'product_id');

        $rows = [];

        foreach ($products as $product) {
            $sold = $sales->get($product->id, collect());
            $from = $this->historyStart($firstSeen[$product->id] ?? $product->created_at, $sold, $start);
            $series = $this->availabilitySeries($product, $sold, $movements->get($product->id, collect()), $from, $end);
            $stock = max(0, $product->quantity - (int) ($expired[$product->id] ?? 0));

            $rows[] = $this->productRow($product, $series, $horizon, $stock, (int) ($onOrder[$product->id] ?? 0), $generatedAt);
        }

        $rows[] = $this->storeRow($start, $end, $horizon, $generatedAt);

        DB::transaction(function () use ($rows, $horizon) {
            Forecast::query()->where('horizon_days', $horizon)->delete();

            foreach ($rows as $row) {
                Forecast::create($row);
            }
        });

        return count($rows);
    }

    /** Actual daily sales, used to draw history next to the forecast. */
    public function actualSeries(?int $productId, int $days = 120): array
    {
        $end = now()->subDay()->startOfDay();
        $start = $end->copy()->subDays($days - 1);

        if ($productId) {
            $firstAt = InventoryMovement::query()->where('product_id', $productId)->min('occurred_at');
            $sales = $this->dailyProductSales($start, $end, $productId)->get($productId, collect());
        } else {
            $firstAt = Sale::query()->completed()->min('sold_at');
            $sales = $this->dailyStoreSales($start, $end);
        }

        if (! $firstAt) {
            return [];
        }

        $start = $start->max(Carbon::parse($firstAt)->startOfDay());
        $out = [];

        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $row = $sales->get($day->toDateString());
            $out[] = [
                'date' => $day->toDateString(),
                'quantity' => (int) ($row->units ?? 0),
                'revenue' => round((float) ($row->revenue ?? 0), 2),
            ];
        }

        return $out;
    }

    /** Observed weekday and month patterns across the whole store. */
    public function seasonality(): array
    {
        $end = now()->subDay()->startOfDay();
        $first = Sale::query()->completed()->min('sold_at');

        if (! $first) {
            return ['weekday' => [], 'monthly' => [], 'history_days' => 0, 'annual_pattern_reliable' => false];
        }

        $start = Carbon::parse($first)->startOfDay();
        $sales = $this->dailyStoreSales($start, $end);
        $weekdays = [];
        $months = [];

        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $units = (int) ($sales->get($day->toDateString())->units ?? 0);
            $weekdays[$day->dayOfWeekIso][] = $units;
            $months[$day->format('Y-m')][] = $units;
        }

        ksort($weekdays);
        $all = array_merge(...array_values($weekdays ?: [[0]]));
        $overall = $all ? array_sum($all) / count($all) : 0;
        $historyDays = count($all);

        return [
            'history_days' => $historyDays,
            // Separating a yearly season from growth needs two full cycles.
            'annual_pattern_reliable' => $historyDays >= 730,
            'weekday' => collect($weekdays)->map(fn ($values, $iso) => [
                'day' => ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$iso],
                'average_units' => round(array_sum($values) / count($values), 2),
                'index' => $overall > 0 ? round(array_sum($values) / count($values) / $overall, 2) : 0,
            ])->values(),
            'monthly' => collect($months)->map(fn ($values, $month) => [
                'month' => $month,
                'units' => array_sum($values),
                'average_daily_units' => round(array_sum($values) / count($values), 2),
                'days' => count($values),
            ])->values(),
        ];
    }

    private function productRow(Product $product, array $series, int $horizon, int $stock, int $onOrder, Carbon $generatedAt): array
    {
        $config = config('vshop.forecasting');
        $values = array_column($series, 'units');
        $historyDays = count($series);
        $salesDays = count(array_filter($values, fn ($v) => $v !== null && $v > 0));
        $totalUnits = (int) array_sum($values);

        $row = [
            'product_id' => $product->id,
            'horizon_days' => $horizon,
            'history_days' => $historyDays,
            'sales_days' => $salesDays,
            'history_units' => $totalUnits,
            'current_stock' => $stock,
            'on_order' => $onOrder,
            'generated_at' => $generatedAt,
        ] + $this->trend($values);

        if ($message = $this->insufficiency($historyDays, $salesDays)) {
            $low = $product->quantity <= $product->min_stock_level;

            return $row + [
                'status' => 'insufficient_data',
                'message' => $message.($low ? ' Flagged for restock only because stock is at or below the minimum level.' : ''),
                'needs_restock' => $low && $onOrder === 0,
            ];
        }

        $lead = $product->supplier?->lead_time_days ?? $config['default_lead_time_days'];
        $cover = $lead + $config['review_period_days'];
        $result = $this->forecaster->forecast($values, max($horizon, $cover));

        $quantity = array_sum(array_slice($result['daily'], 0, $horizon));
        $margin = 1.28 * $result['sigma'] * sqrt($horizon);

        $safety = (int) ceil($config['service_level_z'] * $result['sigma'] * sqrt($cover));
        $reorderPoint = (int) ceil(array_sum(array_slice($result['daily'], 0, $lead)) + $safety);
        $target = (int) ceil(array_sum(array_slice($result['daily'], 0, $cover)) + $safety);
        // Never suggest less than what is needed to get back above the minimum level.
        $target = max($target, $product->min_stock_level);
        $suggested = max(0, $target - $stock - $onOrder);
        $needsRestock = $suggested > 0 && $stock + $onOrder <= max($reorderPoint, $product->min_stock_level);

        return $row + [
            'status' => 'ok',
            'method' => $result['method'],
            'forecast_quantity' => round($quantity, 2),
            'forecast_lower' => round(max(0, $quantity - $margin), 2),
            'forecast_upper' => round($quantity + $margin, 2),
            'forecast_revenue' => round($quantity * (float) $product->selling_price, 2),
            'error_wape' => $result['wape'],
            'confidence' => $this->confidence($result['wape'], $historyDays, $horizon),
            'safety_stock' => $safety,
            'reorder_point' => $reorderPoint,
            'suggested_order_quantity' => $suggested,
            'needs_restock' => $needsRestock,
            'daily_forecast' => $this->dated(array_slice($result['daily'], 0, $horizon)),
        ];
    }

    private function storeRow(Carbon $start, Carbon $end, int $horizon, Carbon $generatedAt): array
    {
        $sales = $this->dailyStoreSales($start, $end);
        $first = Sale::query()->completed()->min('sold_at');
        $from = $first ? $start->copy()->max(Carbon::parse($first)->startOfDay()) : $end->copy()->addDay();
        $units = [];
        $revenue = [];

        for ($day = $from->copy(); $day->lte($end); $day->addDay()) {
            $units[] = (int) ($sales->get($day->toDateString())->units ?? 0);
            $revenue[] = (float) ($sales->get($day->toDateString())->revenue ?? 0);
        }

        $salesDays = count(array_filter($units));
        $row = [
            'product_id' => null,
            'horizon_days' => $horizon,
            'history_days' => count($units),
            'sales_days' => $salesDays,
            'history_units' => (int) array_sum($units),
            'generated_at' => $generatedAt,
        ] + $this->trend($units);

        if ($message = $this->insufficiency(count($units), $salesDays)) {
            return $row + ['status' => 'insufficient_data', 'message' => $message];
        }

        $unitResult = $this->forecaster->forecast($units, $horizon);
        $moneyResult = $this->forecaster->forecast($revenue, $horizon);
        $total = array_sum($moneyResult['daily']);
        $margin = 1.28 * $moneyResult['sigma'] * sqrt($horizon);

        $daily = $this->dated($unitResult['daily']);

        foreach ($daily as $i => &$day) {
            $day['revenue'] = round($moneyResult['daily'][$i], 2);
        }

        return $row + [
            'status' => 'ok',
            'method' => $moneyResult['method'],
            'forecast_quantity' => round(array_sum($unitResult['daily']), 2),
            'forecast_revenue' => round($total, 2),
            // For the store row the range refers to revenue.
            'forecast_lower' => round(max(0, $total - $margin), 2),
            'forecast_upper' => round($total + $margin, 2),
            'error_wape' => $moneyResult['wape'],
            'confidence' => $this->confidence($moneyResult['wape'], count($units), $horizon),
            'daily_forecast' => $daily,
        ];
    }

    private function insufficiency(int $historyDays, int $salesDays): ?string
    {
        $config = config('vshop.forecasting');

        if ($historyDays >= $config['min_history_days'] && $salesDays >= $config['min_sales_days']) {
            return null;
        }

        return "Not enough data to forecast: {$historyDays} day(s) of history with sales on {$salesDays} day(s). "
            ."Needs at least {$config['min_history_days']} days and {$config['min_sales_days']} selling days.";
    }

    /** Compare the last 28 days with the 28 before, per available day. */
    private function trend(array $values): array
    {
        $config = config('vshop.forecasting');
        $recent = array_filter(array_slice($values, -28), fn ($v) => $v !== null);
        $previous = count($values) >= 56 ? array_filter(array_slice($values, -56, 28), fn ($v) => $v !== null) : [];
        $out = [
            'recent_units' => (int) array_sum($recent),
            'previous_units' => (int) array_sum($previous),
            'trend' => 'unknown',
            'change_percent' => null,
        ];

        // Too few available days in either window would exaggerate the change.
        if (count($recent) < 14 || count($previous) < 14 || max($out['recent_units'], $out['previous_units']) < $config['trend_min_units']) {
            return $out;
        }

        $before = array_sum($previous) / count($previous);

        if ($before <= 0) {
            return ['trend' => 'rising'] + $out;
        }

        $change = (array_sum($recent) / count($recent) - $before) / $before * 100;
        $threshold = $config['trend_threshold_percent'];

        return [
            'trend' => $change <= -$threshold ? 'declining' : ($change >= $threshold ? 'rising' : 'stable'),
            'change_percent' => round(min(999999, $change), 2),
        ] + $out;
    }

    private function confidence(?float $wape, int $historyDays, int $horizon): string
    {
        if ($wape === null || $wape > 50 || $horizon > $historyDays / 2) {
            return 'low';
        }

        return $wape <= 25 && $historyDays >= 90 ? 'high' : 'medium';
    }

    private function dated(array $daily): array
    {
        $today = now()->startOfDay();

        return array_map(
            fn ($value, $i) => ['date' => $today->copy()->addDays($i)->toDateString(), 'quantity' => round($value, 3)],
            $daily,
            array_keys($daily),
        );
    }

    private function historyStart($firstSeen, Collection $sold, Carbon $windowStart): Carbon
    {
        $first = Carbon::parse($firstSeen)->startOfDay();

        if ($sold->isNotEmpty()) {
            $first = $first->min(Carbon::parse($sold->keys()->min()));
        }

        return $first->max($windowStart);
    }

    /**
     * Daily units sold, with null for days the product was out of stock all day:
     * zero sales on such a day says nothing about demand.
     *
     * @return array<int, array{date:string, units:?int}>
     */
    private function availabilitySeries(Product $product, Collection $sold, Collection $movements, Carbon $from, Carbon $to): array
    {
        // Walk backwards from the current quantity to rebuild each day's opening stock.
        $closing = $product->quantity - $movements->filter(fn ($m, $day) => $day > $to->toDateString())->sum('net');
        $series = [];

        for ($day = $to->copy(); $day->gte($from); $day->subDay()) {
            $date = $day->toDateString();
            $movement = $movements->get($date);
            $opening = $closing - (int) ($movement->net ?? 0);
            $units = (int) ($sold->get($date)->units ?? 0);
            $unavailable = $units === 0 && $opening <= 0 && (int) ($movement->added ?? 0) === 0;
            $series[] = ['date' => $date, 'units' => $unavailable ? null : $units];
            $closing = $opening;
        }

        return array_reverse($series);
    }

    /** @return Collection<int, Collection<string, object>> keyed by product then date */
    private function dailyProductSales(Carbon $start, Carbon $end, ?int $productId = null): Collection
    {
        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.sold_at', [$start, $end->copy()->endOfDay()])
            ->when($productId, fn ($q) => $q->where('sale_items.product_id', $productId))
            ->groupByRaw('sale_items.product_id, DATE(sales.sold_at)')
            ->selectRaw('sale_items.product_id, DATE(sales.sold_at) as day, SUM(sale_items.quantity) as units, SUM(sale_items.net_total) as revenue')
            ->toBase()->get()
            ->groupBy('product_id')
            ->map(fn (Collection $rows) => $rows->keyBy('day'));
    }

    private function dailyStoreSales(Carbon $start, Carbon $end): Collection
    {
        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.sold_at', [$start, $end->copy()->endOfDay()])
            ->groupByRaw('DATE(sales.sold_at)')
            ->selectRaw('DATE(sales.sold_at) as day, SUM(sale_items.quantity) as units, SUM(sale_items.net_total) as revenue')
            ->toBase()->get()->keyBy('day');
    }

    private function dailyMovements(Carbon $start): Collection
    {
        return InventoryMovement::query()
            ->where('occurred_at', '>=', $start)
            ->groupByRaw('product_id, DATE(occurred_at)')
            ->selectRaw('product_id, DATE(occurred_at) as day, SUM(quantity) as net, SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END) as added')
            ->toBase()->get()
            ->groupBy('product_id')
            ->map(fn (Collection $rows) => $rows->keyBy('day'));
    }
}
