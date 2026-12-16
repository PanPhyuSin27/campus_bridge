<?php

namespace App\Console\Commands;

use App\Services\Mentor\MentorPostExpirationService;
use Illuminate\Console\Command;

class PauseExpiredMentorPosts extends Command
{
    protected $signature = 'mentor-posts:pause-expired';

    protected $description = 'Pause expired mentor posts and resolve requests whose availability or scheduling grace period has ended.';

    public function handle(MentorPostExpirationService $service): int
    {
        $pausedCount = $service->processExpiredPosts();
        $this->info("Paused {$pausedCount} mentor posts with expired availability.");

        return self::SUCCESS;
    }
}
