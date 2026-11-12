<?php

namespace App\Services\Academic;

use App\Models\SubjectOffering;
use App\Repositories\Contracts\Academic\SubjectOfferingRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class SubjectOfferingService
{
    public function __construct(
        protected SubjectOfferingRepositoryInterface $subjectOfferingRepository
    ) {}

    /**
     * Get all subject offerings with pagination and filters.
     */
    public function getAll(array $filters = []): LengthAwarePaginator
    {
        return $this->subjectOfferingRepository->getAll($filters);
    }

    /**
     * Find subject offering by ID.
     */
    public function findById(int $id): ?SubjectOffering
    {
        return $this->subjectOfferingRepository->findById($id);
    }

    /**
     * Create a new subject offering.
     */
    public function create(array $data): SubjectOffering
    {
        return $this->subjectOfferingRepository->create($data);
    }

    /**
     * Update an existing subject offering.
     */
    public function update(
        SubjectOffering $subjectOffering,
        array $data
    ): SubjectOffering {
        return $this->subjectOfferingRepository->update(
            $subjectOffering,
            $data
        );
    }

    /**
     * Delete a subject offering.
     */
    public function delete(SubjectOffering $subjectOffering): bool
    {
        return $this->subjectOfferingRepository->delete($subjectOffering);
    }
}
