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
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->string('currency', 3); // Currency code (e.g., 'AUD', 'NZD', 'EUR')
            $table->date('date'); // Date of the exchange rate
            $table->decimal('rate', 10, 6); // Exchange rate to USD (1 currency = X USD)
            $table->decimal('inverse_rate', 10, 6)->nullable(); // Inverse rate (1 USD = X currency) for convenience
            $table->string('source', 50)->default('api'); // Source of the rate (e.g., 'api', 'manual', 'fallback')
            $table->json('metadata')->nullable(); // Additional data like bid/ask rates, etc.
            $table->timestamps();
            
            // Indexes for performance
            $table->unique(['currency', 'date']); // One rate per currency per day
            $table->index(['currency', 'date']); // For finding latest rates
            $table->index('date'); // For date-based queries
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
