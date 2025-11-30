<?php

namespace App\Console\Commands;

use App\Models\Position;
use App\Models\StockPrice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class FetchStockPrices extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'stocks:fetch-prices {--days=30 : Number of days to fetch historical data for} {--ticker= : Specific ticker to fetch (optional)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fetch stock price data for the last X days for all tickers in positions table';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $days = $this->option('days');
        $specificTicker = $this->option('ticker');
        
        $this->info("Fetching stock prices for the last {$days} days...");

        // Get unique tickers from positions table
        $query = Position::select('ticker')->distinct();
        
        if ($specificTicker) {
            $query->where('ticker', $specificTicker);
        }
        
        $tickers = $query->pluck('ticker')->toArray();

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
     * Fetch price data for a specific ticker
     */
    private function fetchTickerData($ticker, $days)
    {
        // Determine the exchange and format ticker appropriately
        $apiTicker = $this->formatTickerForAPI($ticker);
        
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
     * Format ticker for API calls
     */
    private function formatTickerForAPI($ticker)
    {
        // Handle Australian stocks (ASX)
        if (str_ends_with($ticker, '.AX')) {
            return $ticker; // Yahoo Finance format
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
        // Try Yahoo Finance v8 API first
        $result = $this->fetchFromYahooV8($ticker, $startDate, $endDate);
        if ($result) {
            return $result;
        }
        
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
     * Determine currency based on ticker
     */
    private function determineCurrency($ticker)
    {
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