<?php

namespace App\Exports\Academic;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class StudentEnrollmentImportTemplateExport implements
    Export,
    WithMultipleSheets
{
    public function __construct(
        private readonly array $options
    ) {}

    public function sheets(): array
    {
        return [
            new StudentEnrollmentTemplateSheet(),
            new StudentEnrollmentTemplateDropdownSheet(
                $this->options
            ),
        ];
    }
}
