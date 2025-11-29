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
        Schema::create('buy_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('ticker', 20);
            $table->string('name')->nullable();
            $table->integer('shares');
            $table->decimal('price_per_share', 10, 4);
            $table->string('price_currency', 3)->default('USD');
            $table->decimal('total_cost_local', 12, 4); // Cost in stock's currency
            $table->decimal('total_cost_usd', 12, 4);   // Cost converted to USD
            $table->decimal('percentage', 5, 2);        // Allocation percentage
            $table->decimal('allocated_amount_usd', 12, 4); // Originally allocated USD amount
            $table->decimal('exchange_rate', 10, 6)->nullable(); // Exchange rate used
            $table->string('exchange_rate_text')->nullable();   // Human readable rate
            $table->timestamp('order_date');
            $table->enum('status', ['pending', 'confirmed', 'cancelled'])->default('pending');
            $table->json('order_data')->nullable(); // Store full order JSON for reference
            $table->timestamps();
            
            // Indexes for performance
            $table->index(['user_id', 'order_date']);
            $table->index(['ticker', 'status']);
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('buy_orders');
    }
};
