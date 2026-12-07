<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\StockPick;
use App\Models\StockPrice;
use App\Models\Trade;
use App\Models\ExchangeRate;
use App\Services\StockPriceService;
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
        
        // CRITICAL: Calculate user's remaining cash and check for existing orders
        $totalCashSpent = Trade::where('user_id', $user->id)
            ->where('side', 'buy')
            ->sum('total_cost_usd');
        $totalCashReceived = Trade::where('user_id', $user->id)
            ->where('side', 'sell')
            ->sum('total_cost_usd');
        $remainingCash = $startingFunds - $totalCashSpent + $totalCashReceived;
        
        // Check for existing buy orders
        $hasExistingOrders = StockPick::where('user_id', $user->id)
            ->where('buy_order_complete', true)
            ->whereNotNull('purchase_date')
            ->exists();
        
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
            'totalAllocated' => array_sum(array_column($simpleAllocations, 'percentage')),
            'remainingCash' => $remainingCash,
            'hasExistingOrders' => $hasExistingOrders,
            'canPurchase' => !$hasExistingOrders && $remainingCash > 0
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
                    
                    // Check if this is crypto
                    $isCrypto = $pick->exchange === 'CRYPTO';
                    $shares = $isCrypto 
                        ? $allocatedAmountInStockCurrency / $price  // Allow fractional shares for crypto
                        : floor($allocatedAmountInStockCurrency / $price); // Whole shares for traditional stocks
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
                        // Find the original stock pick to check if crypto
                        $pick = $stockPicks->firstWhere('ticker', $preview['ticker']);
                        $isCrypto = $pick && $pick->exchange === 'CRYPTO';
                        
                        if ($isCrypto) {
                            $preview['shares'] = $preview['shares'] * $adjustmentFactor; // Keep fractional for crypto
                        } else {
                            $preview['shares'] = floor($preview['shares'] * $adjustmentFactor); // Floor for stocks
                        }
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
            
            // CRITICAL: Log the starting funds to track budget issues
            \Log::info('🚨 BUDGET TRACKING: Buy order generation started', [
                'user_id' => $user->id,
                'starting_funds_from_request' => $request->input('starting_funds'),
                'starting_funds_final' => $startingFunds,
                'stock_picks_count' => $stockPicks->count(),
                'allocations_count' => count($requestAllocations)
            ]);
            
            // Validate budget is reasonable (prevent accidental overspend)
            if ($startingFunds > 100000) {
                \Log::error('🚨 BUDGET WARNING: Starting funds unusually high', ['starting_funds' => $startingFunds]);
                return response()->json([
                    'error' => 'Starting funds amount seems unusually high. Please verify your budget.',
                    'starting_funds' => $startingFunds
                ], 400);
            }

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
                    
                    $shares = $pick->exchange === 'CRYPTO' 
                        ? $allocatedAmountInStockCurrency / $priceInOriginalCurrency  // Allow fractional shares for crypto
                        : floor($allocatedAmountInStockCurrency / $priceInOriginalCurrency); // Traditional stocks must be whole shares
                    $costInStockCurrency = $shares * $priceInOriginalCurrency;
                    
                    // For crypto, round the cost calculation to 8 decimal places for precision
                    if ($pick->exchange === 'CRYPTO') {
                        $costInStockCurrency = round($costInStockCurrency, 8);
                        $shares = round($shares, 8); // Round shares to 8 decimal places for crypto
                    }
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
                        'exchange' => $pick->exchange, // Add exchange info for frontend validation
                        'shares' => $shares,
                        'price_per_share' => $priceInOriginalCurrency,
                        'price_currency' => $stockCurrency,
                        'total_cost' => $costInStockCurrency,
                        'total_cost_usd' => $costInUSD,
                        'percentage' => $percentage,
                        'allocated_amount' => $allocatedAmount,
                        'currency' => $stockCurrency,
                        'exchange_rate' => $exchangeRate,
                        'exchange_rate_text' => $stockCurrency !== 'USD' ? "1 USD = " . number_format($exchangeRate, 2) . " {$stockCurrency}" : null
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
                        'exchange' => $pick->exchange,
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
            
            \Log::info('🚨 BUDGET TRACKING: Pre-adjustment totals', [
                'total_cost_usd' => $totalCostUSD,
                'starting_funds' => $startingFunds,
                'will_need_adjustment' => $totalCostUSD > $startingFunds,
                'overage_amount' => $totalCostUSD > $startingFunds ? $totalCostUSD - $startingFunds : 0
            ]);
            
            // If total cost exceeds starting funds, adjust the shares proportionally
            if ($totalCostUSD > $startingFunds) {
                $adjustmentFactor = $startingFunds / $totalCostUSD;
                
                \Log::warning('🚨 BUDGET ADJUSTMENT: Reducing shares to fit budget', [
                    'original_total' => $totalCostUSD,
                    'starting_funds' => $startingFunds,
                    'adjustment_factor' => $adjustmentFactor,
                    'overage' => $totalCostUSD - $startingFunds
                ]);
                
                foreach ($buyOrders as &$order) {
                    if ($order['shares'] > 0) {
                        $originalShares = $order['shares'];
                        
                        // Check if this is crypto
                        $isCrypto = $order['exchange'] === 'CRYPTO';
                        
                        $adjustedShares = $isCrypto 
                            ? $order['shares'] * $adjustmentFactor  // Keep fractional for crypto
                            : floor($order['shares'] * $adjustmentFactor); // Floor for stocks
                        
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
                
                \Log::info('🚨 BUDGET ADJUSTMENT: Post-adjustment totals', [
                    'adjusted_total' => $totalCostUSD,
                    'target_budget' => $startingFunds,
                    'remaining_funds' => $startingFunds - $totalCostUSD
                ]);
            }
            
            // CRITICAL: Final validation to ensure we don't exceed budget
            if ($totalCostUSD > $startingFunds) {
                \Log::error('🚨 BUDGET VIOLATION: Final total exceeds starting funds!', [
                    'final_total' => $totalCostUSD,
                    'starting_funds' => $startingFunds,
                    'violation_amount' => $totalCostUSD - $startingFunds
                ]);
                
                return response()->json([
                    'error' => 'Budget calculation error: Total cost exceeds available funds',
                    'total_cost' => $totalCostUSD,
                    'starting_funds' => $startingFunds,
                    'overage' => $totalCostUSD - $startingFunds
                ], 500);
            }
            
            \Log::info('🚨 BUDGET TRACKING: Final buy orders generated successfully', [
                'total_cost_usd' => $totalCostUSD,
                'remaining_funds' => $startingFunds - $totalCostUSD,
                'budget_utilization_percent' => round(($totalCostUSD / $startingFunds) * 100, 2),
                'number_of_orders' => count($buyOrders),
                'orders_summary' => array_map(function($order) {
                    return [
                        'ticker' => $order['ticker'],
                        'shares' => $order['shares'],
                        'cost_usd' => $order['total_cost_usd']
                    ];
                }, $buyOrders)
            ]);
            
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
                // Determine if this is crypto (assuming we have exchange info)
                $exchange = $pick['exchange'] ?? '';
                $isCrypto = $exchange === 'CRYPTO';
                
                $shares = $isCrypto 
                    ? $allocatedAmount / $pick['current_price']  // Allow fractional shares for crypto
                    : floor($allocatedAmount / $pick['current_price']); // Whole shares for traditional stocks
                    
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

        // Use database exchange rates with fallback
        if ($fromCurrency === $toCurrency) {
            return ['amount' => $amount, 'rate' => 1.0];
        }
        
        // Get rate from database
        $rate = $this->getExchangeRateFromDatabase($fromCurrency, $toCurrency);
        
        return ['amount' => $amount * $rate, 'rate' => $rate];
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
            'buy_orders.*.shares' => 'required|numeric|min:0.00000001', // Allow fractional shares for crypto
            'buy_orders.*.exchange' => 'sometimes|string|in:ASX,NZX,NASDAQ,NYSE,CRYPTO',
        ]);

        $buyOrders = $request->input('buy_orders');
        $purchaseDate = now();
        
        // CRITICAL: Calculate total purchase value upfront for validation
        $totalPurchaseValueUSD = array_sum(array_column($buyOrders, 'total_cost_usd'));
        
        // CRITICAL: Calculate user's current available cash balance
        $startingFunds = Setting::getValue('portfolio', 'starting_funds', 50000);
        $totalCashSpent = Trade::where('user_id', $user->id)
            ->where('side', 'buy')
            ->sum('total_cost_usd');
        $totalCashReceived = Trade::where('user_id', $user->id)
            ->where('side', 'sell')
            ->sum('total_cost_usd');
        $remainingCash = $startingFunds - $totalCashSpent + $totalCashReceived;
        
        \Log::info('🚨 PURCHASE CONFIRMATION: Starting purchase execution', [
            'user_id' => $user->id,
            'total_orders' => count($buyOrders),
            'total_value_usd' => $totalPurchaseValueUSD,
            'starting_funds' => $startingFunds,
            'total_cash_spent' => $totalCashSpent,
            'remaining_cash' => $remainingCash,
            'purchase_date' => $purchaseDate->format('Y-m-d H:i:s')
        ]);
        
        // CRITICAL: Prevent purchases exceeding available cash balance
        if ($totalPurchaseValueUSD > $remainingCash) {
            \Log::error('🚨 PURCHASE BLOCKED: Insufficient funds', [
                'total_purchase_value_usd' => $totalPurchaseValueUSD,
                'remaining_cash' => $remainingCash,
                'shortfall' => $totalPurchaseValueUSD - $remainingCash,
                'user_id' => $user->id
            ]);
            
            return response()->json([
                'success' => false,
                'error' => 'Insufficient funds: You have $' . number_format($remainingCash, 2) . ' available, but this purchase requires $' . number_format($totalPurchaseValueUSD, 2),
                'remaining_cash' => $remainingCash,
                'purchase_amount' => $totalPurchaseValueUSD,
                'shortfall' => $totalPurchaseValueUSD - $remainingCash
            ], 400);
        }
        
        // CRITICAL: Check for existing active buy orders to prevent duplicates
        $existingActiveOrders = StockPick::where('user_id', $user->id)
            ->where('buy_order_complete', true)
            ->whereNotNull('purchase_date')
            ->count();
            
        if ($existingActiveOrders > 0) {
            \Log::warning('🚨 PURCHASE BLOCKED: User already has active buy orders', [
                'user_id' => $user->id,
                'existing_active_orders' => $existingActiveOrders,
                'attempted_purchase_value' => $totalPurchaseValueUSD
            ]);
            
            return response()->json([
                'success' => false,
                'error' => 'You already have active buy orders. Please wait for them to complete or contact support to reset your portfolio.',
                'existing_orders' => $existingActiveOrders
            ], 400);
        }
        
        // Prevent execution of suspiciously large orders
        if ($totalPurchaseValueUSD > 100000) {
            \Log::error('🚨 PURCHASE BLOCKED: Total value exceeds safety limit', [
                'total_value_usd' => $totalPurchaseValueUSD,
                'safety_limit' => 100000
            ]);
            
            return response()->json([
                'success' => false,
                'error' => 'Purchase blocked: Total value exceeds safety limit of $100,000',
                'total_value_usd' => $totalPurchaseValueUSD
            ], 400);
        }
        
        $createdBuyOrders = [];
        
        foreach ($buyOrders as $order) {
            // Find the stock pick for this ticker
            $stockPick = StockPick::where('user_id', $user->id)
                ->where('ticker', $order['ticker'])
                ->first();
            
            if ($stockPick) {
                // Extract costs from order data (already calculated in generateBuyOrders)
                $pricePerShare = $order['price_per_share'] ?? 0;
                $currency = $order['price_currency'] ?? 'USD';
                $totalCostLocal = $order['total_cost'] ?? ($order['shares'] * $pricePerShare); // Cost in stock's native currency
                $totalCostUSD = $order['total_cost_usd'] ?? $this->convertCurrency($totalCostLocal, $currency, 'USD'); // Already converted USD amount
                $exchangeRate = $order['exchange_rate'] ?? 1;
                
                // Create Trade record with proper currency conversion
                $trade = Trade::create([
                    'user_id' => $user->id,
                    'ticker' => $order['ticker'],
                    'side' => 'buy',
                    'name' => $order['name'] ?? '',
                    'shares' => $order['shares'],
                    'price_per_share' => $pricePerShare,
                    'price_currency' => $currency,
                    'total_cost_local' => $totalCostLocal, // Cost in stock's native currency
                    'total_cost_usd' => $totalCostUSD,     // Cost converted to USD
                    'exchange_rate' => $exchangeRate,
                    'exchange_rate_text' => $order['exchange_rate_text'] ?? null,
                    'order_date' => $purchaseDate,
                    'status' => 'confirmed',
                    'order_data' => $order, // Store complete order data as JSON
                ]);
                
                $createdBuyOrders[] = $trade;
                
                // Update the stock pick with purchase information
                $stockPick->update([
                    'stocks_purchased' => $order['shares'],
                    'purchase_date' => $purchaseDate,
                    'buy_order_complete' => true,
                ]);

                // Backfill 90 days of history once a buy order is complete.
                // This is best-effort and must not roll back or block the confirmed trade.
                app(StockPriceService::class)->backfillThreeMonthsIfMissing($stockPick);
                
                \Log::info('Purchase confirmed and Trade created', [
                    'trade_id' => $trade->id,
                    'ticker' => $order['ticker'],
                    'shares' => $order['shares'],
                    'price_per_share' => $pricePerShare,
                    'currency' => $currency,
                    'total_cost_local' => $totalCostLocal,
                    'total_cost_usd' => $totalCostUSD,
                    'exchange_rate' => $exchangeRate,
                    'currency_difference' => $totalCostLocal !== $totalCostUSD ? 'YES' : 'NO'
                ]);
            }
        }
        
        \Log::info('🚨 PURCHASE COMPLETED: Total purchase confirmed with Trade records', [
            'total_value_usd' => $totalPurchaseValueUSD,
            'purchase_date' => $purchaseDate->format('Y-m-d H:i:s'),
            'number_of_stocks' => count($buyOrders),
            'trade_ids' => array_column($createdBuyOrders, 'id'),
            '⚠️_IMPORTANT' => 'This total will appear on the dashboard as cost basis'
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Purchase confirmed successfully!',
            'purchase_date' => $purchaseDate->format('Y-m-d H:i:s'),
            'total_value_usd' => $totalPurchaseValueUSD,
            'trade_ids' => array_column($createdBuyOrders, 'id')
        ]);
    }

    /**
     * Get trade history for the authenticated user
     */
    public function getTradeHistory(Request $request)
    {
        $user = auth()->user();
        
        $query = $user->trades()
            ->orderBy('created_at', 'desc');
            
        // Optional filtering by ticker
        if ($request->has('ticker') && $request->ticker) {
            $query->where('ticker', $request->ticker);
        }
        
        // Optional filtering by status
        if ($request->has('status') && $request->status) {
            $query->where('status', $request->status);
        }

        // Optional filtering by side (buy/sell)
        if ($request->has('side') && $request->side) {
            $query->where('side', $request->side);
        }
        
        $trades = $query->get();
        
        return response()->json([
            'trades' => $trades,
            'total_trades' => $trades->count(),
            'total_value_usd' => $trades->sum('total_cost_usd'),
            'buy_trades' => $trades->where('side', 'buy')->count(),
            'sell_trades' => $trades->where('side', 'sell')->count()
        ]);
    }

    /**
     * Get positions for the authenticated user
     */
    public function getPositions(Request $request)
    {
        $user = auth()->user();
        
        $query = $user->positions()
            ->orderBy('last_trade_date', 'desc');
            
        // Optional filtering by active positions only
        if ($request->has('active_only') && $request->active_only) {
            $query->where('quantity', '>', 0);
        }
        
        // Optional filtering by ticker
        if ($request->has('ticker') && $request->ticker) {
            $query->where('ticker', $request->ticker);
        }
        
        $positions = $query->get();
        
        return response()->json([
            'positions' => $positions,
            'total_positions' => $positions->count(),
            'active_positions' => $positions->where('quantity', '>', 0)->count(),
            'total_value_usd' => $positions->sum('total_cost_basis_usd')
        ]);
    }
    
    /**
     * Get exchange rate from database with fallback
     */
    private function getExchangeRateFromDatabase($fromCurrency, $toCurrency)
    {
        if ($fromCurrency === $toCurrency) {
            return 1.0;
        }
        
        // Direct USD conversions
        if ($fromCurrency === 'USD') {
            $rate = ExchangeRate::getLatestRate($toCurrency);
            return 1 / $rate; // Convert USD to foreign currency
        }
        
        if ($toCurrency === 'USD') {
            return ExchangeRate::getLatestRate($fromCurrency); // Convert foreign currency to USD
        }
        
        // Cross-currency conversion through USD
        $fromToUsd = ExchangeRate::getLatestRate($fromCurrency);
        $toToUsd = ExchangeRate::getLatestRate($toCurrency);
        
        return ($fromToUsd) / ($toToUsd);
    }
}
