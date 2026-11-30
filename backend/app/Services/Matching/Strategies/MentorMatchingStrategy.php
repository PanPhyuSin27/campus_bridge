<?php

namespace App\Services\Matching\Strategies;

use App\Exceptions\ApiException;
use App\Models\Availability;
use App\Models\MentorPost;
use App\Models\PeerLearningRequest;
use App\Repositories\Contracts\Mentor\MentorRecommendationRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\PeerLearningRequestRepositoryInterface;
use App\Services\Matching\Contracts\MatchingStrategyInterface;
use App\Services\Matching\Data\MatchCandidate;
use App\Services\Mentor\AvailabilityWindow;
use App\Services\PeerLearning\MentorMatchRules;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Mentor domain strategy for the global matching service.
 *
 * Candidates are grouped by mentor profile so one card can contain every
 * compatible post. All eligibility rules come from MentorMatchRules, the same
 * rules used by manual request creation.
 *
 * The payload intentionally keeps raw MentorPost models so the recommendation
 * API can build cards with the public resources. MentorPost hides meeting_url
 * at the model level, so these models can never leak the private join link
 * through plain array/JSON serialization.
 */
final class MentorMatchingStrategy implements MatchingStrategyInterface
{
    public function __construct(
        private readonly MentorRecommendationRepositoryInterface $repository,
        private readonly PeerLearningRequestRepositoryInterface $requests,
        private readonly PeerLearningMatchRepositoryInterface $matches,
        private readonly MentorMatchRules $rules
    ) {}

    public function key(): string
    {
        return 'mentor';
    }

    public function candidates(array $criteria): array
    {
        $learnerId = (int) ($criteria['learner_id'] ?? 0);
        $requestId = (int) ($criteria['request_id'] ?? 0);
        $now = $this->now($criteria);

        $request = $this->requests->findForLearner($learnerId, $requestId);

        // An internal Direct Mentor Request is a private anchor for one post. It
        // must never become a recommendation context.
        if ($request->source !== PeerLearningRequest::SOURCE_FEED) {
            throw new ApiException(
                'Recommendations are only available for public learning requests.',
                'request_not_public',
                403
            );
        }

        $matchedPostIds = array_flip($this->matches->matchedPostIdsForRequest($request->id));
        $activeMatches = $this->matches->activeMatchesForLearner($learnerId);
        $activeBookings = $this->matches->activeBookingsForLearner($learnerId);

        $posts = $this->repository->candidatePosts($now);

        // One aggregate query for every candidate post: no N+1 per post.
        $occupiedByPost = $this->matches->occupiedParticipantCounts(
            $posts->pluck('id')->map(fn ($id): int => (int) $id)->all()
        );

        $groups = [];

        foreach ($posts as $post) {
            if (! $post instanceof MentorPost) {
                continue;
            }

            // Option B: a full post is excluded before grouping and ranking. A
            // mentor with another compatible post that still has capacity
            // therefore remains recommendable.
            if ($this->rules->postIsFull($post, $occupiedByPost[(int) $post->id] ?? 0)) {
                continue;
            }

            if (! $this->rules->postMatchesRequest($post, $request, $learnerId)) {
                continue;
            }

            if (isset($matchedPostIds[(int) $post->id])) {
                continue;
            }

            $slots = $this->rules->usableSlots($post->availabilities, $now);

            if ($slots === []) {
                continue;
            }

            if ($this->rules->availabilityConflictCode($slots, $activeMatches, $now) !== null) {
                continue;
            }

            if ($this->rules->hasBookingConflict($slots, $activeBookings)) {
                continue;
            }

            $profileId = (int) $post->mentor_profile_id;

            $groups[$profileId] ??= [
                'mentor_profile' => $post->mentorProfile,
                'posts' => [],
                'slots' => [],
            ];

            $groups[$profileId]['posts'][] = $post;
            $groups[$profileId]['slots'][(int) $post->id] = $slots;
        }

        $candidates = [];

        foreach ($groups as $profileId => $group) {
            $candidates[] = new MatchCandidate(
                groupKey: (string) $profileId,
                payload: [
                    'mentor_profile' => $group['mentor_profile'],
                    'posts' => $group['posts'],
                    'slots' => $group['slots'],
                    'request' => $request,
                    // Capacity already computed for every candidate post in one
                    // query, so the API resource can reuse it instead of
                    // recounting per post.
                    'occupied' => $occupiedByPost,
                ]
            );
        }

        return $candidates;
    }

