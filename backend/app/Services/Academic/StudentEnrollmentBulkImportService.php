<?php

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Models\Major;
use App\Models\Semester;
use App\Models\StudentAcademicEnrollment;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Models\YearLevel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use Throwable;

class StudentEnrollmentBulkImportService
{
    private const REQUIRED_HEADERS = [
        'student_number',
        'academic_year',
        'year_level',
        'major_code',
        'semester',
        'status',
    ];

    private const ALLOWED_STATUSES = [
        'active',
        'completed',
        'withdrawn',
        'suspended',
    ];

    /**
     * Preview Excel rows without saving anything.
     */
    public function preview(UploadedFile $file): array
    {
        $rows = $this->analyze($file);

        $validCount = count(array_filter(
            $rows,
            fn ($row) => empty($row['errors'])
        ));

        return [
            'total_rows' => count($rows),
            'valid_rows' => $validCount,
            'invalid_rows' => count($rows) - $validCount,
            'rows' => $rows,
        ];
    }

    /**
     * Generate an Excel error report.
     */
    public function generateErrorReportForDownload(
        UploadedFile $file
    ): string {
        $rows = $this->analyze($file);

        $invalidRows = array_values(array_filter(
            $rows,
            fn ($row) => ! empty($row['errors'])
        ));

        if (count($invalidRows) === 0) {
            throw ValidationException::withMessages([
                'file' => 'No validation errors found. An error report is not available.',
            ]);
        }

        return $this->generateErrorReport($file, $rows);
    }

    /**
     * Add one validation error.
     */
    private function addRowError(
        array &$errors,
        array &$errorDetails,
        string $column,
        mixed $value,
        string $message
    ): void {
        $errors[] = $message;

        $errorDetails[] = [
            'column' => $column,
            'value' => (string) $value,
            'message' => $message,
        ];
    }

    /**
     * Add an error affecting the enrollment combination.
     */
    private function addCombinationError(
        array &$errors,
        array &$errorDetails,
        array $raw,
        string $message
    ): void {
        foreach ([
            'student_number',
            'academic_year',
            'year_level',
            'major_code',
            'semester',
        ] as $column) {
            $this->addRowError(
                $errors,
                $errorDetails,
                $column,
                $raw[$column],
                $message
            );
        }
    }

    /**
     * Generate an Excel file containing the original sheet and Error Report.
     */
    private function generateErrorReport(
        UploadedFile $file,
        array $rows
    ): string {
        $spreadsheet = IOFactory::load($file->getRealPath());

        $sheet = $spreadsheet->getSheetByName('StudentEnrollments');

        if (! $sheet) {
            throw ValidationException::withMessages([
                'file' => 'The Excel file must contain a StudentEnrollments sheet.',
            ]);
        }

        $headerValues = $sheet->rangeToArray(
            'A1:' . $sheet->getHighestColumn() . '1',
            null,
            true,
            true,
            false
        );

        $headers = array_map(
            fn ($value) => strtolower(trim((string) $value)),
            $headerValues[0] ?? []
        );

        $headerMap = array_flip($headers);

        $oldReport = $spreadsheet->getSheetByName('Error Report');

        if ($oldReport) {
            $spreadsheet->removeSheetByIndex(
                $spreadsheet->getIndex($oldReport)
            );
        }

        $report = $spreadsheet->createSheet();
        $report->setTitle('Error Report');

        $report->fromArray([
            ['Excel Row', 'Column', 'Invalid Data', 'Error Reason'],
        ]);

        $report->getStyle('A1:D1')->getFont()->setBold(true);

        $report->getStyle('A1:D1')->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()
            ->setARGB('FFD9EAF7');

        $reportRow = 2;

        foreach ($rows as $row) {
            foreach ($row['error_details'] ?? [] as $detail) {
                $columnName = $detail['column'];

                if (! isset($headerMap[$columnName])) {
                    continue;
                }

                $columnIndex = $headerMap[$columnName] + 1;

                $cellCoordinate = Coordinate::stringFromColumnIndex(
                    $columnIndex
                ) . $row['row_number'];

                $sheet->getStyle($cellCoordinate)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()
                    ->setARGB('FFFFC7CE');

                $report->fromArray([
                    [
                        $row['row_number'],
                        $columnName,
                        $detail['value'],
                        $detail['message'],
                    ],
                ], null, 'A' . $reportRow);

                $reportRow++;
            }
        }

        $report->freezePane('A2');

        $report->setAutoFilter(
            'A1:D' . max(1, $report->getHighestRow())
        );

        foreach (range('A', 'D') as $column) {
            $report->getColumnDimension($column)->setAutoSize(true);
        }

        $path = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'student_enrollment_error_report_'
            . uniqid()
            . '.xlsx';

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $writer->save($path);

        $spreadsheet->disconnectWorksheets();

        return $path;
    }

