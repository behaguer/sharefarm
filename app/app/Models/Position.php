<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Position extends Model
{
    protected $fillable = [
        'user_id',
        'ticker',
        'name',
        'quantity',
        'average_cost_per_share',
        'cost_currency',
        'total_cost_basis',
        'total_cost_basis_usd',
        'unrealized_pnl',
        'unrealized_pnl_percentage',
        'first_trade_date',
        'last_trade_date',
        'last_price_update',
        'metadata',
    ];

    protected $casts = [
        'quantity' => 'decimal:8',
        'average_cost_per_share' => 'decimal:4',
        'total_cost_basis' => 'decimal:4',
        'total_cost_basis_usd' => 'decimal:4',
        'unrealized_pnl' => 'decimal:4',
        'unrealized_pnl_percentage' => 'decimal:4',
        'first_trade_date' => 'datetime',
        'last_trade_date' => 'datetime',
        'last_price_update' => 'datetime',
        'metadata' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the user that owns the position
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get all trades for this position
     */
    public function trades(): HasMany
    {
        return $this->hasMany(Trade::class, 'ticker', 'ticker')
            ->where('user_id', $this->user_id);
    }

    /**
     * Scope to get active positions (quantity > 0)
     */
    public function scopeActive($query)
    {
        return $query->where('quantity', '>', 0);
    }

    /**
     * Scope to get positions for a specific user
     */
    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope to get positions with unrealized gains
     */
    public function scopeWithGains($query)
    {
        return $query->where('unrealized_pnl', '>', 0);
    }

    /**
     * Scope to get positions with unrealized losses
     */
    public function scopeWithLosses($query)
    {
        return $query->where('unrealized_pnl', '<', 0);
    }

    /**
     * Calculate the current market value of the position
     */
    public function getMarketValueAttribute()
    {
        // This would need current price data - placeholder for now
        return $this->quantity * ($this->current_price ?? $this->average_cost_per_share);
    }

    /**
     * Get formatted total cost basis
     */
    public function getFormattedCostBasisAttribute(): string
    {
        return $this->cost_currency . ' ' . number_format($this->total_cost_basis, 2);
    }

    /**
     * Get formatted unrealized P&L
     */
    public function getFormattedUnrealizedPnlAttribute(): string
    {
        $sign = $this->unrealized_pnl >= 0 ? '+' : '';
        return $sign . '$' . number_format($this->unrealized_pnl, 2) . ' USD';
    }

    /**
     * Update position based on a new trade
     */
    public function updateFromTrade(Trade $trade)
    {
        if ($trade->side === 'buy') {
            $this->addShares($trade->shares, $trade->price_per_share, $trade->price_currency, $trade->order_date, $trade->total_cost_usd);
        } else {
            $this->removeShares($trade->shares, $trade->order_date);
        }
    }

    /**
     * Add shares to position (buy trade)
     */
    private function addShares($shares, $pricePerShare, $currency, $tradeDate, $tradeUsdCost = null)
    {
        $newCostBasis = $shares * $pricePerShare;
        $totalShares = $this->quantity + $shares;
        
        if ($this->quantity == 0) {
            // New position
            $this->quantity = $shares;
            $this->average_cost_per_share = $pricePerShare;
            $this->cost_currency = $currency;
            $this->total_cost_basis = $newCostBasis;
            $this->total_cost_basis_usd = $tradeUsdCost ?: $newCostBasis; // Use trade USD cost if provided
            $this->first_trade_date = $tradeDate;
        } else {
            // Add to existing position - calculate new average cost
            $totalCostBasis = $this->total_cost_basis + $newCostBasis;
            $totalCostBasisUsd = $this->total_cost_basis_usd + ($tradeUsdCost ?: $newCostBasis);
            $this->quantity = $totalShares;
            $this->average_cost_per_share = $totalCostBasis / $totalShares;
            $this->total_cost_basis = $totalCostBasis;
            $this->total_cost_basis_usd = $totalCostBasisUsd;
        }
        
        $this->last_trade_date = $tradeDate;
        $this->save();
    }

    /**
     * Remove shares from position (sell trade)
     */
    private function removeShares($shares, $tradeDate)
    {
        $this->quantity -= $shares;
        
        if ($this->quantity <= 0) {
            // Position closed
            $this->quantity = 0;
            $this->average_cost_per_share = null;
            $this->total_cost_basis = 0;
        } else {
            // Partial sale - cost basis per share remains the same
            $this->total_cost_basis = $this->quantity * $this->average_cost_per_share;
        }
        
        $this->last_trade_date = $tradeDate;
        $this->save();
    }
}
