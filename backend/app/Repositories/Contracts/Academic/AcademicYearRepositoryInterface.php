<?php

namespace App\Repositories\Contracts\Academic;

use App\Models\AcademicYear;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface AcademicYearRepositoryInterface
{
    public function paginate(
        array $filters = [],
        int $perPage = 10
    ): LengthAwarePaginator;

    public function findById(int $id): AcademicYear;

    public function create(array $data): AcademicYear;

    public function update(int $id, array $data): AcademicYear;

    public function delete(int $id): bool;
}
