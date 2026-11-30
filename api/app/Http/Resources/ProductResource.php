<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Product */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'name' => $this->name,
            'description' => $this->description,
            'category_id' => $this->category_id,
            'brand_id' => $this->brand_id,
            'supplier_id' => $this->supplier_id,
            'category' => $this->whenLoaded('category', fn () => $this->category?->only(['id', 'name'])),
            'brand' => $this->whenLoaded('brand', fn () => $this->brand?->only(['id', 'name'])),
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier?->only(['id', 'name'])),
            // Purchase prices are only shown to roles allowed to see costs.
            'cost_price' => $this->when((bool) $request->user()?->hasPermission('costs.view'), fn () => (float) $this->cost_price),
            'selling_price' => (float) $this->selling_price,
            'quantity' => $this->quantity,
            'sellable_quantity' => $this->when(isset($this->resource->expired_quantity) || ! $this->tracks_expiry,
                fn () => max(0, $this->quantity - (int) ($this->resource->expired_quantity ?? 0))),
            'min_stock_level' => $this->min_stock_level,
            'stock_state' => $this->stockState(),
            'status' => $this->status,
            'tracks_expiry' => $this->tracks_expiry,
            'age_restricted' => $this->age_restricted,
            'image_url' => $this->imageUrl(),
            'batches' => $this->whenLoaded('batches', fn () => $this->batches->map(fn ($b) => [
                'id' => $b->id,
                'batch_code' => $b->batch_code,
                'expiry_date' => $b->expiry_date->toDateString(),
                'quantity' => $b->quantity,
                'expired' => $b->expiry_date->lt(now()->startOfDay()),
            ])),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
