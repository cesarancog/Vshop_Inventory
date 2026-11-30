<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    public const METHODS = ['cash', 'card', 'ewallet', 'bank_transfer'];

    protected $fillable = ['sale_id', 'method', 'amount', 'tendered', 'change_given', 'reference'];

    protected $casts = ['amount' => 'decimal:2', 'tendered' => 'decimal:2', 'change_given' => 'decimal:2'];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
