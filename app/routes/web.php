<?php

use App\Http\Controllers\DistributionController;
use App\Http\Controllers\ExchangeRateController;
use App\Http\Controllers\RefreshStockPricesController;
use App\Http\Controllers\StockPicksController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canRegister' => Features::enabled(Features::registration()),
    ]);
})->name('home');

Route::get('dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::get('stock-picks', [StockPicksController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('stock-picks');

Route::get('api/stock-picks', [StockPicksController::class, 'api'])
    ->middleware(['auth', 'verified'])
    ->name('api.stock-picks');

Route::get('api/exchange-rates', [ExchangeRateController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('api.exchange-rates');

Route::get('api/conversion-rates', [ExchangeRateController::class, 'getConversionRates'])
    ->middleware(['auth', 'verified'])
    ->name('api.conversion-rates');

Route::post('stock-picks', [StockPicksController::class, 'store'])
    ->middleware(['auth', 'verified']);



Route::post('stock-prices/refresh', [RefreshStockPricesController::class, 'refresh'])
    ->middleware(['auth', 'verified'])
    ->name('stock-prices.refresh');

Route::get('distribution', [DistributionController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('distribution');

Route::post('distribution/allocation', [DistributionController::class, 'updateAllocation'])
    ->middleware(['auth', 'verified'])
    ->name('distribution.allocation');

Route::post('distribution/preview-shares', [DistributionController::class, 'previewShares'])
    ->middleware(['auth', 'verified'])
    ->name('distribution.preview-shares');

Route::post('distribution/buy-orders', [DistributionController::class, 'generateBuyOrders'])
    ->middleware(['auth', 'verified'])
    ->name('distribution.buy-orders');

Route::post('distribution/confirm-purchase', [DistributionController::class, 'confirmPurchase'])
    ->middleware(['auth', 'verified'])
    ->name('distribution.confirm-purchase');

Route::get('distribution/buy-order-history', [DistributionController::class, 'getBuyOrderHistory'])
    ->middleware(['auth', 'verified'])
    ->name('distribution.buy-order-history');

// Debug routes
Route::get('/debug/prices', [App\Http\Controllers\DebugController::class, 'checkPrices']);

// Load debug routes
require __DIR__.'/debug.php';



require __DIR__.'/settings.php';
