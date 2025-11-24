<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

class StockPriceService
{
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
            
            // Connect to the ShareData database and get the latest price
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
            
            // Use a separate connection for ShareData
            config(['database.connections.sharedata' => $shareDataConfig]);
            
            // First, check if the table exists and has data
            $tableExists = DB::connection('sharedata')
                ->select("SHOW TABLES LIKE 'stock_prices'");
                
            if (empty($tableExists)) {
                Log::warning('stock_prices table does not exist in ShareData database');
                return null;
            }
            
            // Check for any records with this ticker (case-insensitive)
            $tickerExists = DB::connection('sharedata')
                ->table('stock_prices')
                ->whereRaw('LOWER(ticker) = ?', [strtolower($dbTicker)])
                ->exists();
                
            if (!$tickerExists) {
                Log::info('Ticker not found in database', ['ticker' => $dbTicker]);
                return null;
            }
            
            $latestPrice = DB::connection('sharedata')
                ->table('stock_prices')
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
     * Fetch price using the Python ShareData system
     */
    public function fetchPriceFromPython(string $ticker, string $exchange): ?array
    {
        try {
            $pythonPath = base_path('../ShareData');
            $formattedTicker = $this->formatTickerForDatabase($ticker, $exchange);
            
            Log::info('Running Python script to fetch price', [
                'ticker' => $formattedTicker,
                'python_path' => $pythonPath,
            ]);
            
            // Check if Python path exists
            if (!is_dir($pythonPath)) {
                Log::error('ShareData Python directory not found', ['path' => $pythonPath]);
                return null;
            }
            
            // Run the Python script to fetch the latest price for this ticker
            // Try multiple Python commands in order of preference
            $pythonCommands = $this->getPythonCommands();
            $result = null;
            
            foreach ($pythonCommands as $pythonCmd) {
                $result = Process::path($pythonPath)
                    ->timeout(60) // 60 second timeout
                    ->run([
                        $pythonCmd, 'main.py', 'process', 'ticker', $formattedTicker, '--period', '1d'
                    ]);
                    
                if ($result->successful()) {
                    break;
                }
            }
            
            Log::info('Python script execution result', [
                'ticker' => $formattedTicker,
                'successful' => $result->successful(),
                'exit_code' => $result->exitCode(),
                'output' => $result->output(),
                'error_output' => $result->errorOutput(),
            ]);
            
            if ($result->successful()) {
                // After running the Python script, try to get the price from database again
                sleep(2); // Give the Python script more time to update the database
                $priceFromDb = $this->getLatestPriceFromDatabase($ticker, $exchange);
                
                if ($priceFromDb) {
                    Log::info('Successfully got price after Python execution', [
                        'ticker' => $formattedTicker,
                        'price' => $priceFromDb['price']
                    ]);
                    return $priceFromDb;
                } else {
                    Log::warning('Python script ran successfully but no price found in database', [
                        'ticker' => $formattedTicker
                    ]);
                }
            } else {
                Log::error('Python script failed to fetch price', [
                    'ticker' => $formattedTicker,
                    'exit_code' => $result->exitCode(),
                    'output' => $result->output(),
                    'error' => $result->errorOutput(),
                ]);
            }
            
        } catch (\Exception $e) {
            Log::error('Failed to run Python price fetch', [
                'ticker' => $ticker,
                'formatted_ticker' => $formattedTicker ?? 'N/A',
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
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
     * Batch refresh prices for multiple tickers (for refresh button)
     */
    public function batchRefreshPrices(array $tickers): array
    {
        $results = [];
        $pythonPath = base_path('../ShareData');
        
        Log::info('Starting batch refresh for tickers', ['count' => count($tickers)]);
        
        // Check if Python path exists
        if (!is_dir($pythonPath)) {
            Log::error('ShareData Python directory not found', ['path' => $pythonPath]);
            return $results;
        }
        
        foreach ($tickers as $tickerData) {
            $ticker = $tickerData['symbol'];
            $exchange = $tickerData['exchange'];
            $formattedTicker = $this->formatTickerForDatabase($ticker, $exchange);
            
            Log::info('Batch refreshing ticker', [
                'ticker' => $ticker,
                'exchange' => $exchange,
                'formatted' => $formattedTicker
            ]);
            
            // Try multiple Python commands
            $pythonCommands = $this->getPythonCommands();
            $success = false;
            
            foreach ($pythonCommands as $pythonCmd) {
                try {
                    $result = Process::path($pythonPath)
                        ->timeout(30) // 30 second timeout per ticker
                        ->run([
                            $pythonCmd, 'main.py', 'process', 'ticker', $formattedTicker, '--period', '1d'
                        ]);
                        
                    Log::info('Python execution attempt', [
                        'ticker' => $formattedTicker,
                        'command' => $pythonCmd,
                        'successful' => $result->successful(),
                        'exit_code' => $result->exitCode(),
                        'output' => substr($result->output(), 0, 500), // Limit log size
                        'error' => substr($result->errorOutput(), 0, 500)
                    ]);
                    
                    if ($result->successful()) {
                        $success = true;
                        break;
                    }
                } catch (\Exception $e) {
                    Log::warning('Python command failed', [
                        'ticker' => $formattedTicker,
                        'command' => $pythonCmd,
                        'error' => $e->getMessage()
                    ]);
                }
            }
            
            if ($success) {
                // Wait a moment for database to be updated
                sleep(1);
                
                // Try to get the updated price
                $priceData = $this->getLatestPriceFromDatabase($ticker, $exchange);
                if ($priceData) {
                    // Use the original display format as key (includes .AX, .NZ suffixes)
                    $displayFormat = $tickerData['display'] ?? $tickerData['symbol'];
                    $results[$displayFormat] = $priceData;
                    Log::info('Successfully fetched price after Python execution', [
                        'ticker' => $ticker,
                        'display_format' => $displayFormat,
                        'price' => $priceData['price']
                    ]);
                } else {
                    Log::warning('Python ran successfully but no price data found', ['ticker' => $ticker]);
                }
            } else {
                Log::error('All Python commands failed for ticker', ['ticker' => $formattedTicker]);
            }
        }
        
        Log::info('Batch refresh completed', [
            'total_tickers' => count($tickers),
            'successful_fetches' => count($results)
        ]);
        
        return $results;
    }

    /**
     * Get available Python commands to try
     */
    private function getPythonCommands(): array
    {
        $commands = ['py', 'python', 'python3'];
        
        // Add common Windows Python installation paths
        if (PHP_OS_FAMILY === 'Windows') {
            $userName = getenv('USERNAME') ?: getenv('USER');
            if ($userName) {
                // Try common Python installation locations
                $possiblePaths = [
                    "C:\\Users\\{$userName}\\AppData\\Local\\Programs\\Python\\Python313\\python.exe",
                    "C:\\Users\\{$userName}\\AppData\\Local\\Programs\\Python\\Python312\\python.exe",
                    "C:\\Users\\{$userName}\\AppData\\Local\\Programs\\Python\\Python311\\python.exe",
                    "C:\\Python313\\python.exe",
                    "C:\\Python312\\python.exe",
                    "C:\\Python311\\python.exe",
                ];
                
                foreach ($possiblePaths as $path) {
                    if (file_exists($path)) {
                        array_unshift($commands, $path);
                        break; // Use the first one found
                    }
                }
            }
        }
        
        return $commands;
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