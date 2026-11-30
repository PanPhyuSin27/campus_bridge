<?php

namespace Tests\Support\Concurrency;

use App\Models\MentorPost;
use App\Models\PeerLearningMatch;
use App\Repositories\Eloquent\PeerLearning\PeerLearningMatchRepository;

final class GatedPeerLearningMatchRepository extends PeerLearningMatchRepository
{
    public function __construct(
        PeerLearningMatch $model,
        private readonly ConcurrencyGate $gate
    ) {
        parent::__construct($model);
    }

    public function findPostWithRelations(int $postId): MentorPost
    {
        $this->gate->before();

        $post = parent::findPostWithRelations($postId);

        $this->gate->after();
        $this->gate->waitForRelease();

        return $post;
    }

    public function lockMentorPost(int $postId): MentorPost
    {
        $this->gate->before();

        $post = parent::lockMentorPost($postId);

        $this->gate->after();
        $this->gate->waitForRelease();

        return $post;
    }
}
