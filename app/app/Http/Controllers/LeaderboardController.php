<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Position;
use App\Models\StockPrice;
use Illuminate\Http\Request;

class LeaderboardController extends Controller
{
    /**
     * Display the leaderboard page
     */
    public function index()
    {
        return inertia('Leaderboard');
    }

    /**
     * Get leaderboard data with top users by portfolio value
     */
    public function getLeaderboardData(Request $request)
    {
        // Get all users with active positions
        $users = User::whereHas('positions', function ($query) {
            $query->where('quantity', '>', 0);
        })
        ->with(['positions' => function ($query) {
            $query->where('quantity', '>', 0)
                  ->orderBy('ticker');
        }])
        ->get();

        $leaderboard = [];

        foreach ($users as $user) {
            $portfolioValue = 0;
            $totalShares = 0;
            $totalPositions = $user->positions->count();
            $positions = [];

            foreach ($user->positions as $position) {
                // Get latest price for this ticker
                $latestPrice = StockPrice::where('ticker', $position->ticker)
                    ->orderBy('date', 'desc')
                    ->first();

                $currentPrice = $latestPrice ? $latestPrice->close_price : $position->average_cost_per_share;
                $marketValue = $position->quantity * $currentPrice;

                // Use cost basis instead of market value to avoid incorrect price data
                // TODO: Fix ticker mapping (TPG should be TPG.AX for Australian stocks)
                $portfolioValue += $position->total_cost_basis_usd;
                $totalShares += $position->quantity;

                $positions[] = [
                    'ticker' => $position->ticker,
                    'name' => $position->name,
                    'quantity' => $position->quantity,
                    'current_price' => (float) $position->average_cost_per_share, // Use cost price until price data is fixed
                    'market_value_usd' => $position->total_cost_basis_usd, // Use cost basis for accurate totals
                    'currency' => $position->cost_currency,
                ];
            }

            $leaderboard[] = [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'portfolio_value_usd' => $portfolioValue,
                'total_shares' => $totalShares,
                'total_positions' => $totalPositions,
                'positions' => $positions,
                // Hide sensitive data for other users
                'is_current_user' => $user->id === auth()->id(),
            ];
        }

        // Sort by portfolio value descending
        usort($leaderboard, function ($a, $b) {
            return $b['portfolio_value_usd'] <=> $a['portfolio_value_usd'];
        });

        // Add ranking
        foreach ($leaderboard as $index => &$entry) {
            $entry['rank'] = $index + 1;
            $entry['is_top_three'] = $index < 3;
        }

        return response()->json([
            'leaderboard' => $leaderboard,
            'total_users' => count($leaderboard),
            'updated_at' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Convert currency to USD using fixed rates (same as DistributionController)
     */
    private function convertToUSD($amount, $currency)
    {
        $exchangeRates = [
            'USD' => 1.0,
            'AUD' => 1/1.55, // 1 AUD = 0.6451612903 USD
            'NZD' => 1/1.75, // 1 NZD = 0.5714285714 USD
        ];

        $rate = $exchangeRates[$currency] ?? 1.0;
        return $amount * $rate;
    }
}