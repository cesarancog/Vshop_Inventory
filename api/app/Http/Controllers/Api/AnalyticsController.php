<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Forecast;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\ForecastService;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnalyticsController extends Controller
{
    public function __construct(
        private readonly ForecastService $forecasts,
        private readonly ReportService $reports,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request)
    {
        $horizon = $this->horizon($request);

        $rows = Forecast::query()->where('horizon_days', $horizon)->whereNotNull('product_id')
            ->with('product:id,name,sku,image_path,category_id', 'product.category:id,name')
            ->get()
            ->map(function (Forecast $f) {
                $data = collect($f->toArray())->except(['daily_forecast', 'product', 'created_at', 'updated_at'])->all();

                return $data + [
                    'name' => $f->product->name,
                    'sku' => $f->product->sku,
                    'category' => $f->product->category?->name,
                    'image_url' => $f->product->imageUrl(),
                ];
            });

        $store = Forecast::query()->where('horizon_days', $horizon)->whereNull('product_id')->first();

        // Actual demand (not predictions) over the last 90 days.
        $demand = $this->reports->productPerformance(now()->subDays(89), now())
            ->where('units', '>', 0)->sortByDesc('units')->values()->take(25)
            ->map(fn (array $p) => collect($p)->only(['product_id', 'product', 'sku', 'category', 'units', 'transactions', 'revenue'])->all() + [
                'units_per_week' => round($p['units'] / (90 / 7), 1),
            ]);

        return response()->json([
            'horizon' => $horizon,
            'generated_at' => $store?->generated_at?->toIso8601String(),
            'store' => $store,
            'history' => $this->forecasts->actualSeries(null),
            'predicted_best_sellers' => $rows->where('status', 'ok')->sortByDesc('forecast_quantity')->values()->take(10),
            'products' => $rows->sortByDesc(fn ($r) => $r['forecast_quantity'] ?? -1)->values(),
            'declining' => $rows->where('trend', 'declining')->sortBy('change_percent')->values(),
            'restock' => $rows->where('needs_restock', true)->sortByDesc('suggested_order_quantity')->values(),
            'insufficient_count' => $rows->where('status', 'insufficient_data')->count(),
            'demand' => $demand->values(),
            'seasonality' => $this->forecasts->seasonality(),
        ]);
    }

    public function generate(Request $request)
    {
        $horizon = $this->horizon($request);
        $count = $this->forecasts->generate($horizon);
        $this->audit->log('forecast.generated', "Generated {$count} forecasts for the next {$horizon} days");

        return response()->json(['message' => 'Forecasts updated.', 'count' => $count]);
    }

    public function product(Request $request, Product $product)
    {
        $horizon = $this->horizon($request);

        return response()->json([
            'product' => $product->only(['id', 'name', 'sku', 'quantity', 'min_stock_level']),
            'history' => $this->forecasts->actualSeries($product->id),
            'forecast' => Forecast::query()->where('product_id', $product->id)->where('horizon_days', $horizon)->first(),
        ]);
    }

    private function horizon(Request $request): int
    {
        return (int) ($request->validate(['horizon' => ['nullable', Rule::in(ForecastService::HORIZONS)]])['horizon'] ?? 30);
    }
}
