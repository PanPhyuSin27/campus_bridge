<?php

namespace App\Repositories\Eloquent\Academic;

use App\Models\AcademicYear;
use App\Repositories\Contracts\Academic\AcademicYearRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class AcademicYearRepository implements AcademicYearRepositoryInterface
{
    public function __construct(
        protected AcademicYear $model
    ) {}

    public function paginate(
        array $filters = [],
        int $perPage = 10
    ): LengthAwarePaginator {

        return $this->model
            ->newQuery()
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%");
            })
            ->when(
                array_key_exists('is_active', $filters),
                function ($query) use ($filters) {
                    $query->where(
                        'is_active',
                        $filters['is_active']
                    );
                }
            )
            ->latest('id')
            ->paginate($perPage);
    }

    public function findById(int $id): AcademicYear
    {
        return $this->model->newQuery()->findOrFail($id);
    }

    public function create(array $data): AcademicYear
    {
        return $this->model->create($data);
    }

    public function update(int $id, array $data): AcademicYear
    {
        $academicYear = $this->findById($id);

        $academicYear->update($data);

        return $academicYear->refresh();
    }

    public function delete(int $id): bool
    {
        $academicYear = $this->findById($id);

        return (bool) $academicYear->delete();
    }
}
