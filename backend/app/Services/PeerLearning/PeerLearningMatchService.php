<?php

namespace App\Services\PeerLearning;

use App\Exceptions\ApiException;
use App\Models\Availability;
use App\Models\MentoringBooking;
use App\Models\MentorPost;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Notifications\PeerLearning\LearnerCancelledAcceptedRequest;
use App\Notifications\PeerLearning\MentorCancelledAcceptance;
use App\Exceptions\ApiException;
use App\Models\Availability;
use App\Models\MentoringBooking;
use App\Models\MentorPost;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Notifications\PeerLearning\LearnerRespondedToArrangement;
use App\Notifications\PeerLearning\MentorRequestReceived;
use App\Notifications\PeerLearning\MentorRequestResponded;
use App\Notifications\PeerLearning\MentorRequestReceived;
use App\Notifications\PeerLearning\MentorRequestResponded;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\PeerLearningRequestRepositoryInterface;
use App\Services\Mentor\AvailabilityWindow;
use App\Services\Mentor\MentorPostArrangement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class PeerLearningMatchService
{
    public function __construct(
        protected PeerLearningMatchRepositoryInterface $repository,
        protected MentorMatchRules $rules,
        protected PeerLearningRequestRepositoryInterface $requests,
        protected PeerLearningRequestLifecycle $lifecycle
    ) {}

    /**
     * @param  array{mentor_post_id: int|string, message?: string|null}  $data
     */
    public function createForLearner(
        int $learnerId,
        PeerLearningRequest $request,
        array $data
    ): PeerLearningMatch {
        try {
            return DB::transaction(function () use ($learnerId, $request, $data): PeerLearningMatch {
                // Lock the learner before reading any active requests. This is
                // the shared serialization point for request creation and must
                // be reused by acceptance and booking workflows.
                $this->repository->lockLearner($learnerId);

                $lockedRequest = $this->repository->findRequestForUpdate(
                    $learnerId,
                    $request->id
                );

                $this->assertRequestIsOpen($lockedRequest);
                $this->assertRequestIsPublic($lockedRequest);

                $post = $this->repository->findPostWithRelations(
                    (int) $data['mentor_post_id']
                );

                $this->assertPostIsRequestable($post, $learnerId);
                $this->assertTopicMatches($lockedRequest, $post);
                $this->assertModeMatches($lockedRequest, $post);

                // Capacity is checked against current committed state while
                // the post row is locked by findPostWithRelations().
                $this->assertPostHasCapacity($post, forUpdate: true);

                if ($this->repository->findDuplicate($lockedRequest->id, $post->id) !== null) {
                    throw new ApiException(
                        'You have already sent a mentor request for this post.',
                        'duplicate_request'
                    );
                }

                // A learner may already hold an active match on this post from a
                // Direct Mentor Request (a different internal request), so the
                // duplicate rule must be symmetric with the direct path.
                if ($this->repository->learnerHasActiveMatchOnPost($learnerId, (int) $post->id)) {
                    throw new ApiException(
                        'You have already sent a mentor request for this post.',
                        'duplicate_request'
                    );
                }

                $now = AvailabilityWindow::now();
                $candidateSlots = $this->usableSlots($post->availabilities, $now);

                if ($candidateSlots === []) {
                    throw $this->mentorPostUnavailable();
                }

                $this->assertNoAvailabilityConflict($learnerId, $candidateSlots, $now);
                $this->assertNoBookingConflict($learnerId, $candidateSlots);

                $match = $this->repository->create([
                    'peer_learning_request_id' => $lockedRequest->id,
                    'mentor_profile_id' => $post->mentor_profile_id,
                    'mentor_post_id' => $post->id,
                    'message' => $data['message'] ?? null,
                    'status' => 'pending',
                    // A brand-new match has seen the current arrangement by
                    // definition, so it never starts requiring reconfirmation.
                    'confirmed_arrangement_version' => (int) $post->arrangement_version,
                    'confirmed_arrangement_snapshot' => MentorPostArrangement::snapshot($post),
                    'arrangement_confirmed_at' => now(),
                ]);

                $match = $this->repository->loadForResponse($match);

                $mentor = $match->mentorProfile?->user;

                if ($mentor !== null) {
                    $mentor->notify(new MentorRequestReceived($match));
                }

                return $match;
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new ApiException(
                    'You have already sent a mentor request for this post.',
                    'duplicate_request'
                );
            }

            throw $exception;
        }
    }

    public function acceptForMentor(
        int $mentorUserId,
        PeerLearningMatch $match
    ): PeerLearningMatch {
        // A learner who has not yet acknowledged the current arrangement must
        // not be accepted: the mentor would be committing them to terms they
        // have not reviewed. Enforced here, not only in the UI.
        $match->loadMissing('mentorPost');

        $this->assertPostAcceptsNewCommitments($match->mentorPost);

        if ($match->requiresReconfirmation()) {
            throw new ApiException(
                'This learner must confirm the updated mentor post arrangements before the request can be accepted.',
                'arrangement_confirmation_required',
                409
            );
        }

        return $this->respondToMatch($mentorUserId, $match, 'accepted');
    }

    public function rejectForMentor(
        int $mentorUserId,
        PeerLearningMatch $match
    ): PeerLearningMatch {
        return $this->respondToMatch($mentorUserId, $match, 'rejected');
    }

    /**
     * A learner withdraws one of their own pending or accepted mentor requests.
     *
     * Cancelling releases the seat at most once because capacity is derived from
     * the match status. Any active booking on the match is cancelled with it, so
     * no pending/confirmed session is left pointing at a dead commitment.
     *
     * Lock order matches booking cancellation: mentor post -> match -> parent
     * request -> bookings. Both cancellation paths therefore serialize on the
     * same post row before touching a match, which rules out the two paths
     * deadlocking on each other.
     */
    public function cancelForLearner(
        int $learnerUserId,
        PeerLearningMatch $match
    ): PeerLearningMatch {
        return DB::transaction(function () use ($learnerUserId, $match): PeerLearningMatch {
            // Unlocked peek only to discover the shared post lock and to check
            // ownership before taking any lock. The authoritative ownership
            // check is repeated below on locked rows.
            $peek = PeerLearningMatch::query()
                ->with('peerLearningRequest')
                ->find($match->id);

            if ($peek === null || $peek->peerLearningRequest === null) {
                throw new ApiException(
                    'This mentor request could not be found.',
                    'match_not_found',
                    404
                );
            }

            if ((int) $peek->peerLearningRequest->learner_id !== $learnerUserId) {
                throw new ApiException(
                    'You are not authorized to cancel this mentor request.',
                    'forbidden',
                    403
                );
            }

            if ($peek->mentor_post_id !== null) {
                $this->repository->lockMentorPost((int) $peek->mentor_post_id);
            }

            $locked = PeerLearningMatch::query()
                ->whereKey($match->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                throw new ApiException(
                    'This mentor request could not be found.',
                    'match_not_found',
                    404
                );
            }

            $request = $this->repository->findRequestForUpdate(
                $learnerUserId,
                (int) $locked->peer_learning_request_id
            );

            // Terminal states win. A completed match must never be rewritten,
            // and a repeated cancellation must never release the seat again.
            if (! in_array($locked->status, PeerLearningMatch::CONFIRMABLE_STATUSES, true)) {
                throw new ApiException(
                    'Only pending or accepted mentor requests can be cancelled.',
                    'match_not_cancellable',
                    409
                );
            }

            $wasAwaitingArrangementConfirmation = $locked->requiresReconfirmation();
            $wasAccepted = $locked->status === 'accepted';

            $locked->status = 'cancelled';
            $locked->save();

            // End any session that still depended on this commitment. Terminal
            // bookings (completed, rejected, cancelled) are left untouched.
            MentoringBooking::query()
                ->where('peer_learning_match_id', $locked->id)
                ->whereIn('status', ['pending', 'confirmed'])
                ->update(['status' => 'cancelled']);

            $this->lifecycle->reconcileAfterMatchChange($request);

            $updated = $this->repository->loadForResponse($locked->fresh());

            if ($wasAccepted) {
                $mentor = $updated->mentorProfile?->user;

                if ($mentor !== null) {
                    $mentor->notify(new LearnerCancelledAcceptedRequest($updated));
                }
            } elseif ($wasAwaitingArrangementConfirmation) {
                $mentor = $updated->mentorProfile?->user;

                if ($mentor !== null) {
                    $mentor->notify(new LearnerRespondedToArrangement($updated, 'cancelled'));
                }
            }

            return $updated;
        });
    }

    /**
     * The mentor who owns the post ends an accepted learner's commitment while
     * the match is still awaiting a session.
     *
     * A pending request is resolved with Reject, and an active booking must be
     * cancelled through the booking endpoint, so this path never bypasses those
     * rules. Cancelling releases the occupied seat because capacity is derived
     * from the match status, and the parent request is reconciled exactly as in
     * the learner-initiated path.
     */
    public function cancelAcceptanceForMentor(
        int $mentorUserId,
        PeerLearningMatch $match
    ): PeerLearningMatch {
        return DB::transaction(function () use ($mentorUserId, $match): PeerLearningMatch {
            // Unlocked peek only to discover the shared post lock and to check
            // ownership before taking any lock. The authoritative ownership
            // check is repeated below on the locked row set.
            $peek = PeerLearningMatch::query()
                ->with(['peerLearningRequest', 'mentorPost.mentorProfile'])
                ->find($match->id);

            if ($peek === null || $peek->peerLearningRequest === null) {
                throw new ApiException(
                    'This mentor request could not be found.',
                    'match_not_found',
                    404
                );
            }

            if ((int) ($peek->mentorPost?->mentorProfile?->user_id) !== $mentorUserId) {
                throw new ApiException(
                    'You are not authorized to cancel this mentor request.',
                    'forbidden',
                    403
                );
            }

            if ($peek->mentor_post_id !== null) {
                $this->repository->lockMentorPost((int) $peek->mentor_post_id);
            }

            $locked = PeerLearningMatch::query()
                ->whereKey($match->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                throw new ApiException(
                    'This mentor request could not be found.',
                    'match_not_found',
                    404
                );
            }

            $request = $this->repository->findRequestForUpdate(
                (int) $peek->peerLearningRequest->learner_id,
                (int) $locked->peer_learning_request_id
            );

            if ((int) ($locked->mentorPost?->mentorProfile?->user_id) !== $mentorUserId) {
                throw new ApiException(
                    'You are not authorized to cancel this mentor request.',
                    'forbidden',
                    403
                );
            }

            // Only an accepted learner awaiting a session can be cancelled here.
            // Terminal states win, so a repeated cancellation can never release
            // the seat twice.
            if ($locked->status !== 'accepted') {
                throw new ApiException(
                    'Only an accepted learner awaiting a session can be cancelled.',
                    'match_not_cancellable',
                    409
                );
            }

            // An active session owns the commitment: ending it must go through
            // the booking endpoint so the booking rules (capacity, group
            // independence, notifications) are never bypassed. The locking read
            // cannot come from the stale snapshot the unlocked peek pinned.
            $hasActiveBooking = MentoringBooking::query()
                ->where('peer_learning_match_id', $locked->id)
                ->whereIn('status', ['pending', 'confirmed'])
                ->lock('for share')
                ->exists();

            if ($hasActiveBooking) {
                throw new ApiException(
                    'This learner already has a pending or confirmed session. Cancel the booking instead.',
                    'booking_active',
                    409
                );
            }

            $locked->status = 'cancelled';
            $locked->save();

            $this->lifecycle->reconcileAfterMatchChange($request);

            $updated = $this->repository->loadForResponse($locked->fresh());

            $learner = $updated->peerLearningRequest?->learner;

            if ($learner !== null) {
                $learner->notify(new MentorCancelledAcceptance($updated));
            }

            return $updated;
        });
    }

    private function respondToMatch(
        int $mentorUserId,
        PeerLearningMatch $match,
        string $decision
    ): PeerLearningMatch {
        return DB::transaction(function () use ($mentorUserId, $match, $decision): PeerLearningMatch {
            $learnerId = (int) $match->peerLearningRequest()->value('learner_id');

            $this->repository->lockLearner($learnerId);
            $request = $this->repository->findRequestForUpdate(
                $learnerId,
                (int) $match->peer_learning_request_id
            );

            // Lock ordering (shared with request creation, capacity updates and
            // availability edits): learner row -> request row -> mentor post row
            // -> sibling match rows. The mentor post is locked BEFORE the sibling
            // matches so this path acquires the same pair of shared rows in the
            // same order as a concurrent acceptance, which prevents the post
            // lock from waiting behind another transaction's match locks.
            $post = MentorPost::query()
                ->whereKey((int) $match->mentor_post_id)
                ->with('mentorProfile')
                ->first();

            $lockedPost = null;

            if (
                $post !== null
                && (int) ($post->mentorProfile?->user_id) === $mentorUserId
            ) {
                // Acquire the shared synchronization point as early as the
                // authorization check allows.
                $lockedPost = $this->repository->lockMentorPost((int) $post->id);
            }

            $matches = PeerLearningMatch::query()
                ->where('peer_learning_request_id', $request->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $lockedMatch = $matches->firstWhere('id', $match->id);

            if ($lockedMatch === null) {
                throw new ApiException('This mentor request could not be found.', 'match_not_found', 404);
            }

            if (
                $post === null
                || (int) ($post->mentorProfile?->user_id) !== $mentorUserId
            ) {
                throw new ApiException('You cannot respond to this mentor request.', 'forbidden', 403);
            }

            if ($lockedMatch->status !== 'pending') {
                throw new ApiException(
                    'This mentor request is no longer pending.',
                    'match_not_pending'
                );
            }

            if ($decision === 'accepted') {
                // Paused posts stop recruiting; archived posts are read-only.
                // The status is read from the row locked above, so an archive or
                // pause that committed first is always observed here.
                $this->assertPostAcceptsNewCommitments($lockedPost ?? $post);

                $availability = Availability::query()->where('mentor_post_id', $post->id);
                if (! AvailabilityWindow::constrainUsable($availability)->lockForUpdate()->exists()) {
                    throw $this->mentorPostUnavailable();
                }

                // The learner lock serializes one learner's own requests. Two
                // different learners can still race for the final seat, so the
                // mentor post row (already locked above) is the shared
                // synchronization point. The count uses a locking read so it
                // cannot come from a stale REPEATABLE READ snapshot.
                $this->assertPostHasCapacity(
                    $lockedPost ?? $post,
                    excludeMatchId: (int) $lockedMatch->id,
                    forUpdate: true
                );

                if ($matches->contains(fn (PeerLearningMatch $other): bool => $other->status === 'accepted')) {
                    throw new ApiException(
                        'Another mentor request for this learning request has already been accepted.',
                        'request_already_matched'
                    );
                }

                // Counting distinct learners stops a learner from consuming two
                // seats, but that would silently allow one learner to hold two
                // accepted matches on the same post. Reject the duplicate
                // outright so the mentor resubmits deliberately.
                if ($this->learnerAlreadyAcceptedOnPost($learnerId, (int) $post->id, (int) $lockedMatch->id)) {
                    throw new ApiException(
                        'This learner is already accepted on this mentor post.',
                        'learner_already_accepted',
                        409
                    );
                }

                $lockedMatch->status = 'accepted';
                $lockedMatch->save();

                PeerLearningMatch::query()
                    ->where('peer_learning_request_id', $request->id)
                    ->where('id', '!=', $lockedMatch->id)
                    ->where('status', 'pending')
                    ->update(['status' => 'cancelled']);

                $request->status = 'matched';
                $request->save();
            } else {
                $lockedMatch->status = 'rejected';
                $lockedMatch->save();
            }

            $updatedMatch = $this->repository->loadForResponse($lockedMatch);
            $learner = $updatedMatch->peerLearningRequest?->learner;

            if ($learner !== null) {
                $learner->notify(new MentorRequestResponded($updatedMatch, $decision));
            }

            return $updatedMatch;
        });
    }

    /**
     * Create a Direct Mentor Request: an internal, private Learning Request plus
     * a pending Mentor Match, anchored to the selected post.
     *
     * The post is the authoritative topic context, so request-to-post topic
     * matching is intentionally skipped here only. Every other eligibility rule
     * is the shared one used by the request-based path.
     */
    /** @return Collection<int, PeerLearningMatch> */
    public function incomingForMentor(int $mentorUserId): Collection
    {
        return $this->repository->incomingForMentor($mentorUserId);
    }

    /** @param array<string, int|string|null> $filters
     * @return Collection<int, PeerLearningMatch>
     */
    public function learnerMatchesForLearner(int $learnerId, array $filters = []): Collection
    {
        return $this->repository->learnerMatchesForLearner($learnerId, $filters);
    }

    public function createDirectForLearner(
        int $learnerId,
        int $postId,
        ?string $message
    ): PeerLearningMatch {
        return DB::transaction(function () use ($learnerId, $postId, $message): PeerLearningMatch {
            // Same ordering as every other capacity decision: learner -> post.
            $this->repository->lockLearner($learnerId);

            $post = $this->repository->findPostWithRelations($postId);

            $this->assertPostIsRequestable($post, $learnerId);
            $this->assertPostHasCapacity($post, forUpdate: true);
            $this->assertNoActiveMatchOnPost($learnerId, $postId);

            $now = AvailabilityWindow::now();
            $candidateSlots = $this->usableSlots($post->availabilities, $now);

            if ($candidateSlots === []) {
                throw $this->mentorPostUnavailable();
            }

            $this->assertNoAvailabilityConflict($learnerId, $candidateSlots, $now);
            $this->assertNoBookingConflict($learnerId, $candidateSlots);

            $request = $this->requests->createDirectForLearner(
                $learnerId,
                $this->deriveDirectRequestAttributes($post)
            );

            // The optional message belongs to the match only.
            $match = $this->repository->create([
                'peer_learning_request_id' => $request->id,
                'mentor_profile_id' => $post->mentor_profile_id,
                'mentor_post_id' => $post->id,
                'message' => $message,
                'status' => 'pending',
                // Direct requests acknowledge the current arrangement on creation.
                'confirmed_arrangement_version' => (int) $post->arrangement_version,
                'confirmed_arrangement_snapshot' => MentorPostArrangement::snapshot($post),
                'arrangement_confirmed_at' => now(),
            ]);

            $match = $this->repository->loadForResponse($match);

            $mentor = $match->mentorProfile?->user;

            if ($mentor !== null) {
                $mentor->notify(new MentorRequestReceived($match));
            }

            return $match;
        });
    }

    /**
     * Fields derivable from the selected post. Nothing learner-specific is
     * invented: description, learning_goal and every preferred date/time stay
     * null, because the learner was never asked for them.
     *
     * @return array<string, mixed>
     */
    private function deriveDirectRequestAttributes(MentorPost $post): array
    {
        return [
            'title' => mb_substr((string) $post->title, 0, 180),
            'status' => 'open',
            'subject_offering_id' => $post->subject_offering_id,
            // Always null for direct requests. Picking one topic from a
            // multi-topic post would be an arbitrary learner choice.
            'custom_topic_id' => null,
            'preferred_mode' => match ($post->teaching_mode) {
                'online' => 'online',
                'in_person' => 'in_person',
                default => 'either',
            },
            'description' => null,
            'learning_goal' => null,
            'preferred_availability' => null,
            'preferred_start_date' => null,
            'preferred_end_date' => null,
            'preferred_start_time' => null,
            'preferred_end_time' => null,
            'availability_id' => null,
        ];
    }

    /**
     * A second direct submission would create a brand new internal request, so
     * the (request, post) unique index cannot catch it. Reject any active match
     * this learner already holds on the post, whichever path created it.
     */
    private function assertNoActiveMatchOnPost(int $learnerId, int $postId): void
    {
        if ($this->repository->learnerHasActiveMatchOnPost($learnerId, $postId)) {
            throw new ApiException(
                'You have already sent a mentor request for this post.',
                'duplicate_request'
            );
        }
    }

    /**
     * Internal requests created by a Direct Mentor Request are private anchors
     * for exactly one post. They must never be reused as a matching context for
     * other mentor posts, so the request-based path refuses them outright.
     */
    private function assertRequestIsPublic(PeerLearningRequest $request): void
    {
        if ($request->source !== PeerLearningRequest::SOURCE_FEED) {
            throw new ApiException(
                'This learning request is private and cannot be used for mentor matching.',
                'request_not_public',
                403
            );
        }
    }

    private function assertRequestIsOpen(PeerLearningRequest $request): void
    {
        if ($request->status !== 'open') {
            throw new ApiException(
                'This learning request is no longer open for mentor requests.',
                'request_not_open'
            );
        }
    }

    private function assertPostIsRequestable(MentorPost $post, int $learnerId): void
    {
        if (! $this->rules->postIsRequestable($post)) {
            throw $this->mentorPostUnavailable();
        }

        if ($this->rules->isSelfRequest($post, $learnerId)) {
            throw new ApiException(
                'You cannot request mentoring from yourself.',
                'self_request',
                422,
                ['mentor_post_id' => ['You cannot request mentoring from yourself.']]
            );
        }
    }

    /**
     * Only a published post may gain a new learner commitment.
     *
     * Pausing stops recruitment but preserves everything already agreed, so a
     * pending match may not be accepted until the mentor resumes. Archiving
     * retires the post permanently, so acceptance is refused outright. Both
     * refusals leave the match exactly as it was, and a rejection or learner
     * cancellation remains available as the resolution path.
     */
    private function assertPostAcceptsNewCommitments(MentorPost $post): void
    {
        if ($post->status === 'published') {
            return;
        }

        if ($post->status === 'paused') {
            throw new ApiException(
                'This mentor post is paused. Resume the post before accepting new learners.',
                'mentor_post_paused',
                409
            );
        }

        if ($post->status === 'archived') {
            throw new ApiException(
                'This mentor post is archived and can no longer accept learners.',
                'mentor_post_archived',
                409
            );
        }

        throw new ApiException(
            'This mentor post is not currently accepting learners.',
            'mentor_post_unavailable',
            409
        );
    }

    /**
     * Enforce Option B capacity using current database state. The caller must
     * already hold the mentor post row lock so the count cannot be stale.
     *
     * @param  int|null  $excludeMatchId  skip a match being accepted right now
     */
    private function assertPostHasCapacity(
        MentorPost $post,
        ?int $excludeMatchId = null,
        bool $forUpdate = false
    ): void {
        $occupied = $this->repository->occupiedParticipantCount(
            (int) $post->id,
            $forUpdate
        );

        if ($excludeMatchId !== null) {
            $occupied -= $this->occupyingSeatOwnedByMatch($excludeMatchId, $post);
        }

        if ($this->rules->postIsFull($post, $occupied)) {
            throw $this->rules->mentorPostFull();
        }
    }

    /**
     * A match being accepted is still pending, so it does not occupy a seat.
     * This only guards against re-acceptance of an already occupying match.
     */
    private function occupyingSeatOwnedByMatch(int $matchId, MentorPost $post): int
    {
        return PeerLearningMatch::query()
            ->whereKey($matchId)
            ->where('mentor_post_id', $post->id)
            ->whereIn('status', PeerLearningMatch::OCCUPYING_STATUSES)
            ->lock('for share')
            ->exists() ? 1 : 0;
    }

    /**
     * A learner may occupy at most one accepted seat per post. Reads the
     * latest committed state under a locking read for the same REPEATABLE READ
     * reason as the capacity count.
     */
    private function learnerAlreadyAcceptedOnPost(
        int $learnerId,
        int $postId,
        int $currentMatchId
    ): bool {
        return PeerLearningMatch::query()
            ->where('peer_learning_matches.mentor_post_id', $postId)
            ->where('peer_learning_matches.id', '!=', $currentMatchId)
            ->whereIn('peer_learning_matches.status', PeerLearningMatch::OCCUPYING_STATUSES)
            ->whereHas(
                'peerLearningRequest',
                fn ($query) => $query->where('learner_id', $learnerId)
            )
            ->lock('for share')
            ->exists();
    }

    private function assertTopicMatches(
        PeerLearningRequest $request,
        MentorPost $post
    ): void {
        if (! $this->rules->topicMatches($request, $post)) {
            throw $this->topicMismatch();
        }
    }

    private function assertModeMatches(
        PeerLearningRequest $request,
        MentorPost $post
    ): void {
        if (! $this->rules->modeMatches($request, $post)) {
            throw new ApiException(
                'This mentor post does not support your preferred learning mode.',
                'mode_mismatch',
                422,
                ['mentor_post_id' => ['This mentor post does not support your preferred learning mode.']]
            );
        }
    }

    /**
     * Compare every usable candidate slot with every usable slot on each active
     * match belonging to the learner, across all of the learner's requests.
     *
     * @param  array<int, Availability>  $candidateSlots
     */
    private function assertNoAvailabilityConflict(
        int $learnerId,
        array $candidateSlots,
        CarbonImmutable $now
    ): void {
        $conflict = $this->rules->availabilityConflictCode(
            $candidateSlots,
            $this->repository->activeMatchesForLearner($learnerId),
            $now
        );

        if ($conflict === 'accepted_request_conflict') {
            throw new ApiException(
                'You already have an accepted mentor request during this availability period.',
                'accepted_request_conflict'
            );
        }

        if ($conflict === 'pending_request_conflict') {
            throw new ApiException(
                'You already have a pending mentor request during this availability period.',
                'pending_request_conflict'
            );
        }
    }

    /**
     * @param  array<int, Availability>  $candidateSlots
     */
    private function assertNoBookingConflict(
        int $learnerId,
        array $candidateSlots
    ): void {
        if ($this->rules->hasBookingConflict(
            $candidateSlots,
            $this->repository->activeBookingsForLearner($learnerId)
        )) {
            throw new ApiException(
                'You already have a confirmed booking that overlaps this availability period.',
                'booking_conflict'
            );
        }
    }

    /**
     * @return array<int, Availability>
     */
    private function usableSlots(iterable $availabilities, CarbonImmutable $now): array
    {
        return $this->rules->usableSlots($availabilities, $now);
    }

    private function mentorPostUnavailable(): ApiException
    {
        return new ApiException(
            'This mentor post is not currently available for new requests.',
            'mentor_post_unavailable'
        );
    }

    private function topicMismatch(): ApiException
    {
        return new ApiException(
            'This mentor post does not cover the topic of your learning request.',
            'topic_mismatch',
            422,
            ['mentor_post_id' => ['This mentor post does not cover the topic of your learning request.']]
        );
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? $exception->getCode();
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return $sqlState === '23000'
            || $driverCode === 1062
            || str_contains(strtolower($exception->getMessage()), 'unique constraint failed');
    }
}
