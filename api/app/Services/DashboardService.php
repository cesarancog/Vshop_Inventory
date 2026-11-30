<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use App\Models\StockBatch;
use App\Models\User;

/** Every dashboard figure is computed from the database on request. */
class DashboardService
{
    public function __construct(private readonly ReportService $reports, private readonly StoreSettings $settings) {}

    public function build(User $user): array
    {
        $showCosts = $user->hasPermission('costs.view');
        $now = now();

        $stock = Product::query()->notArchived()
            ->selectRaw('COUNT(*) as products, COALESCE(SUM(quantity), 0) as units,
                         COALESCE(SUM(quantity * cost_price), 0) as cost_value, COALESCE(SUM(quantity * selling_price), 0) as retail_value')
            ->toBase()->first();

        $today = $this->salesBetween($now->copy()->startOfDay(), $now->copy()->endOfDay());
        $yesterday = $this->salesBetween($now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay());
        $month = $this->salesBetween($now->copy()->startOfMonth(), $now->copy()->endOfDay());

        // Same number of days into last month, so the comparison is like for like.
        $lastMonthEnd = $now->copy()->subMonthNoOverflow()->endOfDay();
        $lastMonth = $this->salesBetween($lastMonthEnd->copy()->startOfMonth(), $lastMonthEnd);

        $daily = $this->reports->periodSeries($now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay(), 'daily');
        $monthly = $this->reports->periodSeries($now->copy()->startOfMonth()->subMonthsNoOverflow(11), $now->copy()->endOfDay(), 'monthly');
        $performance = $this->reports->productPerformance($now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay());

        $best = $performance->where('units', '>', 0)->sortByDesc('units')->take(5)->values();
        $images = Product::query()->whereIn('id', $best->pluck('product_id'))->get()->keyBy('id');

        $alertProducts = fn (string $scope) => Product::query()->where('status', 'active')->{$scope}()
            ->with('category:id,name')->orderBy('quantity')->orderBy('name');

        $warningDays = (int) $this->settings->get('expiry_warning_days');

        $data = [
            'stats' => [
                'total_products' => (int) $stock->products,
                'total_stock' => (int) $stock->units,
                'inventory_value' => $showCosts ? round((float) $stock->cost_value, 2) : null,
                'retail_value' => round((float) $stock->retail_value, 2),
                'sales_today' => $today,
                'sales_yesterday' => $yesterday,
                'month_revenue' => $month,
                'last_month_revenue' => $lastMonth,
                'low_stock_count' => $alertProducts('lowStock')->count(),
                'out_of_stock_count' => $alertProducts('outOfStock')->count(),
                'expiring_count' => StockBatch::query()->where('quantity', '>', 0)
                    ->whereDate('expiry_date', '<=', $now->copy()->addDays($warningDays)->toDateString())->count(),
            ],
            'low_stock' => $alertProducts('lowStock')->limit(8)->get()->map(fn ($p) => $this->alert($p)),
            'out_of_stock' => $alertProducts('outOfStock')->limit(8)->get()->map(fn ($p) => $this->alert($p)),
            'best_sellers' => $best->map(fn (array $row) => [
                'product_id' => $row['product_id'],
                'name' => $row['product'],
                'category' => $row['category'],
                'units' => $row['units'],
                'revenue' => $row['revenue'],
                'image_url' => $images->get($row['product_id'])?->imageUrl(),
            ]),
            'recent_transactions' => Sale::query()->with('user:id,name')->withSum('items as units', 'quantity')
                ->latest('sold_at')->latest('id')->limit(8)->get()
                ->map(fn (Sale $s) => [
                    'id' => $s->id,
                    'transaction_number' => $s->transaction_number,
                    'sold_at' => $s->sold_at->toIso8601String(),
                    'cashier' => $s->user?->name,
                    'units' => (int) $s->units,
                    'total' => (float) $s->total,
                    'status' => $s->status,
                ]),
            'charts' => [
                'daily' => $daily->map(fn ($d) => [
                    'period' => $d['period'], 'revenue' => $d['revenue'], 'transactions' => $d['transactions'],
                    'profit' => $showCosts ? $d['profit'] : null,
                ]),
                'monthly' => $monthly->map(fn ($d) => ['period' => $d['period'], 'revenue' => $d['revenue']]),
                'categories' => $performance->groupBy('category')
                    ->map(fn ($rows, $name) => ['category' => $name, 'revenue' => round($rows->sum('revenue'), 2)])
                    ->where('revenue', '>', 0)->sortByDesc('revenue')->values(),
            ],
        ];

        return $data;
    }

    private function salesBetween($from, $to): array
    {
        $row = Sale::query()->completed()->whereBetween('sold_at', [$from, $to])
            ->selectRaw('COUNT(*) as transactions, COALESCE(SUM(subtotal - discount_amount), 0) as revenue, COALESCE(SUM(total), 0) as total')
            ->toBase()->first();

        return [
            'transactions' => (int) $row->transactions,
            'revenue' => round((float) $row->revenue, 2),
            'total' => round((float) $row->total, 2),
        ];
    }

    private function alert(Product $p): array
    {
        return [
            'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'category' => $p->category?->name,
            'quantity' => $p->quantity, 'min_stock_level' => $p->min_stock_level, 'image_url' => $p->imageUrl(),
        ];
    }
}
