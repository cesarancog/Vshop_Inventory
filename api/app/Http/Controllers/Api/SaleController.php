<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaleRequest;
use App\Models\Payment;
use App\Models\Sale;
use App\Services\SaleService;
use App\Services\StoreSettings;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SaleController extends Controller
{
    public function __construct(private readonly SaleService $sales, private readonly StoreSettings $settings) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'in:completed,voided'],
            'payment_method' => ['nullable', Rule::in(Payment::METHODS)],
            'user_id' => ['nullable', 'integer'],
        ]);

        $user = $request->user();

        $query = Sale::query()
            // Without sales.view a cashier only sees their own transactions.
            ->when(! $user->hasPermission('sales.view'), fn ($q) => $q->where('user_id', $user->id))
            ->when($filters['search'] ?? null, fn ($q, $term) => $this->search($q, $term, ['transaction_number']))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('sold_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('sold_at', '<=', $to))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['payment_method'] ?? null, fn ($q, $method) => $q->whereHas('payments', fn ($p) => $p->where('method', $method)));

        $totals = (clone $query)->completed()
            ->selectRaw('COUNT(*) as transactions, COALESCE(SUM(total), 0) as total')->toBase()->first();

        $page = $query->with(['user:id,name', 'payments:id,sale_id,method'])
            ->withSum('items as units', 'quantity')
            ->latest('sold_at')->latest('id')
            ->paginate($this->perPage($request));

        $page->getCollection()->each->makeHidden('cost_total');

        return response()->json($page->toArray() + [
            'totals' => ['transactions' => (int) $totals->transactions, 'total' => (float) $totals->total],
        ]);
    }

    public function show(Request $request, Sale $sale)
    {
        abort_unless($sale->user_id === $request->user()->id || $request->user()->hasPermission('sales.view'), 403);

        return response()->json($this->detail($request, $sale));
    }

    /** Price a cart without saving it, so the screen shows server totals. */
    public function quote(Request $request)
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'discount' => ['nullable', 'array'],
            'discount.type' => ['required_with:discount', 'in:percent,amount'],
            'discount.value' => ['required_with:discount', 'numeric', 'min:0', 'max:9999999'],
        ]);

        $discount = isset($data['discount']) ? $data['discount'] + ['reason' => 'quote'] : null;
        $quote = $this->sales->quote($data['items'], $discount, $request->user());

        return response()->json([
            'lines' => array_map(fn ($l) => [
                'product_id' => $l['product']->id,
                'quantity' => $l['quantity'],
                'unit_price' => (float) Money::decimal($l['unit_price']),
                'line_total' => (float) Money::decimal($l['subtotal']),
            ], $quote['lines']),
            'subtotal' => (float) Money::decimal($quote['subtotal']),
            'discount' => (float) Money::decimal($quote['discount']),
            'tax_rate' => $quote['tax_rate'],
            'tax' => (float) Money::decimal($quote['tax']),
            'total' => (float) Money::decimal($quote['total']),
            'age_restricted' => $quote['age_restricted'],
        ]);
    }

    public function store(SaleRequest $request)
    {
        $sale = $this->sales->create($request->validated(), $request->user());

        return response()->json($this->detail($request, $sale), $sale->wasRecentlyCreated ? 201 : 200);
    }

    public function void(Request $request, Sale $sale)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $sale = $this->sales->void($sale, $data['reason'], $request->user());

        return response()->json($this->detail($request, $sale));
    }

    private function detail(Request $request, Sale $sale): array
    {
        $sale->load(['items', 'payments', 'user:id,name', 'voider:id,name']);

        if (! $request->user()->hasPermission('costs.view')) {
            $sale->makeHidden('cost_total');
            $sale->items->makeHidden(['unit_cost', 'cost_total']);
        }

        return ['data' => $sale, 'store' => $this->settings->all()];
    }
}
