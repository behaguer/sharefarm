<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Stock Price API Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for various stock price data providers
    |
    */

    'cache_duration' => 60, // Cache duration in seconds
    
    'batch_size' => 5, // Number of tickers to process in each batch
    
    'api_delay' => 200000, // Microseconds delay between API batches (0.2 seconds)
    
    'providers' => [
        'yahoo_finance' => [
            'enabled' => true,
            'priority' => 1,
            'base_url' => 'https://query1.finance.yahoo.com',
            'timeout' => 10,
        ],
        
        'financial_modeling_prep' => [
            'enabled' => true,
            'priority' => 2,
            'api_key' => env('FMP_API_KEY', 'demo'),
            'base_url' => 'https://financialmodelingprep.com/api/v3',
            'timeout' => 10,
        ],
        
        'alpha_vantage' => [
            'enabled' => true,
            'priority' => 3,
            'api_key' => env('ALPHA_VANTAGE_API_KEY', 'demo'),
            'base_url' => 'https://www.alphavantage.co',
            'timeout' => 10,
        ],
    ],
    
    'currency_mapping' => [
        '.AX' => 'AUD', // Australian Securities Exchange
        '.NZ' => 'NZD', // New Zealand Exchange
        '.L' => 'GBP',  // London Stock Exchange
        '.TO' => 'CAD', // Toronto Stock Exchange
        '.T' => 'JPY',  // Tokyo Stock Exchange
        // Default to USD for US markets and others
    ],
];