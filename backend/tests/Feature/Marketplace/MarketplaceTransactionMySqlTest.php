<?php

namespace Tests\Feature\Marketplace;

use App\Models\CampusLocation;
use App\Models\ListingRequest;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Notifications\PeerLearning\MentorRequestReceived;
use App\Services\Marketplace\MarketplaceTransactionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\InteractsWithIsolatedMySql;
use Tests\Support\MarketplaceTransactionSchema;
use Tests\TestCase;

final class MarketplaceTransactionMySqlTest extends TestCase
{
    use InteractsWithIsolatedMySql;

    private const ROOT = '/api/v1/marketplace';

    private string|false $previousFlag = false;

    private bool $configured = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIsolatedMySql();
        config(['marketplace_transactions.matched_creation_enabled' => true]);
        $this->previousFlag = getenv('MARKETPLACE_MATCHED_TRANSACTION_CREATION_ENABLED');
        $this->configured = true;
        putenv('MARKETPLACE_MATCHED_TRANSACTION_CREATION_ENABLED=true');
    }

    protected function tearDown(): void
    {
        if ($this->configured) {
            putenv($this->previousFlag === false
                ? 'MARKETPLACE_MATCHED_TRANSACTION_CREATION_ENABLED'
                : 'MARKETPLACE_MATCHED_TRANSACTION_CREATION_ENABLED=' . $this->previousFlag);
        }
        $this->tearDownIsolatedMySql();
        parent::tearDown();
    }

    protected function createIsolatedSchema(): void
    {
        $database = $this->isolatedDb();
        $this->assertSame($this->isolatedConnection, DB::getDefaultConnection());
        $this->assertSame('127.0.0.1', $database->getConfig('host'));
        $this->assertSame(13307, $database->getConfig('port'));
        $this->assertSame('mysql', $database->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME));
        $identity = $database->selectOne('SELECT DATABASE() AS name, @@server_uuid AS uuid, @@default_storage_engine AS engine');
        $this->assertSame($this->isolatedSchema, $identity->name);
        $this->assertMatchesRegularExpression('/^cb_migtest_resume_concurrency_\d{14}_[a-f0-9]{6}$/D', $identity->name);
        $this->assertSame(getenv('CAMPUSBRIDGE_MYSQL_SERVER_UUID'), $identity->uuid);
        $this->assertSame('InnoDB', $identity->engine);
        MarketplaceTransactionSchema::legacy();
        MarketplaceTransactionSchema::expandAndBackfill();
    }

    #[DataProvider('creationDirections')]
    public function test_concurrent_creations_have_one_active_pair(bool $reverse): void
    {
        $owner = $this->student();
        $buyer = $this->student();
        $want = $this->listing($buyer, 'wanted');
        $supply = $this->listing($owner, 'sale');
        $result = $this->race(
            $this->matchedCreation($buyer, $want, $supply),
            $reverse ? $this->matchedCreation($owner, $supply, $want) : $this->matchedCreation($buyer, $want, $supply),
        );

        $this->assertSame([201, 409], $result);
        $rows = $this->isolatedDb()->table('listing_requests')->get();
        $this->assertCount(1, $rows);
        $this->assertEquals($want->id, $rows->first()->active_wanted_id);
        $this->assertEquals($supply->id, $rows->first()->active_supply_id);
        $this->assertDatabaseCount('notifications', 1);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->isolatedDb()->table('listing_requests')->insert([
            'listing_id' => $want->id,
            'source_listing_id' => $supply->id,
            'requester_id' => $owner->id,
            'status' => 'pending',
            'intent' => ListingRequest::MATCHED_OFFER,
        ]);
    }

    public static function creationDirections(): array
    {
        return ['reverse' => [true], 'same direction' => [false]];
    }

    #[DataProvider('competitionScenarios')]
    public function test_competing_acceptances_allocate_each_listing_once(string $scenario): void
    {
        $owner = $this->student();
        $buyer = $this->student();
        $other = $this->student();
        $want = $this->listing($buyer, 'wanted');
        $supply = $this->listing($owner, 'sale');
        $secondWant = $scenario === 'offers' ? $want : $this->listing($other, 'wanted');
        $secondSupply = $scenario === 'offers' ? $this->listing($other, 'donation') : $supply;

        if ($scenario === 'requests') {
            $first = $this->createMatched($buyer, $want, $supply);
            $second = $this->createMatched($other, $secondWant, $supply);
            $secondProvider = $owner;
        } else {
            $first = $this->createMatched($owner, $supply, $want);
            $first = app(MarketplaceTransactionService::class)->act($buyer, $first, 'confirm', [
                'expected_state_version' => 1,
                'source_terms_version' => 1,
                'target_terms_version' => 1,
            ]);
            if ($scenario === 'direct') {
                $second = app(MarketplaceTransactionService::class)->createBrowse($other, $supply->id, null);
                $secondProvider = $owner;
            } else {
                $second = $this->createMatched($other, $secondSupply, $secondWant);
                $second = app(MarketplaceTransactionService::class)->act($buyer, $second, 'confirm', [
                    'expected_state_version' => 1,
                    'source_terms_version' => 1,
                    'target_terms_version' => 1,
                ]);
                $secondProvider = $other;
            }
        }

        $location = CampusLocation::create(['name' => 'Library', 'is_active' => true]);
        $meeting = ['campus_location_id' => $location->id, 'seller_phone' => '09123456789', 'meeting_at' => now()->addHour()->toIso8601String()];
        $secondPath = $scenario === 'direct' ? 'requests' : 'transactions';
        $result = $this->race(
            ['actor' => $owner, 'method' => 'POST', 'path' => "/transactions/{$first->id}/accept", 'body' => $meeting + ['expected_state_version' => $first->state_version]],
            ['actor' => $secondProvider, 'method' => 'POST', 'path' => "/{$secondPath}/{$second->id}/accept", 'body' => $meeting + ['expected_state_version' => $second->state_version]],
        );

        $winner = ListingRequest::query()->where('status', 'accepted')->sole();
        $expectedStatuses = $scenario === 'direct' && $winner->isMatched()
            ? [200, 422]
            : [200, 409];
        $this->assertSame($expectedStatuses, $result);
        $reservationCount = $winner->isMatched() ? 2 : 1;
        $this->assertDatabaseCount('marketplace_listing_reservations', $reservationCount);
        $this->assertSame(
            $reservationCount,
            $this->isolatedDb()->table('marketplace_listing_reservations')->where('listing_request_id', $winner->id)->count(),
        );
        $loser = $winner->id === $first->id ? $second : $first;
        $loserStatus = $scenario === 'direct' && ! $winner->isMatched()
            ? 'pending'
            : 'rejected';
        $this->assertDatabaseHas('listing_requests', [
            'id' => $loser->id,
            'status' => $loserStatus,
        ]);
    }

    public static function competitionScenarios(): array
    {
        return ['requests' => ['requests'], 'offers' => ['offers'], 'direct versus offer' => ['direct']];
    }

    public function test_concurrent_browse_and_matched_creation_leave_one_active_request_for_the_buyer_and_supply(): void
    {
        $buyer = $this->student();
        $wanted = $this->listing($buyer, 'wanted');
        $supply = $this->listing($this->student(), 'sale');

        $result = $this->race(
            $this->matchedCreation($buyer, $wanted, $supply),
            ['actor' => $buyer, 'method' => 'POST', 'path' => "/listings/{$supply->id}/requests"],
        );

        $this->assertDatabaseCount('listing_requests', 1);
        $winner = ListingRequest::query()->sole();
        $this->assertSame($winner->isMatched() ? [201, 422] : [200, 409], $result);
        $this->assertSame($buyer->id, $winner->buyerId());
        $this->assertSame($supply->id, $winner->listing_id);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_listing_edit_and_acceptance_cannot_both_commit(): void
    {
        $buyer = $this->student();
        $owner = $this->student();
        $wanted = $this->listing($buyer, 'wanted');
        $supply = $this->listing($owner, 'sale');
        $request = $this->createMatched($buyer, $wanted, $supply);
        $schedule = $this->schedule(1);

        $result = $this->race(
            ['actor' => $buyer, 'method' => 'PATCH', 'path' => "/listings/{$wanted->id}", 'body' => ['title' => 'Updated calculator request']],
            ['actor' => $owner, 'method' => 'POST', 'path' => "/transactions/{$request->id}/accept", 'body' => $schedule],
        );

        $this->assertSame([200, 409], $result);
        $accepted = $request->fresh()->status === 'accepted';
        $this->assertSame($accepted ? 'reserved' : 'pending', $wanted->fresh()->status);
        $this->assertSame($accepted ? 'reserved' : 'pending', $supply->fresh()->status);
        $this->assertDatabaseHas('marketplace_listings', [
            'id' => $wanted->id,
            'terms_version' => $accepted ? 1 : 2,
            'title' => $accepted ? 'Scientific Calculator' : 'Updated calculator request',
        ]);
        $this->assertDatabaseHas('listing_requests', [
            'id' => $request->id,
            'status' => $accepted ? 'accepted' : 'rejected',
            'state_version' => 2,
        ]);
        $this->assertDatabaseCount('marketplace_listing_reservations', $accepted ? 2 : 0);
    }

    public function test_old_browse_release_cannot_free_the_next_request_reservation(): void
    {
        $owner = $this->student();
        $supply = $this->listing($owner, 'sale');
        $service = app(MarketplaceTransactionService::class);
        $first = $service->createBrowse($this->student(), $supply->id, null);
        $waiting = $service->createBrowse($this->student(), $supply->id, null);
        $schedule = $this->schedule(1);
        $service->act($owner, $first, 'accept', $schedule);
        $service->act($owner, $first, 'release', ['expected_state_version' => 2]);
        $releasePath = "/listings/{$supply->id}/release-schedule";
        $oldRelease = ['listing_request_id' => $first->id, 'expected_state_version' => 2];

        $result = $this->race(
            ['actor' => $owner, 'method' => 'PATCH', 'path' => $releasePath, 'body' => $oldRelease],
            ['actor' => $owner, 'method' => 'POST', 'path' => "/requests/{$waiting->id}/accept", 'body' => $schedule],
        );
        $this->assertSame([200, 409], $result);
        $this->withToken($this->isolatedToken($owner->id))
            ->patchJson(self::ROOT . $releasePath, $oldRelease)
            ->assertConflict();
        $this->assertDatabaseCount('marketplace_listing_reservations', 1);
        $this->assertDatabaseHas('marketplace_listing_reservations', [
            'listing_id' => $supply->id,
            'listing_request_id' => $waiting->id,
        ]);
        $this->assertDatabaseHas('listing_requests', ['id' => $first->id, 'status' => 'rejected', 'state_version' => 3]);
        $this->assertDatabaseHas('listing_requests', ['id' => $waiting->id, 'status' => 'accepted', 'state_version' => 2]);
        $this->assertSame('reserved', $supply->fresh()->status);
        $this->assertDatabaseCount('notifications', 5);
        $this->assertEqualsCanonicalizing([$first->id, $waiting->id], $this->isolatedDb()->table('notifications')
            ->where('notifiable_id', $owner->id)
            ->where('data->event', 'request_created')
            ->pluck('data')->map(fn(string $data): int => json_decode($data, true)['transaction_id'])->all());
        $this->assertSame([$first->id], $this->isolatedDb()->table('notifications')
            ->where('data->event', 'schedule_released')
            ->pluck('data')->map(fn(string $data): int => json_decode($data, true)['transaction_id'])->all());
    }

    public function test_concurrent_duplicate_browse_releases_only_apply_once(): void
    {
        $owner = $this->student();
        $buyer = $this->student();
        $supply = $this->listing($owner, 'sale');
        $service = app(MarketplaceTransactionService::class);
        $request = $service->createBrowse($buyer, $supply->id, null);
        $service->act($owner, $request, 'accept', $this->schedule(1));
        $release = [
            'actor' => $owner,
            'method' => 'PATCH',
            'path' => "/listings/{$supply->id}/release-schedule",
            'body' => ['listing_request_id' => $request->id, 'expected_state_version' => 2],
        ];

        $this->assertSame([200, 409], $this->race($release, $release));
        $this->assertSame('pending', $supply->fresh()->status);
        $this->assertDatabaseHas('listing_requests', [
            'id' => $request->id,
            'status' => 'rejected',
            'rejection_reason' => 'schedule_released',
            'state_version' => 3,
        ]);
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertDatabaseCount('notifications', 3);
        $created = $this->isolatedDb()->table('notifications')->where('data->event', 'request_created')->sole();
        $this->assertSame($request->id, json_decode($created->data, true)['transaction_id']);
        $this->assertSame($owner->id, $created->notifiable_id);
        $event = $this->isolatedDb()->table('notifications')->where('data->event', 'schedule_released')->sole();
        $this->assertSame($request->id, json_decode($event->data, true)['transaction_id']);
        $this->assertSame($buyer->id, $event->notifiable_id);
    }

    public function test_innodb_deadlock_retries_matched_creation_without_duplicate_notifications(): void
    {
        $buyer = $this->student();
        $wanted = $this->listing($buyer, 'wanted');
        $supply = $this->listing($this->student(), 'sale');
        $database = $this->isolatedDb();
        $metric = "SELECT COUNT AS value FROM information_schema.INNODB_METRICS WHERE NAME = 'lock_deadlocks'";
        $deadlocksBefore = (int) $database->selectOne($metric)->value;
        $barrier = $this->isolatedWorkDir . '/deadlock-release';
        $ready = $this->isolatedWorkDir . '/deadlock-ready';
        $create = $this->matchedCreation($buyer, $wanted, $supply);
        $worker = $this->startHttpWorker([
            'method' => $create['method'],
            'path' => self::ROOT . $create['path'],
            'body' => $create['body'],
            'headers' => $create['headers'],
            'token' => $this->isolatedToken($buyer->id),
            'barrier' => $barrier,
            'started' => $ready,
            'expected_server_uuid' => getenv('CAMPUSBRIDGE_MYSQL_SERVER_UUID'),
        ]);
        $this->waitForFile($ready);

        $database->beginTransaction();
        try {
            // Lock the second listing with a write so InnoDB selects the read-only waiter as the deadlock victim.
            $database->table('marketplace_listings')->where('id', $supply->id)->update(['description' => 'Uncommitted test write']);
            touch($barrier);
            $waitQuery = 'SELECT 1 FROM performance_schema.data_lock_waits AS locks
                JOIN performance_schema.threads AS blocker ON blocker.THREAD_ID = locks.BLOCKING_THREAD_ID
                WHERE blocker.PROCESSLIST_ID = CONNECTION_ID() LIMIT 1';
            $deadline = microtime(true) + 5;
            do {
                $waiting = $database->selectOne($waitQuery);
                if ($waiting !== null) {
                    break;
                }
                usleep(5000);
            } while (microtime(true) < $deadline);
            $this->assertNotNull($waiting, 'The HTTP worker must be blocked on the second listing before the lock cycle.');

            $database->table('marketplace_listings')->where('id', $wanted->id)->lockForUpdate()->first();
        } finally {
            $database->rollBack();
        }

        $result = $this->waitForWorker($worker);
        $this->assertWorkerHasNoTransportError($result);
        $this->assertSame(201, $result['status']);
        $this->assertNotSame((int) $database->selectOne('SELECT CONNECTION_ID() AS id')->id, (int) $result['connection_id']);
        $this->assertSame($deadlocksBefore + 1, (int) $database->selectOne($metric)->value);
        $this->assertDatabaseCount('listing_requests', 1);
        $this->assertDatabaseHas('listing_requests', [
            'listing_id' => $supply->id,
            'source_listing_id' => $wanted->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertNull($supply->fresh()->description);
    }

    public function test_provider_release_and_completion_cannot_both_commit(): void
    {
        $owner = $this->student();
        $buyer = $this->student();
        $wanted = $this->listing($buyer, 'wanted');
        $supply = $this->listing($owner, 'sale');
        $match = $this->createMatched($buyer, $wanted, $supply);
        $location = CampusLocation::create(['name' => 'Library', 'is_active' => true]);
        $service = app(MarketplaceTransactionService::class);
        $accepted = $service->act($owner, $match, 'accept', [
            'expected_state_version' => 1,
            'campus_location_id' => $location->id,
            'seller_phone' => '09123456789',
            'meeting_at' => now()->addHour()->toIso8601String(),
        ]);
        $result = $this->race(
            ['actor' => $owner, 'method' => 'PATCH', 'path' => "/transactions/{$accepted->id}/release", 'body' => ['expected_state_version' => 2]],
            ['actor' => $owner, 'method' => 'PATCH', 'path' => "/transactions/{$accepted->id}/complete", 'body' => ['expected_state_version' => 2]],
        );

        $this->assertSame([200, 409], $result);
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $completed = $accepted->fresh()->status === 'completed';
        $this->assertDatabaseHas('listing_requests', [
            'id' => $accepted->id,
            'status' => $completed ? 'completed' : 'rejected',
            'rejection_reason' => $completed ? null : 'schedule_released',
            'state_version' => 3,
        ]);
        $this->assertSame($completed ? 'sold' : 'pending', $supply->fresh()->status);
        $this->assertSame($completed ? 'closed' : 'pending', $wanted->fresh()->status);
        $this->assertSame(1, $buyer->notifications()->whereIn('data->event', ['schedule_released', 'completed'])->count());
    }

    public function test_mysql_rehearses_a_legacy_backfill_and_history_safe_schema_down(): void
    {
        [$expand, $backfill] = MarketplaceTransactionSchema::migrations();
        $backfill->down();
        $expand->down();
        $this->assertTrue(Schema::hasIndex('listing_requests', 'uq_listing_requests_listing_requester', 'unique'));
        $this->assertFalse(Schema::hasTable('marketplace_listing_reservations'));

        $buyer = $this->student();
        $other = $this->student();
        $provider = $this->student();
        $reserved = $this->listing($provider, 'sale');
        $reserved->update(['status' => 'reserved']);
        $sold = $this->listing($provider, 'sale');
        $sold->update(['status' => 'sold']);
        $wanted = $this->listing($provider, 'wanted');
        $cancelled = $this->listing($provider, 'donation');

        $reservedId = $this->legacyRequest($reserved, $buyer, 'accepted');
        $queueId = $this->legacyRequest($reserved, $other, 'pending');
        $completedId = $this->legacyRequest($sold, $buyer, 'accepted');
        $wantedId = $this->legacyRequest($wanted, $buyer, 'pending');
        $rejectedId = $this->legacyRequest($wanted, $other, 'rejected');
        $cancelledId = $this->legacyRequest($cancelled, $buyer, 'cancelled');
        $legacyNotification = $buyer->notifications()->create([
            'id' => Str::uuid()->toString(),
            'type' => MentorRequestReceived::class,
            'data' => ['event' => 'peer_learning.mentor_request_received'],
        ]);

        $expand->up();
        $backfill->up();

        $this->assertModelExists($legacyNotification);
        $this->assertDatabaseHas('marketplace_listing_reservations', [
            'listing_id' => $reserved->id,
            'listing_request_id' => $reservedId,
            'reopen_status' => 'pending',
        ]);
        $this->assertDatabaseCount('marketplace_listing_reservations', 1);
        $this->assertDatabaseHas('listing_requests', ['id' => $completedId, 'status' => 'completed', 'completed_at' => null]);
        $this->assertDatabaseHas('listing_requests', [
            'id' => $wantedId,
            'status' => 'pending',
            'intent' => ListingRequest::BROWSE,
            'source_listing_id' => null,
        ]);
        $this->assertFalse(Schema::hasIndex('listing_requests', 'uq_listing_requests_listing_requester'));
        foreach (['uq_marketplace_active_pair', 'uq_marketplace_browse_request', 'uq_marketplace_request_key'] as $index) {
            $this->assertTrue(Schema::hasIndex('listing_requests', $index, 'unique'));
        }

        $generated = $this->isolatedDb()->table('information_schema.columns')
            ->where('table_schema', $this->isolatedSchema)->where('table_name', 'listing_requests')
            ->where('extra', 'like', '%VIRTUAL GENERATED%')->orderBy('column_name')
            ->pluck('COLUMN_NAME as name')->all();
        $this->assertSame(['active_supply_id', 'active_wanted_id', 'browse_requester_id'], $generated);
        $reservationForeignTables = array_column(Schema::getForeignKeys('marketplace_listing_reservations'), 'foreign_table');
        $this->assertEqualsCanonicalizing(['marketplace_listings', 'listing_requests'], $reservationForeignTables);

        $backfill->down();
        $expand->down();

        $this->assertModelExists($legacyNotification);
        $this->assertTrue(Schema::hasIndex('listing_requests', 'uq_listing_requests_listing_requester', 'unique'));
        $this->assertFalse(Schema::hasColumn('listing_requests', 'source_listing_id'));
        $this->assertFalse(Schema::hasTable('marketplace_listing_reservations'));
        $this->assertSame([
            $reservedId => 'accepted',
            $queueId => 'pending',
            $completedId => 'accepted',
            $wantedId => 'pending',
            $rejectedId => 'rejected',
            $cancelledId => 'cancelled',
        ], $this->isolatedDb()->table('listing_requests')->orderBy('id')->pluck('status', 'id')->all());
        $this->assertDatabaseHas('listing_requests', ['id' => $completedId, 'message' => 'Preserve legacy history']);
    }

    public function test_mysql_backfill_refuses_ambiguous_legacy_data_then_can_be_rerun_after_reconciliation(): void
    {
        [$expand, $backfill] = MarketplaceTransactionSchema::migrations();
        $backfill->down();
        $expand->down();
        $buyer = $this->student();
        $other = $this->student();
        $provider = $this->student();
        $reserved = $this->listing($provider, 'sale');
        $reserved->update(['status' => 'reserved']);
        $unclaimed = $this->listing($provider, 'donation');
        $unclaimed->update(['status' => 'reserved']);
        $sold = $this->listing($provider, 'sale');
        $sold->update(['status' => 'sold']);
        $winner = $this->legacyRequest($reserved, $buyer, 'accepted');
        $conflict = $this->legacyRequest($reserved, $other, 'accepted');
        $completed = $this->legacyRequest($sold, $buyer, 'accepted');
        $expand->up();

        try {
            $backfill->up();
            $this->fail('Ambiguous legacy reservations must block the backfill.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('multiple_accepted_requests', $error->getMessage());
            $this->assertStringContainsString('reserved_without_accepted_request', $error->getMessage());
        }
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertDatabaseHas('listing_requests', ['id' => $completed, 'status' => 'accepted']);
        $this->assertTrue(Schema::hasColumn('marketplace_listings', 'terms_version'));
        $this->assertTrue(Schema::hasIndex('listing_requests', 'uq_listing_requests_listing_requester', 'unique'));

        $this->isolatedDb()->table('listing_requests')->where('id', $conflict)->update(['status' => 'rejected']);
        $unclaimed->update(['status' => 'pending']);
        $backfill->up();
        $backfill->up();

        $this->assertDatabaseHas('marketplace_listing_reservations', [
            'listing_id' => $reserved->id,
            'listing_request_id' => $winner,
        ]);
        $this->assertDatabaseCount('marketplace_listing_reservations', 1);
        $this->assertDatabaseHas('listing_requests', ['id' => $completed, 'status' => 'completed']);
        $this->assertDatabaseHas('listing_requests', ['id' => $conflict, 'status' => 'rejected']);
        $this->assertFalse(Schema::hasIndex('listing_requests', 'uq_listing_requests_listing_requester'));
    }

    public function test_mysql_rollback_preserves_repeat_browse_and_matched_history(): void
    {
        $buyer = $this->student();
        $supply = $this->listing($this->student(), 'sale');
        $this->legacyRequest($supply, $buyer, 'rejected');
        $this->legacyRequest($supply, $buyer, 'cancelled');
        [, $backfill] = MarketplaceTransactionSchema::migrations();

        try {
            $backfill->down();
            $this->fail('Repeat Browse history must block legacy index restoration.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('contains repeat attempts', $error->getMessage());
        }
        $this->assertDatabaseCount('listing_requests', 2);
        $this->assertFalse(Schema::hasIndex('listing_requests', 'uq_listing_requests_listing_requester'));

        $wanted = $this->listing($buyer, 'wanted');
        $matched = $this->createMatched($buyer, $wanted, $supply);
        $matched->update(['status' => 'cancelled']);
        try {
            $backfill->down();
            $this->fail('Matched history must block rollback even when the transaction is terminal.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('matched history exists', $error->getMessage());
        }
        $this->assertDatabaseCount('listing_requests', 3);
        $this->assertDatabaseHas('listing_requests', ['id' => $matched->id, 'intent' => ListingRequest::MATCHED_REQUEST]);
        $this->assertFalse(Schema::hasIndex('listing_requests', 'uq_listing_requests_listing_requester'));
    }

    public function test_mysql_rolls_back_the_first_reservation_when_the_second_insert_fails(): void
    {
        $owner = $this->student();
        $buyer = $this->student();
        $wanted = $this->listing($buyer, 'wanted');
        $supply = $this->listing($owner, 'sale');
        $match = $this->createMatched($buyer, $wanted, $supply);
        $location = CampusLocation::create(['name' => 'Library', 'is_active' => true]);
        $this->isolatedDb()->unprepared('CREATE TRIGGER fail_second_reservation BEFORE INSERT ON marketplace_listing_reservations
            FOR EACH ROW BEGIN IF NEW.listing_id = ' . (int) $supply->id . " THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'second reservation test'; END IF; END");

        try {
            app(MarketplaceTransactionService::class)->act($owner, $match, 'accept', [
                'expected_state_version' => 1,
                'campus_location_id' => $location->id,
                'seller_phone' => '09123456789',
                'meeting_at' => now()->addHour()->toIso8601String(),
            ]);
            $this->fail('The isolated insert fault should abort acceptance.');
        } catch (QueryException $error) {
            $this->assertStringContainsString('second reservation test', $error->getMessage());
        }

        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame('pending', $match->fresh()->status);
        $this->assertSame('pending', $wanted->fresh()->status);
        $this->assertSame('pending', $supply->fresh()->status);
    }

    public function test_mysql_shared_inbox_keeps_peer_learning_and_marketplace_events_with_ownership(): void
    {
        $buyer = $this->student();
        $provider = $this->student();
        $wanted = $this->listing($buyer, 'wanted');
        $supply = $this->listing($provider, 'sale');
        $buyer->notifications()->create([
            'id' => Str::uuid()->toString(),
            'type' => MentorRequestReceived::class,
            'data' => [
                'event' => 'peer_learning.mentor_request_received',
                'title' => 'New learner request',
                'action_url' => '/peer-learning/mentor?section=incoming&request=7',
            ],
            'created_at' => now()->subMinute(),
        ]);
        $offer = $this->matchedCreation($provider, $supply, $wanted);
        $body = $offer['body'] + ['message' => 'Private offer note'];
        $headers = ['Idempotency-Key' => $offer['headers']['HTTP_IDEMPOTENCY_KEY']];
        $inbox = '/api/v1/notifications';

        $this->actingAs($provider, 'sanctum');
        $id = $this->postJson(self::ROOT . '/transactions', $body, $headers)->assertCreated()->json('data.id');
        $this->postJson(self::ROOT . '/transactions', $body, $headers)->assertOk()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('notifications', 2);
        $this->getJson($inbox)->assertOk()->assertJsonCount(0, 'data');

        $this->actingAs($buyer, 'sanctum');
        $notifications = $this->getJson($inbox)->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.data.action_url', '/marketplace/my-listings/' . $wanted->id . '/requests?view=received-offers&transaction=' . $id)
            ->assertJsonPath('data.1.data.action_url', '/peer-learning/mentor?section=incoming&request=7')
            ->assertJsonMissing(['message' => 'Private offer note']);
        $noticeId = $notifications->json('data.0.id');
        $this->getJson(self::ROOT . '/transaction-notifications')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $noticeId);
        $this->getJson($inbox . '/unread-count')->assertJsonPath('data.unread_count', 2);

        $this->actingAs($provider, 'sanctum')->patchJson($inbox . '/' . $noticeId . '/read')->assertNotFound();
        $this->actingAs($buyer, 'sanctum')->patchJson($inbox . '/' . $noticeId . '/read')->assertOk();
        $this->getJson($inbox . '/unread-count')->assertJsonPath('data.unread_count', 1);
    }

    public function test_mysql_rolls_back_shared_inbox_events_when_scheduling_fails_after_notification_insert(): void
    {
        $buyer = $this->student();
        $provider = $this->student();
        $wanted = $this->listing($buyer, 'wanted');
        $supply = $this->listing($provider, 'sale');
        $match = $this->createMatched($buyer, $wanted, $supply);
        $schedule = $this->schedule(1);
        $this->isolatedDb()->unprepared(<<<'SQL'
            CREATE TRIGGER fail_scheduled_notice AFTER INSERT ON notifications
            FOR EACH ROW
            BEGIN
                IF JSON_UNQUOTE(JSON_EXTRACT(NEW.data, '$.event')) = 'scheduled' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced notification rollback';
                END IF;
            END
            SQL);

        try {
            app(MarketplaceTransactionService::class)->act($provider, $match, 'accept', $schedule);
            $this->fail('Scheduling should fail after attempting to insert the notification.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('forced notification rollback', $exception->getMessage());
        }

        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertDatabaseHas('listing_requests', [
            'id' => $match->id,
            'status' => 'pending',
            'state_version' => 1,
            'meeting_at' => null,
        ]);
        $this->assertSame('pending', $wanted->fresh()->status);
        $this->assertSame('pending', $supply->fresh()->status);
        $this->assertDatabaseCount('notifications', 1);
        $this->actingAs($buyer, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($provider, 'sanctum')->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.data.event', 'request_created');
    }

    public function test_mysql_stores_yangon_meeting_and_notification_times_in_utc(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07T03:00:00Z'));
        $this->assertSame('+00:00', $this->isolatedDb()->selectOne('SELECT @@session.time_zone AS zone')->zone);
        $provider = $this->student();
        $buyer = $this->student();
        $match = $this->createMatched($buyer, $this->listing($buyer, 'wanted'), $this->listing($provider, 'sale'));
        $path = self::ROOT . '/transactions/' . $match->id;

        $this->actingAs($provider, 'sanctum')->postJson($path . '/accept', [
            'meeting_at' => '2026-12-07T10:30:00+06:30',
        ] + $this->schedule(1))->assertOk()
            ->assertJsonPath('data.schedule.meeting_at', '2026-12-07T04:00:00.000000Z');
        $this->assertDatabaseHas('listing_requests', ['id' => $match->id, 'meeting_at' => '2026-12-07 04:00:00']);
        $this->actingAs($buyer, 'sanctum')->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.0.data.event', 'scheduled')
            ->assertJsonPath('data.0.created_at', '2026-12-07T03:00:00.000000Z');

        $this->actingAs($provider, 'sanctum')->patchJson($path . '/complete', ['expected_state_version' => 2])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.completed_at', '2026-12-07T03:00:00.000000Z');
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
    }

    private function student(): User
    {
        return User::factory()->create(['role' => 'student', 'status' => 'active']);
    }

    private function legacyRequest(MarketplaceListing $listing, User $requester, string $status): int
    {
        return $this->isolatedDb()->table('listing_requests')->insertGetId([
            'listing_id' => $listing->id,
            'requester_id' => $requester->id,
            'status' => $status,
            'meeting_at' => $status === 'accepted' ? now()->subHour() : null,
            'message' => 'Preserve legacy history',
        ]);
    }

    private function schedule(int $revision): array
    {
        return [
            'expected_state_version' => $revision,
            'campus_location_id' => CampusLocation::create(['name' => 'Library', 'is_active' => true])->id,
            'seller_phone' => '09123456789',
            'meeting_at' => now()->addHour()->toIso8601String(),
        ];
    }

    private function listing(User $owner, string $type): MarketplaceListing
    {
        $category = MarketplaceCategory::query()->firstOrCreate(['name' => 'Electronics']);

        return $owner->marketplaceListings()->create([
            'category_id' => $category->id,
            'title' => 'Scientific Calculator',
            'listing_type' => $type,
            'price' => $type === 'sale' ? 100 : null,
            'status' => 'pending',
        ])->refresh();
    }

    private function matchedCreation(User $actor, MarketplaceListing $source, MarketplaceListing $target): array
    {
        return [
            'actor' => $actor,
            'method' => 'POST',
            'path' => '/transactions',
            'headers' => ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()],
            'body' => [
                'intent' => $source->listing_type === 'wanted' ? ListingRequest::MATCHED_REQUEST : ListingRequest::MATCHED_OFFER,
                'source_listing_id' => $source->id,
                'target_listing_id' => $target->id,
                'source_terms_version' => 1,
                'target_terms_version' => 1,
            ],
        ];
    }

    private function createMatched(User $actor, MarketplaceListing $source, MarketplaceListing $target): ListingRequest
    {
        $config = $this->matchedCreation($actor, $source, $target);

        return app(MarketplaceTransactionService::class)->createMatched($actor, $config['body'], $config['headers']['HTTP_IDEMPOTENCY_KEY'])[0];
    }

    private function race(array ...$calls): array
    {
        $barrier = $this->isolatedWorkDir . '/release';
        $workers = [];
        foreach ($calls as $index => $call) {
            $actor = $call['actor'];
            unset($call['actor']);
            $call['path'] = self::ROOT . $call['path'];
            $workers[] = $this->startHttpWorker($call + [
                'token' => $this->isolatedToken($actor->id),
                'barrier' => $barrier,
                'started' => $this->isolatedWorkDir . "/worker-{$index}-ready",
                'expected_server_uuid' => getenv('CAMPUSBRIDGE_MYSQL_SERVER_UUID'),
            ]);
        }
        foreach (array_keys($workers) as $index) {
            $this->waitForFile($this->isolatedWorkDir . "/worker-{$index}-ready");
        }
        touch($barrier);

        $statuses = [];
        $connections = [];
        foreach ($workers as $worker) {
            $result = $this->waitForWorker($worker);
            $this->assertWorkerHasNoTransportError($result);
            $statuses[] = $result['status'];
            $connections[] = $result['connection_id'];
        }
        $this->assertCount(count($calls), array_unique($connections));
        sort($statuses);

        return $statuses;
    }
}
