<?php

namespace App\Services\Matching;

use App\Models\MentorPost;
use App\Models\PeerLearningRequest;
use App\Services\Matching\Data\MatchCandidate;
use App\Services\Matching\Data\MatchResult;
use App\Services\Matching\Strategies\MentorMatchingStrategy;
use App\Services\PeerLearning\MentorMatchRules;

/**
 * Read-only recommendation runner for one Learning Request.
 *
 * Owns the request-context checks and the capacity decoration the API needs, so
 * the controller stays thin. It never writes: no requests, matches, bookings or
 * capacity reservations are created here.
 */
final class MentorRecommendationService
{
    public const DEFAULT_LIMIT = 6;

    public const MIN_LIMIT = 1;

    public const MAX_LIMIT = 12;

    public function __construct(
        private readonly MatchingService $matching,
        private readonly MentorMatchingStrategy $strategy,
        private readonly MentorMatchRules $rules
    ) {}

    public function recommend(PeerLearningRequest $request, int $limit): MatchResult
    {
        return $this->matching->match(
            $this->strategy,
            [
                'learner_id' => (int) $request->learner_id,
                'request_id' => (int) $request->id,
            ],
            $this->clamp($limit)
        );
    }

    /**
     * Whether an owned learning need currently has at least one eligible mentor
     * recommendation. Read-only: uses the same strategy as the recommendation
     * endpoint, without applying the UI result limit.
     */
    public function hasRecommendations(PeerLearningRequest $request): bool
    {
        if (
            $request->source !== PeerLearningRequest::SOURCE_FEED
            || $request->status !== 'open'
        ) {
            return false;
        }

        return $this->strategy->candidates([
            'learner_id' => (int) $request->learner_id,
            'request_id' => (int) $request->id,
        ]) !== [];
    }

    public function clamp(int $limit): int
    {
        return max(self::MIN_LIMIT, min(self::MAX_LIMIT, $limit));
    }

    /**
     * Capacity for one compatible post, using the counts the strategy already
     * batched for this run, so the response never issues a per-post count.
     *
     * @return array<string, int|bool>
     */
    public function capacityForPost(MatchCandidate $candidate, MentorPost $post): array
    {
        $occupied = $candidate->payload['occupied'][(int) $post->id] ?? 0;

        return $this->rules->capacityState($post, (int) $occupied);
    }
}
