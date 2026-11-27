<?php

namespace App\Repositories\Contracts\Mentor;

use App\Models\MentorProfile;

interface MentorProfileRepositoryInterface
{
    public function existsForUser(int $userId): bool;

    public function findForUser(int $userId): MentorProfile;

    public function createForUser(int $userId, array $data): MentorProfile;

    public function update(MentorProfile $profile, array $data): MentorProfile;

    public function setActive(MentorProfile $profile, bool $isActive): MentorProfile;
}
