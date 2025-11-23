<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockPick extends Model
{
    protected $fillable = [
        'user_id',
        'ticker',
        'exchange',
        'display_name',
        'price',
        'currency',
        'price_updated_at',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
        'price' => 'decimal:4',
        'price_updated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope to get only active stock picks
     */
    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    /**
     * Scope to get stock picks for a specific user
     */
    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }
}
