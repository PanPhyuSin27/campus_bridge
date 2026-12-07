<?php

use App\Services\Marketplace\LegacyMarketplaceReservations;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        app(LegacyMarketplaceReservations::class)->backfill();

        if (Schema::hasIndex('listing_requests', 'uq_listing_requests_listing_requester')) {
            Schema::table('listing_requests', function (Blueprint $table): void {
                $table->dropUnique('uq_listing_requests_listing_requester');
            });
        }
    }

    public function down(): void
    {
        if (DB::table('listing_requests')->where('intent', '!=', 'browse_request')->exists()) {
            throw new RuntimeException('Marketplace matched history exists. Revert application activation and use a forward fix.');
        }

        if (! Schema::hasIndex('listing_requests', 'uq_listing_requests_listing_requester')) {
            if (DB::table('listing_requests')->select(['listing_id', 'requester_id'])
                ->groupBy('listing_id', 'requester_id')->havingRaw('COUNT(*) > 1')->first() !== null) {
                throw new RuntimeException('Browse request history contains repeat attempts. Preserve the history and use a forward fix.');
            }
            Schema::table('listing_requests', function (Blueprint $table): void {
                $table->unique(['listing_id', 'requester_id'], 'uq_listing_requests_listing_requester');
            });
        }

        DB::transaction(function (): void {
            DB::table('listing_requests')->where('status', 'completed')->update(['status' => 'accepted']);
            DB::table('marketplace_listing_reservations')->delete();
        });
    }
};
