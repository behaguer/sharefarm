<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    /**
     * Run the database seeder.
     */
    public function run(): void
    {
        // Portfolio settings
        Setting::setValue(
            'portfolio', 
            'starting_funds', 
            50000, 
            'Initial portfolio value for distribution calculations'
        );

        Setting::setValue(
            'portfolio', 
            'default_allocation', 
            [
                'stock_1' => 20,
                'stock_2' => 20, 
                'stock_3' => 20,
                'stock_4' => 20,
                'stock_5' => 20
            ],
            'Default percentage allocation for 5 stock portfolio'
        );

        Setting::setValue(
            'portfolio',
            'currency',
            'USD',
            'Default currency for portfolio calculations'
        );

        Setting::setValue(
            'portfolio',
            'auto_rebalance',
            false,
            'Automatically rebalance portfolio on price updates'
        );
    }
}
