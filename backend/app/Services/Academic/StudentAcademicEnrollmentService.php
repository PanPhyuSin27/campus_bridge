<?php

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Models\StudentAcademicEnrollment;
use App\Models\SubjectOffering;
use App\Repositories\Contracts\Academic\StudentAcademicEnrollmentRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentAcademicEnrollmentService
{
    public function __construct(
        protected StudentAcademicEnrollmentRepositoryInterface $enrollmentRepository
    ) {}

    /**
     * Get all student academic enrollments with pagination and filters.
     */
    public function getAll(array $filters = []): LengthAwarePaginator
    {
        return $this->enrollmentRepository->getAll($filters);
    }

    /**
     * Find student academic enrollment by ID.
     */
    public function findById(int $id): ?StudentAcademicEnrollment
    {
        return $this->enrollmentRepository->findById($id);
    }

    /**
     * Validate that the academic year is active.
     */
    private function validateActiveAcademicYear(int $academicYearId): void
    {
        $academicYear = AcademicYear::find($academicYearId);

        if (!$academicYear) {
            throw ValidationException::withMessages([
                'academic_year_id' => [
                    'The selected academic year does not exist.'
                ],
            ]);
        }

        if (!$academicYear->is_active) {
            throw ValidationException::withMessages([
                'academic_year_id' => [
                    'Cannot enroll because the academic year is inactive.'
                ],
            ]);
        }
    }

    /**
     * Validate that subject offerings exist for the selected
     * academic year, year level, major and semester.
     */
    private function validateAvailableSubjectOfferings(
        array $data
    ): void {
        $offeringExists = SubjectOffering::query()
            ->where('academic_year_id', $data['academic_year_id'])
            ->where('year_level_id', $data['year_level_id'])
            ->where('major_id', $data['major_id'])
            ->where('semester_id', $data['semester_id'])
            ->exists();

        if (!$offeringExists) {
            throw ValidationException::withMessages([
                'semester_id' => [
                    'Cannot enroll this student because no subject offerings are available for the selected academic year, year level, major and semester. Please create subject offerings first.'
                ],
            ]);
        }
    }

    /**
     * Validate the complete enrollment academic setup.
     */
    private function validateEnrollmentSetup(array $data): void
    {
        $this->validateActiveAcademicYear(
            (int) $data['academic_year_id']
        );

        $this->validateAvailableSubjectOfferings($data);
    }

    /**
     * Create a new student academic enrollment.
     */
    public function create(array $data): StudentAcademicEnrollment
    {
        return DB::transaction(function () use ($data) {

            // Validate academic setup before creating enrollment.
            $this->validateEnrollmentSetup($data);

            return $this->enrollmentRepository->create($data);
        });
    }

    /**
     * Update an existing student academic enrollment.
     */
    public function update(
        StudentAcademicEnrollment $enrollment,
        array $data
    ): StudentAcademicEnrollment {
        return DB::transaction(function () use ($enrollment, $data) {

            // Merge existing enrollment data with incoming changes.
            $validationData = [
                'academic_year_id' => $data['academic_year_id']
                    ?? $enrollment->academic_year_id,

                'year_level_id' => $data['year_level_id']
                    ?? $enrollment->year_level_id,

                'major_id' => $data['major_id']
                    ?? $enrollment->major_id,

                'semester_id' => $data['semester_id']
                    ?? $enrollment->semester_id,
            ];

            // Validate the entire academic combination.
            $this->validateEnrollmentSetup($validationData);

            return $this->enrollmentRepository->update(
                $enrollment,
                $data
            );
        });
    }

    /**
     * Complete all active student academic enrollments.
     */
    public function completeAll(): int
    {
        return DB::transaction(function () {
            return StudentAcademicEnrollment::query()
                ->where('status', 'active')
                ->update([
                    'status' => 'completed',
                ]);
        });
    }

    /**
     * Delete a student academic enrollment.
     */
    public function delete(StudentAcademicEnrollment $enrollment): bool
    {
        return DB::transaction(function () use ($enrollment) {

            return $this->enrollmentRepository->delete($enrollment);
        });
    }
}