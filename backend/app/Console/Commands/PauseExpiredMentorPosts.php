<?php

namespace App\Console\Commands;

use App\Services\Mentor\MentorPostService;
use Illuminate\Console\Command;

class PauseExpiredMentorPosts extends Command
{
    protected $signature = 'mentor-posts:pause-expired';

    protected $description = 'Pause published mentor posts with no usable availability.';

    public function handle(MentorPostService $service): int
    {
        $pausedCount = $service->pauseExpiredPublishedPosts();
        $this->info("Paused {$pausedCount} mentor posts with expired availability.");

        return self::SUCCESS;
    }
}
