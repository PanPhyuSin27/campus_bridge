<?php

namespace App\Exports\Admin;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StudentTemplateDropdownSheet implements
    FromArray,
    WithHeadings,
    WithTitle,
    ShouldAutoSize,
    WithEvents
{
    public function __construct(
        private readonly array $options
    ) {}

    public function title(): string
    {
        return 'DropdownData';
    }

    public function headings(): array
    {
        return [
            'Academic Years',
            'Year Levels',
            'Major Codes',
            'Semesters',
            'Statuses',
        ];
    }

    public function array(): array
    {
        $columns = [
            $this->options['academic_years'],
            $this->options['year_levels'],
            $this->options['major_codes'],
            $this->options['semesters'],
            $this->options['statuses'],
        ];

        $maxRows = max(
            1,
            ...array_map('count', $columns)
        );

        $rows = [];

        for ($i = 0; $i < $maxRows; $i++) {
            $rows[] = [
                $columns[0][$i] ?? null,
                $columns[1][$i] ?? null,
                $columns[2][$i] ?? null,
                $columns[3][$i] ?? null,
                $columns[4][$i] ?? null,
            ];
        }

        return $rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $dropdownSheet = $event->sheet->getDelegate();
                $spreadsheet = $dropdownSheet->getParent();

                $studentsSheet = $spreadsheet->getSheetByName(
                    'Students'
                );

                if (!$studentsSheet) {
                    return;
                }

                // Academic Year: DropdownData column A
                $this->addDropdown(
                    $studentsSheet,
                    'D',
                    'A',
                    count($this->options['academic_years'])
                );

                // Year Level: DropdownData column B
                $this->addDropdown(
                    $studentsSheet,
                    'E',
                    'B',
                    count($this->options['year_levels'])
                );

                // Major Code: DropdownData column C
                $this->addDropdown(
                    $studentsSheet,
                    'F',
                    'C',
                    count($this->options['major_codes'])
                );

                // Semester: DropdownData column D
                $this->addDropdown(
                    $studentsSheet,
                    'G',
                    'D',
                    count($this->options['semesters'])
                );

                // Status: DropdownData column E
                $this->addDropdown(
                    $studentsSheet,
                    'H',
                    'E',
                    count($this->options['statuses'])
                );

                $studentsSheet->freezePane('A2');
                $studentsSheet->setAutoFilter('A1:H1');

                // Hide DropdownData sheet.
                $dropdownSheet->setSheetState(
                    Worksheet::SHEETSTATE_HIDDEN
                );
            },
        ];
    }

    private function addDropdown(
        Worksheet $sheet,
        string $column,
        string $sourceColumn,
        int $optionCount
    ): void {
        $lastRow = max(2, $optionCount + 1);

        for ($row = 2; $row <= 501; $row++) {
            $validation = new DataValidation();

            $validation->setType(
                DataValidation::TYPE_LIST
            );

            $validation->setErrorStyle(
                DataValidation::STYLE_STOP
            );

            $validation->setAllowBlank(true);
            $validation->setShowInputMessage(true);
            $validation->setShowErrorMessage(true);
            $validation->setShowDropDown(false);

            // Reference the hidden DropdownData sheet.
            $formula = sprintf(
                'DropdownData!$%s$2:$%s$%d',
                $sourceColumn,
                $sourceColumn,
                $lastRow
            );

            // INDIRECT converts the sheet reference into a valid list range.
            $validation->setFormula1(
                '=INDIRECT("' . $formula . '")'
            );

            $validation->setPromptTitle(
                'Select an option'
            );

            $validation->setPrompt(
                'Please select a value from the dropdown list.'
            );

            $validation->setErrorTitle(
                'Invalid value'
            );

            $validation->setError(
                'Please select a value from the provided list.'
            );

            $sheet->setDataValidation(
                $column . $row,
                $validation
            );
            $validation->setType(
                DataValidation::TYPE_LIST
            );

            $validation->setErrorStyle(
                DataValidation::STYLE_STOP
            );

            $validation->setAllowBlank(true);
            $validation->setShowInputMessage(true);
            $validation->setShowErrorMessage(true);

            // Show the in-cell dropdown arrow.
            $validation->setShowDropDown(false);
        }
    }
}
