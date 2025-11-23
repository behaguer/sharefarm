<?php

namespace App\Console\Commands;

use App\Services\StockPriceService;
use Illuminate\Console\Command;

class TestBatchRefresh extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'test:batch-refresh {tickers?*}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Test batch refresh functionality for stock prices';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $tickers = $this->argument('tickers') ?: ['AAPL', 'GOOG', 'XRO.AX'];
        
        $this->info('Testing batch refresh for: ' . implode(', ', $tickers));
        
        // Convert ticker strings to proper format
        $tickerData = [];
        foreach ($tickers as $ticker) {
            if (str_contains($ticker, '.AX')) {
                $tickerData[] = [
                    'symbol' => str_replace('.AX', '', $ticker),
                    'exchange' => 'ASX',
                    'display' => $ticker
                ];
            } elseif (str_contains($ticker, '.NZ')) {
                $tickerData[] = [
                    'symbol' => str_replace('.NZ', '', $ticker), 
                    'exchange' => 'NZX',
                    'display' => $ticker
                ];
            } else {
                $tickerData[] = [
                    'symbol' => $ticker,
                    'exchange' => 'NASDAQ',
                    'display' => $ticker
                ];
            }
        }
        
        $priceService = new StockPriceService();
        
        $this->info('Starting batch refresh...');
        $startTime = microtime(true);
        
        $results = $priceService->batchRefreshPrices($tickerData);
        
        $endTime = microtime(true);
        $duration = round($endTime - $startTime, 2);
        
        $this->info("Batch refresh completed in {$duration} seconds");
        $this->info('Results:');
        
        foreach ($tickerData as $ticker) {
            $displayFormat = $ticker['display'];
            if (isset($results[$displayFormat])) {
                $result = $results[$displayFormat];
                $this->line("  ✅ {$ticker['display']}: {$result['currency']} " . ($result['price'] ?: 'NULL') . " ({$result['source']})");
            } else {
                $this->line("  ❌ {$ticker['display']}: No data fetched");
            }
        }
        
        return 0;
    }
}
