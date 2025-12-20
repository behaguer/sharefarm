<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExchangeRate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;

class ExchangeRateController extends Controller
{
    /**
     * Get current exchange rates, fetching from API if not available
     */
    public function getCurrentRates(Request $request)
    {
        $currencies = $request->get('currencies', ['AUD', 'NZD']);
        $date = Carbon::today();
        
        $rates = [];
        $missingCurrencies = [];
        
        // Check what rates we have in database
        foreach ($currencies as $currency) {
            $currency = strtoupper($currency);
            
            if ($currency === 'USD') {
                $rates[$currency] = [
                    'code' => 'USD',
                    'rate' => 1.0,
                    'symbol' => '$',
                    'flag' => '🇺🇸',
                    'name' => 'US Dollar',
                    'is_base' => true,
                    'source' => 'base'
                ];
                continue;
            }
            
            $exchangeRate = ExchangeRate::forCurrency($currency)
                ->forDate($date)
                ->first();
            
            if (!$exchangeRate) {
                // Try to get rate from yesterday or recent days
                $exchangeRate = ExchangeRate::forCurrency($currency)
                    ->latest()
                    ->first();
            }
            
            if ($exchangeRate) {
                $rates[$currency] = [
                    'code' => $currency,
                    'rate' => $exchangeRate->inverse_rate, // For display (USD to foreign currency)
                    'rate_to_usd' => $exchangeRate->rate, // For conversion (foreign to USD)
                    'symbol' => $this->getCurrencySymbol($currency),
                    'flag' => $this->getCurrencyFlag($currency),
                    'name' => $this->getCurrencyName($currency),
                    'is_base' => false,
                    'source' => $exchangeRate->source,
                    'date' => $exchangeRate->date->format('Y-m-d')
                ];
            } else {
                $missingCurrencies[] = $currency;
            }
        }
        
        // Fetch missing rates from API
        if (!empty($missingCurrencies)) {
            $fetchedRates = $this->fetchMissingRates($missingCurrencies, $date);
            $rates = array_merge($rates, $fetchedRates);
        }
        
        return response()->json([
            'success' => true,
            'data' => array_values($rates),
            'updated_at' => now()->toISOString()
        ]);
    }
    
    /**
     * Get exchange rate for conversion between currencies
     */
    public function getConversionRate(Request $request)
    {
        $from = strtoupper($request->get('from', 'USD'));
        $to = strtoupper($request->get('to', 'USD'));
        $date = $request->get('date', Carbon::today()->format('Y-m-d'));
        
        if ($from === $to) {
            return response()->json([
                'success' => true,
                'rate' => 1.0,
                'from' => $from,
                'to' => $to,
                'date' => $date
            ]);
        }
        
        $rate = $this->getExchangeRate($from, $to, $date);
        
        return response()->json([
            'success' => true,
            'rate' => $rate,
            'from' => $from,
            'to' => $to,
            'date' => $date
        ]);
    }
    
    /**
     * Get exchange rate between two currencies
     */
    private function getExchangeRate($from, $to, $date = null)
    {
        $date = $date ? Carbon::parse($date) : Carbon::today();
        
        // If converting to/from USD, use direct rates
        if ($from === 'USD') {
            $rate = ExchangeRate::forCurrency($to)->latest()->first();
            return $rate ? (1 / $rate->rate) : $this->getFallbackRate($from, $to);
        }
        
        if ($to === 'USD') {
            $rate = ExchangeRate::forCurrency($from)->latest()->first();
            return $rate ? $rate->rate : $this->getFallbackRate($from, $to);
        }
        
        // For cross-currency conversion, convert through USD
        $fromToUsd = ExchangeRate::forCurrency($from)->latest()->first();
        $toFromUsd = ExchangeRate::forCurrency($to)->latest()->first();
        
        if ($fromToUsd && $toFromUsd) {
            return ($fromToUsd->rate) / ($toFromUsd->rate);
        }
        
        return $this->getFallbackRate($from, $to);
    }
    
