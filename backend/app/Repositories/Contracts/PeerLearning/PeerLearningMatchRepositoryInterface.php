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

    public function findDuplicate(
        int $requestId,
        int $postId
    ): ?PeerLearningMatch;

    public function activeMatchesForLearner(int $learnerId): Collection;

    public function activeBookingsForLearner(int $learnerId): Collection;

    public function create(array $data): PeerLearningMatch;

    public function loadForResponse(PeerLearningMatch $match): PeerLearningMatch;
}
