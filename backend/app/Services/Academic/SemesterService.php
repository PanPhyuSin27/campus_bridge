<?php

namespace App\Services\Academic;

use App\Models\Semester;
use App\Repositories\Contracts\Academic\SemesterRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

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
        return $this->semesterRepository->create($data);
    }

    /**
     * Update an existing semester.
     */
    public function update(Semester $semester, array $data): Semester
    {
        return $this->semesterRepository->update($semester, $data);
    }

    /**
     * Delete a semester.
     */
    public function delete(Semester $semester): bool
    {
        return $this->semesterRepository->delete($semester);
    }
}
