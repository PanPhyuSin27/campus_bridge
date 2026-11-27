<?php

namespace Database\Seeders;

use App\Models\Major;
use App\Models\Semester;
use App\Models\YearLevel;
use Illuminate\Database\Seeder;

class AcademicStructureSeeder extends Seeder
{
    /**
     * Seed the stable year, semester, and major catalog for the five-year program.
     */
    public function run(): void
    {
        foreach ([
            1 => 'First Year',
            2 => 'Second Year',
            3 => 'Third Year',
            4 => 'Fourth Year',
            5 => 'Fifth Year',
        ] as $sortOrder => $name) {
            YearLevel::query()->updateOrCreate(
                ['sort_order' => $sortOrder],
                ['name' => $name],
            );
        }

        foreach ([
            1 => 'First Semester',
            2 => 'Second Semester',
        ] as $sortOrder => $name) {
            Semester::query()->updateOrCreate(
                ['sort_order' => $sortOrder],
                ['name' => $name],
            );
        }

        foreach ([
            'CST' => 'Computer Science and Technology',
            'CS' => 'Computer Science',
            'CT' => 'Computer Technology',
        ] as $code => $name) {
            Major::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $name],
            );
        }
    }
}
