<?php

namespace App\Policies\PeerLearning;

use App\Models\PeerLearningRequest;
use App\Models\User;

class PeerLearningMatchPolicy
{
    public function create(User $user, PeerLearningRequest $request): bool
    {
        return $user->role === 'student'
            && $user->status === 'active'
            && (int) $request->learner_id === (int) $user->getKey();
    }
}
