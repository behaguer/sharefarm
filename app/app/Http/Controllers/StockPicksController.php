<?php

namespace App\Http\Controllers;


use App\Models\StockPick;
use App\Services\StockPriceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Artisan;
use Inertia\Inertia;

class StockPicksController extends Controller
{
    public function index()
    {
        // Read tickers from the Python system
        $asxTickersPath = base_path('../ShareData/tickers/_asx_tickers.txt');
        $nzxTickersPath = base_path('../ShareData/tickers/_nzx_tickers.txt');
        $nasdaqTickersPath = base_path('../ShareData/tickers/_nasdaq_tickers.txt');
        $nyseTickersPath = base_path('../ShareData/tickers/_nyse_tickers.txt');
        
        $asxTickers = [];
        $nzxTickers = [];
        $nasdaqTickers = [];
        $nyseTickers = [];
        
        // Read ASX tickers if file exists
        if (file_exists($asxTickersPath)) {
            $asxTickers = array_map('trim', file($asxTickersPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
            // Format ASX tickers with exchange and create display format
            $asxTickers = collect($asxTickers)->map(function ($ticker) {
                return [
                    'symbol' => $ticker,
                    'display' => $ticker . '.AX',
                    'exchange' => 'ASX',
                    'name' => $ticker // Could be enhanced with company names later
                ];
            })->values()->toArray();
        }
        
        // Read NZX tickers if file exists
        if (file_exists($nzxTickersPath)) {
            $nzxTickersRaw = array_map('trim', file($nzxTickersPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
            $nzxTickers = collect($nzxTickersRaw)->map(function ($ticker) {
                // NZX tickers already have .NZ suffix, extract base symbol
                $baseSymbol = str_replace('.NZ', '', $ticker);
                return [
                    'symbol' => $baseSymbol,
                    'display' => $ticker,
                    'exchange' => 'NZX',
                    'name' => $baseSymbol
                ];
            })->values()->toArray();
        }
        
        // Read NASDAQ tickers if file exists
        if (file_exists($nasdaqTickersPath)) {
            $nasdaqTickersRaw = array_map('trim', file($nasdaqTickersPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
            $nasdaqTickers = collect($nasdaqTickersRaw)->map(function ($ticker) {
                // NASDAQ tickers don't need suffix for most major stocks
                return [
                    'symbol' => $ticker,
                    'display' => $ticker,
                    'exchange' => 'NASDAQ',
                    'name' => $ticker
                ];
            })->values()->toArray();
        }
        
        // Read NYSE tickers if file exists
        if (file_exists($nyseTickersPath)) {
            $nyseTickersRaw = array_map('trim', file($nyseTickersPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
            $nyseTickers = collect($nyseTickersRaw)->map(function ($ticker) {
                // NYSE tickers don't need suffix for most major stocks
                return [
                    'symbol' => $ticker,
                    'display' => $ticker,
                    'exchange' => 'NYSE',
                    'name' => $ticker
                ];
            })->values()->toArray();
        }
        
        // Get user's current picks from database
        $priceService = new StockPriceService();
        $currentPicks = Auth::user()->activeStockPicks()
            ->select('ticker', 'exchange', 'display_name as display', 'price', 'currency', 'price_updated_at')
            ->get()
            ->map(function ($pick) use ($priceService) {
                // Format the timestamp correctly
                $updatedAt = null;
                if ($pick->price_updated_at) {
                    $carbon = Carbon::parse($pick->price_updated_at);
                    // If it's today, show time; if recent, show relative; otherwise show date
                    if ($carbon->isToday()) {
                        if ($carbon->diffInMinutes() < 60) {
                            $updatedAt = $carbon->diffForHumans();
                        } else {
                            $updatedAt = 'Today at ' . $carbon->format('g:i A');
                        }
                    } elseif ($carbon->diffInDays() <= 7) {
                        $updatedAt = $carbon->diffForHumans();
                    } else {
                        $updatedAt = $carbon->format('M j, Y');
                    }
                }
                
                return [
                    'symbol' => $pick->ticker,
                    'display' => $pick->display ?? $pick->ticker,
                    'exchange' => $pick->exchange,
                    'name' => $pick->ticker,
                    'price' => $pick->price,
                    'currency' => $pick->currency,
                    'formatted_price' => $pick->price ? $priceService->formatPrice($pick->price, $pick->currency) : null,
                    'price_updated_at' => $updatedAt,
                ];
            })
            ->toArray();
        
        return Inertia::render('StockPicks', [
            'asxTickers' => $asxTickers,
            'nzxTickers' => $nzxTickers,
            'nasdaqTickers' => $nasdaqTickers,
            'nyseTickers' => $nyseTickers,
            'currentPicks' => $currentPicks,
        ]);
    }
    
    public function store(Request $request)
    {
        $validated = $request->validate([
            'picks' => 'required|array|max:5',
            'picks.*.symbol' => 'required|string',
            'picks.*.exchange' => 'required|string|in:ASX,NZX,NASDAQ,NYSE',
            'picks.*.display' => 'required|string',
            'refresh_prices' => 'boolean',
        ]);
        
        $user = Auth::user();
        $priceService = new StockPriceService();
        $isRefresh = $validated['refresh_prices'] ?? false;
        
        // Delete all current active picks for the user
        $user->stockPicks()->where('active', true)->delete();
        
        // Create new active picks and track ones that need price fetching
        $createdPicks = [];
        $picksNeedingPrices = [];
        
        foreach ($validated['picks'] as $pick) {
            if ($isRefresh) {
                // For refresh operations, create picks without prices and queue price fetching
                $stockPick = StockPick::create([
                    'user_id' => $user->id,
                    'ticker' => $pick['symbol'],
                    'exchange' => $pick['exchange'],
                    'display_name' => $pick['display'],
                    'price' => null, // Will be filled by price refresh
                    'currency' => $this->getCurrencyForExchange($pick['exchange']),
                    'price_updated_at' => null,
                    'active' => true,
                ]);
                
                $createdPicks[] = [
                    'id' => $stockPick->id,
                    'ticker' => $pick['symbol'],
                    'exchange' => $pick['exchange'],
                ];
            } else {
                // Normal operation - check database for cached prices
                $priceData = $priceService->getCachedPrice($pick['symbol'], $pick['exchange']);
                
                $stockPick = StockPick::create([
                    'user_id' => $user->id,
                    'ticker' => $pick['symbol'],
                    'exchange' => $pick['exchange'],
                    'display_name' => $pick['display'],
                    'price' => $priceData['price'] ?? null,
                    'currency' => $priceData['currency'] ?? $this->getCurrencyForExchange($pick['exchange']),
                    'price_updated_at' => $priceData['timestamp'] ?? null,
                    'active' => true,
                ]);
                
                // If no price was found, add to list for price fetching
                if (!$priceData || !$priceData['price']) {
                    $picksNeedingPrices[] = [
                        'id' => $stockPick->id,
                        'ticker' => $pick['symbol'],
                        'exchange' => $pick['exchange'],
                    ];
                }
            }
        }
        
        // Handle price fetching for both refresh operations and normal saves with missing prices
        $tickersToRefresh = [];
        $fetchMessage = '';
        
        if ($isRefresh && !empty($createdPicks)) {
            // Refresh operation - fetch prices for all picks
            $tickersToRefresh = $createdPicks;
            $fetchMessage = 'real-time prices';
            
            Log::info('Starting direct price refresh for real-time prices', [
                'user_id' => $user->id,
                'stock_count' => count($createdPicks)
            ]);
        } elseif (!$isRefresh && !empty($picksNeedingPrices)) {
            // Normal save - fetch prices only for tickers without prices
            $tickersToRefresh = $picksNeedingPrices;
            $fetchMessage = 'missing prices';
            
            Log::info('Fetching prices for tickers without cached prices', [
                'user_id' => $user->id,
                'stock_count' => count($picksNeedingPrices)
            ]);
        }
        
        // Fetch prices if needed
        if (!empty($tickersToRefresh)) {
            $this->refreshPricesDirectly($tickersToRefresh);
        }
        
        // Determine success message
        if ($isRefresh) {
            $message = 'Stock picks saved with real-time prices!';
        } elseif (!empty($picksNeedingPrices)) {
            $message = 'Stock picks saved and missing prices fetched!';
        } else {
            $message = 'Stock picks saved successfully!';
        }
        
        return redirect()->back()->with('success', $message);
    }
    
    /**
     * Get currency for exchange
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
     * Public method to refresh prices for current user's active picks
     */
    public function refreshPrices()
    {
        $user = Auth::user();
        $activePicks = $user->stockPicks()->where('active', true)->get();
        
        if ($activePicks->isEmpty()) {
            return response()->json(['message' => 'No active stock picks to refresh'], 400);
        }
        
        $createdPicks = $activePicks->map(function ($pick) {
            return [
                'id' => $pick->id,
                'ticker' => $pick->ticker,
                'exchange' => $pick->exchange,
            ];
        })->toArray();
        
        $this->refreshPricesDirectly($createdPicks);
        
        return response()->json(['message' => 'Prices refreshed successfully']);
    }

    /**
     * Refresh prices using TickerGetPrice command (synchronous)
     */
    private function refreshPricesDirectly(array $createdPicks): void
    {
        Log::info('Starting direct price refresh using TickerGetPrice command', [
            'stock_count' => count($createdPicks)
        ]);

        // Build comma-separated ticker list with proper formatting
        $tickerList = collect($createdPicks)->map(function ($pickData) {
            return match ($pickData['exchange']) {
                'ASX' => $pickData['ticker'] . '.AX',
                'NZX' => str_contains($pickData['ticker'], '.NZ') ? $pickData['ticker'] : $pickData['ticker'] . '.NZ',
                'NASDAQ', 'NYSE' => $pickData['ticker'],
                default => $pickData['ticker'],
            };
        })->join(',');

        Log::info('Formatted ticker list for API call', [
            'original_picks' => $createdPicks,
            'formatted_tickers' => $tickerList
        ]);

        Log::info('Calling TickerGetPrice command', [
            'tickers' => $tickerList
        ]);

        // Call the TickerGetPrice command to update stock_prices table
        $exitCode = Artisan::call('ticker:get-price', [
            '--tickers' => $tickerList
        ]);

        // Get the console output from the command
        $commandOutput = Artisan::output();
        
        // Check if Python execution failed due to web server context limitations
        $pythonFailed = str_contains($commandOutput, '_overlapped') || 
                       str_contains($commandOutput, 'WinError 10106') ||
                       str_contains($commandOutput, 'ShareData result: FAILED');
        
        if ($pythonFailed) {
            Log::warning('Python execution failed in web server context, using cached data', [
                'tickers' => $tickerList
            ]);
        }

        try {
            Log::info('TickerGetPrice command executed', [
                'exit_code' => $exitCode,
                'command_output' => $commandOutput
            ]);

            // Check for Python execution issues even if exit code is 0
            $hasPythonErrors = str_contains($commandOutput, '_overlapped') || 
                              str_contains($commandOutput, 'WinError 10106') ||
                              str_contains($commandOutput, 'not recognized') ||
                              str_contains($commandOutput, 'ShareData result: FAILED');
                              
            if ($exitCode !== 0 || $hasPythonErrors) {
                Log::warning('Python execution issues detected in web context', [
                    'exit_code' => $exitCode,
                    'has_python_errors' => $hasPythonErrors,
                    'tickers' => $tickerList
                ]);
            }

            if ($exitCode !== 0) {
                Log::error('TickerGetPrice command failed', ['exit_code' => $exitCode]);
                return;
            }

            Log::info('TickerGetPrice command completed, updating stock picks');

            // Now update each stock pick with prices from stock_prices table
            foreach ($createdPicks as $pickData) {
                $formattedTicker = match ($pickData['exchange']) {
                    'ASX' => $pickData['ticker'] . '.AX',
                    'NZX' => str_contains($pickData['ticker'], '.NZ') ? $pickData['ticker'] : $pickData['ticker'] . '.NZ',
                    'NASDAQ', 'NYSE' => $pickData['ticker'],
                    default => $pickData['ticker'],
                };

                // Get the price from database
                $latestPrice = DB::table('stock_prices')
                    ->where('ticker', $formattedTicker)
                    ->orderBy('created_at', 'desc')
                    ->first();

                if ($latestPrice && $latestPrice->close_price > 0) {
                    $price = (float) $latestPrice->close_price;
                    $currency = $this->getCurrencyForExchange($pickData['exchange']);
                    
                    // Determine if this is fresh data or cached based on when it was created
                    $priceAge = now()->diffInHours(\Carbon\Carbon::parse($latestPrice->created_at));
                    $isCached = $priceAge > 1; // Consider cached if older than 1 hour

                    // Update the stock pick
                    $updated = StockPick::where('id', $pickData['id'])
                        ->update([
                            'price' => $price,
                            'currency' => $currency,
                            'price_updated_at' => now(),
                        ]);

                    $logMessage = $isCached ? 
                        'Updated stock pick with cached price from database' : 
                        'Successfully updated stock pick with fresh price from database';
                        
                    Log::info($logMessage, [
                        'stock_pick_id' => $pickData['id'],
                        'ticker' => $formattedTicker,
                        'price' => $price,
                        'currency' => $currency,
                        'price_age_hours' => round($priceAge, 1),
                        'is_cached' => $isCached,
                        'updated_rows' => $updated
                    ]);
                } else {
                    Log::warning('No price found in database after TickerGetPrice execution', [
                        'ticker' => $formattedTicker,
                        'stock_pick_id' => $pickData['id'],
                        'available_prices' => DB::table('stock_prices')->where('ticker', 'like', '%' . $pickData['ticker'] . '%')->pluck('ticker')->toArray()
                    ]);
                }
            }

        } catch (\Exception $e) {
            Log::error('Error during price refresh', [
                'error' => $e->getMessage(),
                'tickers' => $tickerList
            ]);
        }

        Log::info('Direct price refresh completed', [
            'stock_count' => count($createdPicks)
        ]);
    }

    /**
     * API endpoint to get current user's stock picks
     */
    public function api()
    {
        try {
            $user = Auth::user();
            
            if (!$user) {
                return response()->json(['error' => 'User not authenticated'], 401);
            }

            $stockPicks = $user->stockPicks()
                ->where('active', true)
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function ($pick) {
                    return [
                        'id' => $pick->id,
                        'ticker' => $pick->ticker,
                        'name' => $pick->display_name ?? $pick->ticker,
                        'price' => $pick->price ? (float) $pick->price : null,
                        'current_price' => $pick->current_price ? (float) $pick->current_price : ($pick->price ? (float) $pick->price : null),
                        'currency' => $pick->currency ?? 'USD',
                        'exchange' => $pick->exchange ?? '',
                        'created_at' => $pick->created_at?->toISOString(),
                        'updated_at' => $pick->updated_at?->toISOString(),
                        'buy_order_complete' => (bool) ($pick->buy_order_complete ?? false),
                        'stocks_purchased' => $pick->stocks_purchased ? (int) $pick->stocks_purchased : null,
                        'purchase_date' => $pick->purchase_date,
                    ];
                });

            return response()->json(['data' => $stockPicks]);
        } catch (\Exception $e) {
            \Log::error('Stock picks API error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json(['error' => 'Internal server error'], 500);
        }
    }
}