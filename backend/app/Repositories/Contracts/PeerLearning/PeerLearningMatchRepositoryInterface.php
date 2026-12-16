<?php

namespace App\Repositories\Contracts\PeerLearning;

use App\Models\MentorPost;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use Illuminate\Database\Eloquent\Collection;

interface PeerLearningMatchRepositoryInterface
{
    /**
     * Serialize learner submissions by locking the learner's own row. Future
     * acceptance and booking flows must lock the same row first.
     */
    public function lockLearner(int $learnerId): void;

    public function findRequestForUpdate(
        int $learnerId,
        int $requestId
    ): PeerLearningRequest;

    public function findPostWithRelations(int $postId): MentorPost;

    /**
     * Lock the mentor post row as the shared capacity synchronization point.
     * Always acquired after the learner lock and before any capacity read.
     */
    public function lockMentorPost(int $postId): MentorPost;

    /**
     * Count distinct learners occupying capacity on a post.
     *
     * Pass $forUpdate = true when the caller is inside a write transaction and
     * the result gates a capacity decision: it forces MySQL to read the latest
     * committed state instead of the REPEATABLE READ snapshot.
     */
    public function occupiedParticipantCount(int $postId, bool $forUpdate = false): int;

    /**
     * Occupied participant counts keyed by mentor post ID. Uses a single
     * aggregate query so recommendation filtering never causes N+1.
     *
     * @param  array<int, int>  $postIds
     * @return array<int, int>
     */
    public function occupiedParticipantCounts(array $postIds): array;

    public function findDuplicate(
        int $requestId,
        int $postId
    ): ?PeerLearningMatch;

    /**
     * Whether this learner already holds an active (pending, accepted or
     * completed) match on the post, regardless of which Learning Request it
     * originated from.
     *
     * The (peer_learning_request_id, mentor_post_id) unique index cannot catch
     * a second direct submission because each one creates its own internal
     * request, so direct submissions rely on this learner-scoped check.
     */
    public function learnerHasActiveMatchOnPost(int $learnerId, int $postId): bool;

    /** Status of the learner's match that prevents a new request in this context. */
    public function learnerMatchStatusOnPost(int $learnerId, int $postId, ?int $requestId = null): ?string;

    /**
     * Post IDs that already have any match for the request, regardless of the
     * match status. This mirrors manual duplicate prevention.
     *
     * @return array<int, int>
     */
    public function matchedPostIdsForRequest(int $requestId): array;

    public function activeMatchesForLearner(int $learnerId): Collection;

    /** @param array<string, int|string|null> $filters
     *  @return Collection<int, PeerLearningMatch>
     */
    public function learnerMatchesForLearner(int $learnerId, array $filters = []): Collection;

    public function activeBookingsForLearner(int $learnerId): Collection;

    /** @return Collection<int, PeerLearningMatch> */
    public function incomingForMentor(int $mentorUserId): Collection;

    public function create(array $data): PeerLearningMatch;

    public function loadForResponse(PeerLearningMatch $match): PeerLearningMatch;
}
