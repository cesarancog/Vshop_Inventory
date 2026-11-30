<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAdjustment extends Model
{
    public const REASONS = ['count_correction', 'damaged', 'lost', 'expired', 'found', 'other'];

    protected $fillable = ['reference', 'product_id', 'stock_batch_id', 'user_id', 'quantity_before', 'quantity_after', 'difference', 'reason', 'notes'];

    protected $casts = ['quantity_before' => 'integer', 'quantity_after' => 'integer', 'difference' => 'integer'];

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
