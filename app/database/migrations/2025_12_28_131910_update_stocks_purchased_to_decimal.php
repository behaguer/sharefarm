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
            // Change stocks_purchased from integer to decimal to support fractional crypto purchases
            $table->decimal('stocks_purchased', 20, 8)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_picks', function (Blueprint $table) {
            // Revert back to integer (will lose fractional data)
            $table->integer('stocks_purchased')->nullable()->change();
        });
    }
};
