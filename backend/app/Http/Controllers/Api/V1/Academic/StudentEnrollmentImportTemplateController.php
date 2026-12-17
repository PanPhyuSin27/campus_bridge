<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Exports\Academic\StudentEnrollmentImportTemplateExport;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Major;
use App\Models\Semester;
use App\Models\YearLevel;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StudentEnrollmentImportTemplateController extends Controller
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
        ];

        return Excel::download(
            new StudentEnrollmentImportTemplateExport($options),
            'student_enrollment_import_template.xlsx'
        );
    }
}
