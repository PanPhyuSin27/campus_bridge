<?php

namespace App\Services\Academic;

use App\Models\Semester;
use App\Repositories\Contracts\Academic\SemesterRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class SemesterService
{
    public function __construct(
        protected SemesterRepositoryInterface $semesterRepository
    ) {}

    /**
     * Get all semesters with pagination and filters.
     */
    public function getAll(array $filters = []): LengthAwarePaginator
    {
        return $this->semesterRepository->getAll($filters);
    }

    /**
     * Find semester by ID.
     */
    public function findById(int $id): ?Semester
    {
        return $this->semesterRepository->findById($id);
    }

    /**
     * Create a new semester.
     */
    public function create(array $data): Semester
    {
        $data['name'] = trim($data['name']);

        // Automatically generate sort_order.
        $data['sort_order'] = (Semester::max('sort_order') ?? 0) + 1;

        return $this->semesterRepository->create($data);
    }

    /**
     * Update an existing semester.
     */
    public function update(Semester $semester, array $data): Semester
    {
        if (array_key_exists('name', $data)) {
            $data['name'] = trim($data['name']);
        }

        // Never trust sort_order sent directly by the frontend.
        unset($data['sort_order']);

        return $this->semesterRepository->update($semester, $data);
    }

    /**
     * Delete a semester.
     */
    public function delete(Semester $semester): bool
    {
        $isUsedInSubjectOfferings = $semester
            ->subjectOfferings()
            ->exists();

        $isUsedInStudentEnrollments = $semester
            ->studentAcademicEnrollments()
            ->exists();

        if ($isUsedInSubjectOfferings || $isUsedInStudentEnrollments) {
            throw new ConflictHttpException(
                'This semester is currently being used by other academic records and cannot be deleted.'
            );
        }

        return $this->semesterRepository->delete($semester);
    }
}
