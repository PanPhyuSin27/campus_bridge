<?php

namespace Tests\Feature\Marketplace;

use App\Services\Marketplace\LegacyMarketplaceReservations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use RuntimeException;
use Tests\Support\MarketplaceTransactionSchema;
use Tests\TestCase;

final class MarketplaceTransactionMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME));
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertSame('', $connection->selectOne('PRAGMA database_list')->file);
        $this->assertSame('array', config('cache.default'));
        MarketplaceTransactionSchema::legacy();
    }

    public function test_existing_reservations_and_sold_history_backfill_and_rollback(): void
    {
        $this->seedLegacy();
        [$expand, $backfill] = MarketplaceTransactionSchema::migrations();
        $expand->up();
        $backfill->up();
        $this->assertDatabaseHas('marketplace_listing_reservations', ['listing_id' => 31, 'listing_request_id' => 81, 'reopen_status' => 'pending']);
        $this->assertDatabaseHas('listing_requests', ['id' => 82, 'status' => 'completed', 'completed_at' => null, 'intent' => 'browse_request']);
        $this->assertDatabaseHas('listing_requests', ['id' => 81, 'status' => 'accepted', 'source_listing_id' => null, 'message' => 'Legacy']);
        $this->assertFalse(Schema::hasIndex('listing_requests', 'uq_listing_requests_listing_requester'));

        $backfill->down();
        $expand->down();

        $this->assertFalse(Schema::hasColumn('listing_requests', 'source_listing_id'));
        $this->assertTrue(Schema::hasIndex('listing_requests', 'uq_listing_requests_listing_requester'));
        $this->assertDatabaseHas('listing_requests', ['id' => 82, 'status' => 'accepted', 'message' => 'Legacy']);
        $this->assertDatabaseHas('marketplace_listings', ['id' => 31, 'status' => 'reserved']);
    }

    public function test_preflight_reports_ambiguous_legacy_reservation_and_preserves_all_rows(): void
    {
        $this->seedLegacy();
        DB::table('listing_requests')->where('id', 81)->update(['meeting_at' => null]);
        $audit = app(LegacyMarketplaceReservations::class)->inspect();
        $this->assertSame([['listing_id' => 31, 'request_ids' => [81], 'issue' => 'accepted_without_reviewed_schedule']], $audit['issues']);
        [$expand, $backfill] = MarketplaceTransactionSchema::migrations();
        $expand->up();

        try {
            $backfill->up();
            $this->fail('Backfill should stop before any write.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('accepted_without_reviewed_schedule', $error->getMessage());
        }

        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertDatabaseHas('listing_requests', ['id' => 82, 'status' => 'accepted']);
        $this->assertTrue(Schema::hasIndex('listing_requests', 'uq_listing_requests_listing_requester'));
    }

    public function test_rollback_refuses_to_drop_a_matched_history_row(): void
    {
        $this->seedLegacy();
        [$expand, $backfill] = MarketplaceTransactionSchema::migrations();
        $expand->up();
        $backfill->up();
        DB::table('listing_requests')->insert([
            'id' => 83,
            'listing_id' => 31,
            'source_listing_id' => 32,
            'requester_id' => 8,
            'intent' => 'matched_offer',
            'status' => 'rejected',
        ]);

        try {
            $backfill->down();
            $this->fail('Rollback must preserve matched history.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('matched history exists', $error->getMessage());
        }

        $this->assertDatabaseHas('listing_requests', ['id' => 83, 'intent' => 'matched_offer']);
        $this->assertDatabaseCount('marketplace_listing_reservations', 1);
    }

    public function test_old_unique_key_cannot_be_restored_by_discarding_repeat_direct_history(): void
    {
        $this->seedLegacy();
        [$expand, $backfill] = MarketplaceTransactionSchema::migrations();
        $expand->up();
        $backfill->up();
        DB::table('listing_requests')->insert([
            'listing_id' => 32, 'requester_id' => 8, 'status' => 'cancelled',
        ]);

        try {
            $backfill->down();
            $this->fail('Rollback must keep historical direct attempts.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('contains repeat attempts', $error->getMessage());
        }

        $this->assertDatabaseCount('listing_requests', 3);
        $this->assertDatabaseHas('listing_requests', ['id' => 82, 'status' => 'completed']);
    }

    private function seedLegacy(): void
    {
        DB::table('users')->insert([
            ['id' => 8, 'name' => 'Legacy buyer', 'email' => 'buyer@example.test', 'password' => 'test'],
            ['id' => 9, 'name' => 'Legacy provider', 'email' => 'provider@example.test', 'password' => 'test'],
        ]);
        DB::table('marketplace_categories')->insert(['id' => 3, 'name' => 'Electronics']);
        foreach ([31 => 'reserved', 32 => 'sold'] as $id => $status) {
            DB::table('marketplace_listings')->insert([
                'id' => $id, 'user_id' => 9, 'category_id' => 3, 'title' => 'Laptop',
                'listing_type' => 'sale', 'status' => $status,
            ]);
            DB::table('listing_requests')->insert([
                'id' => $id + 50, 'listing_id' => $id, 'requester_id' => 8,
                'status' => 'accepted', 'message' => 'Legacy', 'meeting_at' => now()->subDay(),
            ]);
        }
    }
}
