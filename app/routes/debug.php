<?php

use App\Models\StockPick;
use Illuminate\Support\Facades\Route;

Route::post('/debug/clear-stock-picks', function() {
    $user = auth()->user();
    if (!$user) {
        return response()->json(['error' => 'Not authenticated'], 401);
    }
    
    // Reset buy order completion status and purchased shares
    $updated = StockPick::where('user_id', $user->id)->update([
        'buy_order_complete' => false,
        'stocks_purchased' => null,
        'purchase_date' => null
    ]);
    
    return response()->json([
        'success' => true,
        'message' => "Reset {$updated} stock picks - cleared purchase data",
        'updated_count' => $updated
    ]);
})->middleware('auth');

Route::get('/debug/portfolio-calculation', function() {
    $user = auth()->user();
    if (!$user) {
        return response()->json(['error' => 'Not authenticated'], 401);
    }
    
    $stockPicks = StockPick::where('user_id', $user->id)
        ->where('buy_order_complete', true)
        ->with(['latestPrice'])
        ->get();
    
    $calculations = [];
    $totalUSD = 0;
    
    // Same conversion function as DistributionController
    $convertCurrency = function($amount, $fromCurrency, $toCurrency) {
        if ($fromCurrency === $toCurrency) {
            return $amount;
        }
        
        $exchangeRates = [
            'USD_AUD' => 1.5385, // 1 USD = 1.5385 AUD (1/0.65)
            'USD_NZD' => 1.7544, // 1 USD = 1.7544 NZD (1/0.57)
            'AUD_USD' => 0.65, // 1 AUD = 0.65 USD
            'NZD_USD' => 0.57, // 1 NZD = 0.57 USD
            'AUD_NZD' => 1.1404, // 1 AUD = 1.1404 NZD (0.65/0.57)
            'NZD_AUD' => 0.8769, // 1 NZD = 0.8769 AUD (0.57/0.65)
        ];
        
        $conversionKey = $fromCurrency . '_' . $toCurrency;
        
        if (isset($exchangeRates[$conversionKey])) {
            return $amount * $exchangeRates[$conversionKey];
        }
        
        // If direct conversion not available, convert through USD
        if ($fromCurrency !== 'USD' && $toCurrency !== 'USD') {
            $usdAmount = $convertCurrency($amount, $fromCurrency, 'USD');
            return $convertCurrency($usdAmount, 'USD', $toCurrency);
        }
        
        return $amount; // fallback
    };
    
    foreach ($stockPicks as $pick) {
        if (!$pick->stocks_purchased || $pick->stocks_purchased <= 0) {
            continue;
        }
        
        // Use current price from stock_prices table if available
        $price = null;
        $currency = 'USD';
        
        if ($pick->latestPrice && $pick->latestPrice->price && $pick->latestPrice->price > 0) {
            $price = $pick->latestPrice->price;
            $currency = $pick->latestPrice->currency;
        } elseif ($pick->price && $pick->price > 0) {
            $price = $pick->price;
            $currency = $pick->currency ?? 'USD';
        }
        
        if ($price) {
            $valueInLocalCurrency = $price * $pick->stocks_purchased;
            $valueInUSD = $convertCurrency($valueInLocalCurrency, $currency, 'USD');
            $totalUSD += $valueInUSD;
            
            $calculations[] = [
                'ticker' => $pick->ticker,
                'shares' => $pick->stocks_purchased,
                'price_per_share' => $price,
                'currency' => $currency,
                'value_local' => $valueInLocalCurrency,
                'value_usd' => $valueInUSD,
                'purchase_date' => $pick->purchase_date?->format('Y-m-d H:i:s'),
            ];
        }
    }
    
    return response()->json([
        'calculations' => $calculations,
        'total_usd' => $totalUSD,
        'count' => count($calculations),
        'exchange_rates_used' => [
            'AUD_USD' => 0.65,
            'NZD_USD' => 0.57
        ]
    ]);
})->middleware('auth');