    public function rank(MatchCandidate $candidate, array $criteria): array
    {
        $payload = $candidate->payload;

        /** @var PeerLearningRequest $request */
        $request = $payload['request'];

        $scores = $this->scoreGroup($payload, $this->now($criteria));

        // A request without a preferred window is neutral for that criterion.
        $preferredRank = $this->rules->hasPreferredWindow($request)
            ? $scores['preferred']
            : 0;

        return [
            $preferredRank,
            $scores['mode'],
            $scores['earliest'] ?? '9999-12-31 23:59:59',
            -$scores['post_count'],
            (int) $payload['mentor_profile']->id,
        ];
    }

    public function reasons(MatchCandidate $candidate, array $criteria): array
    {
        $payload = $candidate->payload;

        /** @var PeerLearningRequest $request */
        $request = $payload['request'];

        // Reuse the exact same scores that produced the rank key so the
        // displayed reasons can never disagree with the ordering.
        $scores = $this->scoreGroup($payload, $this->now($criteria));

        $reasons = [
            $request->subject_offering_id !== null
                ? 'official_subject_match'
                : 'custom_topic_match',
        ];

        if ($this->rules->hasPreferredWindow($request)) {
            if ($scores['preferred'] === 0) {
                $reasons[] = 'preferred_time_match';
            } elseif ($scores['preferred'] === 1) {
                $reasons[] = 'preferred_date_match';
            }
        }

        if ($scores['mode'] === 0 && ($request->preferred_mode ?? 'either') !== 'either') {
            $reasons[] = 'mode_exact';
        } else {
            $reasons[] = 'mode_compatible';
        }

        if ($scores['post_count'] > 1) {
            $reasons[] = 'multiple_compatible_posts';
        }

        $reasons[] = 'future_availability';

        return $reasons;
    }

    /**
     * Single source of the group's ranking scores. Both rank() and reasons()
     * consume this so the visible explanation always matches the ordering.
     *
     * @param  array<string, mixed>  $payload
     * @return array{preferred: int, mode: int, earliest: ?string, post_count: int}
     */
    private function scoreGroup(array $payload, CarbonImmutable $now): array
    {
        /** @var PeerLearningRequest $request */
        $request = $payload['request'];

        /** @var array<int, MentorPost> $posts */
        $posts = $payload['posts'];

        /** @var array<int, array<int, Availability>> $slotsByPost */
        $slotsByPost = $payload['slots'];

        $preferred = 2;
        $mode = 2;
        $earliest = null;

        foreach ($posts as $post) {
            $postSlots = $slotsByPost[(int) $post->id] ?? [];

            $preferred = min(
                $preferred,
                $this->rules->preferredWindowRank($request, $postSlots)
            );
            $mode = min(
                $mode,
                $this->rules->modeSpecificityRank($request, $post)
            );

            $postEarliest = $this->rules->earliestSlotKey($postSlots, $now);

            if ($postEarliest !== null && ($earliest === null || $postEarliest < $earliest)) {
                $earliest = $postEarliest;
            }
        }

        return [
            'preferred' => $preferred,
            'mode' => $mode,
            'earliest' => $earliest,
            'post_count' => count($posts),
        ];
    }

    /**
     * @param  array<string, mixed>  $criteria
     */
    private function now(array $criteria): CarbonImmutable
    {
        $now = $criteria['now'] ?? null;

        if ($now instanceof CarbonImmutable) {
            return $now->setTimezone(AvailabilityWindow::TIMEZONE);
        }

        if ($now instanceof DateTimeInterface) {
            return CarbonImmutable::instance($now)
                ->setTimezone(AvailabilityWindow::TIMEZONE);
        }

        return AvailabilityWindow::now();
    }
}
