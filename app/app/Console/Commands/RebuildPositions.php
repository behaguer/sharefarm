<?php

namespace App\Console\Commands;

use App\Models\Position;
use App\Models\Trade;
use App\Models\User;
use Illuminate\Console\Command;

class RebuildPositions extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'positions:rebuild {--user-id=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Rebuild positions table from existing trades';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Rebuilding positions from trades...');

        // Clear existing positions
        if ($this->option('user-id')) {
            Position::where('user_id', $this->option('user-id'))->delete();
            $trades = Trade::where('user_id', $this->option('user-id'))
                ->orderBy('order_date')
                ->orderBy('created_at')
                ->get();
        } else {
            Position::truncate();
            $trades = Trade::orderBy('order_date')
                ->orderBy('created_at')
                ->get();
        }

        $this->info("Processing {$trades->count()} trades...");
        
        $bar = $this->output->createProgressBar($trades->count());
        $bar->start();

        foreach ($trades as $trade) {
            // Find or create position
            $position = Position::firstOrCreate(
                [
                    'user_id' => $trade->user_id,
                    'ticker' => $trade->ticker,
                ],
                [
                    'name' => $trade->name,
                    'quantity' => 0,
                    'average_cost_per_share' => 0,
                    'cost_currency' => $trade->price_currency,
                    'total_cost_basis' => 0,
                    'total_cost_basis_usd' => 0,
                    'first_trade_date' => $trade->order_date,
                ]
            );

            // Update position based on trade
            if ($trade->side === 'buy') {
                $this->addToPosition($position, $trade);
            } else {
                $this->removeFromPosition($position, $trade);
            }

            $bar->advance();
        }

        $bar->finish();
        
        $positionsCount = Position::count();
        $activePositionsCount = Position::where('quantity', '>', 0)->count();
        
        $this->newLine();
        $this->info("Positions rebuild complete!");
        $this->info("Total positions: {$positionsCount}");
        $this->info("Active positions: {$activePositionsCount}");
        
        return Command::SUCCESS;
    }

    private function addToPosition(Position $position, Trade $trade)
    {
        $newCostBasis = $trade->shares * $trade->price_per_share;
        $totalShares = $position->quantity + $trade->shares;
        
        if ($position->quantity == 0) {
            // New position
            $position->quantity = $trade->shares;
            $position->average_cost_per_share = $trade->price_per_share;
            $position->cost_currency = $trade->price_currency;
            $position->total_cost_basis = $newCostBasis;
            $position->total_cost_basis_usd = $trade->total_cost_usd;
            $position->first_trade_date = $trade->order_date;
        } else {
            // Add to existing position - calculate new average cost
            $totalCostBasis = $position->total_cost_basis + $newCostBasis;
            $totalCostBasisUsd = $position->total_cost_basis_usd + $trade->total_cost_usd;
            $position->quantity = $totalShares;
            $position->average_cost_per_share = $totalCostBasis / $totalShares;
            $position->total_cost_basis = $totalCostBasis;
            $position->total_cost_basis_usd = $totalCostBasisUsd;
        }
        
        $position->last_trade_date = $trade->order_date;
        $position->save();
    }

    private function removeFromPosition(Position $position, Trade $trade)
    {
        $position->quantity -= $trade->shares;
        
        if ($position->quantity <= 0) {
            // Position closed or short
            $position->quantity = max(0, $position->quantity); // Don't go negative for now
            if ($position->quantity == 0) {
                $position->average_cost_per_share = null;
                $position->total_cost_basis = 0;
                $position->total_cost_basis_usd = 0;
            }
        } else {
            // Partial sale - cost basis per share remains the same
            $position->total_cost_basis = $position->quantity * $position->average_cost_per_share;
            // Proportionally reduce USD cost basis
            $position->total_cost_basis_usd = ($position->total_cost_basis_usd / ($position->quantity + $trade->shares)) * $position->quantity;
        }
        
        $position->last_trade_date = $trade->order_date;
        $position->save();
    }
}
