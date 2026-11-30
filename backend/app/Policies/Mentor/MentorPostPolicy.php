<?php

namespace App\Policies\Mentor;

use App\Models\MentorPost;
use App\Models\User;

class MentorPostPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isActiveStudent($user);
    }

    public function create(User $user): bool
    {
        return $this->isActiveStudent($user);
    }

    public function view(User $user, MentorPost $post): bool
    {
        return $this->ownsPost($user, $post);
    }

    public function update(User $user, MentorPost $post): bool
    {
        return $this->ownsPost($user, $post);
    }

    private function ownsPost(User $user, MentorPost $post): bool
    {
        return $this->isActiveStudent($user)
            && (int) $post->mentorProfile?->user_id === (int) $user->getKey();
    }

    private function isActiveStudent(User $user): bool
    {
        return $user->role === 'student'
            && $user->status === 'active';
    }
}
