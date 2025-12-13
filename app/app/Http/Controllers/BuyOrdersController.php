<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class BuyOrdersController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        
        // Get buy orders for the current user
        $buyOrders = DB::table('trades')
            ->leftJoin('stock_picks', function($join) use ($user) {
                $join->on('trades.ticker', '=', 'stock_picks.ticker')
                     ->where('stock_picks.user_id', '=', $user->id);
            })
            ->where('trades.user_id', $user->id)
            ->where('trades.side', 'buy')
            ->select([
                'trades.*',
                'trades.ticker',
                'trades.name as stock_name',
                'stock_picks.display_name as display_name',
                'stock_picks.exchange'
            ])
            ->orderBy('trades.created_at', 'desc')
            ->get()
            ->map(function($order) {
                // Use stock_name from trades, then display_name from stock_picks, then ticker as fallback
                $order->name = $order->stock_name ?: $order->display_name ?: $order->ticker;
                return $order;
            });
        
        // Calculate totals
        $totalOrders = $buyOrders->count();
        $totalShares = $buyOrders->sum('shares');
        $totalValue = $buyOrders->sum('total_cost_usd');
        
        return Inertia::render('BuyOrders', [
            'buyOrders' => $buyOrders,
            'summary' => [
                'total_orders' => $totalOrders,
                'total_shares' => $totalShares,
                'total_value' => $totalValue
            ]
        ]);
    }
}