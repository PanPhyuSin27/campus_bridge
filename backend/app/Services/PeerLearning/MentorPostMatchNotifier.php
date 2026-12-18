<?php

namespace App\Services\PeerLearning;

use App\Models\MentorPost;
use App\Models\PeerLearningRequest;
use App\Notifications\PeerLearning\LearnerMentorPostMatched;
use App\Services\Matching\Strategies\MentorMatchingStrategy;

/**
 * Sends one notification for each newly available mentor-post recommendation.
 * The recommendation strategy remains the source of truth for eligibility.
 */
class MentorPostMatchNotifier
{
    public function __construct(
        protected MentorMatchingStrategy $matchingStrategy
    ) {}

    public function notifyForRequest(PeerLearningRequest $request): void
    {
        if (
            $request->source !== PeerLearningRequest::SOURCE_FEED
            || $request->status !== 'open'
            || ! $this->hasEligibleLearner($request)
        ) {
            return;
        }

        foreach ($this->matchingPosts($request) as $post) {
            $this->notifyOnce($request, $post);
        }
    }

    /**
     * Re-evaluate open public requests when a post becomes recommendable.
     */
    public function notifyForPublishedPost(int $mentorPostId): void
    {
        $post = MentorPost::query()
            ->with('mentorProfile')
            ->find($mentorPostId);

        if ($post === null || $post->status !== 'published') {
            return;
        }

        $mentorUserId = $post->mentorProfile?->user_id;

        $requests = PeerLearningRequest::query()
            ->where('source', PeerLearningRequest::SOURCE_FEED)
            ->where('status', 'open')
            ->when($mentorUserId !== null, fn ($query) => $query->where('learner_id', '!=', $mentorUserId))
            ->whereHas('learner', fn ($query) => $query
                ->where('role', 'student')
                ->where('status', 'active'))
            ->orderBy('id')
            ->get();

        foreach ($requests as $request) {
            foreach ($this->matchingPosts($request) as $candidate) {
                if ((int) $candidate->id === (int) $post->id) {
                    $this->notifyOnce($request, $candidate);
                    break;
                }
            }
        }
    }

    /**
     * Get every eligible post, without the UI recommendation result limit.
     *
     * @return array<int, MentorPost>
     */
    private function matchingPosts(PeerLearningRequest $request): array
    {
        $posts = [];

        foreach ($this->matchingStrategy->candidates([
            'learner_id' => (int) $request->learner_id,
            'request_id' => (int) $request->id,
        ]) as $candidate) {
            foreach ($candidate->payload['posts'] ?? [] as $post) {
                if ($post instanceof MentorPost) {
                    $posts[(int) $post->id] = $post;
                }
            }
        }

        return array_values($posts);
    }

    private function notifyOnce(PeerLearningRequest $request, MentorPost $post): void
    {
        if (! $this->hasEligibleLearner($request)) {
            return;
        }

        $learner = $request->learner;

        $alreadyNotified = $learner->notifications()
            ->where('type', LearnerMentorPostMatched::class)
            ->whereJsonContains('data->peer_learning_request_id', (int) $request->id)
            ->whereJsonContains('data->mentor_post_id', (int) $post->id)
            ->exists();

        if (! $alreadyNotified) {
            $learner->notify(new LearnerMentorPostMatched($request, $post));
        }
    }

    private function hasEligibleLearner(PeerLearningRequest $request): bool
    {
        $learner = $request->learner;

        return $learner !== null
            && $learner->role === 'student'
            && $learner->status === 'active';
    }
}
