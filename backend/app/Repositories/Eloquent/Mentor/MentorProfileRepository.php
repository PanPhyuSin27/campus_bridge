<?php

namespace App\Repositories\Eloquent\Mentor;

use App\Models\MentorProfile;
use App\Repositories\Contracts\Mentor\MentorProfileRepositoryInterface;

class MentorProfileRepository implements MentorProfileRepositoryInterface
{
    public function __construct(
        protected MentorProfile $model
    ) {}

    public function existsForUser(int $userId): bool
    {
        return $this->model
            ->newQuery()
            ->where('user_id', $userId)
            ->exists();
    }

    public function findForUser(int $userId): MentorProfile
    {
        return $this->model
            ->newQuery()
            ->where('user_id', $userId)
            ->firstOrFail();
    }

    public function createForUser(int $userId, array $data): MentorProfile
    {
        $data = $this->activeProfileAttributes($data);
        $data['user_id'] = $userId;

        $profile = $this->model
            ->newQuery()
            ->create($data);

        return $profile->refresh();
    }

    public function update(MentorProfile $profile, array $data): MentorProfile
    {
        $profile->update($this->activeProfileAttributes($data));

        return $profile->refresh();
    }

    public function setActive(
        MentorProfile $profile,
        bool $isActive
    ): MentorProfile {
        if ($profile->is_active !== $isActive) {
            $profile->is_active = $isActive;
            $profile->save();
        }

        return $profile->refresh();
    }

    /**
     * Keep legacy profile columns out of the active profile write contract.
     *
     * Availability now belongs to mentor posts, and campus locations are
     * stored on posts rather than profiles.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function activeProfileAttributes(array $data): array
    {
        unset($data['campus_location_id'], $data['availability']);

        return $data;
    }
}
