<?php

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Repositories\Contracts\Academic\AcademicYearRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

            // Find the current active academic year
            $activeAcademicYear = AcademicYear::query()
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            // Prevent creating a new academic year
            // before the current academic year has ended
            if (
                $activeAcademicYear &&
                today()->toDateString() <=
                    $activeAcademicYear->end_date->toDateString()
            ) {
                throw ValidationException::withMessages([
                    'name' => [
                        'The current academic year has not ended yet. You cannot create a new academic year.',
                    ],
                ]);
            }

            // Get the latest academic year
            $latestAcademicYear = AcademicYear::query()
                ->orderBy('start_date', 'desc')
                ->first();

            // Prevent creating an academic year
            // before the latest existing academic year
            if (
                $latestAcademicYear &&
                $data['start_date'] <=
                    $latestAcademicYear->start_date->toDateString()
            ) {
                throw ValidationException::withMessages([
                    'name' => [
                        'You cannot create an academic year before the latest existing academic year.',
                    ],
                ]);
            }

            // Deactivate all existing academic years
            AcademicYear::query()->update([
                'is_active' => false,
            ]);

            // Activate the new academic year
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

            // Prevent editing inactive academic years
            abort_unless(
                $academicYear->is_active,
                403,
                'Inactive academic years cannot be edited.'
            );

            // Determine status based on the updated end date
            $endDate = $data['end_date']
                ?? $academicYear->end_date->toDateString();

            $data['is_active'] = $endDate > today()->toDateString();

            // Deactivate other academic years if this one remains active
            if ($data['is_active']) {
                AcademicYear::query()
                    ->where('id', '!=', $academicYear->id)
                    ->update([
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
        abort(
            403,
            'Academic years cannot be deleted.'
        );
    }
}
