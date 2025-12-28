<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Trade extends Model
{
    protected $fillable = [
        'user_id',
        'ticker',
        'side',
        'name',
        'shares',
        'price_per_share',
        'price_currency',
        'total_cost_local',
        'total_cost_usd',
        'exchange_rate',
        'exchange_rate_text',
        'order_date',
        'status',
        'order_data',
    ];

    protected $casts = [
        'shares' => 'decimal:8',
        'price_per_share' => 'decimal:4',
        'total_cost_local' => 'decimal:4',
        'total_cost_usd' => 'decimal:4',
        'exchange_rate' => 'decimal:6',
        'order_date' => 'datetime',
        'order_data' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the user that owns the trade
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope to get trades for a specific user
     */
    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope to get confirmed trades only
     */
    public function scopeConfirmed($query)
    {
        return $query->where('status', 'confirmed');
    }

    /**
     * Scope to get pending trades only
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope to get buy trades only
     */
    public function scopeBuyTrades($query)
    {
        return $query->where('side', 'buy');
    }

    /**
     * Scope to get sell trades only
     */
    public function scopeSellTrades($query)
    {
        return $query->where('side', 'sell');
    }

    /**
     * Get formatted total cost with currency
     */
    public function getFormattedTotalCostAttribute(): string
    {
        return $this->price_currency . ' ' . number_format($this->total_cost_local, 2);
    }

    /**
     * Get formatted total cost in USD
     */
    public function getFormattedTotalCostUsdAttribute(): string
    {
        return '$' . number_format($this->total_cost_usd, 2) . ' USD';
    }

    /**
     * Get the position this trade affects
     */
    public function position()
    {
        return $this->belongsTo(Position::class, 'ticker', 'ticker')
            ->where('user_id', $this->user_id);
    }

    /**
     * Boot method to handle position updates when trades are created
     */
    protected static function booted()
    {
        static::created(function ($trade) {
            $trade->updatePosition();
        });
    }

    /**
     * Update the corresponding position when a trade is made
     */
    public function updatePosition()
    {
        $position = Position::firstOrCreate(
            [
                'user_id' => $this->user_id,
                'ticker' => $this->ticker,
            ],
            [
                'name' => $this->name,
                'quantity' => 0,
                'average_cost_per_share' => 0,
                'cost_currency' => $this->price_currency,
                'total_cost_basis' => 0,
                'total_cost_basis_usd' => 0,
            ]
        );

        $position->updateFromTrade($this);
    }
}
