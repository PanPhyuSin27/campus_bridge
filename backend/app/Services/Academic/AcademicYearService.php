<?php

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Repositories\Contracts\Academic\AcademicYearRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AcademicYearService
{
    public function __construct(
        protected AcademicYearRepositoryInterface $academicYearRepository
    ) {}

    /**
     * Get all academic years with pagination and filters.
     */
    public function getAll(array $filters = []): LengthAwarePaginator
    {
        return $this->academicYearRepository->getAll($filters);
    }

    /**
     * Find academic year by ID.
     */
    public function findById(int $id): ?AcademicYear
    {
        return $this->academicYearRepository->findById($id);
    }

    /**
     * Create a new academic year.
     */
    public function create(array $data): AcademicYear
    {
        return DB::transaction(function () use ($data) {

            // Deactivate all existing academic years
            AcademicYear::query()->update([
                'is_active' => false,
            ]);

            // Set new academic year as active
            $data['is_active'] = true;

            return $this->academicYearRepository->create($data);
        });
    }

    /**
     * Update an existing academic year.
     */
    public function update(
        AcademicYear $academicYear,
        array $data
    ): AcademicYear {
        return DB::transaction(function () use ($academicYear, $data) {

            if (($data['is_active'] ?? false) === true) {

                AcademicYear::query()->update([
                    'is_active' => false,
                ]);
            }

            return $this->academicYearRepository->update(
                $academicYear,
                $data
            );
        });
    }

    /**
     * Delete an academic year.
     */
    public function delete(AcademicYear $academicYear): bool
    {
        return $this->academicYearRepository->delete($academicYear);
    }
}