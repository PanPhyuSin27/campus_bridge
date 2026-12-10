<?php

namespace App\Services\AI\Tools;

use App\Models\StudyMaterial;
use App\Services\StudyMaterial\StudyMaterialService;
use InvalidArgumentException;

class StudyMaterialSearchTool
{
    public function __construct(
        private readonly StudyMaterialService $studyMaterialService
    ) {}

    /**
     * Browse publicly available active Study Materials.
     */
    public function browse(): array
    {
        $paginator = $this->studyMaterialService->browse(
            [],
            50
        );

        $materials = collect($paginator->items())
            ->take(10)
            ->map(fn($material): array => $this->formatMaterial($material))
            ->values()
            ->all();

        return [
            'total_count' => $paginator->total(),
            'returned_count' => count($materials),
            'materials' => $materials,
            'message' => $paginator->total() > 0
                ? 'Available Study Materials found.'
                : 'No Study Materials are currently available.',
        ];
    }

    /**
     * Search active Study Materials by keyword.
     */
    public function search(string $keyword): array
    {
        $keyword = trim($keyword);

        if ($keyword === '') {
            throw new InvalidArgumentException(
                'Search keyword cannot be empty.'
            );
        }

        $paginator = $this->studyMaterialService->browse(
            ['search' => $keyword],
            50
        );

        $materials = collect($paginator->items())
            ->take(10)
            ->map(fn($material): array => $this->formatMaterial($material))
            ->values()
            ->all();

        return [
            'keyword' => $keyword,
            'total_count' => $paginator->total(),
            'returned_count' => count($materials),
            'materials' => $materials,
            'message' => $paginator->total() > 0
                ? 'Matching Study Materials found.'
                : 'No matching Study Materials found.',
        ];
    }

    /**
     * Format a Study Material for the AI assistant.
     */
    private function formatMaterial(StudyMaterial $material): array
    {
        return [
            'id' => $material->id,
            'title' => $material->title,
            'description' => $material->description,
            'original_filename' => $material->original_filename,
            'file_type' => $material->file_type,
            'file_size' => $material->file_size,
            'status' => $material->status,
            'subject' => $material->subjectOffering?->subject?->subject_name,
            'subject_code' => $material->subjectOffering?->subject?->subject_code,
            'uploader_name' => $material->uploader?->name,
            'created_at' => $material->created_at?->toDateTimeString(),
        ];
    }
}
