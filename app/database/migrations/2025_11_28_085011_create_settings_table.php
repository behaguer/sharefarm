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
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('area')->index(); // e.g., 'portfolio'
            $table->string('name')->index(); // e.g., 'starting_funds'
            $table->text('value'); // stored as JSON for complex values
            $table->text('description')->nullable();
            $table->timestamps();
            
            $table->unique(['area', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
