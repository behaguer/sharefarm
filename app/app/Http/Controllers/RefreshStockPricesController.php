<?php

namespace App\Http\Controllers;

use App\Models\StockPick;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RefreshStockPricesController extends Controller
{
    /**
     * Refresh prices for user's current stock picks using TickerGetPrice command
     */
    public function refresh(Request $request)
    {
        $user = Auth::user();
        $stockPicks = $user->activeStockPicks()->get();
        
        if ($stockPicks->isEmpty()) {
            return response()->json(['error' => 'No active stock picks found'], 400);
        }

        Log::info('Starting refresh for user stock picks via TickerGetPrice command', [
            'user_id' => $user->id,
            'stock_count' => $stockPicks->count()
        ]);

        // Build comma-separated ticker list with exchange suffixes
        $tickerList = $stockPicks->map(function ($pick) {
            return $pick->display_name; // This should already have .AX, .NZ suffixes
        })->join(',');

        Log::info('Calling TickerGetPrice command', [
            'tickers' => $tickerList
        ]);

        try {
            // Call the TickerGetPrice command to update stock_prices table
            $exitCode = Artisan::call('ticker:get-price', [
                '--tickers' => $tickerList
            ]);

            if ($exitCode !== 0) {
                Log::error('TickerGetPrice command failed', ['exit_code' => $exitCode]);
                return response()->json(['error' => 'Failed to refresh prices'], 500);
            }

            Log::info('TickerGetPrice command completed successfully');

            // Now update stock picks with prices from stock_prices table
            $results = [];
            $successCount = 0;

            foreach ($stockPicks as $stockPick) {
                $priceData = $this->getLatestPriceFromDatabase($stockPick->display_name, $stockPick->exchange);
                
                if ($priceData) {
                    // Update the stock pick with new price
                    $stockPick->update([
                        'price' => $priceData['price'],
                        'currency' => $priceData['currency'],
                        'price_updated_at' => now(),
                    ]);
                    
                    $results[] = [
                        'ticker' => $stockPick->ticker,
                        'display' => $stockPick->display_name,
                        'price' => $priceData['price'],
                        'currency' => $priceData['currency'],
                        'formatted_price' => $this->formatPrice($priceData['price'], $priceData['currency']),
                        'success' => true
                    ];
                    
                    $successCount++;
                    
                    Log::info('Successfully updated stock pick with price from database', [
                        'ticker' => $stockPick->display_name,
                        'price' => $priceData['price'],
                        'currency' => $priceData['currency']
                    ]);
                } else {
                    $results[] = [
                        'ticker' => $stockPick->ticker,
                        'display' => $stockPick->display_name,
                        'success' => false,
                        'error' => 'No price found in database'
                    ];
                    
                    Log::warning('No price found in database for stock pick', [
                        'ticker' => $stockPick->display_name
                    ]);
                }
            }

            Log::info('Stock pick price updates completed', [
                'user_id' => $user->id,
                'total_stocks' => $stockPicks->count(),
                'successful_updates' => $successCount
            ]);

            return response()->json([
                'success' => true,
                'message' => "{$successCount} of {$stockPicks->count()} prices updated successfully",
                'results' => $results
            ]);

        } catch (\Exception $e) {
            Log::error('Error during price refresh', [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);

            return response()->json([
                'error' => 'Failed to refresh prices: ' . $e->getMessage()
            ], 500);
        }
    }



    /**
     * Get latest price from database using display name (already formatted with exchange suffix)
     */
    private function getLatestPriceFromDatabase(string $displayName, string $exchange): ?array
    {
        try {
            $latestPrice = DB::table('stock_prices')
                ->where('ticker', $displayName)
                ->orderBy('created_at', 'desc')
                ->first();

            if ($latestPrice && $latestPrice->close_price > 0) {
                return [
                    'price' => (float) $latestPrice->close_price,
                    'currency' => match ($exchange) {
                        'ASX' => 'AUD',
                        'NZX' => 'NZD',
                        'NASDAQ', 'NYSE' => 'USD',
                        default => 'USD',
                    },
                    'timestamp' => $latestPrice->updated_at ?? $latestPrice->date,
                    'source' => 'stock_prices_table',
                ];
            }
        } catch (\Exception $e) {
            Log::error('Failed to fetch from stock_prices table', [
                'display_name' => $displayName,
                'error' => $e->getMessage()
            ]);
        }

        return null;
    }

    /**
     * Format price with currency symbol
     */
    private function formatPrice(float $price, string $currency): string
    {
        $symbols = [
            'USD' => '$',
            'AUD' => 'A$',
            'NZD' => 'NZ$',
        ];

        $symbol = $symbols[$currency] ?? $currency;
        
        return $symbol . number_format($price, 2);
    }
}