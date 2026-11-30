<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    public const STATUSES = ['active', 'inactive', 'archived'];

    // quantity is deliberately not fillable: only InventoryService changes stock.
    protected $fillable = [
        'sku', 'barcode', 'name', 'description', 'category_id', 'brand_id', 'supplier_id',
        'cost_price', 'selling_price', 'min_stock_level', 'status', 'tracks_expiry', 'age_restricted',
    ];

    protected $casts = [
        'cost_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'quantity' => 'integer',
        'min_stock_level' => 'integer',
        'tracks_expiry' => 'boolean',
        'age_restricted' => 'boolean',
    ];

    protected $attributes = ['quantity' => 0, 'status' => 'active'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    /** In stock, but at or below the minimum level. */
    public function scopeLowStock(Builder $query): Builder
    {
        return $query->where('products.quantity', '>', 0)
            ->whereColumn('products.quantity', '<=', 'products.min_stock_level');
    }

    public function scopeOutOfStock(Builder $query): Builder
    {
        return $query->where('products.quantity', 0);
    }

    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->where('products.status', '!=', 'archived');
    }

    public function stockState(): string
    {
        if ($this->quantity === 0) {
            return 'out_of_stock';
        }

        return $this->quantity <= $this->min_stock_level ? 'low_stock' : 'in_stock';
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? '/media/'.$this->image_path : null;
    }
}
