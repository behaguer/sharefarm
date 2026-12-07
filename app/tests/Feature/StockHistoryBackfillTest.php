<?php

use App\Models\StockPick;
use App\Models\StockPrice;
use App\Models\User;
use App\Services\StockPriceService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

test('buy confirmation backfill is skipped when platform price data already exists', function () {
    $user = User::factory()->create();
    $stockPick = StockPick::create([
        'user_id' => $user->id,
        'ticker' => '14D',
        'exchange' => 'ASX',
        'display_name' => '14D.AX',
        'active' => true,
    ]);

    for ($day = 1; $day <= 60; $day++) {
        StockPrice::create([
            'ticker' => '14D.AX',
            'date' => now()->subDays($day)->toDateString(),
            'close_price' => 1.25,
        ]);
    }

    Artisan::shouldReceive('call')->never();

    expect(app(StockPriceService::class)->backfillThreeMonthsIfMissing($stockPick))->toBeTrue();
});

test('one existing price row is not considered three months of history', function () {
    $user = User::factory()->create();
    $stockPick = StockPick::create([
        'user_id' => $user->id,
        'ticker' => 'AAPL',
        'exchange' => 'NASDAQ',
        'display_name' => 'AAPL',
        'active' => true,
    ]);

    StockPrice::create([
        'ticker' => 'AAPL',
        'date' => now()->toDateString(),
        'close_price' => 281.75,
    ]);

    Artisan::shouldReceive('call')
        ->once()
        ->with('stocks:fetch-prices', [
            '--days' => 90,
            '--ticker' => 'AAPL',
        ])
        ->andReturn(0);

    expect(app(StockPriceService::class)->backfillThreeMonthsIfMissing($stockPick))->toBeTrue();
});

test('buy confirmation backfills 90 days when no platform price data exists', function () {
    $user = User::factory()->create();
    $stockPick = StockPick::create([
        'user_id' => $user->id,
        'ticker' => 'AAPL',
        'exchange' => 'NASDAQ',
        'display_name' => 'AAPL',
        'active' => true,
    ]);

    Artisan::shouldReceive('call')
        ->once()
        ->with('stocks:fetch-prices', [
            '--days' => 90,
            '--ticker' => 'AAPL',
        ])
        ->andReturn(0);

    expect(app(StockPriceService::class)->backfillThreeMonthsIfMissing($stockPick))->toBeTrue();
});

test('an explicit ticker fetch does not require a position record', function () {
    Http::fake([
        '*query1.finance.yahoo.com*' => Http::response([
            'chart' => [
                'result' => [[
                    'timestamp' => [1704067200],
                    'indicators' => [
                        'quote' => [[
                            'open' => [187.15],
                            'high' => [189.25],
                            'low' => [186.10],
                            'close' => [188.31],
                            'volume' => [1234567],
                        ]],
                    ],
                ]],
            ],
        ], 200),
    ]);

    $exitCode = Artisan::call('stocks:fetch-prices', [
        '--days' => 90,
        '--ticker' => 'AAPL',
    ]);

    expect($exitCode)->toBe(0);
    expect(StockPrice::where('ticker', 'AAPL')->count())->toBe(1);
});

test('historical fetch includes active stock picks without position records', function () {
    $user = User::factory()->create();

    StockPick::create([
        'user_id' => $user->id,
        'ticker' => 'MSFT',
        'exchange' => 'NASDAQ',
        'display_name' => 'MSFT',
        'active' => true,
    ]);

    Http::fake([
        '*query1.finance.yahoo.com*' => Http::response([
            'chart' => [
                'result' => [[
                    'timestamp' => [1704067200],
                    'indicators' => [
                        'quote' => [[
                            'open' => [370.10],
                            'high' => [372.20],
                            'low' => [368.50],
                            'close' => [371.31],
                            'volume' => [987654],
                        ]],
                    ],
                ]],
            ],
        ], 200),
    ]);

    $exitCode = Artisan::call('stocks:fetch-prices', [
        '--days' => 90,
    ]);

    expect($exitCode)->toBe(0);
    expect(StockPrice::where('ticker', 'MSFT')->count())->toBe(1);
});
