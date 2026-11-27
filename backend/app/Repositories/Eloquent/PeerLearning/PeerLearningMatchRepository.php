<?php

namespace App\Repositories\Eloquent\PeerLearning;

use App\Models\MentorPost;
use App\Models\MentoringBooking;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Models\User;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class PeerLearningMatchRepository implements PeerLearningMatchRepositoryInterface
{
    public function __construct(
        protected PeerLearningMatch $model
    ) {}

    public function lockLearner(int $learnerId): void
    {
        User::query()
            ->whereKey($learnerId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function findRequestForUpdate(
        int $learnerId,
        int $requestId
    ): PeerLearningRequest {
        return PeerLearningRequest::query()
            ->where('learner_id', $learnerId)
            ->whereKey($requestId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function findPostWithRelations(int $postId): MentorPost
    {
        // Lock after the learner row, matching the mentor edit flow which locks
        // the post before touching its availability slots. This prevents a
        // mentor edit from changing the windows while a request is validated.
        return MentorPost::query()
            ->with([
                'mentorProfile.user',
                'subjectOffering',
                'customTopic',
                'customTopics',
                'availabilities',
            ])
            ->lockForUpdate()
            ->findOrFail($postId);
    }

    public function findDuplicate(
        int $requestId,
        int $postId
    ): ?PeerLearningMatch {
        return $this->model
            ->newQuery()
            ->where('peer_learning_request_id', $requestId)
            ->where('mentor_post_id', $postId)
            ->first();
    }

    public function activeMatchesForLearner(int $learnerId): Collection
    {
        return $this->model
            ->newQuery()
            ->whereIn('status', ['pending', 'accepted'])
            ->whereNotNull('mentor_post_id')
            ->whereHas(
                'peerLearningRequest',
                fn ($query) => $query->where('learner_id', $learnerId)
            )
            ->with(['mentorPost.availabilities'])
            ->get();
    }

    public function activeBookingsForLearner(int $learnerId): Collection
    {
        return MentoringBooking::query()
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereHas(
                'peerLearningMatch.peerLearningRequest',
                fn ($query) => $query->where('learner_id', $learnerId)
            )
            ->get();
    }

    public function create(array $data): PeerLearningMatch
    {
        return $this->model->newQuery()->create($data);
    }

    public function loadForResponse(PeerLearningMatch $match): PeerLearningMatch
    {
        return $match->load([
            'peerLearningRequest',
            'mentorProfile.user',
            'mentorPost',
        ]);
    }
}
