<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\StockPick;
use App\Models\StockPrice;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DistributionController extends Controller
{
    /**
     * Display the distribution page
     */
    public function index()
    {
        $user = auth()->user();
        
        // Get user's stock picks with latest prices
        $stockPicks = StockPick::where('user_id', $user->id)
            ->with(['latestPrice'])
            ->get()
            ->map(function ($pick) {
                // Use stock_picks table price as primary source since that's where the data is
                $fallbackPrice = $pick->price;
                $latestPrice = $pick->latestPrice;
                $stockPricePrice = $latestPrice ? $latestPrice->price : null;
                
                // Prefer stock_price table if available, otherwise use stock_picks table
                $finalPrice = $stockPricePrice ?? $fallbackPrice ?? 0;
                $finalCurrency = $latestPrice?->currency ?? $pick->currency ?? 'USD';
                $finalUpdated = $latestPrice?->created_at ?? $pick->price_updated_at;
                
                return [
                    'id' => $pick->id,
                    'ticker' => $pick->ticker,
                    'name' => $pick->name,
                    'current_price' => (float) $finalPrice,
                    'currency' => $finalCurrency,
                    'last_updated' => $finalUpdated?->format('Y-m-d H:i:s'),
                    'stocks_purchased' => $pick->stocks_purchased,
                    'purchase_date' => $pick->purchase_date?->format('Y-m-d H:i:s'),
                    'buy_order_complete' => $pick->buy_order_complete,
                ];
            })
            ->values()
            ->toArray();

        // Get portfolio settings
        $startingFunds = Setting::getValue('portfolio', 'starting_funds', 50000);
        $defaultAllocation = Setting::getValue('portfolio', 'default_allocation', [
            'stock_1' => 20,
            'stock_2' => 20,
            'stock_3' => 20,
            'stock_4' => 20,
            'stock_5' => 20
        ]);

        // Calculate current allocations
        $allocations = $this->calculateAllocations($stockPicks, $startingFunds, $defaultAllocation);
        
        // Create simple allocation structure for the frontend
        $simpleAllocations = [];
        foreach ($stockPicks as $index => $pick) {
            $allocationKey = 'stock_' . ($index + 1);
            $simpleAllocations[] = [
                'ticker' => $pick['ticker'],
                'percentage' => $defaultAllocation[$allocationKey] ?? 20
            ];
        }

        return Inertia::render('Distribution/Index', [
            'stockPicks' => $stockPicks,
            'startingFunds' => $startingFunds,
            'allocations' => $simpleAllocations,
            'detailedAllocations' => $allocations,
            'totalAllocated' => array_sum(array_column($simpleAllocations, 'percentage'))
        ]);
    }

    /**
     * Update portfolio allocation settings
     */
    public function updateAllocation(Request $request)
    {
        $request->validate([
            'starting_funds' => 'required|numeric|min:1',
            'allocations' => 'required|array',
            'allocations.*.ticker' => 'required|string',
            'allocations.*.percentage' => 'required|numeric|min:0|max:100'
        ]);

        // Validate total percentage equals 100
        $totalPercentage = array_sum(array_column($request->allocations, 'percentage'));
        if (abs($totalPercentage - 100) > 0.01) {
            return back()->withErrors([
                'allocations' => 'Total allocation must equal 100%'
            ]);
        }

        // Update starting funds
        Setting::setValue(
            'portfolio', 
            'starting_funds', 
            $request->starting_funds,
            'Initial portfolio value for distribution calculations'
        );

        // Update allocations (convert to the format expected by settings)
        $allocationSettings = [];
        foreach ($request->allocations as $index => $allocation) {
            $allocationSettings['stock_' . ($index + 1)] = $allocation['percentage'];
        }

        Setting::setValue(
            'portfolio',
            'default_allocation',
            $allocationSettings,
            'Default percentage allocation for 5 stock portfolio'
        );

        return back()->with('success', 'Portfolio allocation updated successfully');
    }

    /**
     * Generate buy orders based on current allocation
     */
    public function previewShares(Request $request)
    {
        try {
            $stockPicks = StockPick::with('latestPrice')->limit(5)->get();
            $startingFunds = $request->input('starting_funds', 10000);
            $requestAllocations = $request->input('allocations', []);

            $previews = [];
            
            foreach ($stockPicks as $index => $pick) {
                $percentage = 0;
                if (isset($requestAllocations[$index]) && is_array($requestAllocations[$index]) && isset($requestAllocations[$index]['percentage'])) {
                    $percentage = floatval($requestAllocations[$index]['percentage']);
                } elseif (isset($requestAllocations[$index]) && is_numeric($requestAllocations[$index])) {
                    $percentage = floatval($requestAllocations[$index]);
                }

                // Use same price logic as generateBuyOrders
                $price = null;
                if ($pick->latestPrice && $pick->latestPrice->price && $pick->latestPrice->price > 0) {
                    $price = $pick->latestPrice->price;
                } elseif ($pick->price && $pick->price > 0) {
                    $price = $pick->price;
                }

                $shares = 0;
                if ($price && $price > 0) {
                    $allocatedAmount = ($startingFunds * $percentage) / 100;
                    $conversionData = $this->convertCurrencyWithRate($allocatedAmount, 'USD', $pick->currency ?? 'USD');
                    $allocatedAmountInStockCurrency = $conversionData['amount'];
                    $shares = floor($allocatedAmountInStockCurrency / $price);
                }

                $previews[] = [
                    'ticker' => $pick->ticker,
                    'shares' => $shares,
                    'percentage' => $percentage
                ];
            }

            // Apply budget adjustment
            $totalCost = 0;
            foreach ($stockPicks as $index => $pick) {
                if ($previews[$index]['shares'] > 0) {
                    $price = ($pick->latestPrice && $pick->latestPrice->price > 0) ? $pick->latestPrice->price : $pick->price;
                    $costInStockCurrency = $previews[$index]['shares'] * $price;
                    $totalCost += $this->convertCurrency($costInStockCurrency, $pick->currency ?? 'USD', 'USD');
                }
            }

            if ($totalCost > $startingFunds) {
                $adjustmentFactor = $startingFunds / $totalCost;
                foreach ($previews as &$preview) {
                    if ($preview['shares'] > 0) {
                        $preview['shares'] = floor($preview['shares'] * $adjustmentFactor);
                    }
                }
            }

            return response()->json(['previews' => $previews]);
        } catch (\Exception $e) {
            \Log::error('Preview shares failed', ['error' => $e->getMessage()]);
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function generateBuyOrders(Request $request)
    {
        try {
            $user = auth()->user();
            
            $stockPicks = StockPick::where('user_id', $user->id)
                ->with(['latestPrice'])
                ->get();

            // Use request data if provided, otherwise fall back to settings
            $startingFunds = $request->input('starting_funds') ?? Setting::getValue('portfolio', 'starting_funds', 50000);
            $requestAllocations = $request->input('allocations', []);

            $buyOrders = [];
            
            // Log debug info
            \Log::info('Generate buy orders debug', [
                'stock_picks_count' => $stockPicks->count(), 
                'request_allocations_count' => count($requestAllocations),
                'first_few_allocations' => array_slice($requestAllocations, 0, 5)
            ]);
            
            foreach ($stockPicks as $index => $pick) {
                // Get percentage from request allocations (this should always be available from the form)
                $percentage = 0;
                if (isset($requestAllocations[$index]) && is_array($requestAllocations[$index]) && isset($requestAllocations[$index]['percentage'])) {
                    $percentage = floatval($requestAllocations[$index]['percentage']);
                } elseif (isset($requestAllocations[$index]) && is_numeric($requestAllocations[$index])) {
                    // Handle case where allocation is sent as a direct number
                    $percentage = floatval($requestAllocations[$index]);
                }
                
                // If still 0, this means the stock has 0% allocation in the current form
                // We should still include it in the response to show all stocks
                
                \Log::info('Processing stock', [
                    'index' => $index,
                    'ticker' => $pick->ticker,
                    'percentage' => $percentage,
                    'raw_allocation_data' => $requestAllocations[$index] ?? 'not_set',
                    'has_latest_price' => $pick->latestPrice !== null,
                    'has_pick_price' => $pick->price !== null,
                    'latest_price_value' => $pick->latestPrice?->price,
                    'pick_price_value' => $pick->price
                ]);
            
                // Process ALL stocks, including those with 0% allocation
                // Use either latestPrice or the price stored in stock_picks table
                $price = null;
                $currency = 'USD';
                
                if ($pick->latestPrice && $pick->latestPrice->price && $pick->latestPrice->price > 0) {
                    $price = $pick->latestPrice->price;
                    $currency = $pick->latestPrice->currency;
                } elseif ($pick->price && $pick->price > 0) {
                    $price = $pick->price;
                    $currency = $pick->currency ?? 'USD';
                }
                
                if ($price && $price > 0) {
                    $allocatedAmount = ($startingFunds * $percentage) / 100; // USD amount
                    
                    // Use the price and currency we determined above
                    $priceInOriginalCurrency = $price;
                    $stockCurrency = $currency;
                    
                    // Convert allocated amount to stock's currency if needed
                    $conversionData = $this->convertCurrencyWithRate($allocatedAmount, 'USD', $stockCurrency);
                    $allocatedAmountInStockCurrency = $conversionData['amount'];
                    $exchangeRate = $conversionData['rate'];
                    
                    $shares = floor($allocatedAmountInStockCurrency / $priceInOriginalCurrency);
                    $costInStockCurrency = $shares * $priceInOriginalCurrency;
                    $costInUSD = $this->convertCurrency($costInStockCurrency, $stockCurrency, 'USD');
                    
                    // Debug shares calculation
                    \Log::info('Shares calculation debug', [
                        'ticker' => $pick->ticker,
                        'allocated_amount_usd' => $allocatedAmount,
                        'price_in_original_currency' => $priceInOriginalCurrency,
                        'stock_currency' => $stockCurrency,
                        'exchange_rate' => $exchangeRate,
                        'allocated_amount_in_stock_currency' => $allocatedAmountInStockCurrency,
                        'calculated_shares' => $shares,
                        'shares_before_floor' => $allocatedAmountInStockCurrency / $priceInOriginalCurrency
                    ]);
                    
                    // Include ALL stocks in buy orders, even with 0 shares
                    $buyOrders[] = [
                        'ticker' => $pick->ticker,
                        'name' => $pick->name,
                        'shares' => $shares,
                        'price_per_share' => $priceInOriginalCurrency,
                        'price_currency' => $stockCurrency,
                        'total_cost' => $costInStockCurrency,
                        'total_cost_usd' => $costInUSD,
                        'percentage' => $percentage,
                        'allocated_amount' => $allocatedAmount,
                        'currency' => $stockCurrency,
                        'exchange_rate' => $exchangeRate,
                        'exchange_rate_text' => $stockCurrency !== 'USD' ? "1 USD = {$exchangeRate} {$stockCurrency}" : null
                    ];
                    
                    if ($shares > 0) {
                        \Log::info('Added buy order with shares', ['ticker' => $pick->ticker, 'shares' => $shares, 'percentage' => $percentage]);
                    } else {
                        \Log::info('Added buy order with 0 shares', ['ticker' => $pick->ticker, 'percentage' => $percentage, 'allocated_amount' => $allocatedAmount]);
                    }
                } else {
                    // Even if no valid price, still include in buy orders with 0 shares
                    $buyOrders[] = [
                        'ticker' => $pick->ticker,
                        'name' => $pick->name,
                        'shares' => 0,
                        'price_per_share' => 0,
                        'price_currency' => $pick->currency ?? 'USD',
                        'total_cost' => 0,
                        'total_cost_usd' => 0,
                        'percentage' => $percentage,
                        'allocated_amount' => 0,
                        'currency' => $pick->currency ?? 'USD',
                        'exchange_rate' => 1,
                        'exchange_rate_text' => null
                    ];
                    \Log::info('Added buy order with no price', ['ticker' => $pick->ticker, 'percentage' => $percentage, 'price' => $price]);
                }
            }

            $totalCostUSD = array_sum(array_column($buyOrders, 'total_cost_usd'));
            
            // If total cost exceeds starting funds, adjust the shares proportionally
            if ($totalCostUSD > $startingFunds) {
                $adjustmentFactor = $startingFunds / $totalCostUSD;
                
                \Log::info('Adjusting buy orders due to budget overflow', [
                    'original_total' => $totalCostUSD,
                    'starting_funds' => $startingFunds,
                    'adjustment_factor' => $adjustmentFactor
                ]);
                
                foreach ($buyOrders as &$order) {
                    if ($order['shares'] > 0) {
                        $originalShares = $order['shares'];
                        $adjustedShares = floor($order['shares'] * $adjustmentFactor);
                        
                        // Recalculate costs with adjusted shares
                        $order['shares'] = $adjustedShares;
                        $order['total_cost'] = $adjustedShares * $order['price_per_share'];
                        $order['total_cost_usd'] = $this->convertCurrency($order['total_cost'], $order['currency'], 'USD');
                        
                        \Log::info('Adjusted shares', [
                            'ticker' => $order['ticker'],
                            'original_shares' => $originalShares,
                            'adjusted_shares' => $adjustedShares
                        ]);
                    }
                }
                
                // Recalculate total after adjustment
                $totalCostUSD = array_sum(array_column($buyOrders, 'total_cost_usd'));
            }
            
            return response()->json([
                'buyOrders' => $buyOrders,
                'totalCost' => $totalCostUSD,
                'remainingFunds' => $startingFunds - $totalCostUSD
            ]);
        } catch (\Exception $e) {
            \Log::error('Error generating buy orders: ' . $e->getMessage(), [
                'user_id' => auth()->id(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'error' => 'Failed to generate buy orders',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Calculate allocations for display
     */
    private function calculateAllocations($stockPicks, $startingFunds, $defaultAllocation)
    {
        $allocations = [];
        
        foreach ($stockPicks as $index => $pick) {
            $allocationKey = 'stock_' . ($index + 1);
            $percentage = $defaultAllocation[$allocationKey] ?? 0;
            $allocatedAmount = ($startingFunds * $percentage) / 100;
            
            $shares = 0;
            $cost = 0;
            
            if ($pick['current_price'] > 0) {
                $shares = floor($allocatedAmount / $pick['current_price']);
                $cost = $shares * $pick['current_price'];
            }

            $allocations[] = [
                'ticker' => $pick['ticker'],
                'name' => $pick['name'],
                'percentage' => $percentage,
                'allocated_amount' => $allocatedAmount,
                'shares' => $shares,
                'cost' => $cost,
                'price_per_share' => $pick['current_price'],
                'currency' => $pick['currency']
            ];
        }

        return $allocations;
    }

    /**
     * Convert currency amounts using approximate exchange rates
     */
    private function convertCurrency($amount, $fromCurrency, $toCurrency)
    {
        $result = $this->convertCurrencyWithRate($amount, $fromCurrency, $toCurrency);
        return $result['amount'];
    }

    /**
     * Convert currency and return both amount and exchange rate
     */
    private function convertCurrencyWithRate($amount, $fromCurrency, $toCurrency)
    {
        // If same currency, no conversion needed
        if ($fromCurrency === $toCurrency) {
            return ['amount' => $amount, 'rate' => 1.0];
        }

        // Simple exchange rates - in production you'd use a real API
        $exchangeRates = [
            'USD_AUD' => 1.55, // 1 USD = 1.55 AUD (approximate)
            'USD_NZD' => 1.75, // 1 USD = 1.75 NZD (approximate)
            'AUD_USD' => 0.65, // 1 AUD = 0.65 USD (approximate)
            'NZD_USD' => 0.57, // 1 NZD = 0.57 USD (approximate)
            'AUD_NZD' => 1.13, // 1 AUD = 1.13 NZD (approximate)
            'NZD_AUD' => 0.88, // 1 NZD = 0.88 AUD (approximate)
        ];

        $conversionKey = $fromCurrency . '_' . $toCurrency;
        
        if (isset($exchangeRates[$conversionKey])) {
            $rate = $exchangeRates[$conversionKey];
            return ['amount' => $amount * $rate, 'rate' => $rate];
        }

        // If direct conversion not available, convert through USD
        if ($fromCurrency !== 'USD' && $toCurrency !== 'USD') {
            $usdResult = $this->convertCurrencyWithRate($amount, $fromCurrency, 'USD');
            $finalResult = $this->convertCurrencyWithRate($usdResult['amount'], 'USD', $toCurrency);
            return ['amount' => $finalResult['amount'], 'rate' => $usdResult['rate'] * $finalResult['rate']];
        }

        // Default fallback - no conversion
        return ['amount' => $amount, 'rate' => 1.0];
    }

    /**
     * Confirm and execute the purchase of stocks
     */
    public function confirmPurchase(Request $request)
    {
        $user = auth()->user();
        
        $request->validate([
            'buy_orders' => 'required|array',
            'buy_orders.*.ticker' => 'required|string',
            'buy_orders.*.shares' => 'required|integer|min:1',
        ]);

        $buyOrders = $request->input('buy_orders');
        $purchaseDate = now();
        
        foreach ($buyOrders as $order) {
            // Find the stock pick for this ticker
            $stockPick = StockPick::where('user_id', $user->id)
                ->where('ticker', $order['ticker'])
                ->first();
            
            if ($stockPick) {
                // Update the stock pick with purchase information
                $stockPick->update([
                    'stocks_purchased' => $order['shares'],
                    'purchase_date' => $purchaseDate,
                    'buy_order_complete' => true,
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Purchase confirmed successfully!',
            'purchase_date' => $purchaseDate->format('Y-m-d H:i:s')
        ]);
    }
}
