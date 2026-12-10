<?php

namespace App\Exports\Admin;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class StudentImportTemplateExport implements Export, WithMultipleSheets
{
    public function __construct(
        private readonly array $options
    ) {}

    public function sheets(): array
    {
        return [
            new StudentTemplateSheet(),
            new StudentTemplateDropdownSheet($this->options),
        ];
    }
}
