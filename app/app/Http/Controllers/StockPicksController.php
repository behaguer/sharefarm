<?php

namespace App\Http\Controllers;

use App\Models\StockPick;
use App\Services\StockPriceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class StockPicksController extends Controller
{
    public function index()
    {
        // Read tickers from the Python system
        $asxTickersPath = base_path('../ShareData/functions/_asx_tickers.txt');
        $nzxTickersPath = base_path('../ShareData/functions/_nzx_tickers.txt');
        $nasdaqTickersPath = base_path('../ShareData/functions/_nasdaq_tickers.txt');
        $nyseTickersPath = base_path('../ShareData/functions/_nyse_tickers.txt');
        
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
        
        // Initialize batch results
        $batchResults = [];
        
        // For refresh operations, batch process all tickers first
        if ($isRefresh) {
            Log::info('Starting batch refresh for user picks', [
                'user_id' => $user->id,
                'ticker_count' => count($validated['picks'])
            ]);
            
            // Use batch refresh to update all tickers at once
            $batchResults = $priceService->batchRefreshPrices($validated['picks']);
            
            Log::info('Batch refresh completed', [
                'fetched_count' => count($batchResults),
                'tickers' => array_keys($batchResults)
            ]);
        }
        
        // Create new active picks with current prices
        foreach ($validated['picks'] as $pick) {
            // Get price data using appropriate method
            if ($isRefresh) {
                // For refresh, try to use batch results first, then fallback to normal fetch
                $displayKey = $pick['display'] ?? $pick['symbol'];
                if (isset($batchResults[$displayKey])) {
                    $priceData = $batchResults[$displayKey];
                    Log::info('Using batch result for ticker', [
                        'display_key' => $displayKey,
                        'price' => $priceData['price']
                    ]);
                } else {
                    Log::warning('Batch result not found for ticker, using individual fetch', [
                        'display_key' => $displayKey,
                        'available_keys' => array_keys($batchResults)
                    ]);
                    // Fallback to individual fetch if batch didn't work
                    $priceData = $priceService->fetchPrice($pick['symbol'], $pick['exchange']);
                }
            } else {
                // Normal operation - check database first, then Python if needed
                $priceData = $priceService->fetchPrice($pick['symbol'], $pick['exchange']);
            }
            
            StockPick::create([
                'user_id' => $user->id,
                'ticker' => $pick['symbol'],
                'exchange' => $pick['exchange'],
                'display_name' => $pick['display'],
                'price' => $priceData['price'] ?? null,
                'currency' => $priceData['currency'] ?? 'USD',
                'price_updated_at' => $priceData['timestamp'] ?? now(),
                'active' => true,
            ]);
        }
        
        $message = $isRefresh ? 'Prices refreshed successfully!' : 'Stock picks saved successfully!';
        return redirect()->back()->with('success', $message);
    }
}