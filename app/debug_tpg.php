<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\StockPrice;
use App\Models\Position;

echo "=== TPG INVESTIGATION ===\n\n";

// Check TPG stock prices
$tpgPrices = StockPrice::where('ticker', 'TPG')
    ->orderBy('date', 'desc')
    ->limit(10)
    ->get();

echo "Recent TPG prices from stock_prices table:\n";
foreach ($tpgPrices as $price) {
    echo "{$price->date}: \${$price->close_price} ({$price->currency})\n";
}

// Check TPG position
$tpgPosition = Position::where('ticker', 'TPG')->first();
echo "\nTPG position data:\n";
if ($tpgPosition) {
    echo "Bought at: \${$tpgPosition->average_cost_per_share} {$tpgPosition->cost_currency}\n";
    echo "Quantity: {$tpgPosition->quantity} shares\n";
    echo "Total cost basis: \${$tpgPosition->total_cost_basis} {$tpgPosition->cost_currency}\n";
    
    $currentPrice = $tpgPrices->first()->close_price ?? 0;
    echo "\nCurrent market value calculation:\n";
    echo "{$tpgPosition->quantity} shares × \${$currentPrice} = \$" . ($tpgPosition->quantity * $currentPrice) . "\n";
    
    echo "\nThis is the problem! TPG was bought at \$3.75 AUD but current price shows \${$currentPrice}.\n";
    echo "This suggests either:\n";
    echo "1. Wrong ticker (TPG vs TPG.AX)\n";
    echo "2. Currency mismatch (AUD vs USD prices)\n";
    echo "3. Stock split or corporate action\n";
    echo "4. Wrong price data source\n";
} else {
    echo "No TPG position found\n";
}

echo "\n=== CHECKING OTHER STOCKS ===\n";
$positions = Position::all();
foreach ($positions as $pos) {
    $latestPrice = StockPrice::where('ticker', $pos->ticker)->orderBy('date', 'desc')->first();
    if ($latestPrice) {
        $priceDiff = $latestPrice->close_price - $pos->average_cost_per_share;
        $priceDiffPercent = ($priceDiff / $pos->average_cost_per_share) * 100;
        echo "{$pos->ticker}: Bought \${$pos->average_cost_per_share}, Current \${$latestPrice->close_price}, Change: " . number_format($priceDiffPercent, 1) . "%\n";
    }
}