<?php

namespace App\Services\Admin;

use App\Models\AcademicYear;
use App\Models\Major;
use App\Models\Semester;
use App\Models\SubjectOffering;
use App\Models\YearLevel;
use App\Services\Admin\UserManagementService;
use App\Support\CampusConstants;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

class StudentBulkImportService
{
    private const REQUIRED_HEADERS = [
        'name',
        'email_username',
        'roll_number',
        'academic_year',
        'year_level',
        'major_code',
        'semester',
        'status',
    ];

    public function __construct(
        private UserManagementService $userService
    ) {}

    /**
     * Preview Excel data without saving students.
     */
    public function preview(UploadedFile $file): array
    {
        $analysis = $this->analyze($file);

        $rows = $analysis['rows'];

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


    /**
     * Revalidate Excel data and import all rows atomically.
     */
    public function confirm(UploadedFile $file): array
    {
        $analysis = $this->analyze($file);
        $rows = $analysis['rows'];

        // Reject the entire import if any row is invalid.
        $failed = [];

        foreach ($rows as $row) {
            if (! empty($row['errors'])) {
                $failed[] = [
                    'row_number' => $row['row_number'],
                    'name' => $row['data']['name'] ?? null,
                    'errors' => $row['errors'],
                ];
            }
        }

        if (! empty($failed)) {
            return [
                'total_rows' => count($rows),
                'imported_count' => 0,
                'failed_count' => count($failed),
                'imported' => [],
                'failed' => $failed,
            ];
        }

        if (empty($rows)) {
            throw ValidationException::withMessages([
                'file' => 'No student data found in the Excel file.',
            ]);
        }

        $currentRow = null;

        try {
            // All students and enrollments are saved in one transaction.
            $imported = DB::transaction(function () use ($rows, &$currentRow) {
                $imported = [];

                foreach ($rows as $row) {
                    $currentRow = $row;
                    $data = $row['resolved'];

                    $result = $this->userService->createStudentWithEnrollment([
                        'name' => $data['name'],
                        'email' => $data['email'],
                        'student_number' => $data['student_number'],
                        'password' => CampusConstants::DEFAULT_STUDENT_PASSWORD,
                        'academic_year_id' => $data['academic_year_id'],
                        'year_level_id' => $data['year_level_id'],
                        'major_id' => $data['major_id'],
                        'semester_id' => $data['semester_id'],
                        'status' => $data['status'],
                    ]);

                    $imported[] = [
                        'row_number' => $row['row_number'],
                        'student_id' => $result['student']->id,
                        'name' => $data['name'],
                        'email' => $data['email'],
                        'student_number' => $data['student_number'],
                    ];
                }

                return $imported;
            });

            return [
                'total_rows' => count($rows),
                'imported_count' => count($imported),
                'failed_count' => 0,
                'imported' => $imported,
                'failed' => [],
            ];
        } catch (Throwable $exception) {
            // DB::transaction automatically rolls back all inserted records.
            Log::error('Student bulk import failed. Entire import rolled back.', [
                'row_number' => $currentRow['row_number'] ?? null,
                'exception' => $exception->getMessage(),
            ]);

            $errors = [];

            if ($exception instanceof ValidationException) {
                foreach ($exception->errors() as $messages) {
                    foreach ($messages as $message) {
                        $errors[] = $message;
                    }
                }
            }

            if (empty($errors)) {
                $errors[] = 'Unable to import students. All changes have been rolled back.';
            }

            return [
                'total_rows' => count($rows),
                'imported_count' => 0,
                'failed_count' => 1,
                'imported' => [],
                'failed' => [
                    [
                        'row_number' => $currentRow['row_number'] ?? null,
                        'name' => $currentRow['data']['name'] ?? null,
                        'errors' => $errors,
                    ],
                ],
            ];
        }
    }


    /**
     * Read and validate all Excel rows.
     */
    private function analyze(UploadedFile $file): array
    {
        try {
            $spreadsheet = IOFactory::load($file->getRealPath());

            $sheet = $spreadsheet->getSheetByName('Students');

            if (! $sheet) {
                throw ValidationException::withMessages([
                    'file' => 'The Excel file must contain a Students sheet.',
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

        $headerMap = array_flip($headers);

        $rows = [];
        $seenEmails = [];
        $seenStudentNumbers = [];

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

            $name = $raw['name'];
            $emailUsername = $raw['email_username'];
            $rollNumber = $raw['roll_number'];

            $email = $emailUsername . CampusConstants::UNIVERSITY_EMAIL_DOMAIN;

            $studentNumber = CampusConstants::ROLL_NUMBER_PREFIX . $rollNumber;

            // Name validation.
            if ($name === '') {
                $errors[] = 'Name is required.';
            } elseif (mb_strlen($name) > 120) {
                $errors[] = 'Name must not exceed 120 characters.';
            }

            // Email validation.
            if ($emailUsername === '') {
                $errors[] = 'Email username is required.';
            } elseif (str_contains($emailUsername, '@')) {
                $errors[] = 'Enter only the email username without @gmail.com.';
            } elseif (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Invalid email username.';
            } elseif (mb_strlen($email) > 255) {
                $errors[] = 'Email must not exceed 255 characters.';
            } else {
                $emailKey = strtolower($email);

                if (isset($seenEmails[$emailKey])) {
                    $errors[] = 'Duplicate email found in the Excel file.';
                } else {
                    $seenEmails[$emailKey] = true;
                }

                if (DB::table('users')->where('email', $email)->exists()) {
                    $errors[] = 'This email already exists.';
                }
            }

            // Roll number validation.
            if ($rollNumber === '') {
                $errors[] = 'Roll number is required.';
            } elseif (! preg_match('/^\d+$/', $rollNumber)) {
                $errors[] = 'Roll number must contain digits only.';
            } elseif (mb_strlen($studentNumber) > 50) {
                $errors[] = 'Roll number is too long.';
            } else {
                if (isset($seenStudentNumbers[$studentNumber])) {
                    $errors[] = 'Duplicate roll number found in the Excel file.';
                } else {
                    $seenStudentNumbers[$studentNumber] = true;
                }

                if (
                    DB::table('student_profiles')
                    ->where('student_number', $studentNumber)
                    ->exists()
                ) {
                    $errors[] = 'This roll number already exists.';
                }
            }

            // Academic year.
            $academicYear = AcademicYear::query()
                ->where('name', $raw['academic_year'])
                ->where('is_active', true)
                ->first();

            if (! $academicYear) {
                $errors[] = 'Invalid or inactive academic year.';
            }

            // Year level.
            $yearLevel = YearLevel::query()
                ->where('name', $raw['year_level'])
                ->first();

            if (! $yearLevel) {
                $errors[] = 'Invalid year level.';
            }

            // Major.
            $major = Major::query()
                ->where('code', $raw['major_code'])
                ->first();

            if (! $major) {
                $errors[] = 'Invalid major code.';
            }

            // Semester.
            $semester = Semester::query()
                ->where('name', $raw['semester'])
                ->first();

            if (! $semester) {
                $errors[] = 'Invalid semester.';
            }

            // Enrollment status.
            $status = strtolower($raw['status']);

            $allowedStatuses = [
                'active',
                'completed',
                'withdrawn',
                'suspended',
            ];

            if (! in_array($status, $allowedStatuses, true)) {
                $errors[] = 'Invalid status.';
            }

            // Subject offering combination.
            if (
                $academicYear &&
                $yearLevel &&
                $major &&
                $semester
            ) {
                $offeringExists = SubjectOffering::query()
                    ->where('academic_year_id', $academicYear->id)
                    ->where('year_level_id', $yearLevel->id)
                    ->where('major_id', $major->id)
                    ->where('semester_id', $semester->id)
                    ->exists();

                if (! $offeringExists) {
                    $errors[] = 'No matching subject offering exists for this academic combination.';
                }
            }

            $rows[] = [
                'row_number' => $rowNumber,
                'data' => [
                    'name' => $name,
                    'email_username' => $emailUsername,
                    'email' => $email,
                    'roll_number' => $rollNumber,
                    'student_number' => $studentNumber,
                    'academic_year' => $raw['academic_year'],
                    'year_level' => $raw['year_level'],
                    'major_code' => $raw['major_code'],
                    'semester' => $raw['semester'],
                    'status' => $status,
                ],
                'errors' => array_values(array_unique($errors)),
                'resolved' => [
                    'name' => $name,
                    'email' => $email,
                    'student_number' => $studentNumber,
                    'academic_year_id' => $academicYear?->id,
                    'year_level_id' => $yearLevel?->id,
                    'major_id' => $major?->id,
                    'semester_id' => $semester?->id,
                    'status' => $status,
                ],
            ];
        }

        return [
            'rows' => $rows,
        ];
    }
}
