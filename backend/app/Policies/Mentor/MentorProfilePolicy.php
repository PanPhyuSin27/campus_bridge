<?php

namespace App\Policies\Mentor;

use App\Models\MentorProfile;
use App\Models\User;

class MentorProfilePolicy
{
    public function create(User $user): bool
    {
        return $this->isActiveStudent($user);
    }

    public function view(User $user, MentorProfile $profile): bool
    {
        return $this->ownsActiveProfile($user, $profile);
    }

    public function update(User $user, MentorProfile $profile): bool
    {
        return $this->ownsActiveProfile($user, $profile);
    }

    public function deactivate(User $user, MentorProfile $profile): bool
    {
        return $this->ownsActiveProfile($user, $profile);
    }

    public function reactivate(User $user, MentorProfile $profile): bool
    {
        return $this->ownsActiveProfile($user, $profile);
    }

    private function ownsActiveProfile(
        User $user,
        MentorProfile $profile
    ): bool {
        return $this->isActiveStudent($user)
            && (int) $profile->user_id === (int) $user->getKey();
    }

    private function isActiveStudent(User $user): bool
    {
        return $user->role === 'student'
            && $user->status === 'active';
    }
}
