<?php

namespace App\Http\Controllers\Api\V1\Admin\Student;

use App\Exports\Admin\StudentImportTemplateExport;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Major;
use App\Models\Semester;
use App\Models\YearLevel;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StudentImportTemplateController extends Controller
{
    public function download(): BinaryFileResponse
    {
        $options = [
            'academic_years' => AcademicYear::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->pluck('name')
                ->toArray(),

            'year_levels' => YearLevel::query()
                ->orderBy('sort_order')
                ->pluck('name')
                ->toArray(),

            'major_codes' => Major::query()
                ->orderBy('code')
                ->pluck('code')
                ->toArray(),

            'semesters' => Semester::query()
                ->orderBy('sort_order')
                ->pluck('name')
                ->toArray(),

            'statuses' => [
                'active',
                'completed',
                'withdrawn',
                'suspended',
            ],
        ];

        return Excel::download(
            new StudentImportTemplateExport($options),
            'student_import_template.xlsx'
        );
    }
}
