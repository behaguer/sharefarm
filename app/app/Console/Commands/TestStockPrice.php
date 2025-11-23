<?php

namespace App\Console\Commands;

use App\Services\StockPriceService;
use Illuminate\Console\Command;

class TestStockPrice extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'test:stock-price {ticker?} {exchange?}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Test stock price fetching and database connectivity';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $priceService = new StockPriceService();
        
        $this->info('Testing ShareData database connectivity...');
        
        // Test database connection
        $dbTest = $priceService->testDatabaseConnection();
        
        $this->info('Database Connection: ' . ($dbTest['connection'] ?? 'FAILED'));
        $this->info('Table Exists: ' . ($dbTest['table_exists'] ? 'YES' : 'NO'));
        
        if (isset($dbTest['total_records'])) {
            $this->info('Total Records: ' . $dbTest['total_records']);
        }
        
        if (isset($dbTest['columns'])) {
            $this->info('Table Columns: ' . implode(', ', $dbTest['columns']));
        }
        
        if (isset($dbTest['sample_data']) && count($dbTest['sample_data']) > 0) {
            $this->info('Sample Data (latest 5 records):');
            foreach ($dbTest['sample_data'] as $record) {
                $this->line("  {$record->ticker} - {$record->date} - {$record->close_price}");
            }
        }
        
        if (isset($dbTest['ticker_counts'])) {
            $this->info('Test Ticker Counts:');
            foreach ($dbTest['ticker_counts'] as $ticker => $count) {
                $this->line("  {$ticker}: {$count} records");
            }
        }
        
        if (isset($dbTest['error'])) {
            $this->error('Database Error: ' . $dbTest['error']);
        }
        
        // Test specific ticker if provided
        $ticker = $this->argument('ticker');
        $exchange = $this->argument('exchange') ?? 'NASDAQ';
        
        if ($ticker) {
            $this->info("\nTesting price fetch for {$ticker} ({$exchange})...");
            
            $priceData = $priceService->fetchPrice($ticker, $exchange);
            
            if ($priceData) {
                $this->info('Price: ' . ($priceData['price'] ?? 'NULL'));
                $this->info('Currency: ' . ($priceData['currency'] ?? 'N/A'));
                $this->info('Timestamp: ' . ($priceData['timestamp'] ?? 'N/A'));
                $this->info('Source: ' . ($priceData['source'] ?? 'N/A'));
            } else {
                $this->error('No price data returned');
            }
        }
        
        return 0;
    }
}
