<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class StockPrice extends Model
{
    protected $table = 'stock_prices';
    
    // Now we have both timestamps
    public $timestamps = true;
    
    protected $fillable = [
        'ticker',
        'date',
        'open_price',
        'high_price',
        'low_price',
        'close_price',
        'volume',
        'dividends',
        'stock_splits',
        'price',
        'currency',
    ];
    
    protected $casts = [
        'date' => 'date',
        'open_price' => 'decimal:4',
        'high_price' => 'decimal:4',
        'low_price' => 'decimal:4',
        'close_price' => 'decimal:4',
        'volume' => 'integer',
        'dividends' => 'decimal:4',
        'stock_splits' => 'decimal:4',
        'price' => 'decimal:4',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
    
    /**
     * Scope to get latest prices
     */
    public function scopeLatest($query)
    {
        return $query->orderBy('date', 'desc')->orderBy('created_at', 'desc');
    }
    
    /**
     * Scope to filter by ticker
     */
    public function scopeForTicker($query, string $ticker)
    {
        return $query->where('ticker', $ticker);
    }
    
    /**
     * Scope to get today's prices
     */
    public function scopeToday($query)
    {
        return $query->whereDate('date', today());
    }
    
    /**
     * Get the latest price for a ticker
     */
    public static function getLatestPrice(string $ticker): ?self
    {
        return static::forTicker($ticker)->latest()->first();
    }
    
    /**
     * Get today's price for a ticker
     */
    public static function getTodayPrice(string $ticker): ?self
    {
        return static::forTicker($ticker)->today()->latest()->first();
    }
    
    /**
     * Get price age in hours
     */
    public function getPriceAgeAttribute(): float
    {
        return $this->created_at->diffInHours(now());
    }
    
    /**
     * Check if price is fresh (less than 1 hour old)
     */
    public function getIsFreshAttribute(): bool
    {
        return $this->price_age < 1;
    }
    
    /**
     * Get formatted price with currency
     */
    public function getFormattedPriceAttribute(): string
    {
        // Determine currency based on ticker
        $currency = match (true) {
            str_ends_with($this->ticker, '.AX') => 'AUD',
            str_ends_with($this->ticker, '.NZ') => 'NZD',
            default => 'USD'
        };
        
        return $currency . ' ' . number_format($this->close_price, 2);
    }
}