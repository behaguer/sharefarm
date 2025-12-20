<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class ExchangeRate extends Model
{
    protected $table = 'exchange_rates';
    
    public $timestamps = true;
    
    protected $fillable = [
        'currency',
        'date',
        'rate',
        'inverse_rate',
        'source',
        'metadata',
    ];
    
    protected $casts = [
        'date' => 'date',
        'rate' => 'decimal:6',
        'inverse_rate' => 'decimal:6',
        'metadata' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
    
    /**
     * Scope to get latest rates
     */
    public function scopeLatest($query)
    {
        return $query->orderBy('date', 'desc')->orderBy('created_at', 'desc');
    }
    
    /**
     * Scope to get rates for a specific currency
     */
    public function scopeForCurrency($query, $currency)
    {
        return $query->where('currency', strtoupper($currency));
    }
    
    /**
     * Scope to get rates for a specific date
     */
    public function scopeForDate($query, $date)
    {
        if ($date instanceof Carbon) {
            $date = $date->toDateString();
        }
        return $query->where('date', $date);
    }
    
    /**
     * Get the latest exchange rate for a currency
     */
    public static function getLatestRate($currency, $fallbackRate = null)
    {
        $rate = static::forCurrency($currency)
            ->latest()
            ->first();
            
        if ($rate) {
            return $rate->rate;
        }
        
        // Return fallback rates for known currencies
        $fallbacks = [
            'AUD' => 1/1.55, // 0.6451612903
            'NZD' => 1/1.75, // 0.5714285714
        ];
        
        return $fallbackRate ?? $fallbacks[strtoupper($currency)] ?? 1.0;
    }
    
    /**
     * Convert amount from currency to USD
     */
    public static function convertToUSD($amount, $currency)
    {
        if (strtoupper($currency) === 'USD') {
            return $amount;
        }
        
        $rate = static::getLatestRate($currency);
        return $amount * $rate;
    }
    
    /**
     * Convert amount from USD to currency
     */
    public static function convertFromUSD($amount, $currency)
    {
        if (strtoupper($currency) === 'USD') {
            return $amount;
        }
        
        $rate = static::getLatestRate($currency);
        return $amount / $rate; // Divide by rate to get foreign currency amount
    }
    
    /**
     * Boot method to auto-calculate inverse rate
     */
    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($exchangeRate) {
            if ($exchangeRate->rate && !$exchangeRate->inverse_rate) {
                $exchangeRate->inverse_rate = 1 / $exchangeRate->rate;
            }
        });
        
        static::updating(function ($exchangeRate) {
            if ($exchangeRate->rate && !$exchangeRate->inverse_rate) {
                $exchangeRate->inverse_rate = 1 / $exchangeRate->rate;
            }
        });
    }
}
