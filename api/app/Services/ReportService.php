<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds every report in one common shape (summary, chart, tables) so the
 * screen, PDF and Excel versions always show the same figures.
 *
 * Definitions:
 *   Revenue      = subtotal - discounts (tax excluded), completed sales only.
 *   COGS         = unit cost captured at the moment of sale x quantity.
 *   Gross profit = Revenue - COGS.
 */
class ReportService
{
    public const TYPES = ['sales', 'products', 'best-sellers', 'least-sellers', 'revenue', 'profit', 'inventory-valuation'];

    public const GROUPS = ['daily', 'weekly', 'monthly', 'yearly'];

    public function build(string $type, Carbon $from, Carbon $to, string $group = 'daily', int $limit = 20): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        $report = match ($type) {
            'sales' => $this->sales($from, $to, $group),
            'profit' => $this->profit($from, $to, $group),
            'products' => $this->products($from, $to),
            'best-sellers' => $this->ranking($from, $to, true, $limit),
            'least-sellers' => $this->ranking($from, $to, false, $limit),
            'revenue' => $this->revenue($from, $to, $group),
            'inventory-valuation' => $this->valuation(),
        };

        return [
            'type' => $type,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'group' => $group,
            'generated_at' => now()->toIso8601String(),
        ] + $report;
    }

    /** @return Collection<int, array<string, mixed>> one row per period, empty periods included */
    public function periodSeries(Carbon $from, Carbon $to, string $group): Collection
    {
        $totals = Sale::query()->completed()
            ->whereBetween('sold_at', [$from, $to])
            ->selectRaw('DATE(sold_at) as day, COUNT(*) as transactions, SUM(subtotal) as gross, SUM(discount_amount) as discounts,
                         SUM(tax_amount) as tax, SUM(total) as collected, SUM(cost_total) as cogs')
            ->groupByRaw('DATE(sold_at)')
            ->get()->keyBy('day');

        $units = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.sold_at', [$from, $to])
            ->selectRaw('DATE(sales.sold_at) as day, SUM(sale_items.quantity) as units')
            ->groupByRaw('DATE(sales.sold_at)')
            ->pluck('units', 'day');

        $periods = [];

        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            $label = match ($group) {
                'weekly' => 'Week of '.$day->copy()->startOfWeek(Carbon::MONDAY)->toDateString(),
                'monthly' => $day->format('Y-m'),
                'yearly' => $day->format('Y'),
                default => $day->toDateString(),
            };

            $periods[$label] ??= ['period' => $label, 'transactions' => 0, 'units' => 0, 'gross' => 0.0, 'discounts' => 0.0,
                'revenue' => 0.0, 'tax' => 0.0, 'collected' => 0.0, 'cogs' => 0.0, 'profit' => 0.0];

            if ($row = $totals->get($day->toDateString())) {
                $periods[$label]['transactions'] += (int) $row->transactions;
                $periods[$label]['units'] += (int) ($units[$day->toDateString()] ?? 0);

                foreach (['gross', 'discounts', 'tax', 'collected', 'cogs'] as $key) {
                    $periods[$label][$key] += (float) $row->$key;
                }
            }
        }

        return collect($periods)->values()->map(function (array $p) {
            $p['revenue'] = $p['gross'] - $p['discounts'];
            $p['profit'] = $p['revenue'] - $p['cogs'];

            foreach (['gross', 'discounts', 'revenue', 'tax', 'collected', 'cogs', 'profit'] as $key) {
                $p[$key] = round($p[$key], 2);
            }

            $p['margin'] = $this->margin($p['profit'], $p['revenue']);

            return $p;
        });
    }

    /** Sales per product in the range. Active products without sales are included with zeros. */
    public function productPerformance(Carbon $from, Carbon $to): Collection
    {
        $sold = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.sold_at', [$from, $to])
            ->groupBy('sale_items.product_id')
            ->selectRaw('sale_items.product_id, SUM(sale_items.quantity) as units, COUNT(DISTINCT sales.id) as transactions,
                         SUM(sale_items.net_total) as revenue, SUM(sale_items.cost_total) as cogs')
            ->get()->keyBy('product_id');

        return Product::query()
            ->with('category:id,name')
            ->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $sold->keys()))
            ->orderBy('name')
            ->get()
            ->map(function (Product $product) use ($sold) {
                $row = $sold->get($product->id);
                $revenue = round((float) ($row->revenue ?? 0), 2);
                $cogs = round((float) ($row->cogs ?? 0), 2);

                return [
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'product' => $product->name,
                    'category' => $product->category?->name,
                    'units' => (int) ($row->units ?? 0),
                    'transactions' => (int) ($row->transactions ?? 0),
                    'revenue' => $revenue,
                    'cogs' => $cogs,
                    'profit' => round($revenue - $cogs, 2),
                    'margin' => $this->margin($revenue - $cogs, $revenue),
                    'stock' => $product->quantity,
                ];
            });
    }

    private function sales(Carbon $from, Carbon $to, string $group): array
    {
        $rows = $this->periodSeries($from, $to, $group);
        $totals = $this->totals($rows);

        return [
            'title' => ucfirst($group).' Sales Report',
            'summary' => [
                $this->stat('Transactions', $totals['transactions'], 'number'),
                $this->stat('Units sold', $totals['units'], 'number'),
                $this->stat('Revenue', $totals['revenue'], 'money'),
                $this->stat('Discounts', $totals['discounts'], 'money'),
                $this->stat('Tax collected', $totals['tax'], 'money'),
                $this->stat('Average sale', $totals['transactions'] ? $totals['collected'] / $totals['transactions'] : 0, 'money'),
            ],
            'chart' => $this->chart('line', $rows->pluck('period'), [['Revenue', $rows->pluck('revenue')]], 'money'),
            'tables' => [$this->table('Sales by period', [
                ['period', 'Period', 'text'], ['transactions', 'Transactions', 'number'], ['units', 'Units', 'number'],
                ['gross', 'Gross sales', 'money'], ['discounts', 'Discounts', 'money'], ['revenue', 'Revenue', 'money'],
                ['tax', 'Tax', 'money'], ['collected', 'Collected', 'money'],
            ], $rows)],
        ];
    }

    private function profit(Carbon $from, Carbon $to, string $group): array
    {
        $rows = $this->periodSeries($from, $to, $group);
        $totals = $this->totals($rows);

        return [
            'title' => 'Gross Profit and Cost of Goods Sold',
            'summary' => [
                $this->stat('Revenue', $totals['revenue'], 'money'),
                $this->stat('Cost of goods sold', $totals['cogs'], 'money'),
                $this->stat('Gross profit', $totals['profit'], 'money'),
                $this->stat('Gross margin', $this->margin($totals['profit'], $totals['revenue']), 'percent'),
            ],
            'chart' => $this->chart('bar', $rows->pluck('period'), [
                ['Cost of goods sold', $rows->pluck('cogs')], ['Gross profit', $rows->pluck('profit')],
            ], 'money', stacked: true),
            'tables' => [$this->table('Profit by period', [
                ['period', 'Period', 'text'], ['revenue', 'Revenue', 'money'], ['cogs', 'COGS', 'money'],
                ['profit', 'Gross profit', 'money'], ['margin', 'Margin', 'percent'],
            ], $rows)],
        ];
    }

    private function products(Carbon $from, Carbon $to): array
    {
        $rows = $this->productPerformance($from, $to)->sortByDesc('revenue')->values();
        $top = $rows->take(15);

        return [
            'title' => 'Product Performance',
            'summary' => [
                $this->stat('Products listed', $rows->count(), 'number'),
                $this->stat('Products sold', $rows->where('units', '>', 0)->count(), 'number'),
                $this->stat('Units sold', $rows->sum('units'), 'number'),
                $this->stat('Revenue', $rows->sum('revenue'), 'money'),
                $this->stat('Gross profit', $rows->sum('profit'), 'money'),
            ],
            'chart' => $this->chart('bar', $top->pluck('product'), [['Revenue', $top->pluck('revenue')]], 'money', horizontal: true),
            'tables' => [$this->table('All products', $this->productColumns(), $rows)],
        ];
    }

    private function ranking(Carbon $from, Carbon $to, bool $best, int $limit): array
    {
        $rows = $this->productPerformance($from, $to);

        $rows = $best
            ? $rows->where('units', '>', 0)->sortBy([['units', 'desc'], ['revenue', 'desc']])
            : $rows->sortBy([['units', 'asc'], ['revenue', 'asc']]);

        $rows = $rows->take($limit)->values();
        $title = $best ? 'Best-Selling Products' : 'Least-Selling Products';

        return [
            'title' => $title,
            'summary' => [
                $this->stat('Products shown', $rows->count(), 'number'),
                $this->stat('Units sold', $rows->sum('units'), 'number'),
                $this->stat('Revenue', $rows->sum('revenue'), 'money'),
            ],
            'chart' => $this->chart('bar', $rows->pluck('product'), [['Units sold', $rows->pluck('units')]], 'number', horizontal: true),
            'tables' => [$this->table($title, $this->productColumns(), $rows)],
        ];
    }

    private function revenue(Carbon $from, Carbon $to, string $group): array
    {
        $series = $this->periodSeries($from, $to, $group);
        $totals = $this->totals($series);

        $byCategory = $this->productPerformance($from, $to)
            ->groupBy('category')
            ->map(fn (Collection $rows, $category) => [
                'category' => $category ?: 'Uncategorised',
                'units' => $rows->sum('units'),
                'revenue' => round($rows->sum('revenue'), 2),
            ])
            ->sortByDesc('revenue')->values()
            ->map(fn (array $row) => $row + ['share' => $this->margin($row['revenue'], $totals['revenue'])]);

        $byMethod = DB::table('payments')
            ->join('sales', 'sales.id', '=', 'payments.sale_id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.sold_at', [$from, $to])
            ->groupBy('payments.method')
            ->selectRaw('payments.method, COUNT(*) as payments, SUM(payments.amount) as amount')
            ->orderByDesc('amount')
            ->get()
            ->map(fn ($row) => [
                'method' => ucwords(str_replace('_', ' ', $row->method)),
                'payments' => (int) $row->payments,
                'amount' => round((float) $row->amount, 2),
            ]);

        return [
            'title' => 'Total Revenue Report',
            'summary' => [
                $this->stat('Revenue', $totals['revenue'], 'money'),
                $this->stat('Tax collected', $totals['tax'], 'money'),
                $this->stat('Total collected', $totals['collected'], 'money'),
                $this->stat('Transactions', $totals['transactions'], 'number'),
            ],
            'chart' => $this->chart('doughnut', $byCategory->pluck('category'), [['Revenue', $byCategory->pluck('revenue')]], 'money'),
            'tables' => [
                $this->table('Revenue by category', [
                    ['category', 'Category', 'text'], ['units', 'Units', 'number'], ['revenue', 'Revenue', 'money'], ['share', 'Share', 'percent'],
                ], $byCategory),
                $this->table('Collections by payment method', [
                    ['method', 'Method', 'text'], ['payments', 'Payments', 'number'], ['amount', 'Amount', 'money'],
                ], $byMethod),
                $this->table('Revenue by period', [
                    ['period', 'Period', 'text'], ['revenue', 'Revenue', 'money'], ['tax', 'Tax', 'money'], ['collected', 'Collected', 'money'],
                ], $series),
            ],
        ];
    }

    /** Valuation is a snapshot of stock as it is now; the date range does not apply. */
    private function valuation(): array
    {
        $rows = Product::query()->notArchived()->with('category:id,name')->orderBy('name')->get()
            ->map(fn (Product $p) => [
                'sku' => $p->sku,
                'product' => $p->name,
                'category' => $p->category?->name,
                'stock' => $p->quantity,
                'unit_cost' => (float) $p->cost_price,
                'unit_price' => (float) $p->selling_price,
                'cost_value' => round($p->quantity * (float) $p->cost_price, 2),
                'retail_value' => round($p->quantity * (float) $p->selling_price, 2),
                'potential_profit' => round($p->quantity * ((float) $p->selling_price - (float) $p->cost_price), 2),
            ]);

        $byCategory = $rows->groupBy('category')->map(fn (Collection $group, $category) => [
            'category' => $category,
            'stock' => $group->sum('stock'),
            'cost_value' => round($group->sum('cost_value'), 2),
            'retail_value' => round($group->sum('retail_value'), 2),
        ])->sortByDesc('cost_value')->values();

        return [
            'title' => 'Inventory Valuation (current stock)',
            'summary' => [
                $this->stat('Units on hand', $rows->sum('stock'), 'number'),
                $this->stat('Value at cost', $rows->sum('cost_value'), 'money'),
                $this->stat('Value at retail', $rows->sum('retail_value'), 'money'),
                $this->stat('Potential gross profit', $rows->sum('potential_profit'), 'money'),
            ],
            'chart' => $this->chart('bar', $byCategory->pluck('category'), [
                ['Value at cost', $byCategory->pluck('cost_value')], ['Value at retail', $byCategory->pluck('retail_value')],
            ], 'money'),
            'tables' => [
                $this->table('By category', [
                    ['category', 'Category', 'text'], ['stock', 'Units', 'number'], ['cost_value', 'Value at cost', 'money'], ['retail_value', 'Value at retail', 'money'],
                ], $byCategory),
                $this->table('By product', [
                    ['sku', 'SKU', 'text'], ['product', 'Product', 'text'], ['category', 'Category', 'text'], ['stock', 'Stock', 'number'],
                    ['unit_cost', 'Unit cost', 'money'], ['unit_price', 'Price', 'money'], ['cost_value', 'Value at cost', 'money'],
                    ['retail_value', 'Value at retail', 'money'], ['potential_profit', 'Potential profit', 'money'],
                ], $rows),
            ],
        ];
    }

    private function productColumns(): array
    {
        return [
            ['sku', 'SKU', 'text'], ['product', 'Product', 'text'], ['category', 'Category', 'text'], ['units', 'Units', 'number'],
            ['transactions', 'Sales', 'number'], ['revenue', 'Revenue', 'money'], ['cogs', 'COGS', 'money'],
            ['profit', 'Gross profit', 'money'], ['margin', 'Margin', 'percent'], ['stock', 'Stock now', 'number'],
        ];
    }

    private function totals(Collection $rows): array
    {
        return collect(['transactions', 'units', 'gross', 'discounts', 'revenue', 'tax', 'collected', 'cogs', 'profit'])
            ->mapWithKeys(fn ($key) => [$key => round($rows->sum($key), 2)])
            ->all();
    }

    private function margin(float $part, float $whole): float
    {
        return $whole != 0.0 ? round($part / $whole * 100, 2) : 0.0;
    }

    private function stat(string $label, int|float $value, string $format): array
    {
        return ['label' => $label, 'value' => round($value, 2), 'format' => $format];
    }

    private function chart(string $type, Collection $labels, array $datasets, string $format, bool $stacked = false, bool $horizontal = false): array
    {
        return [
            'type' => $type,
            'format' => $format,
            'stacked' => $stacked,
            'horizontal' => $horizontal,
            'labels' => $labels->values()->all(),
            'datasets' => array_map(fn ($d) => ['label' => $d[0], 'data' => $d[1]->values()->all()], $datasets),
        ];
    }

    private function table(string $title, array $columns, Collection $rows): array
    {
        return [
            'title' => $title,
            'columns' => array_map(fn ($c) => ['key' => $c[0], 'label' => $c[1], 'format' => $c[2]], $columns),
            'rows' => $rows->map(fn ($row) => collect($row)->only(array_column($columns, 0))->all())->values()->all(),
        ];
    }
}
