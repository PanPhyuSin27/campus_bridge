<?php

namespace App\Repositories\Eloquent\Academic;

use App\Models\YearLevel;
use App\Repositories\Contracts\Academic\YearLevelRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class YearLevelRepository implements YearLevelRepositoryInterface
{
    public function __construct(
        protected YearLevel $model
    ) {}

    /**
     * Get all year levels with pagination and filters.
     */
    public function getAll(array $filters = []): LengthAwarePaginator
    {
        return $this->model
            ->newQuery()
            ->when(
                !empty($filters['search']),
                function ($query) use ($filters) {
                    $query->where(
                        'name',
                        'like',
                        '%' . $filters['search'] . '%'
                    );
                }
            )
            ->orderBy('sort_order')
            ->paginate($filters['per_page'] ?? 10)
            ->withQueryString();
    }

    /**
     * Find year level by ID.
     */
    public function findById(int $id): ?YearLevel
    {
        return $this->model
            ->newQuery()
            ->find($id);
    }

    /**
     * Create a new year level.
     */
    public function create(array $data): YearLevel
    {
        return $this->model->create($data);
    }

    /**
     * Update an existing year level.
     */
    public function update(YearLevel $yearLevel, array $data): YearLevel
    {
        $yearLevel->update($data);

        return $yearLevel->refresh();
    }

    /**
     * Delete a year level.
     */
    public function delete(YearLevel $yearLevel): bool
    {
        return (bool) $yearLevel->delete();
    }
}
