<?php

namespace App\Services\PeerLearning;

use App\Exceptions\ApiException;
use App\Models\PeerLearningMatch;
use App\Models\User;
use App\Notifications\PeerLearning\LearnerRespondedToArrangement;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use App\Services\Mentor\MentorPostArrangement;
use Illuminate\Support\Facades\DB;

/**
 * Acknowledges a mentor post's latest arrangement on behalf of one learner.
 *
 * Lock order matches the rest of the domain:
 *   mentor post -> match -> parent request.
 * The post is locked first because the version lives there, so a mentor edit and
 * a learner confirmation can never interleave into an acknowledged-but-unseen
 * version under MySQL's default REPEATABLE READ.
 */
class PeerLearningArrangementService
{
    public function __construct(
        protected PeerLearningMatchRepositoryInterface $matches
    ) {}

    /**
     * @return array{match: PeerLearningMatch, version: int}
     */
    public function confirm(
        User $learner,
        PeerLearningMatch $match,
        int $submittedVersion
    ): array {
        return DB::transaction(function () use ($learner, $match, $submittedVersion): array {
            $fresh = PeerLearningMatch::query()->find($match->id);

            if ($fresh === null || (int) $fresh->mentor_post_id === null) {
                throw new ApiException(
                    'This mentor match could not be found.',
                    'match_not_found',
                    404
                );
            }

            // Post lock first: it serializes against a concurrent mentor edit.
            $this->matches->lockMentorPost((int) $fresh->mentor_post_id);

            $locked = PeerLearningMatch::query()
                ->whereKey($fresh->id)
                ->lockForUpdate()
                ->firstOrFail();

            $request = $locked->peerLearningRequest;

            if ((int) ($request?->learner_id) !== (int) $learner->getKey()) {
                throw new ApiException(
                    'You are not authorized to confirm this mentor match.',
                    'forbidden',
                    403
                );
            }

            if (! in_array($locked->status, PeerLearningMatch::CONFIRMABLE_STATUSES, true)) {
                throw new ApiException(
                    'Only pending or accepted mentor matches can confirm arrangement changes.',
                    'match_not_confirmable',
                    409
                );
            }

            // Re-read the post under its lock; this is the authoritative version.
            $post = $locked->mentorPost()->with('availabilities')->first();

            if ($post === null) {
                throw new ApiException(
                    'The mentor post for this match no longer exists.',
                    'mentor_post_missing',
                    409
                );
            }

            $currentVersion = (int) $post->arrangement_version;

            if ($submittedVersion !== $currentVersion) {
                throw new ApiException(
                    'The mentor has changed the arrangement again since you last reviewed it. '
                        .'Please review the latest changes before confirming.',
                    'arrangement_version_stale',
                    409
                );
            }

            // Duplicate confirmation: already acknowledged this exact version.
            // Returning success keeps the operation idempotent without writing.
            if ((int) $locked->confirmed_arrangement_version === $currentVersion) {
                return ['match' => $locked, 'version' => $currentVersion];
            }

            $locked->confirmed_arrangement_version = $currentVersion;
            $locked->confirmed_arrangement_snapshot = MentorPostArrangement::snapshot($post);
            $locked->arrangement_confirmed_at = now();
            $locked->save();

            // Confirmation changes ONLY the acknowledgement columns. The match
            // status, the parent request and the occupied capacity are left
            // exactly as they were: confirming an arrangement is not accepting,
            // cancelling, or reserving anything.

            $locked->load([
                'peerLearningRequest.learner',
                'mentorProfile.user',
                'mentorPost',
            ]);
            $mentor = $locked->mentorProfile?->user;

            if ($mentor !== null) {
                $mentor->notify(new LearnerRespondedToArrangement($locked, 'confirmed'));
            }

            return ['match' => $locked->fresh(), 'version' => $currentVersion];
        });
    }
}
