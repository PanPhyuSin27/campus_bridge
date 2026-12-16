<?php

namespace App\Services\PeerLearning;

use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;

/**
 * Keeps a learning request consistent with its own source and lifecycle after
 * one of its matches stops occupying a seat.
 *
 * Shared by booking cancellation and match cancellation so the two paths cannot
 * drift: a request is "matched" only while it has an accepted or completed
 * match. A pending match is NOT a match: the mentor has not committed yet, so
 * the request must stay open rather than be falsely marked as matched.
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

        $hasAcceptedCommitment = PeerLearningMatch::query()
            ->where('peer_learning_request_id', $locked->id)
            ->whereIn('status', ['accepted', 'completed'])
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

        $target = $hasAcceptedCommitment ? 'matched' : 'open';

        if ($locked->status !== $target) {
            $locked->status = $target;
            $locked->save();
        }
    }
}
