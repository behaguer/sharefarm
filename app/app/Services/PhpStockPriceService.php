<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use App\Models\StockPrice;
use Carbon\Carbon;

class PhpStockPriceService
{
    /**
     * Fetch current stock price using PHP-based methods with caching
     */
    public function fetchStockPrice(string $ticker): ?array
    {
        // Check cache first (cache for 1 minute to avoid excessive API calls)
        $cacheKey = "stock_price_{$ticker}_" . now()->format('Y-m-d-H-i');
        
        return Cache::remember($cacheKey, 60, function () use ($ticker) {
            Log::info("Fetching stock price for {$ticker} using PHP service");
            
            // Try Yahoo Finance API first (most reliable)
            try {
                $result = $this->fetchFromYahooFinanceAPI($ticker);
                if ($result) {
                    Log::info("Successfully fetched {$ticker} price: {$result['price']} {$result['currency']}");
                    return $result;
                }
            } catch (\Exception $e) {
                Log::warning("Yahoo Finance failed for {$ticker}: " . $e->getMessage());
            }
            
            // Fallback to other APIs only if Yahoo fails
            $fallbackMethods = [
                'fetchFromFinancialModelingPrep',
                'fetchFromAlphaVantage',
            ];
            
            foreach ($fallbackMethods as $method) {
                try {
                    $result = $this->$method($ticker);
                    if ($result) {
                        Log::info("Successfully fetched {$ticker} using fallback {$method}: {$result['price']}");
                        return $result;
                    }
                } catch (\Exception $e) {
                    Log::warning("Failed to fetch {$ticker} using {$method}: " . $e->getMessage());
                }
            }
            
            Log::error("All methods failed for ticker: {$ticker}");
            return null;
        });
    }
    
    /**
     * Yahoo Finance API method (most reliable, no API key needed)
     */
    private function fetchFromYahooFinanceAPI(string $ticker): ?array
    {
        // Try multiple ticker formats automatically instead of manual mapping
        $tickerVariants = $this->generateTickerVariants($ticker);
        
        $lastException = null;
        
        foreach ($tickerVariants as $variant) {
            try {
                Log::info("Trying Yahoo Finance with ticker variant", [
                    'original_ticker' => $ticker,
                    'variant' => $variant
                ]);
                
                $result = $this->fetchFromYahooFinanceWithTicker($variant);
                if ($result) {
                    Log::info("Successfully fetched with variant: {$variant}");
                    return $result;
                }
            } catch (\Exception $e) {
                $lastException = $e;
                Log::debug("Failed with variant {$variant}: " . $e->getMessage());
                continue;
            }
        }
        
        // If all variants failed, throw the last exception
        if ($lastException) {
            throw $lastException;
        }
        
        throw new \Exception("No valid ticker format found for {$ticker}");
    }
    
    /**
     * Generate common ticker format variants for APIs
     */
    private function generateTickerVariants(string $ticker): array
    {
        $variants = [$ticker]; // Always try original first
        
        // Convert dots to dashes (common for Yahoo Finance with class shares)
        if (str_contains($ticker, '.')) {
            $dashVersion = str_replace('.', '-', $ticker);
            $variants[] = $dashVersion;
        }
        
        // Convert dashes to dots (reverse transformation)
        if (str_contains($ticker, '-')) {
            $dotVersion = str_replace('-', '.', $ticker);
            $variants[] = $dotVersion;
        }
        
        // For exchange suffixes that might be missing/wrong
        if (!str_contains($ticker, '.') && !str_contains($ticker, '-')) {
            // Could be a plain ticker that needs exchange suffix
            // This could be enhanced based on known exchange patterns
        }
        
        // Remove duplicates while preserving order
        return array_unique($variants);
    }
    
