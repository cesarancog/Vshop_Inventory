<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    public const ADMIN = 'administrator';

    public const MANAGER = 'manager';

    public const STAFF = 'staff';

    protected $fillable = ['name', 'slug', 'description', 'max_discount_percent'];

    protected $casts = ['max_discount_percent' => 'decimal:2'];

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
