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
        Schema::table('buy_orders', function (Blueprint $table) {
            // Remove unnecessary percentage and allocated_amount_usd columns
            $table->dropColumn(['percentage', 'allocated_amount_usd']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('buy_orders', function (Blueprint $table) {
            // Add back the columns if needed to rollback
            $table->decimal('percentage', 5, 2)->nullable();
            $table->decimal('allocated_amount_usd', 12, 4)->nullable();
        });
    }
};
