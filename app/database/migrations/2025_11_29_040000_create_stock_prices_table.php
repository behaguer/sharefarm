<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_prices', function (Blueprint $table) {
            $table->id();
            $table->string('ticker', 20);
            $table->date('date');
            $table->decimal('open_price', 10, 4)->nullable();
            $table->decimal('high_price', 10, 4)->nullable();
            $table->decimal('low_price', 10, 4)->nullable();
            $table->decimal('close_price', 10, 4)->nullable();
            $table->bigInteger('volume')->nullable();
            $table->decimal('dividends', 10, 4)->nullable();
            $table->decimal('stock_splits', 10, 4)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['ticker', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_prices');
    }
};
