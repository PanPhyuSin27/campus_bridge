<?php

namespace App\Http\Controllers\Api\V1\Admin\Student;

use App\Http\Controllers\Controller;
use App\Services\Admin\StudentBulkImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StudentImportController extends Controller
{
    public function __construct(
        private StudentBulkImportService $importService
    ) {}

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
            'message' => 'Student import preview generated successfully.',
            'data' => $result,
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:xlsx',
                'max:5120',
            ],
        ]);

        $result = $this->importService->confirm(
            $request->file('file')
        );

        return response()->json([
            'message' => 'Student import process completed.',
            'data' => $result,
        ]);
    }
    public function errorReport(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:5120'],
        ]);

        $path = $this->importService->generateErrorReport(
            $request->file('file')
        );

        return response()
            ->download($path, 'student_import_error_report.xlsx')
            ->deleteFileAfterSend(true);
    }
}
