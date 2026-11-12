<?php

namespace App\Repositories\Eloquent\PeerLearning;

use App\Models\CustomTopic;
use App\Repositories\Contracts\PeerLearning\CustomTopicRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class CustomTopicRepository implements CustomTopicRepositoryInterface
{
    private const RECENT_TOPICS_LIMIT = 5;

    public function __construct(
        protected CustomTopic $model
    ) {}

    public function getRecentShared(): Collection
    {
        return $this->model
            ->newQuery()
            ->latest('created_at')
            ->latest('id')
            ->limit(self::RECENT_TOPICS_LIMIT)
            ->get();
    }

    public function createForUser(int $userId, array $data): CustomTopic
    {
        $data['user_id'] = $userId;

        return $this->model
            ->newQuery()
            ->create($data);
    }
}
