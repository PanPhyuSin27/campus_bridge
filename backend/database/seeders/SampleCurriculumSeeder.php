<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Major;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\YearLevel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SampleCurriculumSeeder extends Seeder
{
    /**
     * Seed the supplied sample curriculum for First and Second Year.
     *
     * Year 2 sample courses are currently treated as common to CS and CT.
     * CST-101 is treated as one subject with the title "Digital Logic Design".
     */
    public function run(): void
    {
        $this->call(AcademicStructureSeeder::class);

        $academicYear = AcademicYear::query()
            ->where('name', '2026-2027')
            ->first();

        if ($academicYear === null) {
            throw new RuntimeException(
                'Academic year 2026-2027 must exist before running SampleCurriculumSeeder.'
            );
        }

        $yearLevels = YearLevel::query()
            ->whereIn('sort_order', [1, 2])
            ->get()
            ->keyBy('sort_order');
        $semesters = Semester::query()
            ->whereIn('sort_order', [1, 2])
            ->get()
            ->keyBy('sort_order');
        $majors = Major::query()
            ->whereIn('code', ['CST', 'CS', 'CT'])
            ->get()
            ->keyBy('code');

        DB::transaction(function () use ($academicYear, $yearLevels, $semesters, $majors): void {
            foreach ($this->curriculum() as [$yearOrder, $semesterOrder, $majorCodes, $subjectCode, $subjectName]) {
                $yearLevel = $yearLevels->get($yearOrder);
                $semester = $semesters->get($semesterOrder);

                if ($yearLevel === null || $semester === null) {
                    throw new RuntimeException('The required year level or semester is missing.');
                }

                $subject = Subject::query()->updateOrCreate(
                    ['subject_code' => $subjectCode],
                    ['subject_name' => $subjectName],
                );

                foreach ($majorCodes as $majorCode) {
                    $major = $majors->get($majorCode);

                    if ($major === null) {
                        throw new RuntimeException("The {$majorCode} major is missing.");
                    }

                    SubjectOffering::query()->updateOrCreate(
                        [
                            'academic_year_id' => $academicYear->id,
                            'year_level_id' => $yearLevel->id,
                            'major_id' => $major->id,
                            'semester_id' => $semester->id,
                            'subject_id' => $subject->id,
                        ],
                    );
                }
            }
        });
    }

    /**
     * @return list<array{int, int, list<string>, string, string}>
     */
    private function curriculum(): array
    {
        $firstYear = ['CST'];
        $upperYears = ['CS', 'CT'];

        return [
            [1, 1, $firstYear, 'IS-301', 'Basic Data Processing'],
            [1, 1, $firstYear, 'ITSM-101', 'Computer Application Techniques I (Microsoft Office 365)'],
            [1, 1, $firstYear, 'CM-101', 'Calculus'],
            [1, 1, $firstYear, 'Phys-101', 'Physics'],
            [1, 1, $firstYear, 'Eng-101', 'English'],
            [1, 1, $firstYear, 'Myan-101', 'Myanmar'],
            [1, 1, $firstYear, 'CS-101', 'Principle of IT'],

            [1, 2, $firstYear, 'Phys-102', 'Physics'],
            [1, 2, $firstYear, 'Myan-102', 'Myanmar'],
            [1, 2, $firstYear, 'CST-101', 'Digital Logic Design'],
            [1, 2, $firstYear, 'CM-201', 'Discrete Mathematics'],
            [1, 2, $firstYear, 'CST-511', 'Microcontroller Applications'],
            [1, 2, $firstYear, 'CST-412', 'Software Defined Network'],
            [1, 2, $firstYear, 'CS-201', 'Programming in C++'],

            [2, 1, $upperYears, 'CS-301', 'Data Structures & Algorithms'],
            [2, 1, $upperYears, 'CST-301', 'Computer Architecture and Organization'],
            [2, 1, $upperYears, 'CS-204', 'Programming in Python'],
            [2, 1, $upperYears, 'IS-201', 'Fundamental Database Management System'],
            [2, 1, $upperYears, 'Eng-201', 'English'],
            [2, 1, $upperYears, 'CM-102', 'Calculus II'],
            [2, 1, $upperYears, 'CS-202', 'Principle of Computer Science II'],
            [2, 1, $upperYears, 'CST-101', 'Digital Logic Design'],
            [2, 1, $upperYears, 'CS-801', 'IT Professionalism'],
            [2, 1, $upperYears, 'ITSM-201', 'Basic Web Development (HTML+CSS+JavaScript+jQuery)'],

            [2, 2, $upperYears, 'CM-103', 'Differential Equations and Numerical Analysis'],
            [2, 2, $upperYears, 'CST-311', 'Linux Fundamentals'],
            [2, 2, $upperYears, 'CST-401', 'Computer Network I'],
            [2, 2, $upperYears, 'ITSM-401', 'Financial and Digital Business Management'],
            [2, 2, $upperYears, 'IS-402', 'Information Security I'],
            [2, 2, $upperYears, 'IS-102', 'Data Modeling in Software Engineering'],
            [2, 2, $upperYears, 'CS-401', 'Operating Systems'],
            [2, 2, $upperYears, 'CS-501', 'Artificial Intelligence'],
        ];
    }
}
