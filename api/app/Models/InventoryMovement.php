<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InventoryMovement extends Model
{
    public const TYPES = ['opening', 'stock_in', 'stock_out', 'purchase_receipt', 'sale', 'sale_void', 'adjustment'];

    protected $fillable = [
        'product_id', 'stock_batch_id', 'user_id', 'type', 'quantity', 'quantity_before', 'quantity_after',
        'unit_cost', 'reason', 'notes', 'reference_type', 'reference_id', 'occurred_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'quantity_before' => 'integer',
        'quantity_after' => 'integer',
        'unit_cost' => 'decimal:2',
        'occurred_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // The ledger is append-only. Corrections are new movements.
        static::updating(fn () => throw new LogicException('Inventory movements cannot be modified.'));
        static::deleting(fn () => throw new LogicException('Inventory movements cannot be deleted.'));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
