<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\User;

$user = User::first();
auth()->login($user);

echo "Testing stock chart data API:\n\n";

// Test chart data endpoint for AAPL
$response = \Http::get('http://127.0.0.1:8000/api/stock-chart-data/AAPL?days=7');

echo "Response status: " . $response->status() . "\n";
echo "Response body: " . $response->body() . "\n\n";

if ($response->successful()) {
    $data = $response->json();
    if ($data) {
        echo "AAPL Chart Data Response:\n";
        echo "Success: " . ($data['success'] ?? 'not set') . "\n";
        echo "Ticker: " . ($data['ticker'] ?? 'not set') . "\n";
        echo "Days: " . ($data['days'] ?? 'not set') . "\n";
        echo "Data points: " . (isset($data['data']) ? count($data['data']) : 'no data') . "\n\n";
        
        if (isset($data['data']) && count($data['data']) > 0) {
            echo "Sample data points:\n";
            foreach (array_slice($data['data'], 0, 3) as $point) {
                echo "  {$point['date']}: Open \${$point['open_price']}, Close \${$point['close_price']}\n";
            }
        }
    } else {
        echo "No JSON data received\n";
    }
} else {
    echo "Failed to fetch chart data: " . $response->status() . "\n";
}