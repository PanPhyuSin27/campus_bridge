<?php

namespace App\Exports\Academic;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class StudentEnrollmentTemplateSheet implements
    FromArray,
    WithHeadings,
    WithTitle,
    ShouldAutoSize
{
    public function title(): string
    {
        return 'StudentEnrollments';
    }

    public function headings(): array
    {
        return [
            'student_number',
            'academic_year',
            'year_level',
            'major_code',
            'semester',
            'status',
        ];
    }

    public function array(): array
    {
        return [
            array_fill(0, 6, null),
        ];
    }
}
