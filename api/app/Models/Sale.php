<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    protected $fillable = [
        'transaction_number', 'idempotency_key', 'user_id', 'status', 'sold_at', 'subtotal',
        'discount_type', 'discount_value', 'discount_amount', 'discount_reason', 'tax_rate', 'tax_amount',
        'total', 'cost_total', 'age_check_status', 'age_check_id_type', 'min_age_applied', 'notes',
        'voided_at', 'voided_by', 'void_reason',
    ];

    protected $hidden = ['idempotency_key'];

    protected $casts = [
        'sold_at' => 'datetime',
        'voided_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount_value' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'cost_total' => 'decimal:2',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('sales.status', 'completed');
    }
}