    /**
     * Import validated student enrollment rows.
     *
     * This creates new enrollment records only.
     * It never creates or updates student accounts or old enrollments.
     */
    public function import(UploadedFile $file): array
    {
        $rows = $this->analyze($file);

        $validRows = array_values(array_filter(
            $rows,
            fn ($row) => empty($row['errors'])
        ));

        $invalidRows = array_values(array_filter(
            $rows,
            fn ($row) => ! empty($row['errors'])
        ));

        if (count($invalidRows) > 0) {
            return [
                'imported' => false,
                'total_rows' => count($rows),
                'valid_rows' => count($validRows),
                'invalid_rows' => count($invalidRows),
                'enrollments_created' => 0,
                'skipped_rows' => $invalidRows,
            ];
        }

        $createdCount = DB::transaction(function () use ($validRows) {
            $created = 0;

            foreach ($validRows as $row) {
                $resolved = $row['resolved'];

                // Recheck duplicate enrollment before inserting.
                $exists = StudentAcademicEnrollment::query()
                    ->where('user_id', $resolved['user_id'])
                    ->where('academic_year_id', $resolved['academic_year_id'])
                    ->where('semester_id', $resolved['semester_id'])
                    ->exists();

                if ($exists) {
                    throw ValidationException::withMessages([
                        'file' => "An enrollment already exists for Excel row {$row['row_number']}.",
                    ]);
                }

                // Recheck the subject offering combination.
                $offeringExists = SubjectOffering::query()
                    ->where('academic_year_id', $resolved['academic_year_id'])
                    ->where('year_level_id', $resolved['year_level_id'])
                    ->where('major_id', $resolved['major_id'])
                    ->where('semester_id', $resolved['semester_id'])
                    ->exists();

                if (! $offeringExists) {
                    throw ValidationException::withMessages([
                        'file' => "No matching subject offering exists for Excel row {$row['row_number']}.",
                    ]);
                }

                StudentAcademicEnrollment::create([
                    'user_id' => $resolved['user_id'],
                    'academic_year_id' => $resolved['academic_year_id'],
                    'year_level_id' => $resolved['year_level_id'],
                    'major_id' => $resolved['major_id'],
                    'semester_id' => $resolved['semester_id'],
                    'status' => $resolved['status'],
                ]);

                $created++;
            }

            return $created;
        });

        return [
            'imported' => true,
            'total_rows' => count($rows),
            'valid_rows' => count($validRows),
            'invalid_rows' => 0,
            'enrollments_created' => $createdCount,
            'skipped_rows' => [],
        ];
    }

