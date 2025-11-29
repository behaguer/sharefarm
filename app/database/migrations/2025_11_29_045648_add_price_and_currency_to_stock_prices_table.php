<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('stock_prices', function (Blueprint $table) {
            $table->decimal('price', 10, 4)->nullable()->after('close_price');
            $table->string('currency', 3)->default('USD')->after('price');
            $table->timestamp('updated_at')->nullable()->after('created_at');
        });
        
        // Populate the new price field with close_price data
        DB::statement('UPDATE stock_prices SET price = close_price WHERE close_price IS NOT NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_prices', function (Blueprint $table) {
            $table->dropColumn(['price', 'currency', 'updated_at']);
        });
    }
};
