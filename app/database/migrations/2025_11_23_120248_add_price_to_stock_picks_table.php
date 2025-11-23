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
            $table->decimal('price', 10, 4)->nullable()->after('display_name');
            $table->string('currency', 3)->default('USD')->after('price');
            $table->timestamp('price_updated_at')->nullable()->after('currency');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_picks', function (Blueprint $table) {
            $table->dropColumn(['price', 'currency', 'price_updated_at']);
        });
    }
};
