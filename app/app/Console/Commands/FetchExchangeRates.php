<?php

namespace App\Console\Commands;

use App\Models\ExchangeRate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;

class FetchExchangeRates extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'exchange-rates:fetch {--currencies=AUD,NZD,EUR,GBP : Comma-separated list of currencies to fetch} {--date= : Specific date to fetch (YYYY-MM-DD)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fetch exchange rates from external API and store in database (USD as base currency)';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $currenciesString = $this->option('currencies');
        $specificDate = $this->option('date');
        
        $currencies = array_map('trim', explode(',', $currenciesString));
        $date = $specificDate ? Carbon::parse($specificDate) : Carbon::today();
        
        $this->info("Fetching exchange rates for " . implode(', ', $currencies) . " on {$date->toDateString()}");
        
        $successCount = 0;
        $errorCount = 0;
        
        foreach ($currencies as $currency) {
            $currency = strtoupper(trim($currency));
            
            if ($currency === 'USD') {
                continue; // Skip USD since it's our base currency
            }
            
            $this->info("Fetching {$currency}...");
            
            try {
                $rate = $this->fetchCurrencyRate($currency, $date);
                
                if ($rate) {
                    ExchangeRate::updateOrCreate(
                        [
                            'currency' => $currency,
                            'date' => $date->toDateString()
                        ],
                        [
                            'rate' => $rate,
                            'inverse_rate' => 1 / $rate,
                            'source' => 'api',
                            'metadata' => [
                                'fetched_at' => now()->toISOString(),
                                'api_source' => 'exchangerate-api.com'
                            ]
                        ]
                    );
                    
                    $this->line("  → ✅ {$currency}: 1 {$currency} = \${$rate} USD (1 USD = " . number_format(1/$rate, 4) . " {$currency})");
                    $successCount++;
                } else {
                    $this->error("  → ❌ {$currency}: No rate data available");
                    $errorCount++;
                }
                
            } catch (\Exception $e) {
                $this->error("  → ❌ {$currency}: " . $e->getMessage());
                $errorCount++;
            }
            
            // Add delay to avoid rate limiting
            usleep(200000); // 200ms delay
        }
        
        $this->newLine();
        $this->info("Fetch completed!");
        $this->info("Success: {$successCount} currencies");
        if ($errorCount > 0) {
            $this->warn("Errors: {$errorCount} currencies");
        }

        return Command::SUCCESS;
    }

    /**
     * Fetch exchange rate for a specific currency
     */
    private function fetchCurrencyRate($currency, $date)
    {
        // Try free exchangerate-api.com first
        try {
            $this->line("  → Trying exchangerate-api.com...");
            
            $response = Http::timeout(30)->get("https://api.exchangerate-api.com/v4/latest/USD");
            
            if ($response->successful()) {
                $data = $response->json();
                
                if (isset($data['rates'][$currency])) {
                    $usdToCurrency = $data['rates'][$currency];
                    $currencyToUsd = 1 / $usdToCurrency; // Convert to currency-to-USD rate
                    
                    return $currencyToUsd;
                }
            }
        } catch (\Exception $e) {
            $this->line("  → exchangerate-api.com failed: " . $e->getMessage());
        }
        
        // Fallback to hardcoded rates for known currencies
        $fallbackRates = [
            'AUD' => 1/1.55, // 0.6451612903 USD per AUD
            'NZD' => 1/1.75, // 0.5714285714 USD per NZD
            'EUR' => 1.10,   // Example rate
            'GBP' => 1.25,   // Example rate
        ];
        
        if (isset($fallbackRates[$currency])) {
            $this->line("  → Using fallback rate");
            return $fallbackRates[$currency];
        }
        
        return null;
    }
}
