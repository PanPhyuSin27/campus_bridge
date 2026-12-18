<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Controller;
use App\Services\Academic\StudentEnrollmentBulkImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StudentEnrollmentImportController extends Controller
{
    public function __construct(
        private readonly StudentEnrollmentBulkImportService $importService
    ) {}

    /**
     * Preview student enrollment Excel data.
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
            'success' => true,
            'message' => 'Student enrollment preview completed.',
            'data' => $result,
        ]);
    }

    /**
     * Import student enrollment Excel data.
     */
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
            'success' => $result['imported'],
            'message' => $result['imported']
                ? 'Student enrollments imported successfully.'
                : 'Import cancelled because validation errors were found.',
            'data' => $result,
        ]);
    }

    /**
     * Download Excel error report.
     */
    public function downloadErrorReport(
        Request $request
    ): BinaryFileResponse {
        $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:xlsx',
                'max:5120',
            ],
        ]);

        $path = $this->importService
            ->generateErrorReportForDownload(
                $request->file('file')
            );

        return response()->download(
            $path,
            'student_enrollment_error_report.xlsx'
        )->deleteFileAfterSend(true);
    }
}
