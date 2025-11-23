<?php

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

Route::post('stock-picks', [StockPicksController::class, 'store'])
    ->middleware(['auth', 'verified']);

require __DIR__.'/settings.php';