    /**
     * Actual Yahoo Finance API call with a specific ticker format
     */
    private function fetchFromYahooFinanceWithTicker(string $apiTicker): ?array
    {
        // Get both current quote and historical data for more complete information
        $quoteUrl = "https://query1.finance.yahoo.com/v8/finance/chart/{$apiTicker}?range=1d&interval=1d&includePrePost=true";
        
        $response = Http::timeout(10)
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36'
            ])
            ->get($quoteUrl);
        
        if (!$response->successful()) {
            throw new \Exception("HTTP request failed: " . $response->status());
        }
        
        $data = $response->json();
        
        if (!isset($data['chart']['result'][0])) {
            throw new \Exception("No chart data found in response");
        }
        
        $result = $data['chart']['result'][0];
        $meta = $result['meta'];
        
        // Get current price
        $currentPrice = $meta['regularMarketPrice'] ?? null;
        if (!$currentPrice) {
            throw new \Exception("Price data not found in response");
        }
        
        $currency = strtoupper($meta['currency'] ?? 'USD');
        
        // Initialize return data with current price
        $returnData = [
            'price' => (float) $currentPrice,
            'currency' => $currency,
            'source' => 'Yahoo Finance API',
            'timestamp' => now(),
            'open' => null,
            'high' => null,
            'low' => null,
            'volume' => null,
            'dividends' => null,
            'stock_splits' => null,
        ];
        
        // Try to get historical data for today if available
        if (isset($result['indicators']['quote'][0])) {
            $quote = $result['indicators']['quote'][0];
            
            // Get the latest (most recent) data point
            $latestIndex = count($quote['close']) - 1;
            if ($latestIndex >= 0) {
                $returnData['open'] = $quote['open'][$latestIndex] ?? null;
                $returnData['high'] = $quote['high'][$latestIndex] ?? null;
                $returnData['low'] = $quote['low'][$latestIndex] ?? null;
                $returnData['volume'] = $quote['volume'][$latestIndex] ?? null;
            }
        }
        
        // Check for dividend and split data
        if (isset($result['events'])) {
            $events = $result['events'];
            
            // Get most recent dividend
            if (isset($events['dividends'])) {
                $latestDividend = end($events['dividends']);
                $returnData['dividends'] = $latestDividend['amount'] ?? null;
            }
            
            // Get most recent stock split
            if (isset($events['splits'])) {
                $latestSplit = end($events['splits']);
                $returnData['stock_splits'] = $latestSplit['splitRatio'] ?? null;
            }
        }
        
        return $returnData;
    }
    
    /**
     * Financial Modeling Prep API (free tier available)
     */
    private function fetchFromFinancialModelingPrep(string $ticker): ?array
    {
        // Free API key - you can register at https://financialmodelingprep.com/developer/docs
        $apiKey = 'demo'; // Replace with actual API key for production
        $url = "https://financialmodelingprep.com/api/v3/quote/{$ticker}?apikey={$apiKey}";
        
        $response = Http::timeout(10)->get($url);
        
        if (!$response->successful()) {
            throw new \Exception("HTTP request failed: " . $response->status());
        }
        
        $data = $response->json();
        
        if (empty($data) || !isset($data[0]['price'])) {
            throw new \Exception("Price data not found in response");
        }
        
        return [
            'price' => (float) $data[0]['price'],
            'currency' => 'USD', // FMP primarily returns USD prices
            'source' => 'Financial Modeling Prep',
            'timestamp' => now(),
            'open' => $data[0]['open'] ?? null,
            'high' => $data[0]['dayHigh'] ?? null,
            'low' => $data[0]['dayLow'] ?? null,
            'volume' => $data[0]['volume'] ?? null,
            'dividends' => null, // Not available in this API
            'stock_splits' => null, // Not available in this API
        ];
    }
    
    /**
     * Alpha Vantage API (free tier available)
     */
    private function fetchFromAlphaVantage(string $ticker): ?array
    {
        // Free API key - register at https://www.alphavantage.co/support/#api-key
        $apiKey = 'demo'; // Replace with actual API key for production
        $url = "https://www.alphavantage.co/query?function=GLOBAL_QUOTE&symbol={$ticker}&apikey={$apiKey}";
        
        $response = Http::timeout(10)->get($url);
        
        if (!$response->successful()) {
            throw new \Exception("HTTP request failed: " . $response->status());
        }
        
        $data = $response->json();
        
        if (!isset($data['Global Quote']['05. price'])) {
            throw new \Exception("Price data not found in response");
        }
        
        return [
            'price' => (float) $data['Global Quote']['05. price'],
            'currency' => 'USD',
            'source' => 'Alpha Vantage',
            'timestamp' => now(),
            'open' => (float) $data['Global Quote']['02. open'] ?? null,
            'high' => (float) $data['Global Quote']['03. high'] ?? null,
            'low' => (float) $data['Global Quote']['04. low'] ?? null,
            'volume' => (int) $data['Global Quote']['06. volume'] ?? null,
            'dividends' => null, // Not available in this API
            'stock_splits' => null, // Not available in this API
        ];
    }
    
    /**
     * Save price to database and return formatted result
     */
    public function fetchAndSavePrice(string $ticker): ?array
    {
        $priceData = $this->fetchStockPrice($ticker);
        
        if (!$priceData) {
            return null;
        }
        
        // Save to database
        try {
            StockPrice::updateOrCreate(
                [
                    'ticker' => $ticker,
                    'date' => Carbon::today()
                ],
                [
                    'close_price' => $priceData['price'],
                    'open_price' => $priceData['open'] ?? $priceData['price'], // Use current price as fallback
                    'high_price' => $priceData['high'] ?? $priceData['price'],
                    'low_price' => $priceData['low'] ?? $priceData['price'],
                    'volume' => $priceData['volume'],
                    'dividends' => $priceData['dividends'],
                    'stock_splits' => $priceData['stock_splits'],
                ]
            );
            
            Log::info("Saved price to database", [
                'ticker' => $ticker,
                'price' => $priceData['price'],
                'source' => $priceData['source']
            ]);
            
            return $priceData;
            
        } catch (\Exception $e) {
            Log::error("Failed to save price to database: " . $e->getMessage());
            return $priceData; // Return the price data even if save failed
        }
    }
    
    /**
     * Batch fetch multiple tickers with optimized processing
     */
    public function fetchMultiplePrices(array $tickers): array
    {
        $results = [];
        $batchSize = 5; // Process in smaller batches to avoid overwhelming APIs
        $batches = array_chunk($tickers, $batchSize);
        
        foreach ($batches as $batch) {
            foreach ($batch as $ticker) {
                $result = $this->fetchAndSavePrice($ticker);
                $results[$ticker] = $result;
            }
            
            // Small delay between batches only
            if (count($batches) > 1) {
                usleep(200000); // 0.2 second delay between batches
            }
        }
        
        return $results;
    }
}