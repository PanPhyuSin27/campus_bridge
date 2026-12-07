<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_listings', function (Blueprint $table): void {
            $table->unsignedBigInteger('terms_version')->default(1);
        });

        Schema::table('listing_requests', function (Blueprint $table): void {
            $table->enum('status', ['pending', 'accepted', 'rejected', 'cancelled', 'completed'])->default('pending')->change();
        });

        Schema::table('listing_requests', function (Blueprint $table): void {
            $table->foreignId('source_listing_id')->nullable()->constrained('marketplace_listings')->restrictOnDelete();
            $table->enum('intent', ['browse_request', 'matched_request', 'matched_offer'])->default('browse_request');
            $table->unsignedBigInteger('state_version')->default(1);
            $table->dateTime('completed_at', precision: 6)->nullable();
            $table->json('terms_snapshot')->nullable();
            $key = $table->char('create_key', 36)->nullable();
            if (DB::connection()->getDriverName() === 'mysql') {
                $key->charset('ascii')->collation('ascii_bin');
            }
            $table->unique(['requester_id', 'create_key'], 'uq_marketplace_request_key');
            $table->index(['source_listing_id', 'status', 'id'], 'idx_marketplace_source_status');
        });

        Schema::table('listing_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('browse_requester_id')->nullable()
                ->virtualAs("CASE WHEN intent = 'browse_request' AND status IN ('pending', 'accepted') THEN requester_id END");
            $table->unsignedBigInteger('active_wanted_id')->nullable()->virtualAs(
                "CASE WHEN status IN ('pending', 'accepted') THEN CASE intent WHEN 'matched_request' THEN source_listing_id WHEN 'matched_offer' THEN listing_id END END"
            );
            $table->unsignedBigInteger('active_supply_id')->nullable()->virtualAs(
                "CASE WHEN status IN ('pending', 'accepted') THEN CASE intent WHEN 'matched_request' THEN listing_id WHEN 'matched_offer' THEN source_listing_id END END"
            );
            $table->unique(['listing_id', 'browse_requester_id'], 'uq_marketplace_browse_request');
            $table->unique(['active_wanted_id', 'active_supply_id'], 'uq_marketplace_active_pair');
            $table->index('active_supply_id', 'idx_marketplace_active_supply');
        });

        Schema::create('marketplace_listing_reservations', function (Blueprint $table): void {
            $table->foreignId('listing_id')->primary()->constrained('marketplace_listings')->restrictOnDelete();
            $table->foreignId('listing_request_id')->constrained('listing_requests')->restrictOnDelete();
            $table->index('listing_request_id', 'idx_marketplace_reservation_request');
            $table->enum('reopen_status', ['pending', 'active']);
        });
    }

    public function down(): void
    {
        if (DB::table('listing_requests')->where('intent', '!=', 'browse_request')->exists()
            || DB::table('listing_requests')->where('status', 'completed')->exists()
            || DB::table('marketplace_listing_reservations')->exists()) {
            throw new RuntimeException('Marketplace transactions must be reconciled before removing their schema.');
        }

        Schema::dropIfExists('marketplace_listing_reservations');
        Schema::table('listing_requests', function (Blueprint $table): void {
            $table->dropForeign(['source_listing_id']);
            $table->dropUnique('uq_marketplace_active_pair');
            $table->dropUnique('uq_marketplace_browse_request');
            $table->dropUnique('uq_marketplace_request_key');
            $table->dropIndex('idx_marketplace_active_supply');
            $table->dropIndex('idx_marketplace_source_status');
        });
        Schema::table('listing_requests', function (Blueprint $table): void {
            $table->dropColumn(['browse_requester_id', 'active_wanted_id', 'active_supply_id']);
        });
        Schema::table('listing_requests', function (Blueprint $table): void {
            $table->dropColumn(['source_listing_id', 'intent', 'state_version', 'completed_at', 'terms_snapshot', 'create_key']);
            $table->enum('status', ['pending', 'accepted', 'rejected', 'cancelled'])->default('pending')->change();
        });
        Schema::table('marketplace_listings', function (Blueprint $table): void {
            $table->dropColumn('terms_version');
        });
    }
};
