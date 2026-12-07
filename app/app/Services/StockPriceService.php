<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\StockPick;
use App\Models\StockPrice;

class StockPriceService
{
    /**
     * Backfill approximately three months of historical data when a buy is complete.
     * Existing platform data for the ticker is reused and no provider request is made.
     */
    public function backfillThreeMonthsIfMissing(StockPick|string $stockPick, ?string $exchange = null): bool
    {
        $ticker = is_string($stockPick) ? $stockPick : $stockPick->ticker;
        $tickerExchange = is_string($stockPick) ? $exchange : $stockPick->exchange;

        $tickerVariants = match ($tickerExchange) {
            'ASX' => [$ticker, $ticker . '.AX'],
            'NZX' => [$ticker, str_ends_with($ticker, '.NZ') ? $ticker : $ticker . '.NZ'],
            default => [$ticker],
        };

        $tickerVariants = array_values(array_unique(array_filter($tickerVariants)));

        $existingDataCount = StockPrice::query()
            ->where(function ($query) use ($tickerVariants) {
                $query->whereIn('ticker', $tickerVariants);

                foreach ($tickerVariants as $ticker) {
                    $query->orWhereRaw('LOWER(ticker) = ?', [strtolower($ticker)]);
                }
            })
            ->where('date', '>=', now()->subDays(100)->toDateString())
            ->distinct()
            ->count('date');

        if ($existingDataCount >= 60) {
            Log::info('Skipping stock history backfill; three months of platform data exists', [
                'ticker' => $ticker,
                'exchange' => $tickerExchange,
                'date_count' => $existingDataCount,
            ]);
            return true;
        }

        try {
            $exitCode = Artisan::call('stocks:fetch-prices', [
                '--days' => 90,
                '--ticker' => $ticker,
            ]);

            if ($exitCode !== 0) {
                Log::warning('Stock history backfill did not complete successfully', [
                    'ticker' => $ticker,
                    'exchange' => $tickerExchange,
                    'exit_code' => $exitCode,
                ]);
                return false;
            }

            Log::info('Stock history backfill completed', [
                'ticker' => $ticker,
                'exchange' => $tickerExchange,
                'days' => 90,
            ]);
            return true;
        } catch (\Throwable $e) {
            Log::warning('Stock history backfill failed', [
                'ticker' => $ticker,
                'exchange' => $tickerExchange,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Fetch stock price using the Python ShareData system
     */
    public function fetchPrice(string $ticker, string $exchange = 'NASDAQ'): ?array
    {
        try {
            Log::info('Fetching price for ticker', [
                'ticker' => $ticker,
                'exchange' => $exchange,
            ]);
            
            // First, try to get the latest price from the existing database
            $latestPrice = $this->getLatestPriceFromDatabase($ticker, $exchange);
            
            if ($latestPrice) {
                Log::info('Found price in database', ['ticker' => $ticker, 'price' => $latestPrice['price']]);
                return $latestPrice;
            }
            
            Log::info('No recent price found, fetching from Python system', ['ticker' => $ticker]);
            
            // If no recent price exists, fetch it using the Python system
            $pythonPrice = $this->fetchPriceFromPython($ticker, $exchange);
            
            if ($pythonPrice) {
                Log::info('Got price from Python system', ['ticker' => $ticker, 'price' => $pythonPrice['price']]);
                return $pythonPrice;
            }
            
            Log::warning('No price available from any source', ['ticker' => $ticker, 'exchange' => $exchange]);
            
            // Return a default structure with null price but proper currency
            return [
                'price' => null,
                'currency' => $this->getCurrencyForExchange($exchange),
                'timestamp' => now(),
                'source' => 'unavailable',
            ];
            
        } catch (\Exception $e) {
            Log::error('Failed to fetch stock price for ' . $ticker, [
                'error' => $e->getMessage(),
                'ticker' => $ticker,
                'exchange' => $exchange,
            ]);
        }
        
        // Return default structure even on error
        return [
            'price' => null,
            'currency' => $this->getCurrencyForExchange($exchange),
            'timestamp' => now(),
            'source' => 'error',
        ];
    }

    /**
     * Get the latest price from the ShareData database
     */
    private function getLatestPriceFromDatabase(string $ticker, string $exchange): ?array
    {
        try {
            // Format ticker for database lookup
            $dbTicker = $this->formatTickerForDatabase($ticker, $exchange);
            
            Log::info('Searching for ticker in database', [
                'original_ticker' => $ticker,
                'formatted_ticker' => $dbTicker,
                'exchange' => $exchange
            ]);
            
            // Check if the stock_prices table exists in the main database
            $tableExists = DB::select("SHOW TABLES LIKE 'stock_prices'");
                
            if (empty($tableExists)) {
                Log::warning('stock_prices table does not exist in database');
                return null;
            }
            
            // Check for any records with this ticker (case-insensitive)
            $tickerExists = DB::table('stock_prices')
                ->whereRaw('LOWER(ticker) = ?', [strtolower($dbTicker)])
                ->exists();
                
            if (!$tickerExists) {
                Log::info('Ticker not found in database', ['ticker' => $dbTicker]);
                return null;
            }
            
            $latestPrice = DB::table('stock_prices')
                ->whereRaw('LOWER(ticker) = ?', [strtolower($dbTicker)])
                ->orderBy('date', 'desc')
                ->first();
                
            if ($latestPrice) {
                Log::info('Found price record', [
                    'ticker' => $dbTicker,
                    'date' => $latestPrice->date,
                    'price' => $latestPrice->close_price ?? 'NULL'
                ]);
                
                // Check if the price is recent (within last 30 days for more flexibility)
                $priceDate = \Carbon\Carbon::parse($latestPrice->date);
                if ($priceDate->diffInDays(now()) <= 30) {
                    return [
                        'price' => $latestPrice->close_price ? (float) $latestPrice->close_price : null,
                        'currency' => $this->getCurrencyForExchange($exchange),
                        'timestamp' => $priceDate,
                        'source' => 'database',
                    ];
                } else {
                    Log::info('Price data is too old', [
                        'ticker' => $dbTicker,
                        'days_old' => $priceDate->diffInDays(now())
                    ]);
                }
            }
            
        } catch (\Exception $e) {
            Log::error('Could not fetch price from ShareData database', [
                'ticker' => $ticker,
                'formatted_ticker' => $dbTicker ?? 'N/A',
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }
        
        return null;
    }

    /**
     * Fetch price using TickerGetPrice command
     */
    public function fetchPriceFromPython(string $ticker, string $exchange): ?array
    {
        try {
            $formattedTicker = $this->formatTickerForDatabase($ticker, $exchange);
            
            Log::info('Fetching price via TickerGetPrice command', [
                'ticker' => $ticker,
                'formatted_ticker' => $formattedTicker,
                'exchange' => $exchange,
            ]);
            
            // Use the TickerGetPrice command to fetch and update stock_prices table
            $exitCode = Artisan::call('ticker:get-price', [
                '--tickers' => $formattedTicker
            ]);
            
            if ($exitCode !== 0) {
                Log::error('TickerGetPrice command failed', [
                    'ticker' => $formattedTicker,
                    'exit_code' => $exitCode
                ]);
                return null;
            }
            
            Log::info('TickerGetPrice command completed, fetching from database', [
                'ticker' => $formattedTicker
            ]);
            
            // After command completes, get the price from database
            return $this->getLatestPriceFromDatabase($ticker, $exchange);
            
        } catch (\Exception $e) {
            Log::error('Failed to fetch price via TickerGetPrice command', [
                'ticker' => $ticker,
                'error' => $e->getMessage()
            ]);
        }
        
        return null;
    }



    /**
     * Format ticker for database storage (add appropriate suffix)
     */
    private function formatTickerForDatabase(string $ticker, string $exchange): string
    {
        return match ($exchange) {
            'ASX' => $ticker . '.AX',
            'NZX' => str_contains($ticker, '.NZ') ? $ticker : $ticker . '.NZ',
            'NASDAQ', 'NYSE' => $ticker, // No suffix needed
            default => $ticker,
        };
    }

    /**
     * Batch fetch prices for multiple tickers
     */
    public function fetchMultiplePrices(array $tickers): array
    {
        $prices = [];
        
        foreach ($tickers as $tickerData) {
            $ticker = $tickerData['symbol'];
            $exchange = $tickerData['exchange'];
            
            $priceData = $this->fetchPrice($ticker, $exchange);
            if ($priceData) {
                $prices[$ticker] = $priceData;
            }
        }
        
        return $prices;
    }

    /**
     * Update prices for existing stock picks
     */
    public function updatePricesForUser($userId): int
    {
        $updated = 0;
        
        // Get all active stock picks for the user
        $stockPicks = \App\Models\StockPick::where('user_id', $userId)
            ->where('active', true)
            ->get();
            
        foreach ($stockPicks as $pick) {
            $priceData = $this->fetchPrice($pick->ticker, $pick->exchange);
            
            if ($priceData) {
                $pick->update([
                    'price' => $priceData['price'],
                    'currency' => $priceData['currency'],
                    'price_updated_at' => $priceData['timestamp'],
                ]);
                $updated++;
            }
        }
        
        return $updated;
    }
    
    /**
     * Batch refresh prices for multiple tickers using TickerGetPrice command
     */
    public function batchRefreshPrices(array $tickers): array
    {
        $results = [];
        
        Log::info('Starting batch refresh using TickerGetPrice command', ['count' => count($tickers)]);
        
        // Build comma-separated ticker list with proper formatting
        $tickerList = collect($tickers)->map(function ($tickerData) {
            $ticker = $tickerData['symbol'];
            $exchange = $tickerData['exchange'];
            return $this->formatTickerForDatabase($ticker, $exchange);
        })->join(',');
        
        try {
            // Call TickerGetPrice command to update stock_prices table
            $exitCode = Artisan::call('ticker:get-price', [
                '--tickers' => $tickerList
            ]);
            
            if ($exitCode !== 0) {
                Log::error('Batch TickerGetPrice command failed', ['exit_code' => $exitCode]);
                return $results;
            }
            
            // After command completes, fetch results from database
            foreach ($tickers as $tickerData) {
                $ticker = $tickerData['symbol'];
                $exchange = $tickerData['exchange'];
                $displayFormat = $tickerData['display'] ?? $this->formatTickerForDatabase($ticker, $exchange);
                
                $priceData = $this->getLatestPriceFromDatabase($ticker, $exchange);
                
                if ($priceData && $priceData['price'] !== null) {
                    $results[$displayFormat] = $priceData;
                    
                    Log::info('Successfully retrieved price from database', [
                        'ticker' => $ticker,
                        'display_format' => $displayFormat,
                        'price' => $priceData['price']
                    ]);
                } else {
                    Log::warning('No price found in database after refresh', ['ticker' => $ticker]);
                }
            }
            
        } catch (\Exception $e) {
            Log::error('Batch refresh failed', [
                'error' => $e->getMessage(),
                'tickers' => $tickerList
            ]);
        }
        
        Log::info('Batch refresh completed', [
            'total_tickers' => count($tickers),
            'successful_fetches' => count($results)
        ]);
        
        return $results;
    }



    /**
     * Get currency based on exchange
     */
    private function getCurrencyForExchange(string $exchange): string
    {
        return match ($exchange) {
            'ASX' => 'AUD',
            'NZX' => 'NZD',
            'NASDAQ', 'NYSE' => 'USD',
            default => 'USD',
        };
    }

    /**
     * Format price with currency symbol
     */
    public function formatPrice(float $price, string $currency): string
    {
        $symbols = [
            'USD' => '$',
            'AUD' => 'A$',
            'NZD' => 'NZ$',
        ];

        $symbol = $symbols[$currency] ?? $currency;
        
        return $symbol . number_format($price, 2);
    }

    /**
     * Get cached price from database only (no Python calls)
     */
    public function getCachedPrice(string $ticker, string $exchange): ?array
    {
        return $this->getLatestPriceFromDatabase($ticker, $exchange);
    }

    /**
     * Test method to debug database connectivity and data
     */
    public function testDatabaseConnection(): array
    {
        $results = [];
        
        try {
            // Test connection
            $shareDataConfig = [
                'driver' => 'mysql',
                'host' => env('DB_HOST', 'localhost'),
                'database' => env('DB_DATABASE', 'sharefarm'),
                'username' => env('DB_USERNAME', 'root'),
                'password' => env('DB_PASSWORD', ''),
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'port' => env('DB_PORT', 3306),
            ];
            
            config(['database.connections.sharedata' => $shareDataConfig]);
            
            // Test connection
            DB::connection('sharedata')->getPdo();
            $results['connection'] = 'SUCCESS';
            
            // Check if stock_prices table exists
            $tables = DB::connection('sharedata')->select("SHOW TABLES LIKE 'stock_prices'");
            $results['table_exists'] = !empty($tables);
            
            if (!empty($tables)) {
                // Get table structure
                $columns = DB::connection('sharedata')->select("DESCRIBE stock_prices");
                $results['columns'] = collect($columns)->pluck('Field')->toArray();
                
                // Get sample data
                $sampleData = DB::connection('sharedata')
                    ->table('stock_prices')
                    ->orderBy('date', 'desc')
                    ->limit(5)
                    ->get();
                    
                $results['sample_data'] = $sampleData->toArray();
                $results['total_records'] = DB::connection('sharedata')->table('stock_prices')->count();
                
                // Test for specific tickers
                $testTickers = ['AAPL', 'GOOG', 'CBA.AX', 'AIR.NZ'];
                foreach ($testTickers as $ticker) {
                    $count = DB::connection('sharedata')
                        ->table('stock_prices')
                        ->where('ticker', $ticker)
                        ->count();
                    $results['ticker_counts'][$ticker] = $count;
                }
            }
            
        } catch (\Exception $e) {
            $results['error'] = $e->getMessage();
        }
        
        return $results;
    }
}