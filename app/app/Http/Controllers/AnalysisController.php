<?php

namespace App\Http\Controllers;

use App\Models\Position;
use App\Models\StockPrice;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Carbon\Carbon;

class AnalysisController extends Controller
{
    public function index(Request $request)
    {
        $period = $request->get('period', '1m');
        
        // Get all positions for current user
        $positions = Position::where('user_id', auth()->id())
            ->where('quantity', '>', 0)
            ->get(['ticker', 'name', 'quantity']);
        
        // Get analysis data for each position
        $analysisData = [];
        
        foreach ($positions as $position) {
            $stockData = $this->getStockAnalysis($position->ticker, $period);
            if ($stockData) {
                $analysisData[] = [
                    'ticker' => $position->ticker,
                    'name' => $position->name,
                    'quantity' => $position->quantity,
                    'boxPlotData' => $stockData
                ];
            }
        }
        
        return Inertia::render('Analysis', [
            'positions' => $analysisData,
            'selectedPeriod' => $period,
            'availablePeriods' => [
                '7d' => '7 Days',
                '14d' => '14 Days',
                '1m' => '1 Month',
                '3m' => '3 Months',
                '6m' => '6 Months'
            ]
        ]);
    }
    
    private function getStockAnalysis($ticker, $period)
    {
        $startDate = $this->getStartDate($period);
        
        $prices = StockPrice::where('ticker', $ticker)
            ->where('date', '>=', $startDate)
            ->whereNotNull('close_price')
            ->orderBy('date')
            ->get(['date', 'open_price', 'high_price', 'low_price', 'close_price', 'volume']);
        
        if ($prices->isEmpty()) {
            return null;
        }
        
        // Prepare data for box plot
        $priceData = $prices->pluck('close_price')->toArray();
        $highPrices = $prices->pluck('high_price')->toArray();
        $lowPrices = $prices->pluck('low_price')->toArray();
        $openPrices = $prices->pluck('open_price')->toArray();
        $dates = $prices->pluck('date')->map(fn($date) => $date->format('Y-m-d'))->toArray();
        
        // Calculate statistics for box plot
        $sortedPrices = collect($priceData)->sort()->values()->toArray();
        $count = count($sortedPrices);
        
        if ($count === 0) {
            return null;
        }
        
        $min = min($sortedPrices);
        $max = max($sortedPrices);
        $q1 = $this->percentile($sortedPrices, 25);
        $median = $this->percentile($sortedPrices, 50);
        $q3 = $this->percentile($sortedPrices, 75);
        
        // Calculate outliers (values beyond 1.5 * IQR)
        $iqr = $q3 - $q1;
        $lowerFence = $q1 - (1.5 * $iqr);
        $upperFence = $q3 + (1.5 * $iqr);
        
        $outliers = collect($priceData)->filter(function($price) use ($lowerFence, $upperFence) {
            return $price < $lowerFence || $price > $upperFence;
        })->values()->toArray();
        
        return [
            'boxPlot' => [$min, $q1, $median, $q3, $max],
            'outliers' => $outliers,
            'priceHistory' => array_map(function($index) use ($dates, $openPrices, $highPrices, $lowPrices, $priceData) {
                return [
                    'date' => $dates[$index],
                    'open' => $openPrices[$index] ?? 0,
                    'high' => $highPrices[$index] ?? 0,
                    'low' => $lowPrices[$index] ?? 0,
                    'close' => $priceData[$index] ?? 0,
                ];
            }, array_keys($dates)),
            'stats' => [
                'min' => round($min, 2),
                'max' => round($max, 2),
                'mean' => round(array_sum($priceData) / count($priceData), 2),
                'median' => round($median, 2),
                'volatility' => round($this->calculateVolatility($priceData), 2),
                'dataPoints' => $count,
                'period' => $period
            ]
        ];
    }
    
    private function getStartDate($period)
    {
        return match($period) {
            '7d' => Carbon::now()->subDays(7),
            '14d' => Carbon::now()->subDays(14),
            '1m' => Carbon::now()->subMonth(),
            '3m' => Carbon::now()->subMonths(3),
            '6m' => Carbon::now()->subMonths(6),
            default => Carbon::now()->subMonth(),
        };
    }
    
    private function percentile($array, $percentile)
    {
        $count = count($array);
        $index = ($percentile / 100) * ($count - 1);
        
        if (floor($index) == $index) {
            return $array[$index];
        } else {
            $lower = $array[floor($index)];
            $upper = $array[ceil($index)];
            return $lower + (($upper - $lower) * ($index - floor($index)));
        }
    }
    
    private function calculateVolatility($prices)
    {
        if (count($prices) < 2) return 0;
        
        $returns = [];
        for ($i = 1; $i < count($prices); $i++) {
            if ($prices[$i-1] > 0) {
                $returns[] = ($prices[$i] - $prices[$i-1]) / $prices[$i-1];
            }
        }
        
        if (empty($returns)) return 0;
        
        $mean = array_sum($returns) / count($returns);
        $variance = array_sum(array_map(function($return) use ($mean) {
            return pow($return - $mean, 2);
        }, $returns)) / count($returns);
        
        return sqrt($variance) * sqrt(252) * 100; // Annualized volatility as percentage
    }
}