<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\Supplier;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        return response()->json(
            Supplier::query()
                ->withCount(['products', 'purchases'])
                ->when($filters['search'] ?? null, fn ($q, $term) => $this->search($q, $term, ['name', 'contact_person', 'email', 'phone']))
                ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('is_active', $status === 'active'))
                ->orderBy('name')
                ->paginate($this->perPage($request)),
        );
    }

    public function show(Request $request, Supplier $supplier)
    {
        $showCosts = $request->user()->hasPermission('costs.view');
        $canSeeOrders = $request->user()->hasPermission('purchases.view');
        $purchases = $supplier->purchases();

        // Delivery history comes straight from the stock ledger.
        $deliveries = InventoryMovement::query()
            ->join('purchases', fn ($join) => $join->on('purchases.id', '=', 'inventory_movements.reference_id')
                ->where('inventory_movements.reference_type', '=', 'Purchase'))
            ->where('purchases.supplier_id', $supplier->id)
            ->with(['product:id,name,sku', 'user:id,name'])
            ->select('inventory_movements.*', 'purchases.reference as purchase_reference')
            ->latest('inventory_movements.occurred_at')->latest('inventory_movements.id')
            ->limit(50)->get();

        if (! $showCosts) {
            $deliveries->makeHidden('unit_cost');
        }

        return response()->json([
            'data' => $supplier,
            'summary' => [
                'orders' => (clone $purchases)->where('status', '!=', 'cancelled')->count(),
                'open_orders' => (clone $purchases)->whereIn('status', ['ordered', 'partial'])->count(),
                'ordered_value' => $showCosts ? (float) (clone $purchases)->whereNotIn('status', ['cancelled', 'draft'])->sum('total') : null,
                'units_delivered' => (int) InventoryMovement::query()->where('reference_type', 'Purchase')
                    ->whereIn('reference_id', (clone $purchases)->select('id'))->sum('quantity'),
            ],
            'purchases' => $canSeeOrders ? $supplier->purchases()->latest('order_date')->latest('id')->limit(25)->get() : [],
            'deliveries' => $deliveries,
            'products' => $supplier->products()->notArchived()->orderBy('name')->get(['id', 'name', 'sku', 'quantity', 'min_stock_level']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $supplier = Supplier::create($data);
        $this->audit->log('supplier.created', "Registered supplier {$supplier->name}", $supplier, new: $data);

        return response()->json(['data' => $supplier], 201);
    }

    public function update(Request $request, Supplier $supplier)
    {
        $data = $this->validated($request, $supplier);
        $original = $supplier->getOriginal();
        $supplier->update($data);
        $this->audit->logChanges('supplier.updated', "Updated supplier {$supplier->name}", $supplier, $original);

        return response()->json(['data' => $supplier]);
    }

    public function destroy(Supplier $supplier)
    {
        if ($supplier->purchases()->exists()) {
            throw new BusinessRuleException('This supplier has purchase history. Mark it inactive instead.');
        }

        $this->audit->log('supplier.deleted', "Deleted supplier {$supplier->name}", $supplier, old: $supplier->toArray());
        $supplier->delete();

        return response()->noContent();
    }

    private function validated(Request $request, ?Supplier $supplier = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('suppliers')->ignore($supplier)],
            'contact_person' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\-\s.]+$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lead_time_days' => ['required', 'integer', 'min:0', 'max:365'],
            'is_active' => ['required', 'boolean'],
        ]);
    }
}
