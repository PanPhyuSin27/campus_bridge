<?php

namespace App\Console\Commands;

use App\Services\PeerLearning\MentoringBookingService;
use Illuminate\Console\Command;

/**
 * Completes confirmed mentoring bookings whose scheduled session has ended.
 *
 * This is elapsed-time bookkeeping, not attendance verification: a session that
 * was scheduled and confirmed is considered complete once
 * scheduled_at + duration_minutes has passed in UTC.
 */
class CompleteElapsedMentoringBookings extends Command
{
    protected $signature = 'mentoring-bookings:complete-elapsed
                            {--limit=100 : Maximum number of bookings to process in this run}';

    protected $description = 'Mark confirmed mentoring bookings as completed once their session time has passed.';

    public function handle(MentoringBookingService $service): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $completedCount = $service->completeElapsedBookings(null, $limit);

        $this->info("Completed {$completedCount} mentoring bookings whose session time had passed.");

        return self::SUCCESS;
    }
}
