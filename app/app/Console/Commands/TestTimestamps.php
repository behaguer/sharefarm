<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;

class TestTimestamps extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'test:timestamps';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Test timestamp formatting for stock picks';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Testing timestamp formatting...');

        // Test different timestamps
        $timestamps = [
            'Just now' => Carbon::now(),
            '30 minutes ago' => Carbon::now()->subMinutes(30),
            '2 hours ago' => Carbon::now()->subHours(2),
            'Yesterday' => Carbon::now()->subDay(),
            '2 days ago' => Carbon::now()->subDays(2),
            '1 week ago' => Carbon::now()->subWeeks(1),
        ];

        foreach ($timestamps as $label => $carbon) {
            // Apply the same logic as in the controller
            $formattedTime = null;
            if ($carbon->isToday()) {
                if ($carbon->diffInMinutes() < 60) {
                    $formattedTime = $carbon->diffForHumans();
                } else {
                    $formattedTime = 'Today at ' . $carbon->format('g:i A');
                }
            } elseif ($carbon->diffInDays() <= 7) {
                $formattedTime = $carbon->diffForHumans();
            } else {
                $formattedTime = $carbon->format('M j, Y');
            }

            $this->line("$label → $formattedTime");
        }

        return 0;
    }
}
