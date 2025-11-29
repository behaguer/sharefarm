<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ExchangeRateController extends Controller
{
    /**
     * Get current exchange rates
     */
    public function index()
    {
        try {
            // Cache exchange rates for 1 hour to avoid hitting API limits
            $rates = Cache::remember('exchange_rates', 3600, function () {
                return $this->fetchExchangeRates();
            });

            return response()->json([
                'success' => true,
                'data' => $rates,
                'updated_at' => now()->toISOString()
            ]);
        } catch (\Exception $e) {
            Log::error('Exchange rate fetch error: ' . $e->getMessage());
            
            // Fallback to hardcoded rates if API fails
            return response()->json([
                'success' => false,
                'data' => $this->getFallbackRates(),
                'error' => 'Using fallback rates - API unavailable',
                'updated_at' => now()->toISOString()
            ]);
        }
    }

    /**
     * Fetch exchange rates from external API
     */
    private function fetchExchangeRates()
    {
        // Using exchangerate-api.com (free tier: 1500 requests/month)
        // Alternative: fixer.io, currencyapi.com, or exchangeratesapi.io
        $response = Http::timeout(10)->get('https://api.exchangerate-api.com/v4/latest/USD');
        
        if (!$response->successful()) {
            throw new \Exception('Exchange rate API request failed');
        }

        $data = $response->json();
        
        if (!isset($data['rates'])) {
            throw new \Exception('Invalid exchange rate API response');
        }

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
                'rate' => $data['rates']['AUD'] ?? 1.55,
                'symbol' => 'A$',
                'flag' => '🇦🇺',
                'name' => 'Australian Dollar',
                'is_base' => false
            ],
            'NZD' => [
                'code' => 'NZD',
                'rate' => $data['rates']['NZD'] ?? 1.75,
                'symbol' => 'NZ$',
                'flag' => '🇳🇿',
                'name' => 'New Zealand Dollar',
                'is_base' => false
            ]
        ];
    }

    /**
     * Fallback rates if API is unavailable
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
                'is_base' => false
            ],
            'NZD' => [
                'code' => 'NZD',
                'rate' => 1.75,
                'symbol' => 'NZ$',
                'flag' => '🇳🇿',
                'name' => 'New Zealand Dollar',
                'is_base' => false
            ]
        ];
    }

    /**
     * Get exchange rates for conversion (inverse rates for USD conversion)
     */
    public function getConversionRates()
    {
        try {
            $rates = Cache::remember('exchange_rates', 3600, function () {
                return $this->fetchExchangeRates();
            });

            // Return conversion rates (for converting TO USD)
            $conversionRates = [
                'USD' => 1.0,
                'AUD' => 1 / $rates['AUD']['rate'],
                'NZD' => 1 / $rates['NZD']['rate']
            ];

            Log::info('Returning conversion rates', [
                'rates' => $rates,
                'conversion_rates' => $conversionRates
            ]);

            return response()->json([
                'success' => true,
                'data' => $conversionRates,
                'updated_at' => now()->toISOString()
            ]);
        } catch (\Exception $e) {
            Log::error('Conversion rates fetch error: ' . $e->getMessage());
            
            $fallbackRates = [
                'USD' => 1.0,
                'AUD' => 1 / 1.55, // 1 AUD = ~0.645 USD
                'NZD' => 1 / 1.75  // 1 NZD = ~0.571 USD
            ];

            Log::info('Using fallback conversion rates', ['rates' => $fallbackRates]);
            
            return response()->json([
                'success' => false,
                'data' => $fallbackRates,
                'error' => 'Using fallback rates - API unavailable',
                'updated_at' => now()->toISOString()
            ]);
        }
    }
}