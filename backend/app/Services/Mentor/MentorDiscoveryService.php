<?php

namespace App\Services\Mentor;

use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Repositories\Contracts\Mentor\MentorDiscoveryRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class MentorDiscoveryService
{
    public function __construct(
        protected MentorDiscoveryRepositoryInterface $repository,
        protected PeerLearningMatchRepositoryInterface $matches,
    ) {}

    public function paginateMentors(
        array $filters = [],
        ?int $perPage = null,
        ?int $excludeUserId = null
    ): LengthAwarePaginator {
        return $this->repository->paginateMentors($filters, $perPage, $excludeUserId);
    }

    // NEW: Get all published mentor posts
    public function paginatePublishedPosts(
        array $filters = [],
        ?int $perPage = null,
        ?int $excludeUserId = null
    ): LengthAwarePaginator {
        return $this->repository->paginatePublishedPosts($filters, $perPage, $excludeUserId);
    }

    public function getMentor(int $mentorProfileId): MentorProfile
    {
        return $this->repository->findEligibleMentor($mentorProfileId);
    }

    public function getPost(int $postId, int $learnerId, ?int $requestId = null): MentorPost
    {
        $post = $this->repository->findPublishedPost($postId);

        return $post->setAttribute(
            'viewer_request_status',
            $this->matches->learnerMatchStatusOnPost($learnerId, $postId, $requestId),
        );
    }

    public function getFilterOptions(): array
    {
        return $this->repository->filterOptions();
    }
}
