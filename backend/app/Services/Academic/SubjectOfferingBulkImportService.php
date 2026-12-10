<?php

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Models\Major;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\YearLevel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

class SubjectOfferingBulkImportService
{
    private const REQUIRED_HEADERS = [
        'subject_code',
        'subject_name',
        'academic_year',
        'year_level',
        'major_code',
        'semester',
    ];

    /**
     * Preview Excel rows without saving anything.
     */
    public function preview(UploadedFile $file): array
    {
        $rows = $this->analyze($file);

        $validCount = count(array_filter(
            $rows,
            fn($row) => empty($row['errors'])
        ));

        return [
            'total_rows' => count($rows),
            'valid_rows' => $validCount,
            'invalid_rows' => count($rows) - $validCount,
            'rows' => $rows,
        ];
    }

    public function import(UploadedFile $file): array
    {
        // Re-validate the Excel file before importing.
        $rows = $this->analyze($file);

        $validRows = array_values(array_filter(
            $rows,
            fn($row) => empty($row['errors'])
        ));

        $invalidRows = array_values(array_filter(
            $rows,
            fn($row) => ! empty($row['errors'])
        ));
        // If any row is invalid, cancel the entire import.
        if (count($invalidRows) > 0) {
            return [
                'imported' => false,
                'total_rows' => count($rows),
                'valid_rows' => count($validRows),
                'invalid_rows' => count($invalidRows),
                'subjects_created' => 0,
                'offerings_created' => 0,
                'skipped_rows' => $invalidRows,
            ];
        }

        $result = DB::transaction(function () use ($validRows) {
            $subjectCache = [];
            $subjectsCreated = 0;
            $offeringsCreated = 0;

            foreach ($validRows as $row) {
                $resolved = $row['resolved'];

                $subjectCode = $resolved['subject_code'];
                $subjectName = $resolved['subject_name'];
                $subjectKey = strtolower($subjectCode);

                // Reuse the Subject if the same subject code was already processed.
                if (! isset($subjectCache[$subjectKey])) {
                    $subject = Subject::query()
                        ->where('subject_code', $subjectCode)
                        ->first();

                    if (! $subject) {
                        $subject = Subject::create([
                            'subject_code' => $subjectCode,
                            'subject_name' => $subjectName,
                        ]);

                        $subjectsCreated++;
                    }

                    if ($subject->subject_name !== $subjectName) {
                        throw ValidationException::withMessages([
                            'file' => "Subject code {$subjectCode} has a different subject name.",
                        ]);
                    }

                    $subjectCache[$subjectKey] = $subject;
                }

                $subject = $subjectCache[$subjectKey];

                // Check again to protect against changes after preview.
                $offeringExists = SubjectOffering::query()
                    ->where('academic_year_id', $resolved['academic_year_id'])
                    ->where('year_level_id', $resolved['year_level_id'])
                    ->where('major_id', $resolved['major_id'])
                    ->where('semester_id', $resolved['semester_id'])
                    ->where('subject_id', $subject->id)
                    ->exists();

                if ($offeringExists) {
                    throw ValidationException::withMessages([
                        'file' => "The subject offering in Excel row {$row['row_number']} already exists.",
                    ]);
                }

                SubjectOffering::create([
                    'academic_year_id' => $resolved['academic_year_id'],
                    'year_level_id' => $resolved['year_level_id'],
                    'major_id' => $resolved['major_id'],
                    'semester_id' => $resolved['semester_id'],
                    'subject_id' => $subject->id,
                ]);

                $offeringsCreated++;
            }

            return [
                'subjects_created' => $subjectsCreated,
                'offerings_created' => $offeringsCreated,
            ];
        });
        return [
            'imported' => true,
            'total_rows' => count($rows),
            'valid_rows' => count($validRows),
            'invalid_rows' => count($invalidRows),
            'subjects_created' => $result['subjects_created'],
            'offerings_created' => $result['offerings_created'],
            'skipped_rows' => $invalidRows,
        ];
    }

