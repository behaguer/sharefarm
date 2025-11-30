<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\User;
use App\Http\Controllers\LeaderboardController;
use Illuminate\Http\Request;

// Get the first user (assuming there's at least one)
$user = User::first();
if (!$user) {
    echo "No users found. Please create a user first.\n";
    exit;
}

// Set the authenticated user
auth()->login($user);

echo "Testing leaderboard API for user: {$user->email}\n\n";

// Create a controller instance and call the method
$controller = new LeaderboardController();
$request = new Request();

$response = $controller->getLeaderboardData($request);
$data = json_decode($response->getContent(), true);

echo "Leaderboard API Response:\n";
echo "Users found: " . count($data['leaderboard']) . "\n";
echo "Total users: " . $data['total_users'] . "\n\n";

foreach ($data['leaderboard'] as $entry) {
    $isCurrentUser = $entry['is_current_user'] ? ' (YOU)' : '';
    $isTopThree = $entry['is_top_three'] ? ' 🏆' : '';
    
    echo "#{$entry['rank']}{$isTopThree} {$entry['name']}{$isCurrentUser}\n";
    echo "  Portfolio Value: $" . number_format($entry['portfolio_value_usd'], 2) . "\n";
    echo "  Positions: {$entry['total_positions']}\n";
    echo "  Shares: " . number_format($entry['total_shares']) . "\n";
    
    if (!empty($entry['positions'])) {
        echo "  Holdings: ";
        $holdings = array_map(function($pos) {
            return $pos['ticker'] . ' (' . $pos['quantity'] . ' shares)';
        }, array_slice($entry['positions'], 0, 3));
        echo implode(', ', $holdings) . "\n";
    }
    echo "\n";
}

echo "Updated: {$data['updated_at']}\n";