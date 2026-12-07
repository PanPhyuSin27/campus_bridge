<?php

namespace App\Console\Commands;

use App\Services\Marketplace\LegacyMarketplaceReservations;
use Illuminate\Console\Command;

class AuditMarketplaceReservations extends Command
{
    protected $signature = 'marketplace:audit-legacy-reservations';

    protected $description = 'Read-only audit of legacy Marketplace requests before transaction migration';

    public function handle(LegacyMarketplaceReservations $reservations): int
    {
        $plan = $reservations->inspect();
        $this->line(json_encode($plan, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return $plan['issues'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
