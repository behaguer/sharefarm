<?php

namespace App\Console\Commands;

use App\Services\PhpStockPriceService;
use Illuminate\Console\Command;

class TickerGetPrice extends Command
{
    protected $signature = 'ticker:get-price {--tickers= : Comma-separated list of tickers with exchange suffixes (e.g., 14D.AX,GOOG,XRO.AX)}';
    protected $description = 'Get current stock prices for specified tickers using optimized PHP APIs';

    private PhpStockPriceService $stockPriceService;

    public function __construct(PhpStockPriceService $stockPriceService)
    {
        parent::__construct();
        $this->stockPriceService = $stockPriceService;
    }

    public function handle(): int
    {
        $tickersInput = $this->option('tickers');
        
        if (empty($tickersInput)) {
            $this->error('Please provide tickers using --tickers option');
            $this->info('Example: php artisan ticker:get-price --tickers=14D.AX,GOOG,XRO.AX');
            return 1;
        }
        
        $tickers = array_map('trim', explode(',', $tickersInput));
        $tickers = array_map('strtoupper', $tickers);
        
        $this->info("🚀 Fetching prices for " . count($tickers) . " ticker(s)...\n");
        
        $results = $this->stockPriceService->fetchMultiplePrices($tickers);
        
        foreach ($results as $ticker => $result) {
            if ($result) {
                $this->info("✅ {$ticker}: {$result['currency']} {$result['price']} (via {$result['source']})");
            } else {
                $this->error("❌ {$ticker}: Failed to fetch price");
            }
        }
        
        $successful = count(array_filter($results));
        $failed = count($tickers) - $successful;
        
        $this->info("\n📊 Summary: {$successful} successful, {$failed} failed");
        return $failed > 0 ? 1 : 0;
    }
}