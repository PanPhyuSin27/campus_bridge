<?php

namespace App\Services\PeerLearning;

use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Services\Mentor\AvailabilityWindow;
use Illuminate\Database\Eloquent\Builder;

/**
 * Keeps a learning request consistent with its own source and lifecycle after
 * one of its matches stops occupying a seat.
 *
 * Shared by booking completion/cancellation and match cancellation so those
 * paths cannot drift. An accepted match keeps a feed request matched; a
 * completed session closes it once that mentor post's availability expires.
 * A pending match is not a commitment.
 *
 * Intentional terminal parent states are preserved: an explicitly closed or
 * cancelled feed request is never reopened. Direct anchors are private and
 * become closed once their commitment ends; they are never made public.
 * Cancelled sibling matches are deliberately NOT reactivated.
 */
class PeerLearningRequestLifecycle
{
    public function reconcileAfterMatchChange(?PeerLearningRequest $request): void
    {
        if ($request === null) {
            return;
        }

        $locked = PeerLearningRequest::query()
            ->whereKey((int) $request->id)
            ->lockForUpdate()
            ->first();

        if ($locked === null) {
            return;
        }

        // Never resurrect an intentional terminal parent state.
        if (in_array($locked->status, ['closed', 'cancelled'], true)) {
            return;
        }

        $hasCompletedSessionOnExpiredPost = $this->hasCompletedSessionOnExpiredPost($locked);

        $hasAcceptedCommitment = PeerLearningMatch::query()
            ->where('peer_learning_request_id', $locked->id)
            ->where('status', 'accepted')
            ->lockForUpdate()
            ->first(['id']) !== null;

        if ($locked->source === PeerLearningRequest::SOURCE_DIRECT) {
            // Private anchor: closed once the commitment ends, never public.
            if (! $hasAcceptedCommitment && $locked->status !== 'closed') {
                $locked->status = 'closed';
                $locked->save();
            }

            return;
        }

        $target = $hasCompletedSessionOnExpiredPost
            ? 'closed'
            : ($hasAcceptedCommitment ? 'matched' : 'open');

        if ($locked->status !== $target) {
            $locked->status = $target;
            $locked->save();
        }
    }

    private function hasCompletedSessionOnExpiredPost(PeerLearningRequest $request): bool
    {
        $now = AvailabilityWindow::now();

        return PeerLearningMatch::query()
            ->where('peer_learning_request_id', $request->id)
            ->where('status', 'completed')
            ->whereHas('mentorPost', function (Builder $posts) use ($now): void {
                $posts->where(function (Builder $expiredPost) use ($now): void {
                    $expiredPost
                        ->whereNotNull('availability_expired_at')
                        ->orWhereDoesntHave(
                            'availabilities',
                            fn (Builder $slots) => AvailabilityWindow::constrainUsable($slots, $now)
                        );
                });
            })
            ->lockForUpdate()
            ->first(['id']) !== null;
    }
}
