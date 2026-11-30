<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\StockBatch;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use App\Services\ProductImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    private const RELATIONS = ['category', 'brand', 'supplier'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly InventoryService $inventory,
        private readonly ProductImageService $images,
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'brand_id' => ['nullable', 'integer'],
            'supplier_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,inactive,archived,all'],
            'stock' => ['nullable', 'in:in_stock,low_stock,out_of_stock'],
        ]);

        [$sort, $direction] = $this->sorting($request, ['name', 'sku', 'selling_price', 'quantity', 'created_at'], 'name');
        $status = $filters['status'] ?? null;

        $query = Product::query()->with(self::RELATIONS)->select('products.*')
            ->addSelect(['expired_quantity' => StockBatch::query()
                ->selectRaw('COALESCE(SUM(quantity), 0)')
                ->whereColumn('product_id', 'products.id')
                ->whereDate('expiry_date', '<', now()->toDateString())])
            ->when($filters['search'] ?? null, fn ($q, $term) => $this->search($q, $term, ['products.name', 'products.sku', 'products.barcode']))
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($filters['brand_id'] ?? null, fn ($q, $id) => $q->where('brand_id', $id))
            ->when($filters['supplier_id'] ?? null, fn ($q, $id) => $q->where('supplier_id', $id));

        match ($status) {
            null => $query->notArchived(),
            'all' => $query,
            default => $query->where('status', $status),
        };

        match ($filters['stock'] ?? null) {
            'in_stock' => $query->where('quantity', '>', 0),
            'low_stock' => $query->lowStock(),
            'out_of_stock' => $query->outOfStock(),
            default => null,
        };

        return ProductResource::collection(
            $query->orderBy($sort, $direction)->orderBy('products.id')->paginate($this->perPage($request, 12))->withQueryString(),
        );
    }

    public function show(Request $request, Product $product)
    {
        $product->load(self::RELATIONS + [3 => 'batches']);
        $product->setRelation('batches', $product->batches->where('quantity', '>', 0)->sortBy('expiry_date')->values());
        $product->expired_quantity = (int) $product->batches->filter(fn ($b) => $b->expiry_date->lt(now()->startOfDay()))->sum('quantity');

        $movements = $request->user()->hasPermission('inventory.view')
            ? $product->movements()->with('user:id,name')->latest('occurred_at')->latest('id')->limit(15)->get()
            : [];

        $sales = $product->saleItems()
            ->whereHas('sale', fn ($q) => $q->completed()->where('sold_at', '>=', now()->subDays(30)));

        return (new ProductResource($product))->additional([
            'movements' => $movements,
            'sales_last_30_days' => [
                'units' => (int) (clone $sales)->sum('quantity'),
                'revenue' => (float) (clone $sales)->sum('net_total'),
            ],
        ]);
    }

    public function store(ProductRequest $request)
    {
        $data = $request->validated();

        $product = DB::transaction(function () use ($data, $request) {
            $product = Product::create(collect($data)->except(['initial_quantity', 'batch_code', 'expiry_date'])->all());

            if (($data['initial_quantity'] ?? 0) > 0) {
                $this->inventory->receive($product->id, (int) $data['initial_quantity'], [
                    'user_id' => $request->user()->id,
                    'type' => 'opening',
                    'unit_cost' => $data['cost_price'],
                    'batch_code' => $data['batch_code'] ?? null,
                    'expiry_date' => $data['expiry_date'] ?? null,
                    'notes' => 'Opening stock',
                ]);
            }

            $this->audit->log('product.created', "Created product {$product->sku} {$product->name}", $product, new: $data);

            return $product;
        });

        return (new ProductResource($product->fresh(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function update(ProductRequest $request, Product $product)
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $product) {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);

            if ((bool) $data['tracks_expiry'] !== $product->tracks_expiry && $product->quantity > 0) {
                throw new BusinessRuleException('Expiry tracking can only be switched while the product has no stock.', 'tracks_expiry');
            }

            $original = $product->getOriginal();
            $product->update($data);
            $this->audit->logChanges('product.updated', "Updated product {$product->sku}", $product, $original);
        });

        return new ProductResource($product->fresh(self::RELATIONS));
    }

    /** Products with history are archived; unused ones are removed. */
    public function destroy(Product $product)
    {
        $hasHistory = $product->movements()->exists() || $product->saleItems()->exists() || $product->purchaseItems()->exists();

        if ($hasHistory) {
            $product->update(['status' => 'archived']);
            $this->audit->log('product.archived', "Archived product {$product->sku} {$product->name}", $product);

            return response()->json([
                'archived' => true,
                'message' => 'The product has transaction history, so it was archived instead of deleted.',
            ]);
        }

        DB::transaction(function () use ($product) {
            $this->audit->log('product.deleted', "Deleted product {$product->sku} {$product->name}", $product, old: $product->toArray());
            $this->images->delete($product);
            $product->delete();
        });

        return response()->json(['archived' => false, 'message' => 'Product deleted.']);
    }

    public function uploadImage(Request $request, Product $product)
    {
        $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $this->images->store($product, $request->file('image')->getRealPath());
        $this->audit->log('product.image_updated', "Changed the image of {$product->sku}", $product);

        return new ProductResource($product->fresh(self::RELATIONS));
    }

    public function deleteImage(Product $product)
    {
        $this->images->delete($product);
        $this->audit->log('product.image_removed', "Removed the image of {$product->sku}", $product);

        return new ProductResource($product->fresh(self::RELATIONS));
    }
}
