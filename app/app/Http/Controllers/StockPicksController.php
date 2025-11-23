<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

class StockPicksController extends Controller
{
    public function index()
    {
        // Read tickers from the Python system
        $asxTickersPath = base_path('../ShareData/functions/_asx_tickers.txt');
        $nzxTickersPath = base_path('../ShareData/functions/_nzx_tickers.txt');
        $nasdaqTickersPath = base_path('../ShareData/functions/_nasdaq_tickers.txt');
        $nyseTickersPath = base_path('../ShareData/functions/_nyse_tickers.txt');
        
        $asxTickers = [];
        $nzxTickers = [];
        $nasdaqTickers = [];
        $nyseTickers = [];
        
        // Read ASX tickers if file exists
        if (file_exists($asxTickersPath)) {
            $asxTickers = array_map('trim', file($asxTickersPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
            // Format ASX tickers with exchange and create display format
            $asxTickers = collect($asxTickers)->map(function ($ticker) {
                return [
                    'symbol' => $ticker,
                    'display' => $ticker . '.AX',
                    'exchange' => 'ASX',
                    'name' => $ticker // Could be enhanced with company names later
                ];
            })->values()->toArray();
        }
        
        // Read NZX tickers if file exists
        if (file_exists($nzxTickersPath)) {
            $nzxTickersRaw = array_map('trim', file($nzxTickersPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
            $nzxTickers = collect($nzxTickersRaw)->map(function ($ticker) {
                // NZX tickers already have .NZ suffix, extract base symbol
                $baseSymbol = str_replace('.NZ', '', $ticker);
                return [
                    'symbol' => $baseSymbol,
                    'display' => $ticker,
                    'exchange' => 'NZX',
                    'name' => $baseSymbol
                ];
            })->values()->toArray();
        }
        
        // Read NASDAQ tickers if file exists
        if (file_exists($nasdaqTickersPath)) {
            $nasdaqTickersRaw = array_map('trim', file($nasdaqTickersPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
            $nasdaqTickers = collect($nasdaqTickersRaw)->map(function ($ticker) {
                // NASDAQ tickers don't need suffix for most major stocks
                return [
                    'symbol' => $ticker,
                    'display' => $ticker,
                    'exchange' => 'NASDAQ',
                    'name' => $ticker
                ];
            })->values()->toArray();
        }
        
        // Read NYSE tickers if file exists
        if (file_exists($nyseTickersPath)) {
            $nyseTickersRaw = array_map('trim', file($nyseTickersPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
            $nyseTickers = collect($nyseTickersRaw)->map(function ($ticker) {
                // NYSE tickers don't need suffix for most major stocks
                return [
                    'symbol' => $ticker,
                    'display' => $ticker,
                    'exchange' => 'NYSE',
                    'name' => $ticker
                ];
            })->values()->toArray();
        }
        
        // Get user's current picks (would come from database in real implementation)
        $currentPicks = []; // TODO: Load from user's saved picks
        
        return Inertia::render('StockPicks', [
            'asxTickers' => $asxTickers,
            'nzxTickers' => $nzxTickers,
            'nasdaqTickers' => $nasdaqTickers,
            'nyseTickers' => $nyseTickers,
            'currentPicks' => $currentPicks,
        ]);
    }
    
    public function store(Request $request)
    {
        $validated = $request->validate([
            'picks' => 'required|array|max:5',
            'picks.*.symbol' => 'required|string',
            'picks.*.exchange' => 'required|string|in:ASX,NZX,NASDAQ,NYSE',
            'picks.*.display' => 'required|string',
        ]);
        
        // TODO: Save picks to database
        // For now, just return success
        
        return redirect()->back()->with('success', 'Stock picks saved successfully!');
    }
}