    /**
     * Get fallback rate for known currency pairs
     */
    private function getFallbackRate($from, $to)
    {
        $fallbacks = [
            'USD_AUD' => 1.55,
            'USD_NZD' => 1.75,
            'AUD_USD' => 1/1.55,
            'NZD_USD' => 1/1.75,
        ];
        
        return $fallbacks["{$from}_{$to}"] ?? 1.0;
    }
    
    /**
     * Fetch missing rates from external API
     */
    private function fetchMissingRates($currencies, $date)
    {
        $rates = [];
        
        foreach ($currencies as $currency) {
            try {
                $rate = $this->fetchCurrencyFromAPI($currency);
                
                if ($rate) {
                    // Store in database
                    ExchangeRate::updateOrCreate(
                        [
                            'currency' => $currency,
                            'date' => $date->toDateString()
                        ],
                        [
                            'rate' => $rate,
                            'inverse_rate' => 1 / $rate,
                            'source' => 'api_auto',
                            'metadata' => [
                                'fetched_at' => now()->toISOString(),
                                'auto_fetch' => true
                            ]
                        ]
                    );
                    
                    $rates[$currency] = [
                        'code' => $currency,
                        'rate' => 1 / $rate, // Display rate (USD to foreign)
                        'rate_to_usd' => $rate, // Conversion rate (foreign to USD)
                        'symbol' => $this->getCurrencySymbol($currency),
                        'flag' => $this->getCurrencyFlag($currency),
                        'name' => $this->getCurrencyName($currency),
                        'is_base' => false,
                        'source' => 'api_auto',
                        'date' => $date->format('Y-m-d')
                    ];
                }
            } catch (\Exception $e) {
                \Log::warning("Failed to fetch exchange rate for {$currency}: " . $e->getMessage());
                
                // Use fallback rate
                $fallbackRate = $this->getFallbackRate('USD', $currency);
                $toUsdRate = 1 / $fallbackRate;
                
                $rates[$currency] = [
                    'code' => $currency,
                    'rate' => $fallbackRate,
                    'rate_to_usd' => $toUsdRate,
                    'symbol' => $this->getCurrencySymbol($currency),
                    'flag' => $this->getCurrencyFlag($currency),
                    'name' => $this->getCurrencyName($currency),
                    'is_base' => false,
                    'source' => 'fallback',
                    'date' => $date->format('Y-m-d')
                ];
            }
        }
        
        return $rates;
    }
    
    /**
     * Fetch single currency rate from external API
     */
    private function fetchCurrencyFromAPI($currency)
    {
        try {
            $response = Http::timeout(30)->get("https://api.exchangerate-api.com/v4/latest/USD");
            
            if ($response->successful()) {
                $data = $response->json();
                
                if (isset($data['rates'][$currency])) {
                    $usdToCurrency = $data['rates'][$currency];
                    return 1 / $usdToCurrency; // Convert to currency-to-USD rate
                }
            }
        } catch (\Exception $e) {
            \Log::warning("API fetch failed for {$currency}: " . $e->getMessage());
        }
        
        return null;
    }
    
    private function getCurrencySymbol($currency)
    {
        $symbols = [
            'USD' => '$',
            'AUD' => 'A$',
            'NZD' => 'NZ$',
            'EUR' => '€',
            'GBP' => '£',
        ];
        
        return $symbols[$currency] ?? $currency;
    }
    
    private function getCurrencyFlag($currency)
    {
        $flags = [
            'USD' => '🇺🇸',
            'AUD' => '🇦🇺',
            'NZD' => '🇳🇿',
            'EUR' => '🇪🇺',
            'GBP' => '🇬🇧',
        ];
        
        return $flags[$currency] ?? '🌍';
    }
    
    private function getCurrencyName($currency)
    {
        $names = [
            'USD' => 'US Dollar',
            'AUD' => 'Australian Dollar',
            'NZD' => 'New Zealand Dollar',
            'EUR' => 'Euro',
            'GBP' => 'British Pound',
        ];
        
        return $names[$currency] ?? $currency;
    }
}
