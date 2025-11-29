<?php

namespace App\Http\Controllers;

use App\Models\StockPick;
use Illuminate\Http\Request;

class DebugController extends Controller
{
    public function checkPrices()
    {
        $stockPicks = StockPick::with('latestPrice')->get();
        
        $data = [];
        foreach ($stockPicks as $pick) {
            $data[] = [
                'ticker' => $pick->ticker,
                'pick_price' => $pick->price,
                'pick_currency' => $pick->currency,
                'latest_price' => $pick->latestPrice?->price,
                'latest_currency' => $pick->latestPrice?->currency,
                'has_latest_price' => $pick->latestPrice !== null,
            ];
        }
        
        return response()->json($data, 200, [], JSON_PRETTY_PRINT);
    }
}