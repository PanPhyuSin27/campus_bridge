<?php

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Repositories\Contracts\Academic\AcademicYearRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AcademicYearService
{
    public function __construct(
        protected AcademicYearRepositoryInterface $repository
    ) {}

    public function getAll(
        array $filters = [],
        int $perPage = 10
    ): LengthAwarePaginator {
        return $this->repository->paginate($filters, $perPage);
    }

    public function getById(int $id): AcademicYear
    {
        return $this->repository->findById($id);
    }

    public function create(array $data): AcademicYear
    {
        return DB::transaction(function () use ($data) {

            // Deactivate all existing academic years
            AcademicYear::query()->update([
                'is_active' => false,
            ]);

            // Set new academic year as active
            $data['is_active'] = true;

            // Create new academic year
            return $this->repository->create($data);
        });
    }

    public function update(int $id, array $data): AcademicYear
    {
        return DB::transaction(function () use ($id, $data) {

            if (($data['is_active'] ?? false) === true) {

                AcademicYear::query()->update([
                    'is_active' => false,
                ]);
            }

            return $this->repository->update($id, $data);
        });
    }

    public function delete(int $id): bool
    {
        return $this->repository->delete($id);
    }
}
