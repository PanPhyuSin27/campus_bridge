<?php

namespace App\Console\Commands;

use App\Models\AcademicYear;
use Illuminate\Console\Command;

class DeactivateExpiredAcademicYears extends Command
{
    protected $signature = 'academic-years:deactivate-expired';

    protected $description = 'Automatically deactivate academic years that have reached their end date';

    public function handle(): int
    {
        $updated = AcademicYear::query()
            ->whereDate('end_date', '<=', today())
            ->where('is_active', true)
            ->update([
                'is_active' => false,
            ]);

        $this->info("Successfully deactivated {$updated} academic year(s).");

        return self::SUCCESS;
    }
}
