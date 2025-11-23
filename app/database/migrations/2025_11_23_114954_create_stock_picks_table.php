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
        Schema::create('stock_picks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('ticker');
            $table->string('exchange'); // ASX, NZX, NASDAQ, NYSE
            $table->string('display_name')->nullable(); // For display purposes (e.g., CBA.AX)
            $table->boolean('active')->default(true);
            $table->timestamps();

            // Ensure a user can only have one active pick per ticker (partial unique index)
            // Note: We'll handle uniqueness in application logic instead
            
            // Index for faster queries
            $table->index(['user_id', 'active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_picks');
    }
};
