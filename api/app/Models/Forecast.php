<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Forecast extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'daily_forecast' => 'array',
        'needs_restock' => 'boolean',
        'generated_at' => 'datetime',
        'forecast_quantity' => 'float',
        'forecast_lower' => 'float',
        'forecast_upper' => 'float',
        'forecast_revenue' => 'float',
        'error_wape' => 'float',
        'change_percent' => 'float',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
