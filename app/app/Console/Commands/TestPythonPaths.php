<?php

namespace App\Console\Commands;

use App\Services\StockPriceService;
use Illuminate\Console\Command;

class TestPythonPaths extends Command
{
    protected $signature = 'test:python-paths';
    protected $description = 'Test available Python paths for debugging';

    public function handle()
    {
        $this->info('Testing Python command detection...');
        
        // Get Python commands using reflection to access private method
        $service = new StockPriceService();
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('getPythonCommands');
        $method->setAccessible(true);
        $commands = $method->invoke($service);
        
        $this->info('Detected Python commands:');
        foreach ($commands as $index => $command) {
            $this->line("  {$index}: {$command}");
            
            // Test if file exists for full paths
            if (str_contains($command, '\\') && file_exists($command)) {
                $this->info("    ✅ File exists");
            } elseif (!str_contains($command, '\\')) {
                $this->info("    ⏳ Command name (will test via PATH)");
            } else {
                $this->warn("    ❌ File not found");
            }
        }
        
        $this->info('Environment variables:');
        $this->line('  USERNAME: ' . (getenv('USERNAME') ?: 'not set'));
        $this->line('  USER: ' . (getenv('USER') ?: 'not set'));
        $this->line('  OS: ' . PHP_OS_FAMILY);
        
        return 0;
    }
}