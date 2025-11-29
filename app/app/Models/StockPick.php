<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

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
        'stocks_purchased',
        'purchase_date',
        'buy_order_complete',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
        'buy_order_complete' => 'boolean',
        'price' => 'decimal:4',
        'price_updated_at' => 'datetime',
        'purchase_date' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the latest stock price for this pick
     */
    public function latestPrice(): HasOne
    {
        return $this->hasOne(StockPrice::class, 'ticker', 'ticker')
            ->latest('created_at');
    }

    /**
     * Get the display name for the stock pick
     */
    public function getNameAttribute()
    {
        return $this->display_name ?: $this->ticker;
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
