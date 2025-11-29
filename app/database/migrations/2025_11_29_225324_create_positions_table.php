<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('ticker', 20);
            $table->string('name')->nullable();
            $table->integer('quantity'); // Current shares owned (can be negative for short positions)
            $table->decimal('average_cost_per_share', 10, 4)->nullable(); // Average cost basis per share
            $table->string('cost_currency', 3)->default('USD');
            $table->decimal('total_cost_basis', 12, 4)->default(0); // Total cost basis in cost_currency
            $table->decimal('total_cost_basis_usd', 12, 4)->default(0); // Total cost basis in USD
            $table->decimal('unrealized_pnl', 12, 4)->default(0); // Unrealized P&L in USD
            $table->decimal('unrealized_pnl_percentage', 8, 4)->default(0); // Unrealized P&L percentage
            $table->timestamp('first_trade_date')->nullable(); // Date of first trade for this position
            $table->timestamp('last_trade_date')->nullable(); // Date of most recent trade
            $table->timestamp('last_price_update')->nullable(); // When position values were last updated
            $table->json('metadata')->nullable(); // Store additional position data
            $table->timestamps();

            // Ensure unique positions per user/ticker
            $table->unique(['user_id', 'ticker']);
            
            // Indexes for performance
            $table->index(['user_id', 'quantity']); // For finding active positions
            $table->index(['ticker', 'quantity']); // For finding all holders of a ticker
            $table->index('last_trade_date'); // For sorting by activity
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('positions');
    }
};
