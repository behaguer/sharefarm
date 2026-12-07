<?php

namespace App\Http\Controllers;

use App\Models\Position;
use App\Models\StockPick;
use App\Models\StockPrice;
use App\Models\Trade;
use App\Models\ExchangeRate;
use App\Models\Setting;
use App\Services\StockPriceService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Show the dashboard page and update positions
     */
    public function index(Request $request)
    {
        // Update positions when dashboard is accessed
        $this->updatePositions();
        
        return \Inertia\Inertia::render('Dashboard');
    }

    /**
     * Get dashboard data with positions and current prices
     */
    public function getDashboardData(Request $request)
    {
        $user = auth()->user();

        // Ensure recently completed purchases have three months of history before
        // dashboard performance and charts are calculated.
        $positions = Position::where('user_id', $user->id)
            ->where('quantity', '>', 0)
            ->get();

        $priceService = app(StockPriceService::class);
        foreach ($positions as $position) {
            $stockPick = StockPick::where('user_id', $user->id)
                ->where('ticker', $position->ticker)
                ->first();
            $exchange = $stockPick?->exchange;
            $priceService->backfillThreeMonthsIfMissing($position->ticker, $exchange);
        }
        
        // Update positions with current prices first
        $this->updatePositions();
        
        // Get active positions with latest price data and update them
        $positions = Position::where('user_id', $user->id)
            ->where('quantity', '>', 0)
            ->orderBy('last_trade_date', 'desc')
            ->get()
            ->map(function ($position) {
                // Get latest price for this ticker
                $latestPrice = StockPrice::where('ticker', $position->ticker)
                    ->orderBy('date', 'desc')
                    ->first();
                
                // Calculate current market value and unrealized P&L
                $currentPrice = $latestPrice ? $latestPrice->close_price : $position->average_cost_per_share;
                $marketValue = $position->quantity * $currentPrice;
                $unrealizedPnl = $marketValue - $position->total_cost_basis;
                $unrealizedPnlPercentage = $position->total_cost_basis > 0 
                    ? ($unrealizedPnl / $position->total_cost_basis) * 100 
                    : 0;

                return [
                    'id' => $position->id,
                    'ticker' => $position->ticker,
                    'name' => $position->name,
                    'quantity' => $position->quantity,
                    'average_cost_per_share' => (float) $position->average_cost_per_share,
                    'current_price' => (float) $currentPrice,
                    'cost_currency' => $position->cost_currency,
                    'total_cost_basis' => (float) $position->total_cost_basis,
                    'total_cost_basis_usd' => (float) $position->total_cost_basis_usd,
                    'market_value' => (float) $marketValue,
                    'unrealized_pnl' => (float) $unrealizedPnl,
                    'unrealized_pnl_percentage' => (float) $unrealizedPnlPercentage,
                    'first_trade_date' => $position->first_trade_date?->format('Y-m-d H:i:s'),
                    'last_trade_date' => $position->last_trade_date?->format('Y-m-d H:i:s'),
                    'last_price_update' => $position->last_price_update?->format('Y-m-d H:i:s'),
                    'price_updated_at' => $latestPrice?->created_at?->format('Y-m-d H:i:s'),
                    
                    // Legacy fields for compatibility with existing Dashboard component
                    'currency' => $position->cost_currency,
                    'stocks_purchased' => $position->quantity,
                    'purchase_date' => $position->last_trade_date?->format('Y-m-d H:i:s'),
                    'buy_order_complete' => true, // All positions are from completed trades
                    
                    // Calculate performance data from historical prices
                    'performance' => $this->calculatePerformance($position->ticker, $currentPrice)
                ];
            });

        // Calculate portfolio totals
        $totalCostBasisUsd = $positions->sum('total_cost_basis_usd');
        $totalMarketValue = $this->convertPositionsToUSD($positions);
        $totalUnrealizedPnl = $totalMarketValue - $totalCostBasisUsd;
        $totalUnrealizedPnlPercentage = $totalCostBasisUsd > 0 
            ? ($totalUnrealizedPnl / $totalCostBasisUsd) * 100 
            : 0;

        // Calculate remaining cash from actual trade history
        $startingFunds = Setting::getValue('portfolio', 'starting_funds', 50000);
        
        // Calculate actual cash flows from trades (buys subtract cash, sells add cash)
        $totalCashSpent = Trade::where('user_id', $user->id)
            ->where('side', 'buy')
            ->sum('total_cost_usd');
            
        $totalCashReceived = Trade::where('user_id', $user->id)
            ->where('side', 'sell')
            ->sum('total_cost_usd');
            
        $remainingCash = $startingFunds - $totalCashSpent + $totalCashReceived;

        return response()->json([
            'positions' => $positions->values(),
            'summary' => [
                'total_positions' => $positions->count(),
                'total_cost_basis_usd' => $totalCostBasisUsd,
                'total_market_value_usd' => $totalMarketValue,
                'total_unrealized_pnl' => $totalUnrealizedPnl,
                'total_unrealized_pnl_percentage' => $totalUnrealizedPnlPercentage,
                'starting_funds' => $startingFunds,
                'remaining_cash' => $remainingCash,
            ]
        ]);
    }

    /**
     * Convert positions market values to USD using database exchange rates
     */
    private function convertPositionsToUSD($positions)
    {
        return $positions->sum(function ($position) {
            $rate = ExchangeRate::getLatestRate($position['cost_currency']);
            return $position['market_value'] * $rate;
        });
    }

    /**
     * Calculate performance data for a ticker over different time periods
     */
    private function calculatePerformance($ticker, $currentPrice)
    {
        $periods = [
            '7_days' => 7,
            '14_days' => 14,
            '1_month' => 30,
            '3_months' => 90,
        ];

        $performance = [];

        foreach ($periods as $periodKey => $days) {
            // Get historical price for this period
            $historicalPrice = StockPrice::where('ticker', $ticker)
                ->where('date', '<=', now()->subDays($days))
                ->orderBy('date', 'desc')
                ->first();

            if ($historicalPrice && $historicalPrice->close_price > 0) {
                $oldPrice = (float) $historicalPrice->close_price;
                $priceChange = $currentPrice - $oldPrice;
                $percentageChange = ($priceChange / $oldPrice) * 100;

                $performance[$periodKey] = [
                    'price' => $oldPrice, // Show the historical price, not current
                    'current_price' => $currentPrice,
                    'historical_price' => $oldPrice,
                    'change' => $priceChange,
                    'percentage' => round($percentageChange, 2),
                ];
            } else {
                $performance[$periodKey] = [
                    'price' => $currentPrice, // Show current price when no historical data
                    'current_price' => $currentPrice,
                    'historical_price' => null,
                    'change' => 0,
                    'percentage' => 0,
                ];
            }
        }

        return $performance;
    }

    /**
     * Get chart data for a specific stock ticker
     */
    public function getStockChartData(Request $request, $ticker)
    {
        $days = $request->get('days', 7);
        
        // Get stock price data for the last X days
        $chartData = StockPrice::where('ticker', $ticker)
            ->where('date', '>=', now()->subDays($days))
            ->orderBy('date', 'asc')
            ->select('date', 'open_price', 'close_price', 'high_price', 'low_price', 'volume')
            ->get()
            ->map(function ($price) {
                return [
                    'date' => $price->date->format('M j'),
                    'open_price' => $price->open_price,
                    'close_price' => $price->close_price,
                    'high_price' => $price->high_price,
                    'low_price' => $price->low_price,
                    'volume' => $price->volume,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $chartData,
            'ticker' => $ticker,
            'days' => $days
        ]);
    }

    /**
     * Clear all portfolio data (positions and trades) for the authenticated user
     */
    public function clearPortfolioData(Request $request)
    {
        $user = auth()->user();
        
        try {
            // Delete all positions for this user
            $deletedPositions = Position::where('user_id', $user->id)->delete();
            
            // Delete all trades for this user
            $deletedTrades = Trade::where('user_id', $user->id)->delete();
            
            \Log::info('Portfolio data cleared for user', [
                'user_id' => $user->id,
                'positions_deleted' => $deletedPositions,
                'trades_deleted' => $deletedTrades
            ]);
            
            return response()->json([
                'success' => true,
                'message' => "Portfolio cleared successfully! Deleted {$deletedPositions} positions and {$deletedTrades} trades.",
                'positions_deleted' => $deletedPositions,
                'trades_deleted' => $deletedTrades
            ]);
            
        } catch (\Exception $e) {
            \Log::error('Error clearing portfolio data', [
                'user_id' => $user->id,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to clear portfolio data',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update all user positions with current stock prices and P&L calculations
     */
    private function updatePositions()
    {
        $user = auth()->user();
        
        // Get all active positions for this user
        $positions = Position::where('user_id', $user->id)
            ->where('quantity', '>', 0)
            ->get();
        
        foreach ($positions as $position) {
            // Get latest price for this ticker
            $latestPrice = StockPrice::where('ticker', $position->ticker)
                ->orderBy('date', 'desc')
                ->first();
            
            if ($latestPrice) {
                // Calculate current market value and unrealized P&L
                $currentPrice = (float) $latestPrice->close_price;
                $marketValue = $position->quantity * $currentPrice;
                $unrealizedPnl = $marketValue - $position->total_cost_basis;
                $unrealizedPnlPercentage = $position->total_cost_basis > 0 
                    ? ($unrealizedPnl / $position->total_cost_basis) * 100 
                    : 0;

                // Update the position with current values
                $position->update([
                    'unrealized_pnl' => $unrealizedPnl,
                    'unrealized_pnl_percentage' => $unrealizedPnlPercentage,
                    'last_price_update' => now(),
                ]);
            }
        }
    }
}
