<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\Purchase;
use App\Services\PurchaseService;
use Illuminate\Http\Request;

class PurchaseController extends Controller
{
    public function __construct(private readonly PurchaseService $purchases) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:draft,ordered,partial,received,cancelled,open'],
            'supplier_id' => ['nullable', 'integer'],
        ]);

        $page = Purchase::query()
            ->with(['supplier:id,name', 'creator:id,name'])
            ->withSum('items as units_ordered', 'quantity_ordered')
            ->withSum('items as units_received', 'quantity_received')
            ->when($filters['search'] ?? null, fn ($q, $term) => $this->search($q, $term, ['reference']))
            ->when($filters['supplier_id'] ?? null, fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $status === 'open'
                ? $q->whereIn('status', Purchase::OPEN_STATUSES)
                : $q->where('status', $status))
            ->latest('order_date')->latest('id')
            ->paginate($this->perPage($request));

        // Staff who only receive goods do not see prices.
        if (! $request->user()->hasPermission('costs.view')) {
            $page->getCollection()->each->makeHidden('total');
        }

        return response()->json($page);
    }

    public function show(Request $request, Purchase $purchase)
    {
        return response()->json($this->detail($request, $purchase));
    }

    public function store(Request $request)
    {
        $purchase = $this->purchases->create($this->validated($request), $request->user());

        return response()->json($this->detail($request, $purchase), 201);
    }

    public function update(Request $request, Purchase $purchase)
    {
        $purchase = $this->purchases->update($purchase, $this->validated($request), $request->user());

        return response()->json($this->detail($request, $purchase));
    }

    public function order(Request $request, Purchase $purchase)
    {
        return response()->json($this->detail($request, $this->purchases->markOrdered($purchase, $request->user())));
    }

    public function cancel(Request $request, Purchase $purchase)
    {
        return response()->json($this->detail($request, $this->purchases->cancel($purchase, $request->user())));
    }

    public function close(Request $request, Purchase $purchase)
    {
        return response()->json($this->detail($request, $this->purchases->closeShort($purchase, $request->user())));
    }

    public function receive(Request $request, Purchase $purchase)
    {
        $data = $request->validate([
            'delivery_note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.purchase_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'items.*.batch_code' => ['nullable', 'string', 'max:60'],
            'items.*.expiry_date' => ['nullable', 'date'],
        ]);

        $purchase = $this->purchases->receive($purchase, $data['items'], $data['delivery_note'] ?? null, $request->user());

        return response()->json($this->detail($request, $purchase));
    }

    private function detail(Request $request, Purchase $purchase): array
    {
        $purchase->load(['supplier', 'creator:id,name', 'items.product:id,name,sku,tracks_expiry,image_path']);

        $deliveries = InventoryMovement::query()
            ->where('reference_type', 'Purchase')->where('reference_id', $purchase->id)
            ->with(['product:id,name,sku', 'user:id,name', 'batch:id,batch_code,expiry_date'])
            ->latest('occurred_at')->latest('id')->get();

        if (! $request->user()->hasPermission('costs.view')) {
            $purchase->makeHidden('total');
            $purchase->items->makeHidden('unit_cost');
            $deliveries->makeHidden('unit_cost');
        }

        return ['data' => $purchase, 'deliveries' => $deliveries];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'order_date' => ['required', 'date', 'before_or_equal:today'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'in:draft,ordered'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
        ]);
    }
}
