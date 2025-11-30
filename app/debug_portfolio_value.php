<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\User;
use App\Models\Position;
use App\Models\StockPrice;

$user = User::first();
auth()->login($user);

echo "=== DEBUGGING PORTFOLIO VALUE CALCULATION ===\n\n";

// Get user's positions
$positions = Position::where('user_id', $user->id)
    ->where('quantity', '>', 0)
    ->get();

echo "User positions:\n";
$totalPortfolioValue = 0;

foreach ($positions as $position) {
    echo "\n--- {$position->ticker} ---\n";
    echo "Quantity: {$position->quantity} shares\n";
    echo "Average cost per share: \${$position->average_cost_per_share} {$position->cost_currency}\n";
    echo "Total cost basis: \${$position->total_cost_basis} {$position->cost_currency}\n";
    echo "Total cost basis USD: \${$position->total_cost_basis_usd}\n";
    
    // Get latest price
    $latestPrice = StockPrice::where('ticker', $position->ticker)
        ->orderBy('date', 'desc')
        ->first();
        
    if ($latestPrice) {
        echo "Latest price from DB: \${$latestPrice->close_price} on {$latestPrice->date}\n";
        $currentPrice = $latestPrice->close_price;
    } else {
        echo "No price data found, using average cost\n";
        $currentPrice = $position->average_cost_per_share;
    }
    
    $marketValue = $position->quantity * $currentPrice;
    echo "Market value: {$position->quantity} × \${$currentPrice} = \${$marketValue} {$position->cost_currency}\n";
    
    // Currency conversion (same as LeaderboardController)
    $exchangeRates = [
        'USD' => 1.0,
        'AUD' => 1/1.55,
        'NZD' => 1/1.75,
    ];
    
    $rate = $exchangeRates[$position->cost_currency] ?? 1.0;
    $marketValueUsd = $marketValue * $rate;
    echo "Exchange rate for {$position->cost_currency}: {$rate}\n";
    echo "Market value USD: \${$marketValue} × {$rate} = \${$marketValueUsd}\n";
    
    $totalPortfolioValue += $marketValueUsd;
}

echo "\n=== SUMMARY ===\n";
echo "Total Portfolio Value (calculated): \$" . number_format($totalPortfolioValue, 2) . "\n";

// Compare with what the dashboard shows
echo "\nFrom positions table (total_cost_basis_usd):\n";
$totalCostBasis = $positions->sum('total_cost_basis_usd');
echo "Total cost basis USD: \$" . number_format($totalCostBasis, 2) . "\n";

echo "\nThe difference suggests the issue is:\n";
if ($totalPortfolioValue > $totalCostBasis * 2) {
    echo "❌ Market value calculation is inflated - likely using wrong prices or currency conversion\n";
} else {
    echo "✅ Values seem reasonable - portfolio has gained value\n";
}