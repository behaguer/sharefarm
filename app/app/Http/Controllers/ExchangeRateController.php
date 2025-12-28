<?php

namespace App\Http\Controllers;

use App\Models\ExchangeRate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class ExchangeRateController extends Controller
{
    /**
     * Get current exchange rates from database, fetch from API if missing
     */
    public function index()
    {
        try {
            $currencies = ['AUD', 'NZD'];
            $date = Carbon::today();
            
            $rates = [];
            $missingCurrencies = [];
            
            // Add USD as base currency
            $rates['USD'] = [
                'code' => 'USD',
                'rate' => 1.0,
                'symbol' => '$',
                'flag' => '🇺🇸',
                'name' => 'US Dollar',
                'is_base' => true
            ];
            
            // Check database for each currency
            foreach ($currencies as $currency) {
                $exchangeRate = ExchangeRate::forCurrency($currency)
                    ->latest()
                    ->first();
                
                if ($exchangeRate) {
                    $rates[$currency] = [
                        'code' => $currency,
                        'rate' => $exchangeRate->inverse_rate, // Display rate (1 USD = X foreign)
                        'rate_to_usd' => $exchangeRate->rate, // Conversion rate (1 foreign = X USD)
                        'symbol' => $this->getCurrencySymbol($currency),
                        'flag' => $this->getCurrencyFlag($currency),
                        'name' => $this->getCurrencyName($currency),
                        'is_base' => false,
                        'source' => $exchangeRate->source,
                        'updated_at' => $exchangeRate->updated_at->toISOString()
                    ];
                } else {
                    $missingCurrencies[] = $currency;
                }
            }
            
            // Fetch missing currencies from API
            if (!empty($missingCurrencies)) {
                $fetchedRates = $this->fetchMissingRates($missingCurrencies, $date);
                $rates = array_merge($rates, $fetchedRates);
            }
            
            return response()->json([
                'success' => true,
                'data' => $rates,
                'updated_at' => now()->toISOString()
            ]);
            
        } catch (\Exception $e) {
            Log::error('Exchange rate fetch error: ' . $e->getMessage());
            
            // Fallback to hardcoded rates if everything fails
            return response()->json([
                'success' => false,
                'data' => $this->getFallbackRates(),
                'error' => 'Using fallback rates - API and database unavailable',
                'updated_at' => now()->toISOString()
            ]);
        }
    }
    
    /**
     * Get conversion rates between currencies
     */
    public function getConversionRates(Request $request)
    {
        $from = strtoupper($request->get('from', 'USD'));
        $to = strtoupper($request->get('to', 'USD'));
        
        if ($from === $to) {
            return response()->json([
                'success' => true,
                'rate' => 1.0,
                'from' => $from,
                'to' => $to
            ]);
        }
        
        $rate = $this->getConversionRate($from, $to);
        
        return response()->json([
            'success' => true,
            'rate' => $rate,
            'from' => $from,
            'to' => $to
        ]);
    }
    
    /**
     * Get simple exchange rates for frontend currency conversion
     */
    public function getSimpleRates(Request $request)
    {
        try {
            $rates = [
                'USD' => 1.0
            ];
            
            $today = Carbon::today();
            $currencies = ['AUD', 'NZD'];
            $missingCurrencies = [];
            
            // Check database for each currency
            foreach ($currencies as $currency) {
                $exchangeRate = ExchangeRate::forCurrency($currency)
                    ->forDate($today)
                    ->first();
                    
                if ($exchangeRate) {
                    $rates[$currency] = $exchangeRate->rate;
                    Log::info("Using database rate for {$currency}: {$exchangeRate->rate}");
                } else {
                    $missingCurrencies[] = $currency;
                    Log::info("No database rate found for {$currency} on {$today->toDateString()}");
                }
            }
            
            // Fetch missing rates from API
            if (!empty($missingCurrencies)) {
                Log::info("Fetching missing currencies from API: " . implode(', ', $missingCurrencies));
                $fetchedRates = $this->fetchAndStoreRates($missingCurrencies, $today);
                
                foreach ($fetchedRates as $currency => $rate) {
                    $rates[$currency] = $rate;
                }
            }
            
            return response()->json([
                'success' => true,
                'rates' => $rates,
                'updated_at' => now()->toISOString()
            ]);
            
        } catch (\Exception $e) {
            Log::error('Simple exchange rates fetch error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'rates' => ['USD' => 1.0],
                'error' => 'Could not fetch exchange rates: ' . $e->getMessage(),
                'updated_at' => now()->toISOString()
            ]);
        }
    }
    
    /**
     * Calculate conversion rate between two currencies
     */
    private function getConversionRate($from, $to)
    {
        // Direct USD conversions
        if ($from === 'USD') {
            $rate = ExchangeRate::getLatestRate($to);
            return 1 / $rate; // Convert from USD to foreign currency
        }
        
        if ($to === 'USD') {
            return ExchangeRate::getLatestRate($from); // Convert from foreign currency to USD
        }
        
        // Cross-currency conversion through USD
        $fromToUsd = ExchangeRate::getLatestRate($from);
        $toFromUsd = ExchangeRate::getLatestRate($to);
        
        return $fromToUsd / $toFromUsd;
    }
    
    /**
     * Fetch missing rates from external API and store in database
     */
    private function fetchMissingRates($currencies, $date)
    {
        $rates = [];
        
        foreach ($currencies as $currency) {
            try {
                Log::info("Auto-fetching exchange rate for {$currency}");
                
                $response = Http::timeout(10)->get('https://api.exchangerate-api.com/v4/latest/USD');
                
                if ($response->successful()) {
                    $data = $response->json();
                    
                    if (isset($data['rates'][$currency])) {
                        $usdToForeign = $data['rates'][$currency];
                        $foreignToUsd = 1 / $usdToForeign;
                        
                        // Store in database
                        ExchangeRate::updateOrCreate(
                            [
                                'currency' => $currency,
                                'date' => $date->toDateString()
                            ],
                            [
                                'rate' => $foreignToUsd,
                                'inverse_rate' => $usdToForeign,
                                'source' => 'api_auto',
                                'metadata' => [
                                    'fetched_at' => now()->toISOString(),
                                    'api_source' => 'exchangerate-api.com',
                                    'auto_fetch' => true
                                ]
                            ]
                        );
                        
                        $rates[$currency] = [
                            'code' => $currency,
                            'rate' => $usdToForeign,
                            'rate_to_usd' => $foreignToUsd,
                            'symbol' => $this->getCurrencySymbol($currency),
                            'flag' => $this->getCurrencyFlag($currency),
                            'name' => $this->getCurrencyName($currency),
                            'is_base' => false,
                            'source' => 'api_auto',
                            'updated_at' => now()->toISOString()
                        ];
                        
                        Log::info("Successfully fetched and stored rate for {$currency}: {$foreignToUsd}");
                    }
                }
            } catch (\Exception $e) {
                Log::warning("Failed to auto-fetch rate for {$currency}: " . $e->getMessage());
                
                // Use fallback rate
                $fallbackRates = [
                    'AUD' => 1.55,
                    'NZD' => 1.75,
                ];
                
                $fallbackRate = $fallbackRates[$currency] ?? 1.0;
                
                $rates[$currency] = [
                    'code' => $currency,
                    'rate' => $fallbackRate,
                    'rate_to_usd' => 1 / $fallbackRate,
                    'symbol' => $this->getCurrencySymbol($currency),
                    'flag' => $this->getCurrencyFlag($currency),
                    'name' => $this->getCurrencyName($currency),
                    'is_base' => false,
                    'source' => 'fallback'
                ];
            }
        }
        
        return $rates;
    }
    
    /**
     * Get fallback rates when everything fails
     */
    private function getFallbackRates()
    {
        return [
            'USD' => [
                'code' => 'USD',
                'rate' => 1.0,
                'symbol' => '$',
                'flag' => '🇺🇸',
                'name' => 'US Dollar',
                'is_base' => true
            ],
            'AUD' => [
                'code' => 'AUD',
                'rate' => 1.55,
                'symbol' => 'A$',
                'flag' => '🇦🇺',
                'name' => 'Australian Dollar',
                'is_base' => false,
                'source' => 'fallback'
            ],
            'NZD' => [
                'code' => 'NZD',
                'rate' => 1.75,
                'symbol' => 'NZ$',
                'flag' => '🇳🇿',
                'name' => 'New Zealand Dollar',
                'is_base' => false,
                'source' => 'fallback'
            ]
        ];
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
    
    /**
     * Fetch rates from API and store in database
     */
    private function fetchAndStoreRates($currencies, $date)
    {
        $rates = [];
        
        try {
            Log::info("Fetching exchange rates from API for: " . implode(', ', $currencies));
            
            $response = Http::timeout(10)->get('https://api.exchangerate-api.com/v4/latest/USD');
            
            if ($response->successful()) {
                $data = $response->json();
                Log::info("API response received successfully");
                
                foreach ($currencies as $currency) {
                    if (isset($data['rates'][$currency])) {
                        $usdToForeign = $data['rates'][$currency];
                        $foreignToUsd = 1 / $usdToForeign;
                        
                        // Store in database
                        ExchangeRate::updateOrCreate(
                            [
                                'currency' => $currency,
                                'date' => $date->toDateString()
                            ],
                            [
                                'rate' => $foreignToUsd,
                                'inverse_rate' => $usdToForeign,
                                'source' => 'api_auto',
                                'metadata' => [
                                    'fetched_at' => now()->toISOString(),
                                    'api_source' => 'exchangerate-api.com',
                                    'auto_fetch' => true
                                ]
                            ]
                        );
                        
                        $rates[$currency] = $foreignToUsd;
                        Log::info("Successfully fetched and stored rate for {$currency}: {$foreignToUsd} (1 {$currency} = {$foreignToUsd} USD)");
                    } else {
                        Log::warning("Rate not found in API response for currency: {$currency}");
                    }
                }
            } else {
                Log::error("API request failed with status: " . $response->status());
                throw new \Exception("Exchange rate API request failed");
            }
        } catch (\Exception $e) {
            Log::error("Error fetching exchange rates: " . $e->getMessage());
            throw $e;
        }
        
        return $rates;
    }
}