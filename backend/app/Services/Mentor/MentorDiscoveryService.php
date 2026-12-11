<?php

namespace App\Services\Mentor;

use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Repositories\Contracts\Mentor\MentorDiscoveryRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class MentorDiscoveryService
{
    public function __construct(
        protected MentorDiscoveryRepositoryInterface $repository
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

    public function getPost(int $postId): MentorPost
    {
        return $this->repository->findPublishedPost($postId);
    }

    public function getFilterOptions(): array
    {
        return $this->repository->filterOptions();
    }
}
