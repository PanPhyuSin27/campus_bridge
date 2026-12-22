<?php

namespace App\Services\Academic;

use App\Models\YearLevel;
use App\Repositories\Contracts\Academic\YearLevelRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class YearLevelService
{
    public function __construct(
        protected YearLevelRepositoryInterface $yearLevelRepository
    ) {}

    /**
     * Get all year levels with pagination and filters.
     */
    public function getAll(array $filters = []): LengthAwarePaginator
    {
        return $this->yearLevelRepository->getAll($filters);
    }

    /**
     * Find year level by ID.
     */
    public function findById(int $id): ?YearLevel
    {
        return $this->yearLevelRepository->findById($id);
    }

    /**
     * Create a new year level.
     */
    public function create(array $data): YearLevel
    {
        $data['name'] = trim($data['name']);

        // Automatically generate sort_order
        $data['sort_order'] = (YearLevel::max('sort_order') ?? 0) + 1;

        return $this->yearLevelRepository->create($data);
    }

    /**
     * Update an existing year level.
     */
    public function update(
        YearLevel $yearLevel,
        array $data
    ): YearLevel {
        if (!array_key_exists('name', $data)) {
            return $yearLevel;
        }

        $data['name'] = trim($data['name']);

        return $this->yearLevelRepository->update(
            $yearLevel,
            $data
        );
    }

    /**
     * Delete a year level.
     */
    public function delete(YearLevel $yearLevel): bool
    {
        $isUsedInSubjectOfferings = $yearLevel
            ->subjectOfferings()
            ->exists();

        $isUsedInStudentEnrollments = $yearLevel
            ->studentAcademicEnrollments()
            ->exists();

        if ($isUsedInSubjectOfferings || $isUsedInStudentEnrollments) {
            throw new ConflictHttpException(
                'This year level is currently being used by other academic records and cannot be deleted.'
            );
        }

        return $this->yearLevelRepository->delete($yearLevel);
    }
}