    /**
     * Read and validate Excel rows.
     */
    private function analyze(UploadedFile $file): array
    {
        try {
            $spreadsheet = IOFactory::load($file->getRealPath());

            $sheet = $spreadsheet->getSheetByName('SubjectOfferings');

            if (! $sheet) {
                throw ValidationException::withMessages([
                    'file' => 'The Excel file must contain a SubjectOfferings sheet.',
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
            fn($value) => strtolower(trim((string) $value)),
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

        // Load dropdown options once instead of querying for every row.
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

        $subjects = Subject::query()
            ->get()
            ->keyBy(fn($subject) => strtolower($subject->subject_code));

        $rows = [];

        // Track duplicate data inside the uploaded Excel file.
        $seenSubjectNames = [];
        $seenOfferings = [];

        foreach (array_slice($data, 1, null, true) as $index => $values) {
            $rowNumber = $index + 1;

            $raw = [];

            foreach (self::REQUIRED_HEADERS as $header) {
                $columnIndex = $headerMap[$header];

                $raw[$header] = trim(
                    (string) ($values[$columnIndex] ?? '')
                );
            }

            // Ignore completely empty rows.
            if (empty(array_filter($raw, fn($value) => $value !== ''))) {
                continue;
            }

            $errors = [];

            $subjectCode = $raw['subject_code'];
            $subjectName = $raw['subject_name'];

            // Subject code validation.
            if ($subjectCode === '') {
                $errors[] = 'Subject code is required.';
            } elseif (mb_strlen($subjectCode) > 30) {
                $errors[] = 'Subject code must not exceed 30 characters.';
            }

            // Subject name validation.
            if ($subjectName === '') {
                $errors[] = 'Subject name is required.';
            } elseif (mb_strlen($subjectName) > 150) {
                $errors[] = 'Subject name must not exceed 150 characters.';
            }

            $subjectKey = strtolower($subjectCode);

            // Check existing subject and repeated subject codes in Excel.
            $existingSubject = null;

            if ($subjectCode !== '' && mb_strlen($subjectCode) <= 30) {
                $existingSubject = $subjects->get($subjectKey);

                if (
                    $existingSubject &&
                    $existingSubject->subject_name !== $subjectName
                ) {
                    $errors[] = 'This subject code already exists with a different subject name.';
                }

                if (isset($seenSubjectNames[$subjectKey])) {
                    if ($seenSubjectNames[$subjectKey] !== $subjectName) {
                        $errors[] = 'The same subject code has different subject names in the Excel file.';
                    }
                } else {
                    $seenSubjectNames[$subjectKey] = $subjectName;
                }
            }

            // Academic year validation.
            $academicYear = $academicYears->get($raw['academic_year']);

            if (! $academicYear) {
                $errors[] = 'Invalid or inactive academic year.';
            }

            // Year level validation.
            $yearLevel = $yearLevels->get($raw['year_level']);

            if (! $yearLevel) {
                $errors[] = 'Invalid year level.';
            }

            // Major validation.
            $major = $majors->get($raw['major_code']);

            if (! $major) {
                $errors[] = 'Invalid major code.';
            }

            // Semester validation.
            $semester = $semesters->get($raw['semester']);

            if (! $semester) {
                $errors[] = 'Invalid semester.';
            }

            // Check existing offering and duplicate combinations in Excel.
            if (
                $subjectCode !== '' &&
                $academicYear &&
                $yearLevel &&
                $major &&
                $semester &&
                $existingSubject
            ) {
                $offeringKey = implode('|', [
                    $academicYear->id,
                    $yearLevel->id,
                    $major->id,
                    $semester->id,
                    $existingSubject->id,
                ]);

                if (isset($seenOfferings[$offeringKey])) {
                    $errors[] = 'Duplicate subject offering combination found in the Excel file.';
                } else {
                    $seenOfferings[$offeringKey] = true;
                }

                $offeringExists = SubjectOffering::query()
                    ->where('academic_year_id', $academicYear->id)
                    ->where('year_level_id', $yearLevel->id)
                    ->where('major_id', $major->id)
                    ->where('semester_id', $semester->id)
                    ->where('subject_id', $existingSubject->id)
                    ->exists();

                if ($offeringExists) {
                    $errors[] = 'This subject offering already exists.';
                }
            }

            $rows[] = [
                'row_number' => $rowNumber,

                'data' => $raw,

                'errors' => array_values(array_unique($errors)),

                'resolved' => [
                    'subject_id' => $existingSubject?->id,
                    'subject_code' => $subjectCode,
                    'subject_name' => $subjectName,
                    'academic_year_id' => $academicYear?->id,
                    'year_level_id' => $yearLevel?->id,
                    'major_id' => $major?->id,
                    'semester_id' => $semester?->id,
                ],
            ];
        }

        return $rows;
    }
}
