<?php

namespace App\Exports\Admin;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class StudentTemplateSheet implements
    FromArray,
    WithHeadings,
    WithTitle,
    ShouldAutoSize
{
    public function title(): string
    {
        return 'Students';
    }

    public function headings(): array
    {
        return [
            'name',
            'email_username',
            'roll_number',
            'academic_year',
            'year_level',
            'major_code',
            'semester',
            'status',
        ];
    }

    public function array(): array
    {
        // Blank row for the admin to start entering data.
        return [
            array_fill(0, 8, null),
        ];
    }
}
