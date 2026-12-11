<?php

namespace App\Repositories\Contracts\Mentor;

use App\Models\MentorPost;
use App\Models\MentorProfile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface MentorDiscoveryRepositoryInterface
{
    public function paginateMentors(
        array $filters = [],
        ?int $perPage = null,
        ?int $excludeUserId = null
    ): LengthAwarePaginator;

    // NEW: Get all published mentor posts with pagination
    public function paginatePublishedPosts(
        array $filters = [],
        ?int $perPage = null,
        ?int $excludeUserId = null
    ): LengthAwarePaginator;

    public function findEligibleMentor(int $mentorProfileId): MentorProfile;

    public function findPublishedPost(int $postId): MentorPost;

    public function filterOptions(): array;
}
