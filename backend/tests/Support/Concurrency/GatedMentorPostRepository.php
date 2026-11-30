<?php

namespace Tests\Support\Concurrency;

use App\Models\MentorPost;
use App\Repositories\Eloquent\Mentor\MentorPostRepository;

final class GatedMentorPostRepository extends MentorPostRepository
{
    public function __construct(
        MentorPost $model,
        private readonly ConcurrencyGate $gate
    ) {
        parent::__construct($model);
    }

    public function findOwnedPostForUpdate(int $userId, int $postId): MentorPost
    {
        $this->gate->before();

        $post = parent::findOwnedPostForUpdate($userId, $postId);

        $this->gate->after();
        $this->gate->waitForRelease();

        return $post;
    }
}
