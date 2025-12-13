<?php

require_once 'vendor/autoload.php';

use Laravel\Sanctum\PersonalAccessToken;

// Bootstrap Laravel
$app = require_once 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Import necessary classes
use App\Models\User;
use App\Http\Controllers\DashboardController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

echo "Testing stock chart data API with authentication:\n\n";

try {
    // Get a user to authenticate as
    $user = User::first();
    if (!$user) {
        echo "No users found in database\n";
        exit(1);
    }
    
    echo "Authenticating as user: {$user->email}\n";
    Auth::login($user);
    
    // Create a mock request
    $request = Request::create('/api/stock-chart-data/AAPL', 'GET', ['days' => 7]);
    $request->setUserResolver(function () use ($user) {
        return $user;
    });
    
    // Create controller instance and call method
    $controller = new DashboardController();
    $response = $controller->getStockChartData($request, 'AAPL');
    
    echo "Response received:\n";
    echo $response->getContent() . "\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
}