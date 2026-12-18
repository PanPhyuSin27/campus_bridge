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
    private const POST_STATUSES = ['published', 'paused'];

    private const PROTECTED_BOOKING_STATUSES = ['confirmed', 'completed'];

    public function __construct(private readonly PeerLearningRequestLifecycle $requests) {}

    public function processExpiredPosts(): int
    {
        $now = AvailabilityWindow::now();
        $archivedCount = 0;

        $candidates = MentorPost::query()
            ->whereIn('status', self::POST_STATUSES)
            ->whereDoesntHave('availabilities', fn (Builder $slots) => AvailabilityWindow::constrainUsable($slots, $now))
            ->select('id')
            ->lazyById(100);

        foreach ($candidates as $candidate) {
            $archivedCount += (int) DB::transaction(function () use ($candidate, $now): bool {
                $post = MentorPost::query()->lockForUpdate()->find($candidate->id);

                return $post !== null && $this->processLockedPost($post, $now);
            }, 3);
        }

        return $archivedCount;
    }

    /**
     * The caller holds the post lock shared by slot edits and booking transitions.
     */
    public function processLockedPost(MentorPost $post, CarbonImmutable $now): bool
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

        $archived = $post->status !== 'archived';
        $post->status = 'archived';

        if ($post->isDirty()) {
            $post->save();
        }

        $post->peerLearningMatches()
            ->whereIn('status', PeerLearningMatch::CONFIRMABLE_STATUSES)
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

        return $archived;
    }

    private function expireMatch(PeerLearningMatch $match): void
    {
        $protectedBooking = $match->mentoringBookings()
            ->whereIn('status', self::PROTECTED_BOOKING_STATUSES)
            ->lockForUpdate()
            ->first(['id']);

        $pendingBookings = $match->mentoringBookings()
            ->where('status', 'pending')
            ->lockForUpdate()
            ->get();

        if ($pendingBookings->isNotEmpty()) {
            $pendingBookings->each(fn ($booking) => $booking->update(['status' => 'rejected']));
        }

        if ($protectedBooking !== null) {
            // A confirmed or completed session remains authoritative, but any
            // separate pending proposal is still rejected at expiry.
            if ($pendingBookings->isNotEmpty()) {
                $match->peerLearningRequest?->learner?->notify(new MentorRequestExpired($match));
            }

            return;
        }

        $acceptanceExpired = $match->status === 'accepted';
        $match->status = 'rejected';
        $match->save();

        $request = $match->peerLearningRequest;
        $this->requests->reconcileAfterMatchChange($request);

        $request?->learner?->notify(new MentorRequestExpired($match, $acceptanceExpired));
    }
}
