<?php

namespace Database\Seeders;

use App\Models\StudentAcademicEnrollment;
use App\Models\StudentProfile;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Support\CampusConstants;
use Illuminate\Database\Seeder;
use RuntimeException;

class DemoUsersSeeder extends Seeder
{
    /**
     * Create repeatable local accounts with valid student relationships.
     */
    public function run(): void
    {
        $offering = SubjectOffering::query()->orderBy('id')->first();

        if ($offering === null) {
            throw new RuntimeException(
                'Create at least one subject offering before running DemoUsersSeeder.'
            );
        }

        User::query()->updateOrCreate(
            ['email' => 'demo.admin@ucspyay.edu.mm'],
            [
                'name' => 'CampusBridge Demo Admin',
                'password' => CampusConstants::DEFAULT_STUDENT_PASSWORD,
                'role' => 'admin',
                'status' => 'active',
                'email_verified_at' => now(),
            ],
        );

        foreach ($this->students() as $student) {
            $user = User::query()->updateOrCreate(
                ['email' => $student['email']],
                [
                    'name' => $student['name'],
                    'password' => CampusConstants::DEFAULT_STUDENT_PASSWORD,
                    'role' => 'student',
                    'status' => 'active',
                    'email_verified_at' => now(),
                ],
            );

            StudentProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                ['student_number' => $student['student_number']],
            );

            StudentAcademicEnrollment::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'academic_year_id' => $offering->academic_year_id,
                    'semester_id' => $offering->semester_id,
                ],
                [
                    'year_level_id' => $offering->year_level_id,
                    'major_id' => $offering->major_id,
                    'status' => 'active',
                ],
            );
        }
    }

    /**
     * @return list<array{name: string, email: string, student_number: string}>
     */
    private function students(): array
    {
        $students = [];

        for ($number = 1; $number <= 8; $number++) {
            $sequence = str_pad((string) $number, 2, '0', STR_PAD_LEFT);

            $students[] = [
                'name' => "Demo Student {$sequence}",
                'email' => "demo.student{$sequence}".CampusConstants::UNIVERSITY_EMAIL_DOMAIN,
                'student_number' => CampusConstants::ROLL_NUMBER_PREFIX.str_pad(
                    (string) (900000 + $number),
                    6,
                    '0',
                    STR_PAD_LEFT,
                ),
            ];
        }

        return $students;
    }
}
