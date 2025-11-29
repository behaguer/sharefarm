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
        // Rename buy_orders table to trades
        Schema::rename('buy_orders', 'trades');
        
        // Add side field to support buy/sell transactions
        Schema::table('trades', function (Blueprint $table) {
            $table->enum('side', ['buy', 'sell'])->default('buy')->after('ticker');
            
            // Update indexes to include the new side field for better performance
            $table->index(['user_id', 'side', 'order_date']);
            $table->index(['ticker', 'side', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Remove the added indexes first
        Schema::table('trades', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'side', 'order_date']);
            $table->dropIndex(['ticker', 'side', 'status']);
            $table->dropColumn('side');
        });
        
        // Rename back to buy_orders
        Schema::rename('trades', 'buy_orders');
    }
};
