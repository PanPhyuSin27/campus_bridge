<?php

namespace App\Console\Commands;

use App\Services\Mentor\MentorPostExpirationService;
use Illuminate\Console\Command;

class PauseExpiredMentorPosts extends Command
{
    protected $signature = 'mentor-posts:pause-expired';

    protected $description = 'Archive expired mentor posts and reject unresolved learner requests and session proposals.';

    public function handle(MentorPostExpirationService $service): int
    {
        $archivedCount = $service->processExpiredPosts();
        $this->info("Archived {$archivedCount} mentor posts with expired availability.");

        return self::SUCCESS;
    }
}
