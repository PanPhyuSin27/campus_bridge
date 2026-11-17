<?php

namespace App\Repositories\Eloquent\StudyMaterial;

use App\Models\MaterialBookmark;
use App\Models\StudyMaterial;
use App\Repositories\Contracts\StudyMaterial\StudyMaterialRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class StudyMaterialRepository implements StudyMaterialRepositoryInterface
{
    private const DEFAULT_PER_PAGE = 10;

    private const DEFAULT_BOOKMARKS_PER_PAGE = 20;

    public function create(array $attributes): StudyMaterial
    {
        return StudyMaterial::query()->create($attributes);
    }

    public function update(
        StudyMaterial $material,
        array $attributes
    ): StudyMaterial {
        $material->update($attributes);

        return $material->refresh();
    }

    public function delete(StudyMaterial $material): bool
    {
        return (bool) $material->delete();
    }

    public function bookmark(
        int $userId,
        int $materialId
    ): MaterialBookmark {
        return MaterialBookmark::query()->firstOrCreate([
            'user_id' => $userId,
            'study_material_id' => $materialId,
        ]);
    }

    public function removeBookmark(
        int $userId,
        int $materialId
    ): bool {
        return (bool) MaterialBookmark::query()
            ->where('user_id', $userId)
            ->where('study_material_id', $materialId)
            ->delete();
    }

    public function paginateActive(
        array $filters = [],
        ?int $perPage = null
    ): LengthAwarePaginator {
        return $this->baseQuery()
            ->where('status', 'active')
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('original_filename', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->paginate($perPage ?? self::DEFAULT_PER_PAGE);
    }

    public function paginateForUser(
        int $userId,
        array $filters = [],
        ?int $perPage = null
    ): LengthAwarePaginator {
        return $this->baseQuery()
            ->where('user_id', $userId)
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('original_filename', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->paginate($perPage ?? self::DEFAULT_PER_PAGE);
    }

    public function paginateBookmarkedByUser(
        int $userId,
        ?int $perPage = null
    ): LengthAwarePaginator {
        return $this->baseQuery()
            ->select(
                'study_materials.*',
                'material_bookmarks.created_at as bookmarked_at'
            )
            ->join(
                'material_bookmarks',
                function ($join) use ($userId): void {
                    $join->on(
                        'material_bookmarks.study_material_id',
                        '=',
                        'study_materials.id'
                    )->where('material_bookmarks.user_id', $userId);
                }
            )
            ->where('study_materials.status', 'active')
            ->latest('material_bookmarks.created_at')
            ->paginate($perPage ?? self::DEFAULT_BOOKMARKS_PER_PAGE);
    }

    private function baseQuery()
    {
        return StudyMaterial::query()->with([
            'uploader:id,name',
            'subjectOffering.subject',
        ]);
    }
}
