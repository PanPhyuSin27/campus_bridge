<?php

namespace App\Services\Mentor;

use App\Models\MentorPost;
use App\Models\PeerLearningMatch;
use App\Notifications\PeerLearning\MentorRequestExpired;
use App\Services\PeerLearning\PeerLearningRequestLifecycle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class MentorPostExpirationService
{
    private const GRACE_DAYS = 7;

    private const POST_STATUSES = ['published', 'paused', 'archived'];

    private const PROTECTED_BOOKING_STATUSES = ['confirmed', 'completed'];

    public function __construct(private readonly PeerLearningRequestLifecycle $requests) {}

    public function processExpiredPosts(): int
    {
        $now = AvailabilityWindow::now();
        $cutoff = $now->subDays(self::GRACE_DAYS)->utc();
        $pausedCount = 0;

        $candidates = MentorPost::query()
            ->whereIn('status', self::POST_STATUSES)
            ->where(function (Builder $posts) use ($cutoff): void {
                $posts->where('status', 'published')
                    ->orWhere(fn (Builder $paused) => $paused->where('status', 'paused')->whereNull('availability_expired_at'))
                    ->orWhereHas('peerLearningMatches', fn (Builder $matches) => $matches->where('status', 'pending'))
                    ->orWhere(function (Builder $due) use ($cutoff): void {
                        $due->where(fn (Builder $expiry) => $expiry
                            ->whereNull('availability_expired_at')
                            ->orWhere('availability_expired_at', '<=', $cutoff)
                        )->whereHas('peerLearningMatches', fn (Builder $matches) => $matches
                            ->where('status', 'accepted')
                            ->whereDoesntHave('mentoringBookings', fn (Builder $bookings) => $bookings
                                ->whereIn('status', self::PROTECTED_BOOKING_STATUSES)
                            )
                        );
                    })
                    // Reconcile completed sessions against posts whose
                    // availability expired before the close-status rule ran.
                    ->orWhereHas('peerLearningMatches', fn (Builder $matches) => $matches
                        ->where('status', 'completed')
                        ->whereHas('peerLearningRequest', fn (Builder $requests) => $requests
                            ->whereIn('status', ['open', 'matched'])));
            })
            ->whereDoesntHave('availabilities', fn (Builder $slots) => AvailabilityWindow::constrainUsable($slots, $now))
            ->select('id')
            ->lazyById(100);

        foreach ($candidates as $candidate) {
            $pausedCount += (int) DB::transaction(function () use ($candidate, $now): bool {
                $post = MentorPost::query()->lockForUpdate()->find($candidate->id);

                return $post !== null && $this->processLockedPost($post, $now);
            }, 3);
        }

        return $pausedCount;
    }

    /**
     * The caller holds the post lock shared by slot edits and booking transitions.
     * An availability repair checks the old deadline before replacing its slots.
     */
    public function processLockedPost(MentorPost $post, CarbonImmutable $now, bool $pausePublished = true): bool
    {
        if (! in_array($post->status, self::POST_STATUSES, true)) {
            return false;
        }

        $slots = $post->availabilities()->lockForUpdate()->get();
        $lastEnd = AvailabilityWindow::latestEndAt($slots);
        if ($lastEnd !== null && $lastEnd > $now) {
            return false;
        }

        // Legacy posts without a complete slot have no reliable end time.
        $expiredAt = $post->availability_expired_at ?? ($lastEnd ?? $now)->utc();
        $post->availability_expired_at = $expiredAt;

        $paused = $pausePublished && $post->status === 'published';
        if ($paused) {
            $post->status = 'paused';
        }

        if ($post->isDirty()) {
            $post->save();
        }

        $statuses = $expiredAt->addDays(self::GRACE_DAYS) <= $now
            ? PeerLearningMatch::CONFIRMABLE_STATUSES
            : ['pending'];

        $post->peerLearningMatches()
            ->whereIn('status', $statuses)
            ->lockForUpdate()
            ->eachById(fn (PeerLearningMatch $match) => $this->expireMatch($match));

        $post->peerLearningMatches()
            ->where('status', 'completed')
            ->with('peerLearningRequest')
            ->lockForUpdate()
            ->get()
            ->each(fn (PeerLearningMatch $match) => $this->requests->reconcileAfterMatchChange(
                $match->peerLearningRequest
            ));

        return $paused;
    }

    private function expireMatch(PeerLearningMatch $match): void
    {
        $protectedBooking = $match->mentoringBookings()
            ->whereIn('status', self::PROTECTED_BOOKING_STATUSES)
            ->lockForUpdate()
            ->first(['id']);

        if ($protectedBooking !== null) {
            return;
        }

        $match->status = $match->status === 'accepted' ? 'cancelled' : 'rejected';
        $match->save();

        $match->mentoringBookings()
            ->where('status', 'pending')
            ->update(['status' => 'cancelled']);

        $request = $match->peerLearningRequest;
        if ($match->status === 'cancelled') {
            $this->requests->reconcileAfterMatchChange($request);
        }

        $request?->learner?->notify(new MentorRequestExpired($match));
    }
}
