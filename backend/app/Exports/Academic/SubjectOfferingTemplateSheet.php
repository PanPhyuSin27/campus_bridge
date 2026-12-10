<?php

namespace App\Exports\Academic;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class SubjectOfferingTemplateSheet implements
    FromArray,
    WithHeadings,
    WithTitle,
    ShouldAutoSize
{
    public function title(): string
    {
        return 'SubjectOfferings';
    }

    public function headings(): array
    {
        return [
            'subject_code',
            'subject_name',
            'academic_year',
            'year_level',
            'major_code',
            'semester',
        ];
    }

    public function array(): array
    {
        return [
            array_fill(0, 6, null),
        ];
    }
}
