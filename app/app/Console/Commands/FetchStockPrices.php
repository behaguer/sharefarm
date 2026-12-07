<?php

namespace App\Console\Commands;

use App\Models\Position;
use App\Models\StockPick;
use App\Models\StockPrice;
use App\Services\PhpStockPriceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class FetchStockPrices extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'stocks:fetch-prices {--days=30 : Number of days to fetch historical data for} {--ticker= : Specific ticker to fetch (optional)} {--today : Fetch today\'s closing prices for all stock_picks tickers}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fetch stock price data for the last X days for all tickers in positions table, or today\'s prices for stock_picks with --today';

    private PhpStockPriceService $stockPriceService;

    public function __construct(PhpStockPriceService $stockPriceService)
    {
        parent::__construct();
        $this->stockPriceService = $stockPriceService;
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $days = $this->option('days');
        $specificTicker = $this->option('ticker');
        $today = $this->option('today');
        
        if ($today) {
            return $this->handleTodayPrices();
        }
        
        $this->info("Fetching stock prices for the last {$days} days...");

        // An explicit ticker is a direct fetch target. It must not require an
        // existing position, since buy confirmation creates the trade/stock
        // before a position or historical price necessarily exists.
        if ($specificTicker) {
            $tickers = [$specificTicker];
        } else {
            $positionTickers = Position::select('ticker')->distinct()->pluck('ticker')->toArray();
            $stockPickTickers = StockPick::select('ticker')
                ->where('active', true)
                ->distinct()
                ->pluck('ticker')
                ->toArray();

            $tickers = array_values(array_unique(array_merge($positionTickers, $stockPickTickers)));
        }

        if (empty($tickers)) {
            $this->warn('No tickers found in positions table');
            return Command::FAILURE;
        }

        $this->info('Found tickers: ' . implode(', ', $tickers));
        
        $bar = $this->output->createProgressBar(count($tickers));
        $bar->start();

        $successCount = 0;
        $errorCount = 0;

        foreach ($tickers as $ticker) {
            $this->newLine();
            $this->info("Fetching {$ticker}:");
            
            try {
                $this->fetchTickerData($ticker, $days);
                $this->line("  → ✅ Success");
                $successCount++;
            } catch (\Exception $e) {
                $this->error("  → ❌ Failed: " . $e->getMessage());
                $errorCount++;
            }
            
            $bar->advance();
            
            // Add small delay to avoid rate limiting
            usleep(200000); // 200ms delay
        }

        $bar->finish();
        
        $this->newLine();
        $this->info("Fetch completed!");
        $this->info("Success: {$successCount} tickers");
        if ($errorCount > 0) {
            $this->warn("Errors: {$errorCount} tickers");
        }

        return Command::SUCCESS;
    }

    /**
     * Handle fetching today's closing prices for all stock_picks tickers
     */
    private function handleTodayPrices()
    {
        $this->info("Fetching today's closing prices for all stock_picks tickers...");

        // Get unique tickers from stock_picks table
        $tickers = StockPick::select('ticker')->distinct()->pluck('ticker')->toArray();

        if (empty($tickers)) {
            $this->warn('No tickers found in stock_picks table');
            return Command::FAILURE;
        }

        $this->info('Found stock_picks tickers: ' . implode(', ', $tickers));
        
        $bar = $this->output->createProgressBar(count($tickers));
        $bar->start();

        $successCount = 0;
        $errorCount = 0;

        foreach ($tickers as $ticker) {
            $this->newLine();
            $this->info("Fetching today's price for {$ticker}:");
            
            try {
                $this->fetchTodayPrice($ticker);
                $this->line("  → ✅ Success");
                $successCount++;
            } catch (\Exception $e) {
                $this->error("  → ❌ Failed: " . $e->getMessage());
                $errorCount++;
            }
            
            $bar->advance();
            
            // Add small delay to avoid rate limiting
            usleep(200000); // 200ms delay
        }

        $bar->finish();
        
        $this->newLine();
        $this->info("Today's prices fetch completed!");
        $this->info("Success: {$successCount} tickers");
        if ($errorCount > 0) {
            $this->warn("Errors: {$errorCount} tickers");
        }

        return Command::SUCCESS;
    }

    /**
     * Fetch price data for a specific ticker
     */
    private function fetchTickerData($ticker, $days)
    {
        // Try to get the stock pick to determine the exchange (for positions, this may not exist)
        $stockPick = StockPick::where('ticker', $ticker)->first();
        
        // Determine the exchange and format ticker appropriately
        $apiTicker = $this->formatTickerForAPI($ticker, $stockPick);
        
        // For single day requests, use the PhpStockPriceService which handles BRK.B properly
        if ($days <= 1) {
            $this->info("  → Using PhpStockPriceService for single day (includes BRK.B handling)...");
            
            $result = $this->stockPriceService->fetchStockPrice($apiTicker);
            
            if ($result && isset($result['price']) && $result['price'] > 0) {
                $todayDate = now()->format('Y-m-d');
                $currency = $result['currency'] ?? $this->determineCurrency($ticker, $stockPick);
                
                StockPrice::updateOrCreate(
                    [
                        'ticker' => $ticker,
                        'date' => $todayDate
                    ],
                    [
                        'price' => $result['price'],
                        'close_price' => $result['price'],
                        'open_price' => $result['open_price'] ?? $result['price'],
                        'high_price' => $result['high_price'] ?? $result['price'],
                        'low_price' => $result['low_price'] ?? $result['price'],
                        'volume' => $result['volume'] ?? 0,
                        'currency' => $currency,
                    ]
                );
                
                $this->line("  → Price: {$result['price']} {$currency} (via {$result['source']})");
                return;
            } else {
                throw new \Exception("PhpStockPriceService returned no price data");
            }
        }
        
        // For multi-day historical requests, use the existing historical data logic
        $this->info("  → Fetching {$days} days of historical data...");
        
        // Calculate date range
        $endDate = now();
        $startDate = now()->subDays($days);
        
        // Try to fetch from a free API (using Alpha Vantage as example)
        // You can replace this with your preferred stock data provider
        $response = $this->fetchFromAlphaVantage($apiTicker, $days);
        
        if (!$response) {
            // Fallback to Yahoo Finance API (unofficial)
            $response = $this->fetchFromYahooFinance($apiTicker, $startDate, $endDate);
        }
        
        if ($response && isset($response['prices'])) {
            $this->storePriceData($ticker, $response['prices'], $response['currency'] ?? 'USD');
        } else {
            throw new \Exception("No price data available");
        }
    }

    /**
     * Fetch today's closing price for a specific ticker
     */
    private function fetchTodayPrice($ticker)
    {
        $this->info("  → Using PhpStockPriceService (includes BRK.B handling)...");
        
        // Get the stock pick to determine the exchange
        $stockPick = StockPick::where('ticker', $ticker)->first();
        
        // Determine the exchange and format ticker appropriately
        $apiTicker = $this->formatTickerForAPI($ticker, $stockPick);
        
        // Use the existing PhpStockPriceService which handles BRK.B and other special cases
        $result = $this->stockPriceService->fetchStockPrice($apiTicker);
        
        if ($result && isset($result['price']) && $result['price'] > 0) {
            // Store today's price data
            $todayDate = now()->format('Y-m-d');
            $currency = $result['currency'] ?? $this->determineCurrency($ticker, $stockPick);
            
            StockPrice::updateOrCreate(
                [
                    'ticker' => $ticker,
                    'date' => $todayDate
                ],
                [
                    'price' => $result['price'],
                    'close_price' => $result['price'],
                    'open_price' => $result['open_price'] ?? $result['price'],
                    'high_price' => $result['high_price'] ?? $result['price'],
                    'low_price' => $result['low_price'] ?? $result['price'],
                    'volume' => $result['volume'] ?? 0,
                    'currency' => $currency,
                ]
            );
            
            $this->line("  → Price: {$result['price']} {$currency} (via {$result['source']})");
        } else {
            throw new \Exception("PhpStockPriceService returned no price data");
        }
    }

    /**
     * Format ticker for API calls
     */
    private function formatTickerForAPI($ticker, $stockPick = null)
    {
        // If we have stock pick info, use the exchange to determine format
        if ($stockPick && $stockPick->exchange === 'ASX') {
            return $ticker . '.AX'; // Australian stocks need .AX suffix for Yahoo Finance
        }

        if ($stockPick && $stockPick->exchange === 'NZX') {
            return str_ends_with($ticker, '.NZ') ? $ticker : $ticker . '.NZ';
        }
        
        // Handle Australian stocks (already formatted)
        if (str_ends_with($ticker, '.AX')) {
            return $ticker; // Yahoo Finance format
        }
        
        // Handle New Zealand stocks
        if (str_ends_with($ticker, '.NZ')) {
            return $ticker;
        }
        
        // Handle other exchanges as needed
        return $ticker;
    }

    /**
     * Fetch from Alpha Vantage (requires API key)
     */
    private function fetchFromAlphaVantage($ticker, $days)
    {
        $apiKey = config('services.alpha_vantage.key');
        
        if (!$apiKey) {
            $this->line("  → Alpha Vantage: Skipped (no API key)");
            return null; // Skip if no API key configured
        }

        try {
            $this->line("  → Alpha Vantage: Fetching...");
            $response = Http::timeout(30)->get('https://www.alphavantage.co/query', [
                'function' => $days <= 100 ? 'TIME_SERIES_DAILY' : 'TIME_SERIES_DAILY',
                'symbol' => $ticker,
                'apikey' => $apiKey,
                'outputsize' => $days <= 100 ? 'compact' : 'full'
            ]);

            $data = $response->json();
            
            if (isset($data['Time Series (Daily)'])) {
                $prices = [];
                $currency = 'USD'; // Alpha Vantage typically returns USD
                
                foreach ($data['Time Series (Daily)'] as $date => $priceData) {
                    $prices[] = [
                        'date' => $date,
                        'open' => (float) $priceData['1. open'],
                        'high' => (float) $priceData['2. high'],
                        'low' => (float) $priceData['3. low'],
                        'close' => (float) $priceData['4. close'],
                        'volume' => (int) $priceData['5. volume']
                    ];
                }
                
                $this->line("  → Alpha Vantage: Success (" . count($prices) . " days)");
                return [
                    'prices' => array_slice($prices, 0, $days),
                    'currency' => $currency
                ];
            } else {
                $this->line("  → Alpha Vantage: Failed - " . ($data['Error Message'] ?? 'No data returned'));
            }
        } catch (\Exception $e) {
            $this->line("  → Alpha Vantage: Error - " . $e->getMessage());
        }
        
        return null;
    }

    /**
     * Fetch from Yahoo Finance (unofficial API)
     */
    private function fetchFromYahooFinance($ticker, $startDate, $endDate)
    {
        // Try multiple ticker variants (handles BRK.B -> BRK-B conversion)
        $tickerVariants = $this->generateTickerVariants($ticker);
        
        foreach ($tickerVariants as $variant) {
            $this->line("  → Trying ticker variant: {$variant}");
            
            // Try Yahoo Finance v8 API first
            $result = $this->fetchFromYahooV8($variant, $startDate, $endDate);
            if ($result) {
                $this->line("  → Success with variant: {$variant}");
                return $result;
            }
            
            // Try download endpoint as fallback for this variant
            $result = $this->fetchFromYahooDownload($variant, $startDate, $endDate);
            if ($result) {
                $this->line("  → Success with variant: {$variant} (download endpoint)");
                return $result;
            }
        }
        
        return null;
    }

    /**
     * Generate ticker variants (same logic as PhpStockPriceService)
     */
    private function generateTickerVariants(string $ticker): array
    {
        $variants = [$ticker]; // Always try original first
        
        // Convert dots to dashes (common for Yahoo Finance with class shares like BRK.B -> BRK-B)
        if (str_contains($ticker, '.')) {
            $dashVersion = str_replace('.', '-', $ticker);
            $variants[] = $dashVersion;
        }
        
        // Convert dashes to dots (reverse transformation)
        if (str_contains($ticker, '-')) {
            $dotVersion = str_replace('-', '.', $ticker);
            $variants[] = $dotVersion;
        }
        
        // Remove duplicates while preserving order
        return array_unique($variants);
    }

    /**
     * Fetch from Yahoo Finance Download endpoint
     */
    private function fetchFromYahooDownload($ticker, $startDate, $endDate)
    {
        
        // Fallback to download endpoint with proper headers
        try {
            $this->line("  → Yahoo Finance Download: Fetching...");
            // Yahoo Finance query parameters
            $period1 = $startDate->timestamp;
            $period2 = $endDate->timestamp;
            
            $url = "https://query1.finance.yahoo.com/v7/finance/download/{$ticker}";
            
            $response = Http::timeout(30)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
                    'Accept-Language' => 'en-US,en;q=0.5',
                    'Accept-Encoding' => 'gzip, deflate',
                    'DNT' => '1',
                    'Connection' => 'keep-alive',
                    'Upgrade-Insecure-Requests' => '1'
                ])
                ->get($url, [
                    'period1' => $period1,
                    'period2' => $period2,
                    'interval' => '1d',
                    'events' => 'history'
                ]);
            
            if ($response->successful()) {
                $csvData = $response->body();
                
                if (str_contains($csvData, 'Date,Open,High,Low,Close')) {
                    $prices = $this->parseCsvData($csvData);
                    
                    if (!empty($prices)) {
                        // Determine currency based on ticker
                        $currency = $this->determineCurrency($ticker);
                        
                        $this->line("  → Yahoo Finance Download: Success (" . count($prices) . " days)");
                        return [
                            'prices' => $prices,
                            'currency' => $currency
                        ];
                    } else {
                        $this->line("  → Yahoo Finance Download: No valid price data in CSV");
                    }
                } else {
                    $this->line("  → Yahoo Finance Download: Invalid CSV format");
                }
            } else {
                $this->line("  → Yahoo Finance Download: HTTP {$response->status()}");
            }
        } catch (\Exception $e) {
            $this->line("  → Yahoo Finance Download: Error - " . $e->getMessage());
        }
        
        return null;
    }

    /**
     * Fetch from Yahoo Finance v8 API
     */
    private function fetchFromYahooV8($ticker, $startDate, $endDate)
    {
        try {
            $this->line("  → Yahoo Finance v8: Fetching...");
            $this->line("  → Date range: {$startDate->format('Y-m-d')} to {$endDate->format('Y-m-d')} ({$startDate->diffInDays($endDate)} calendar days)");
            
            $period1 = $startDate->timestamp;
            $period2 = $endDate->timestamp;
            
            $url = "https://query1.finance.yahoo.com/v8/finance/chart/{$ticker}";
            
            $response = Http::timeout(30)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
                ])
                ->get($url, [
                    'period1' => $period1,
                    'period2' => $period2,
                    'interval' => '1d',
                    'includePrePost' => 'true',
                    'events' => 'div%2Csplits'
                ]);

            if ($response->successful()) {
                $data = $response->json();
                
                if (isset($data['chart']['result'][0])) {
                    $result = $data['chart']['result'][0];
                    
                    if (isset($result['timestamp']) && isset($result['indicators']['quote'][0])) {
                        $timestamps = $result['timestamp'];
                        $quotes = $result['indicators']['quote'][0];
                        
                        $prices = [];
                        for ($i = 0; $i < count($timestamps); $i++) {
                            if (isset($quotes['close'][$i]) && $quotes['close'][$i] !== null) {
                                $prices[] = [
                                    'date' => date('Y-m-d', $timestamps[$i]),
                                    'open' => (float) ($quotes['open'][$i] ?? 0),
                                    'high' => (float) ($quotes['high'][$i] ?? 0),
                                    'low' => (float) ($quotes['low'][$i] ?? 0),
                                    'close' => (float) $quotes['close'][$i],
                                    'volume' => (int) ($quotes['volume'][$i] ?? 0)
                                ];
                            }
                        }
                        
                        if (!empty($prices)) {
                            $currency = $this->determineCurrency($ticker);
                            $firstDate = $prices[0]['date'] ?? 'N/A';
                            $lastDate = end($prices)['date'] ?? 'N/A';
                            $this->line("  → Yahoo Finance v8: Success (" . count($prices) . " days)");
                            $this->line("  → Actual data range: {$firstDate} to {$lastDate}");
                            
                            return [
                                'prices' => $prices,
                                'currency' => $currency
                            ];
                        }
                    }
                }
                
                $this->line("  → Yahoo Finance v8: No valid data in response");
            } else {
                $this->line("  → Yahoo Finance v8: HTTP {$response->status()}");
            }
        } catch (\Exception $e) {
            $this->line("  → Yahoo Finance v8: Error - " . $e->getMessage());
        }
        
        return null;
    }

    /**
     * Fetch today's price from Yahoo Finance
     */
    private function fetchTodayFromYahooFinance($ticker)
    {
        // Try multiple ticker variants (handles BRK.B -> BRK-B conversion)
        $tickerVariants = $this->generateTickerVariants($ticker);
        
        foreach ($tickerVariants as $variant) {
            try {
                $this->line("  → Yahoo Finance Current Price: Trying variant {$variant}...");
                
                // Use Yahoo Finance quote API for current price
                $url = "https://query1.finance.yahoo.com/v8/finance/chart/{$variant}";
                
                $response = Http::timeout(30)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
                    ])
                    ->get($url, [
                        'range' => '1d',
                        'interval' => '1d'
                    ]);

                if ($response->successful()) {
                    $data = $response->json();
                    
                    if (isset($data['chart']['result'][0]['meta'])) {
                        $meta = $data['chart']['result'][0]['meta'];
                        
                        // Get current price from meta data
                        $currentPrice = $meta['regularMarketPrice'] ?? null;
                        
                        if ($currentPrice && $currentPrice > 0) {
                            $currency = $this->determineCurrency($ticker);
                            
                            $this->line("  → Yahoo Finance Current Price: Success with variant {$variant}");
                            
                            return [
                                'price' => (float) $currentPrice,
                                'open_price' => (float) ($meta['regularMarketOpen'] ?? $currentPrice),
                                'high_price' => (float) ($meta['regularMarketDayHigh'] ?? $currentPrice),
                                'low_price' => (float) ($meta['regularMarketDayLow'] ?? $currentPrice),
                                'volume' => (int) ($meta['regularMarketVolume'] ?? 0),
                                'currency' => $currency
                            ];
                        }
                    }
                    
                    $this->line("  → Yahoo Finance Current Price: No valid data with variant {$variant}");
                } else {
                    $this->line("  → Yahoo Finance Current Price: HTTP {$response->status()} with variant {$variant}");
                }
            } catch (\Exception $e) {
                $this->line("  → Yahoo Finance Current Price: Error with variant {$variant} - " . $e->getMessage());
            }
        }
        
        return null;
    }

    /**
     * Fetch today's price from Alpha Vantage
     */
    private function fetchTodayFromAlphaVantage($ticker)
    {
        $apiKey = config('services.alpha_vantage.key');
        
        if (!$apiKey) {
            $this->line("  → Alpha Vantage Current: Skipped (no API key)");
            return null;
        }

        try {
            $this->line("  → Alpha Vantage Current: Fetching...");
            
            // Use Global Quote endpoint for current price
            $response = Http::timeout(30)->get('https://www.alphavantage.co/query', [
                'function' => 'GLOBAL_QUOTE',
                'symbol' => $ticker,
                'apikey' => $apiKey
            ]);

            $data = $response->json();
            
            if (isset($data['Global Quote']['05. price'])) {
                $quote = $data['Global Quote'];
                $currentPrice = (float) $quote['05. price'];
                
                if ($currentPrice > 0) {
                    $currency = 'USD'; // Alpha Vantage typically returns USD
                    
                    $this->line("  → Alpha Vantage Current: Success");
                    
                    return [
                        'price' => $currentPrice,
                        'open_price' => (float) ($quote['02. open'] ?? $currentPrice),
                        'high_price' => (float) ($quote['03. high'] ?? $currentPrice),
                        'low_price' => (float) ($quote['04. low'] ?? $currentPrice),
                        'volume' => (int) ($quote['06. volume'] ?? 0),
                        'currency' => $currency
                    ];
                }
            } else {
                $this->line("  → Alpha Vantage Current: Failed - " . ($data['Error Message'] ?? 'No data returned'));
            }
        } catch (\Exception $e) {
            $this->line("  → Alpha Vantage Current: Error - " . $e->getMessage());
        }
        
        return null;
    }

    /**
     * Parse CSV data from Yahoo Finance
     */
    private function parseCsvData($csvData)
    {
        $lines = explode("\n", $csvData);
        $header = str_getcsv(array_shift($lines)); // Remove header
        
        $prices = [];
        
        foreach ($lines as $line) {
            if (empty(trim($line))) continue;
            
            $data = str_getcsv($line);
            
            if (count($data) >= 6 && $data[1] !== 'null') {
                $prices[] = [
                    'date' => $data[0],
                    'open' => (float) $data[1],
                    'high' => (float) $data[2],
                    'low' => (float) $data[3],
                    'close' => (float) $data[4],
                    'volume' => (int) $data[6]
                ];
            }
        }
        
        return $prices;
    }

    /**
     * Determine currency based on ticker and exchange
     */
    private function determineCurrency($ticker, $stockPick = null)
    {
        // Use stock pick exchange info if available
        if ($stockPick) {
            switch ($stockPick->exchange) {
                case 'ASX':
                    return 'AUD';
                case 'NZX':
                    return 'NZD';
                case 'NASDAQ':
                case 'NYSE':
                    return 'USD';
            }
        }
        
        // Fallback to ticker suffix detection
        if (str_ends_with($ticker, '.AX')) {
            return 'AUD'; // Australian stocks
        }
        
        if (str_ends_with($ticker, '.NZ')) {
            return 'NZD'; // New Zealand stocks
        }
        
        // Add more exchange mappings as needed
        return 'USD'; // Default to USD
    }

    /**
     * Store price data in database
     */
    private function storePriceData($ticker, $pricesData, $currency)
    {
        foreach ($pricesData as $priceData) {
            StockPrice::updateOrCreate(
                [
                    'ticker' => $ticker,
                    'date' => $priceData['date']
                ],
                [
                    'price' => $priceData['close'],
                    'close_price' => $priceData['close'],
                    'open_price' => $priceData['open'],
                    'high_price' => $priceData['high'],
                    'low_price' => $priceData['low'],
                    'volume' => $priceData['volume'],
                    'currency' => $currency,
                ]
            );
        }
    }
}