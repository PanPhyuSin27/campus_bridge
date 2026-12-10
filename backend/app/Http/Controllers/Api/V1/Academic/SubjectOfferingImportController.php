<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Controller;
use App\Services\Academic\SubjectOfferingBulkImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubjectOfferingImportController extends Controller
{
    public function __construct(
        private SubjectOfferingBulkImportService $importService
    ) {}

    /**
     * Generate a preview of subject offering import.
     */
    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:xlsx',
                'max:5120',
            ],
        ]);

        $result = $this->importService->preview(
            $request->file('file')
        );

        return response()->json([
            'message' => 'Subject Offering import preview generated successfully.',
            'data' => $result,
        ]);
    }
    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:xlsx',
                'max:5120',
            ],
        ]);

        $result = $this->importService->import(
            $request->file('file')
        );

        return response()->json([
            'message' => $result['imported']
                ? 'Subject Offering import completed successfully.'
                : 'Import cancelled. No data was inserted because some rows contain errors.',
            'data' => $result,
        ], $result['imported'] ? 200 : 422);
    }
}
