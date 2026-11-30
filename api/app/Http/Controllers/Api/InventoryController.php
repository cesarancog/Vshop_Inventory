<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockBatch;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use App\Services\StoreSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public const STOCK_OUT_REASONS = ['damaged', 'expired', 'lost', 'returned_to_supplier', 'sample', 'other'];

    public const STOCK_IN_REASONS = ['supplier_delivery', 'customer_return', 'found', 'other'];

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly AuditLogger $audit,
        private readonly StoreSettings $settings,
    ) {}

    public function summary(Request $request)
    {
        $showCosts = $request->user()->hasPermission('costs.view');
        $active = fn () => Product::query()->where('status', 'active');

        $totals = Product::query()->notArchived()
            ->selectRaw('COALESCE(SUM(quantity), 0) as units, COALESCE(SUM(quantity * cost_price), 0) as cost_value,
                         COALESCE(SUM(quantity * selling_price), 0) as retail_value')
            ->toBase()->first();

        $valuation = Product::query()->notArchived()
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->groupBy('categories.id', 'categories.name')
            ->selectRaw('categories.name as category, COUNT(*) as products, SUM(quantity) as units,
                         SUM(quantity * cost_price) as cost_value, SUM(quantity * selling_price) as retail_value')
            ->orderBy('categories.name')
            ->toBase()->get()
            ->map(fn ($row) => [
                'category' => $row->category,
                'products' => (int) $row->products,
                'units' => (int) $row->units,
                'cost_value' => $showCosts ? round((float) $row->cost_value, 2) : null,
                'retail_value' => round((float) $row->retail_value, 2),
            ]);

        $horizon = now()->addDays((int) $this->settings->get('expiry_warning_days'))->toDateString();
        $batches = fn () => StockBatch::query()->where('quantity', '>', 0);

        return response()->json([
            'units' => (int) $totals->units,
            'cost_value' => $showCosts ? round((float) $totals->cost_value, 2) : null,
            'retail_value' => round((float) $totals->retail_value, 2),
            'low_stock_count' => $active()->lowStock()->count(),
            'out_of_stock_count' => $active()->outOfStock()->count(),
            'expired_count' => $batches()->whereDate('expiry_date', '<', now()->toDateString())->count(),
            'expiring_count' => $batches()->whereDate('expiry_date', '>=', now()->toDateString())
                ->whereDate('expiry_date', '<=', $horizon)->count(),
            'valuation' => $valuation,
        ]);
    }

    /** Low and out of stock products, used for notifications and the alerts tab. */
    public function alerts()
    {
        $map = fn (Product $p) => [
            'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'quantity' => $p->quantity,
            'min_stock_level' => $p->min_stock_level, 'supplier' => $p->supplier?->name,
            'category' => $p->category?->name, 'image_url' => $p->imageUrl(),
        ];
        $query = fn () => Product::query()->where('status', 'active')->with(['supplier:id,name', 'category:id,name'])
            ->orderBy('quantity')->orderBy('name');

        $warning = now()->addDays((int) $this->settings->get('expiry_warning_days'))->toDateString();

        return response()->json([
            'low_stock' => $query()->lowStock()->get()->map($map),
            'out_of_stock' => $query()->outOfStock()->get()->map($map),
            'expiring' => StockBatch::query()->where('quantity', '>', 0)->whereDate('expiry_date', '<=', $warning)
                ->with('product:id,name,sku')->orderBy('expiry_date')->get()
                ->map(fn (StockBatch $b) => [
                    'id' => $b->id,
                    'product_id' => $b->product_id,
                    'name' => $b->product->name,
                    'sku' => $b->product->sku,
                    'batch_code' => $b->batch_code,
                    'expiry_date' => $b->expiry_date->toDateString(),
                    'quantity' => $b->quantity,
                    'days_left' => (int) now()->startOfDay()->diffInDays($b->expiry_date, false),
                ]),
        ]);
    }

    public function batches(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'in:expired,expiring,ok'],
        ]);

        $today = now()->toDateString();
        $warning = now()->addDays((int) $this->settings->get('expiry_warning_days'))->toDateString();

        $query = StockBatch::query()->where('quantity', '>', 0)->with('product:id,name,sku')
            ->when($filters['search'] ?? null, function ($q, $term) {
                $q->where(fn ($inner) => $inner
                    ->whereHas('product', fn ($p) => $this->search($p, $term, ['name', 'sku']))
                    ->orWhereRaw("batch_code LIKE ? ESCAPE '!'", [$this->like($term)]));
            });

        match ($filters['state'] ?? null) {
            'expired' => $query->whereDate('expiry_date', '<', $today),
            'expiring' => $query->whereDate('expiry_date', '>=', $today)->whereDate('expiry_date', '<=', $warning),
            'ok' => $query->whereDate('expiry_date', '>', $warning),
            default => null,
        };

        return response()->json($query->orderBy('expiry_date')->orderBy('id')->paginate($this->perPage($request)));
    }

    public function movements(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'product_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(InventoryMovement::TYPES)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $page = InventoryMovement::query()
            ->with(['product:id,name,sku', 'user:id,name', 'batch:id,batch_code,expiry_date'])
            ->when($filters['search'] ?? null, fn ($q, $term) => $q->whereHas('product', fn ($p) => $this->search($p, $term, ['name', 'sku'])))
            ->when($filters['product_id'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('occurred_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('occurred_at', '<=', $to))
            ->latest('occurred_at')->latest('id')
            ->paginate($this->perPage($request, 20));

        if (! $request->user()->hasPermission('costs.view')) {
            $page->getCollection()->each->makeHidden('unit_cost');
        }

        return response()->json($page);
    }

    public function adjustments(Request $request)
    {
        return response()->json(
            StockAdjustment::query()
                ->with(['product:id,name,sku', 'user:id,name', 'batch:id,batch_code,expiry_date'])
                ->latest('id')
                ->paginate($this->perPage($request)),
        );
    }

    public function stockIn(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
            'reason' => ['required', Rule::in(self::STOCK_IN_REASONS)],
            'notes' => ['nullable', 'string', 'max:255'],
            'batch_code' => ['nullable', 'string', 'max:60'],
            'expiry_date' => ['nullable', 'date'],
        ]);

        // Only roles that can see costs may set one; others keep the current average.
        if (! $request->user()->hasPermission('costs.view')) {
            unset($data['unit_cost']);
        }

        $movement = DB::transaction(function () use ($data, $request) {
            $movement = $this->inventory->receive((int) $data['product_id'], (int) $data['quantity'], [
                'user_id' => $request->user()->id,
                'type' => 'stock_in',
            ] + $data);

            $this->audit->log('stock.in', "Stock in: {$data['quantity']} x {$movement->product->sku} ({$data['reason']})", $movement,
                ['quantity' => $movement->quantity_before], ['quantity' => $movement->quantity_after]);

            return $movement;
        });

        return response()->json(['data' => $movement->unsetRelation('product')->load('product:id,name,sku,quantity')], 201);
    }

    public function stockOut(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason' => ['required', Rule::in(self::STOCK_OUT_REASONS)],
            'notes' => ['nullable', 'required_if:reason,other', 'string', 'max:255'],
            'stock_batch_id' => ['nullable', 'integer'],
        ]);

        DB::transaction(function () use ($data, $request) {
            $movements = $this->inventory->issue((int) $data['product_id'], (int) $data['quantity'], [
                'user_id' => $request->user()->id,
                'type' => 'stock_out',
                // Writing off stock is allowed to consume expired batches.
                'allow_expired' => true,
            ] + $data);

            $first = $movements[0];
            $last = $movements[array_key_last($movements)];

            $this->audit->log('stock.out', "Stock out: {$data['quantity']} x {$first->product->sku} ({$data['reason']})", $last,
                ['quantity' => $first->quantity_before], ['quantity' => $last->quantity_after]);
        });

        return response()->json(['data' => Product::query()->find($data['product_id'], ['id', 'name', 'sku', 'quantity'])], 201);
    }

    public function adjust(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'counted_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'reason' => ['required', Rule::in(StockAdjustment::REASONS)],
            'notes' => ['nullable', 'required_if:reason,other', 'string', 'max:255'],
            'stock_batch_id' => ['nullable', 'integer'],
            'batch_code' => ['nullable', 'string', 'max:60'],
            'expiry_date' => ['nullable', 'date'],
        ]);

        $adjustment = $this->inventory->adjust((int) $data['product_id'], (int) $data['counted_quantity'], [
            'user_id' => $request->user()->id,
        ] + $data);

        return response()->json(['data' => $adjustment->load('product:id,name,sku,quantity')], 201);
    }
}
