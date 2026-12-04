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
        $tickersDirectory = is_dir('/ShareData/tickers')
            ? '/ShareData/tickers'
            : base_path('../ShareData/tickers');

        $asxTickersPath = $tickersDirectory . '/_asx_tickers.txt';
        $nzxTickersPath = $tickersDirectory . '/_nzx_tickers.txt';
        $nasdaqTickersPath = $tickersDirectory . '/_nasdaq_tickers.txt';
        $nyseTickersPath = $tickersDirectory . '/_nyse_tickers.txt';
        $cryptoTickersPath = $tickersDirectory . '/_crypto_tickers.txt';
        
        $asxTickers = [];
        $nzxTickers = [];
        $nasdaqTickers = [];
        $nyseTickers = [];
        $cryptoTickers = [];
        
        // Read ASX tickers if file exists
        if (is_readable($asxTickersPath)) {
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
        if (is_readable($nzxTickersPath)) {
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
        if (is_readable($nasdaqTickersPath)) {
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
        if (is_readable($nyseTickersPath)) {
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
        
        // Read Crypto tickers if file exists
        if (is_readable($cryptoTickersPath)) {
            $cryptoTickersRaw = array_map('trim', file($cryptoTickersPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
            $cryptoTickers = collect($cryptoTickersRaw)->map(function ($ticker) {
                // Handle both formats: BTC-USD and HODL (some cryptos don't have -USD suffix)
                if (str_contains($ticker, '-')) {
                    // Format: BTC-USD, ETH-USD, etc.
                    $parts = explode('-', $ticker);
                    $baseSymbol = $parts[0];
                    $currency = strtoupper($parts[1] ?? 'USD');
                    return [
                        'symbol' => $ticker, // Full ticker for API calls (BTC-USD)
                        'display' => $ticker, // Show full ticker in UI
                        'exchange' => 'CRYPTO',
                        'name' => $baseSymbol . ' (' . $currency . ')' // BTC (USD)
                    ];
                } else {
                    // Format: HODL, etc. (standalone crypto tickers)
                    return [
                        'symbol' => $ticker, // Ticker for API calls (HODL)
                        'display' => $ticker, // Show ticker in UI
                        'exchange' => 'CRYPTO',
                        'name' => $ticker . ' (USD)' // HODL (USD) - assume USD pricing
                    ];
                }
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

        // CRITICAL: Check if user has existing orders and remaining cash
        $user = Auth::user();
        $startingFunds = 50000;
        $totalCashSpent = \App\Models\Trade::where('user_id', $user->id)
            ->where('side', 'buy')
            ->sum('total_cost_usd');
        $totalCashReceived = \App\Models\Trade::where('user_id', $user->id)
            ->where('side', 'sell')
            ->sum('total_cost_usd');
        $remainingCash = $startingFunds - $totalCashSpent + $totalCashReceived;
        
        $hasExistingOrders = \App\Models\StockPick::where('user_id', $user->id)
            ->where('buy_order_complete', true)
            ->whereNotNull('purchase_date')
            ->exists();
        
        return Inertia::render('StockPicks', [
            'asxTickers' => $asxTickers,
            'nzxTickers' => $nzxTickers,
            'nasdaqTickers' => $nasdaqTickers,
            'nyseTickers' => $nyseTickers,
            'cryptoTickers' => $cryptoTickers,
            'currentPicks' => $currentPicks,
            'remainingCash' => $remainingCash,
            'hasExistingOrders' => $hasExistingOrders,
            'canPurchase' => !$hasExistingOrders && $remainingCash > 0,
        ]);
    }
    
    public function store(Request $request)
    {
        $validated = $request->validate([
            'picks' => 'required|array|max:5',
            'picks.*.symbol' => 'required|string',
            'picks.*.exchange' => 'required|string|in:ASX,NZX,NASDAQ,NYSE,CRYPTO',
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
            
            // For refresh operations, we need to return fresh data with updated prices
            if ($isRefresh) {
                // Return to the index method to get fresh data with updated prices
                return $this->index();
            }
        }

        // Determine success message
        if ($isRefresh) {
            $message = 'Asset picks saved with real-time prices!';
        } elseif (!empty($picksNeedingPrices)) {
            $message = 'Asset picks saved and missing prices fetched!';
        } else {
            $message = 'Asset picks saved successfully!';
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
            'CRYPTO' => 'USD', // Most crypto prices are in USD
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
            $ticker = $pickData['ticker'];
            
            return match ($pickData['exchange']) {
                'ASX' => $ticker . '.AX',
                'NZX' => str_contains($ticker, '.NZ') ? $ticker : $ticker . '.NZ',
                'NASDAQ', 'NYSE' => $ticker, // Handle special tickers with dots (like BRK.B) - kept as-is
                'CRYPTO' => $ticker, // Crypto tickers already formatted (BTC-USD, ETH-USD, etc.)
                default => $ticker,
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
                $ticker = $pickData['ticker'];
                
                $formattedTicker = match ($pickData['exchange']) {
                    'ASX' => $ticker . '.AX',
                    'NZX' => str_contains($ticker, '.NZ') ? $ticker : $ticker . '.NZ',
                    'NASDAQ', 'NYSE' => $ticker, // For database lookups, use the ticker as-is for special cases like BRK.B
                    'CRYPTO' => $ticker, // Crypto tickers stored as-is (BTC-USD, ETH-USD, etc.)
                    default => $ticker,
                };

                Log::info("Looking up price for ticker", [
                    'original_ticker' => $ticker,
                    'formatted_ticker' => $formattedTicker,
                    'exchange' => $pickData['exchange']
                ]);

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
                ->get();
                
            \Log::info('Stock picks API called', [
                'user_id' => $user->id,
                'stock_picks_count' => $stockPicks->count(),
                'stock_picks_ids' => $stockPicks->pluck('id')->toArray()
            ]);
            
            $stockPicks = $stockPicks
                ->map(function ($pick) {
                    // Get the latest price from stock_prices table
                    $formattedTicker = match ($pick->exchange) {
                        'ASX' => $pick->ticker . '.AX',
                        'NZX' => str_contains($pick->ticker, '.NZ') ? $pick->ticker : $pick->ticker . '.NZ',
                        'NASDAQ', 'NYSE' => $pick->ticker,
                        default => $pick->ticker,
                    };
                    
                    $latestPrice = DB::table('stock_prices')
                        ->where('ticker', $formattedTicker)
                        ->orderBy('created_at', 'desc')
                        ->first();
                    
                    // Use latest price from stock_prices if available, otherwise fall back to stock_picks price
                    // Add validation for reasonable price ranges
                    $priceFromDb = $latestPrice && $latestPrice->price > 0 ? (float) $latestPrice->price : null;
                    $priceFromPick = $pick->price ? (float) $pick->price : null;
                    
                    // For ASX stocks, prices should generally be under $100 AUD (with rare exceptions)
                    // For US stocks, prices can vary widely but should be positive
                    $isReasonablePrice = function($price, $exchange) {
                        if (!$price || $price <= 0) return false;
                        if ($exchange === 'ASX' && $price > 500) return false; // Very high for ASX
                        return true;
                    };
                    
                    if ($priceFromDb && $isReasonablePrice($priceFromDb, $pick->exchange)) {
                        $currentPrice = $priceFromDb;
                    } elseif ($priceFromPick && $isReasonablePrice($priceFromPick, $pick->exchange)) {
                        $currentPrice = $priceFromPick;
                    } else {
                        $currentPrice = null;
                        \Log::warning('Unrealistic price detected', [
                            'ticker' => $formattedTicker,
                            'price_from_db' => $priceFromDb,
                            'price_from_pick' => $priceFromPick,
                            'exchange' => $pick->exchange
                        ]);
                    }
                    
                    // Calculate performance metrics
                    $performance = $this->calculatePerformanceMetrics($formattedTicker, $currentPrice);
                    
                    $stockData = [
                        'id' => $pick->id,
                        'ticker' => $pick->ticker,
                        'name' => $pick->display_name ?? $pick->ticker,
                        'price' => $pick->price ? (float) $pick->price : null,
                        'current_price' => $currentPrice,
                        'currency' => $pick->currency ?? 'USD',
                        'exchange' => $pick->exchange ?? '',
                        'created_at' => $pick->created_at?->toISOString(),
                        'updated_at' => $pick->updated_at?->toISOString(),
                        'buy_order_complete' => (bool) ($pick->buy_order_complete ?? false),
                        'stocks_purchased' => $pick->stocks_purchased ? (int) $pick->stocks_purchased : null,
                        'purchase_date' => $pick->purchase_date,
                        'performance' => $performance,
                    ];
                    
                    // Log stock data for debugging
                    if ($stockData['buy_order_complete'] && $stockData['stocks_purchased'] > 0) {
                        \Log::info('Stock pick data for dashboard', [
                            'ticker' => $stockData['ticker'],
                            'shares' => $stockData['stocks_purchased'],
                            'current_price' => $stockData['current_price'],
                            'original_price' => $stockData['price'],
                            'currency' => $stockData['currency'],
                            'value_local' => $stockData['current_price'] * $stockData['stocks_purchased']
                        ]);
                    }
                    
                    return $stockData;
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

    /**
     * Calculate performance metrics for a stock
     */
    private function calculatePerformanceMetrics(string $formattedTicker, ?float $currentPrice): array
    {
        if (!$currentPrice) {
            \Log::info('No current price for performance calculation', ['ticker' => $formattedTicker]);
            return [
                '7_days' => null,
                '14_days' => null,
                '1_month' => null,
                '3_months' => null,
            ];
        }

        $performance = [];
        $periods = [
            '7_days' => 7,
            '14_days' => 14,
            '1_month' => 30,
            '3_months' => 90,
        ];

        \Log::info('Calculating performance for ticker', [
            'ticker' => $formattedTicker, 
            'current_price' => $currentPrice,
            'total_records' => DB::table('stock_prices')->where('ticker', $formattedTicker)->count()
        ]);

        foreach ($periods as $key => $days) {
            $targetDate = now()->subDays($days)->toDateString();
            
            // Get the closest price to the historical date using the date field (trading date)
            $historicalPrice = DB::table('stock_prices')
                ->where('ticker', $formattedTicker)
                ->where('close_price', '>', 0)
                ->orderByRaw('ABS(DATEDIFF(date, ?))', [$targetDate])
                ->first();

            \Log::info('Historical price lookup', [
                'ticker' => $formattedTicker,
                'period' => $key,
                'target_date' => $targetDate,
                'found_price' => $historicalPrice ? $historicalPrice->close_price : 'none',
                'found_date' => $historicalPrice ? $historicalPrice->date : 'none'
            ]);

            if ($historicalPrice && $historicalPrice->close_price > 0) {
                $oldPrice = (float) $historicalPrice->close_price;
                $percentChange = (($currentPrice - $oldPrice) / $oldPrice) * 100;
                $performance[$key] = [
                    'percentage' => round($percentChange, 2),
                    'price' => $oldPrice,
                    'date' => $historicalPrice->date
                ];
            } else {
                $performance[$key] = null;
            }
        }

        \Log::info('Performance calculation result', [
            'ticker' => $formattedTicker,
            'performance' => $performance
        ]);

        return $performance;
    }
}