<?php

namespace App\Services\Academic;

use App\Models\YearLevel;
use App\Repositories\Contracts\Academic\YearLevelRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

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
        return $this->yearLevelRepository->create($data);
    }

    /**
     * Update an existing year level.
     */
    public function update(YearLevel $yearLevel, array $data): YearLevel
    {
        return $this->yearLevelRepository->update($yearLevel, $data);
    }

    /**
     * Delete a year level.
     */
    public function delete(YearLevel $yearLevel): bool
    {
        return $this->yearLevelRepository->delete($yearLevel);
    }
}
