<?php

// Temporary test file to verify stock picks work correctly
// Usage: Visit http://localhost:8000/test-stock-picks in your browser

use App\Http\Controllers\StockPicksController;
use Illuminate\Support\Facades\Route;

Route::get('/test-stock-picks', function () {
    // Create test stock picks data to simulate what the interface shows
    $testPicks = [
        [
            'symbol' => 'AAPL',
            'display' => 'AAPL',
            'exchange' => 'NASDAQ',
            'name' => 'Apple Inc',
            'price' => 271.49,
            'currency' => 'USD',
            'formatted_price' => '$271.49',
            'price_updated_at' => now()->subMinutes(30), // 30 minutes ago
        ],
        [
            'symbol' => 'GOOG',
            'display' => 'GOOG', 
            'exchange' => 'NASDAQ',
            'name' => 'Alphabet Inc',
            'price' => 178.32,
            'currency' => 'USD',
            'formatted_price' => '$178.32',
            'price_updated_at' => now(), // Just now
        ],
        [
            'symbol' => 'CBA',
            'display' => 'CBA.AX',
            'exchange' => 'ASX',
            'name' => 'Commonwealth Bank',
            'price' => 135.67,
            'currency' => 'AUD',
            'formatted_price' => 'A$135.67',
            'price_updated_at' => now()->subDays(2), // 2 days ago (should show "2 days ago")
        ],
        [
            'symbol' => 'XRO',
            'display' => 'XRO.AX',
            'exchange' => 'ASX', 
            'name' => 'Xero Limited',
            'price' => null, // No price - should show "Not cached"
            'currency' => 'AUD',
            'formatted_price' => null,
            'price_updated_at' => null,
        ]
    ];
    
    // Process timestamps like the controller does
    foreach ($testPicks as &$pick) {
        if ($pick['price_updated_at']) {
            $carbon = \Carbon\Carbon::parse($pick['price_updated_at']);
            // If it's today, show time; if recent, show relative; otherwise show date
            if ($carbon->isToday()) {
                if ($carbon->diffInMinutes() < 60) {
                    $pick['price_updated_at'] = $carbon->diffForHumans();
                } else {
                    $pick['price_updated_at'] = 'Today at ' . $carbon->format('g:i A');
                }
            } elseif ($carbon->diffInDays() <= 7) {
                $pick['price_updated_at'] = $carbon->diffForHumans();
            } else {
                $pick['price_updated_at'] = $carbon->format('M j, Y');
            }
        }
    }
    
    return response()->json([
        'message' => 'Test data showing corrected timestamp formatting',
        'test_picks' => $testPicks,
        'notes' => [
            'AAPL (30 min ago)' => $testPicks[0]['price_updated_at'],
            'GOOG (just now)' => $testPicks[1]['price_updated_at'], 
            'CBA (2 days ago)' => $testPicks[2]['price_updated_at'],
            'XRO (no price)' => $testPicks[3]['price_updated_at'] ?: 'null - should show "Not cached"'
        ]
    ]);
});