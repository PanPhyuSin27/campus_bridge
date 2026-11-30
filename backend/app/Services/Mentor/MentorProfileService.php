<?php

namespace App\Services\Mentor;

use App\Models\MentorProfile;
use App\Repositories\Contracts\Mentor\MentorProfileRepositoryInterface;
use Illuminate\Database\QueryException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class MentorProfileService
{
    public function __construct(
        protected MentorProfileRepositoryInterface $repository
    ) {}

    public function createForUser(int $userId, array $data): MentorProfile
    {
        if ($this->repository->existsForUser($userId)) {
            throw new ConflictHttpException(
                'A mentor profile already exists for this account.'
            );
        }

        try {
            return $this->repository->createForUser($userId, $data);
        } catch (QueryException $exception) {
            if ($this->repository->existsForUser($userId)) {
                throw new ConflictHttpException(
                    'A mentor profile already exists for this account.',
                    $exception
                );
            }

            throw $exception;
        }
    }

    public function findForUser(int $userId): MentorProfile
    {
        return $this->repository->findForUser($userId);
    }

    public function updateForUser(
        int $userId,
        array $data
    ): MentorProfile {
        $profile = $this->repository->findForUser($userId);

        return $this->repository->update($profile, $data);
    }

    public function deactivateForUser(int $userId): MentorProfile
    {
        $profile = $this->repository->findForUser($userId);

        return $this->repository->setActive($profile, false);
    }

    public function reactivateForUser(int $userId): MentorProfile
    {
        $profile = $this->repository->findForUser($userId);

        return $this->repository->setActive($profile, true);
    }
}
