<?php

namespace App\Repositories\Contracts\Mentor;

use App\Models\MentorPost;
use App\Models\MentorProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

interface MentorPostRepositoryInterface
{
    public function findProfileForUser(int $userId, bool $lock = false): MentorProfile;

    public function listForProfile(int $profileId, array $filters = []): Collection;

    public function createForProfile(int $profileId, array $data): MentorPost;

    public function findOwnedPost(int $profileId, int $postId): MentorPost;

    public function findOwnedPostForUpdate(int $userId, int $postId): MentorPost;

    public function update(MentorPost $post, array $data): MentorPost;

    public function syncCustomTopics(MentorPost $post, array $topicIds): void;

    public function syncAvailabilitySlots(
        MentorPost $post,
        int $profileId,
        array $slots
    ): void;

    public function reload(MentorPost $post): MentorPost;

    /**
     * Unresolved learner commitments that must be cleared before a post may be
     * archived. Read from current committed state; the caller is expected to
     * hold the post row lock so the counts cannot be stale.
     *
     * @return array<string, int>|null null when the schema cannot answer
     */
    public function unresolvedCommitments(int $postId): ?array;

    public function pauseExpiredPublishedPosts(CarbonImmutable $now): int;
}
