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
        Schema::table('stock_picks', function (Blueprint $table) {
            $table->integer('stocks_purchased')->nullable()->after('price_updated_at');
            $table->timestamp('purchase_date')->nullable()->after('stocks_purchased');
            $table->boolean('buy_order_complete')->default(false)->after('purchase_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_picks', function (Blueprint $table) {
            $table->dropColumn(['stocks_purchased', 'purchase_date', 'buy_order_complete']);
        });
    }
};