    /**
     * Read and validate Excel rows.
     */
    private function analyze(UploadedFile $file): array
    {
        try {
            $spreadsheet = IOFactory::load($file->getRealPath());

            $sheet = $spreadsheet->getSheetByName('StudentEnrollments');

            if (! $sheet) {
                throw ValidationException::withMessages([
                    'file' => 'The Excel file must contain a StudentEnrollments sheet.',
                ]);
            }

            $data = $sheet->toArray(null, true, true, false);

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'file' => 'Unable to read the Excel file. Please upload a valid .xlsx template.',
            ]);
        }

        if (empty($data)) {
            throw ValidationException::withMessages([
                'file' => 'The Excel file is empty.',
            ]);
        }

        $headers = array_map(
            fn ($value) => strtolower(trim((string) $value)),
            $data[0]
        );

        foreach (self::REQUIRED_HEADERS as $requiredHeader) {
            if (! in_array($requiredHeader, $headers, true)) {
                throw ValidationException::withMessages([
                    'file' => "Missing required column: {$requiredHeader}",
                ]);
            }
        }

        if (count($headers) !== count(array_unique($headers))) {
            throw ValidationException::withMessages([
                'file' => 'The Excel file contains duplicate column headings.',
            ]);
        }

        $headerMap = array_flip($headers);

        // Read non-empty rows first.
        $rawRows = [];

        foreach (array_slice($data, 1, null, true) as $index => $values) {
            $raw = [];

            foreach (self::REQUIRED_HEADERS as $header) {
                $columnIndex = $headerMap[$header];

                $raw[$header] = trim(
                    (string) ($values[$columnIndex] ?? '')
                );
            }

            if (empty(array_filter($raw, fn ($value) => $value !== ''))) {
                continue;
            }

            $rawRows[] = [
                'row_number' => $index + 1,
                'data' => $raw,
            ];
        }

        // Load lookup data once.
        $academicYears = AcademicYear::query()
            ->where('is_active', true)
            ->get()
            ->keyBy('name');

        $yearLevels = YearLevel::query()
            ->get()
            ->keyBy('name');

        $majors = Major::query()
            ->get()
            ->keyBy('code');

        $semesters = Semester::query()
            ->get()
            ->keyBy('name');

        // Load existing student accounts matching the uploaded student numbers.
        $studentNumbers = collect($rawRows)
            ->pluck('data.student_number')
            ->filter()
            ->unique()
            ->values();

        $students = User::query()
            ->where('role', 'student')
            ->whereHas('studentProfile', function ($query) use ($studentNumbers) {
                $query->whereIn('student_number', $studentNumbers);
            })
            ->with('studentProfile')
            ->get()
            ->keyBy(fn ($user) => $user->studentProfile?->student_number);

        $rows = [];

        // Prevent duplicate enrollment combinations in the same workbook.
        $seenEnrollments = [];

        foreach ($rawRows as $item) {
            $rowNumber = $item['row_number'];
            $raw = $item['data'];

            $errors = [];
            $errorDetails = [];

            // Student number validation.
            $studentNumber = $raw['student_number'];

            if ($studentNumber === '') {
                $this->addRowError(
                    $errors,
                    $errorDetails,
                    'student_number',
                    $studentNumber,
                    'Student number is required.'
                );
            }

            $student = $studentNumber !== ''
                ? $students->get($studentNumber)
                : null;

            if ($studentNumber !== '' && ! $student) {
                $this->addRowError(
                    $errors,
                    $errorDetails,
                    'student_number',
                    $studentNumber,
                    'Student number does not belong to an existing student account.'
                );
            }

            // Academic year validation.
            $academicYear = $academicYears->get($raw['academic_year']);

            if (! $academicYear) {
                $this->addRowError(
                    $errors,
                    $errorDetails,
                    'academic_year',
                    $raw['academic_year'],
                    'Invalid or inactive academic year.'
                );
            }

            // Year level validation.
            $yearLevel = $yearLevels->get($raw['year_level']);

            if (! $yearLevel) {
                $this->addRowError(
                    $errors,
                    $errorDetails,
                    'year_level',
                    $raw['year_level'],
                    'Invalid year level.'
                );
            }

            // Major validation.
            $major = $majors->get($raw['major_code']);

            if (! $major) {
                $this->addRowError(
                    $errors,
                    $errorDetails,
                    'major_code',
                    $raw['major_code'],
                    'Invalid major code.'
                );
            }

            // Semester validation.
            $semester = $semesters->get($raw['semester']);

            if (! $semester) {
                $this->addRowError(
                    $errors,
                    $errorDetails,
                    'semester',
                    $raw['semester'],
                    'Invalid semester.'
                );
            }

            // Blank status defaults to active.
            $status = strtolower($raw['status'] ?: 'active');

            if (! in_array($status, self::ALLOWED_STATUSES, true)) {
                $this->addRowError(
                    $errors,
                    $errorDetails,
                    'status',
                    $raw['status'],
                    'Invalid status. Allowed values: active, completed, withdrawn, suspended.'
                );
            }

            if (
                $student &&
                $academicYear &&
                $yearLevel &&
                $major &&
                $semester
            ) {
                $enrollmentKey = implode('|', [
                    $student->id,
                    $academicYear->id,
                    $semester->id,
                ]);

                if (isset($seenEnrollments[$enrollmentKey])) {
                    $this->addCombinationError(
                        $errors,
                        $errorDetails,
                        $raw,
                        'Duplicate student enrollment found in the Excel file.'
                    );
                } else {
                    $seenEnrollments[$enrollmentKey] = true;
                }

                // Check existing enrollment in the database.
                $enrollmentExists = StudentAcademicEnrollment::query()
                    ->where('user_id', $student->id)
                    ->where('academic_year_id', $academicYear->id)
                    ->where('semester_id', $semester->id)
                    ->exists();

                if ($enrollmentExists) {
                    $this->addCombinationError(
                        $errors,
                        $errorDetails,
                        $raw,
                        'This student already has an enrollment for this academic year and semester.'
                    );
                }

                // Require an exact matching subject offering combination.
                $offeringExists = SubjectOffering::query()
                    ->where('academic_year_id', $academicYear->id)
                    ->where('year_level_id', $yearLevel->id)
                    ->where('major_id', $major->id)
                    ->where('semester_id', $semester->id)
                    ->exists();

                if (! $offeringExists) {
                    $this->addCombinationError(
                        $errors,
                        $errorDetails,
                        $raw,
                        'No subject offerings are configured for this academic year, year level, major, and semester.'
                    );
                }
            }

            $rows[] = [
                'row_number' => $rowNumber,
                'data' => $raw,
                'errors' => array_values(array_unique($errors)),
                'error_details' => $errorDetails,
                'resolved' => [
                    'user_id' => $student?->id,
                    'academic_year_id' => $academicYear?->id,
                    'year_level_id' => $yearLevel?->id,
                    'major_id' => $major?->id,
                    'semester_id' => $semester?->id,
                    'status' => $status,
                ],
            ];
        }

        return $rows;
    }
}
