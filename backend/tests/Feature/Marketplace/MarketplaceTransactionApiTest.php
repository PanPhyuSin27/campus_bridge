<?php

namespace Tests\Feature\Marketplace;

use App\Models\CampusLocation;
use App\Models\ListingRequest;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PDO;
use Tests\Support\MarketplaceTransactionSchema;
use Tests\TestCase;

final class MarketplaceTransactionApiTest extends TestCase
{
    private const ROOT = '/api/v1/marketplace';

    private User $buyer;

    private User $provider;

    private User $other;

    private MarketplaceListing $wanted;

    private MarketplaceListing $supply;

    private MarketplaceCategory $category;

    private CampusLocation $location;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME));
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertSame('', $connection->selectOne('PRAGMA database_list')->file);
        $this->assertSame('array', config('cache.default'));
        MarketplaceTransactionSchema::legacy();
        MarketplaceTransactionSchema::expandAndBackfill();
        $this->travelTo(now()->startOfSecond());
        config(['marketplace_transactions.matched_creation_enabled' => true, 'marketplace_matching.ai.enabled' => false]);
        Http::preventStrayRequests();
        [$this->buyer, $this->provider, $this->other] = User::factory()->count(3)->create(['role' => 'student', 'status' => 'active']);
        $this->category = MarketplaceCategory::create(['name' => 'Electronics']);
        $this->wanted = $this->listing($this->buyer, 'wanted');
        $this->supply = $this->listing($this->provider, 'sale', 'active');
        $this->location = CampusLocation::create(['name' => 'Library', 'is_active' => true]);
    }

    public function test_offer_confirmation_scheduling_completion_and_safe_replays(): void
    {
        $key = Str::uuid()->toString();
        $offer = $this->match($this->provider, $this->supply, $this->wanted, $key)->assertCreated()
            ->assertJsonPath('data.intent', 'matched_offer')
            ->assertJsonPath('data.confirmation', false)
            ->assertJsonPath('data.buyer_id', $this->buyer->id)
            ->assertJsonPath('data.provider_id', $this->provider->id)
            ->assertJsonPath('data.viewer_side', 'outgoing')
            ->assertJsonPath('data.pending_stage', 'awaiting_buyer_confirmation')->json('data.id');

        $this->match($this->provider, $this->supply, $this->wanted, $key)->assertOk()->assertJsonPath('data.id', $offer);
        $this->match($this->provider, $this->supply, $this->wanted, $key, ['message' => 'Different'])
            ->assertConflict()->assertJsonPath('code', 'idempotency_key_reused');
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        Sanctum::actingAs($this->other);
        $this->getJson(self::ROOT.'/transactions/'.$offer)->assertNotFound();
        Sanctum::actingAs($this->buyer);
        $this->getJson(self::ROOT.'/transactions?box=incoming')->assertOk()
            ->assertJsonPath('data.0.pending_stage', 'awaiting_buyer_confirmation')
            ->assertJsonPath('data.0.allowed_actions', ['reject', 'confirm']);
        $this->action($this->buyer, $offer, 'accept', 1, $this->schedule())->assertForbidden();
        $this->action($this->provider, $offer, 'accept', 1, $this->schedule())
            ->assertConflict()->assertJsonPath('code', 'buyer_confirmation_required');

        $versions = ['source_terms_version' => 1, 'target_terms_version' => 1];
        $this->action($this->buyer, $offer, 'confirm', 1, $versions)->assertOk()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.state_version', 2);
        $this->action($this->buyer, $offer, 'confirm', 1, $versions)->assertOk();
        $this->action($this->provider, $offer, 'accept', 2, $this->schedule())->assertOk()
            ->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.schedule.seller_phone', '09123456789');
        $this->action($this->provider, $offer, 'accept', 2, $this->schedule())->assertOk();
        $this->assertSame([$offer, $offer], DB::table('marketplace_listing_reservations')->orderBy('listing_id')->pluck('listing_request_id')->all());
        $this->assertSame('reserved', $this->wanted->fresh()->status);
        $this->assertSame('reserved', $this->supply->fresh()->status);

        $this->action($this->buyer, $offer, 'complete', 3)->assertForbidden();
        $this->action($this->provider, $offer, 'complete', 3)->assertConflict()->assertJsonPath('code', 'meeting_not_reached');
        $this->travel(2)->hours();
        $this->action($this->provider, $offer, 'complete', 3)->assertOk()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.schedule.seller_phone', null);
        $this->action($this->provider, $offer, 'complete', 3)->assertOk()->assertJsonPath('data.state_version', 4);
        $this->action($this->buyer, $offer, 'cancel', 4)->assertConflict();
        $this->assertSame('sold', $this->supply->fresh()->status);
        $this->assertSame('closed', $this->wanted->fresh()->status);
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertDatabaseCount('notifications', 4);
        $this->assertSame([$this->buyer->id, $this->provider->id, $this->buyer->id, $this->buyer->id],
            DB::table('notifications')->get()->sortBy(fn ($row) => array_search(json_decode($row->data, true)['event'], ['offer_created', 'buyer_confirmed', 'scheduled', 'completed']))->pluck('notifiable_id')->values()->all());
    }

    public function test_marketplace_notification_feed_contains_only_the_recipients_safe_events(): void
    {
        $path = self::ROOT.'/transaction-notifications';
        $this->getJson($path)->assertUnauthorized();
        $id = $this->match($this->provider, $this->supply, $this->wanted, Str::uuid()->toString(), [
            'message' => 'Private message',
        ])->assertCreated()->json('data.id');
        $this->getJson($path)->assertOk()->assertExactJson(['data' => []]);

        Sanctum::actingAs($this->other);
        $this->getJson($path)->assertOk()->assertExactJson(['data' => []]);
        $this->getJson(self::ROOT.'/transactions/'.$id)->assertNotFound();

        Sanctum::actingAs($this->buyer);
        $event = $this->getJson($path)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.transaction_id', $id)
            ->assertJsonPath('data.0.intent', 'matched_offer')
            ->assertJsonPath('data.0.event', 'offer_created')
            ->json('data.0');
        $this->assertSame(['id', 'transaction_id', 'intent', 'event', 'created_at'], array_keys($event));
        $this->getJson(self::ROOT.'/transactions/'.$id)->assertOk()
            ->assertJsonPath('data.viewer_side', 'incoming');
    }

    public function test_shared_inbox_displays_marketplace_events_and_guards_read_ownership(): void
    {
        $id = $this->match($this->provider, $this->supply, $this->wanted, Str::uuid()->toString(), [
            'message' => 'Private transaction note',
        ])->assertCreated()->json('data.id');
        $inbox = '/api/v1/notifications';

        Sanctum::actingAs($this->buyer);
        $response = $this->getJson($inbox)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.data.title', 'New Marketplace offer')
            ->assertJsonPath('data.0.data.action_url', '/my-requests?transaction='.$id)
            ->assertJsonMissing(['message' => 'Private transaction note'])
            ->assertJsonPath('data.0.read_at', null);
        $event = $response->json('data.0.id');
        $this->getJson($inbox.'/unread-count')->assertJsonPath('data.unread_count', 1);

        Sanctum::actingAs($this->other);
        $this->getJson($inbox)->assertJsonCount(0, 'data');
        $this->patchJson($inbox.'/'.$event.'/read')->assertNotFound();

        Sanctum::actingAs($this->buyer);
        $this->patchJson($inbox.'/'.$event.'/read')->assertOk();
        $this->getJson($inbox.'/unread-count')->assertJsonPath('data.unread_count', 0);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_unified_search_remains_scoped_to_the_transaction_participants(): void
    {
        $id = $this->match($this->provider, $this->supply, $this->wanted, Str::uuid()->toString(), [
            'message' => 'One hundred percent',
        ])->assertCreated()->json('data.id');
        $path = self::ROOT.'/transactions';

        Sanctum::actingAs($this->buyer);
        $this->getJson($path.'?box=incoming&search=hundred')->assertOk()
            ->assertJsonPath('data.0.id', $id);
        $this->getJson($path.'?box=incoming&search=%25')->assertOk()->assertJsonCount(0, 'data');
        Sanctum::actingAs($this->other);
        $this->getJson($path.'?box=incoming&search=hundred')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_meeting_offsets_are_persisted_as_utc_and_completion_checks_the_same_instant(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 03:00:00', 'UTC'));
        $id = $this->match($this->buyer, $this->wanted, $this->supply)->assertCreated()->json('data.id');
        $this->action($this->provider, $id, 'accept', 1, [
            'meeting_at' => '2026-12-07T10:30:00+06:30',
        ] + $this->schedule())->assertOk()
            ->assertJsonPath('data.schedule.meeting_at', '2026-12-07T04:00:00.000000Z');
        $this->assertDatabaseHas('listing_requests', ['id' => $id, 'meeting_at' => '2026-12-07 04:00:00']);
        $this->action($this->provider, $id, 'complete', 2)->assertConflict()->assertJsonPath('code', 'meeting_not_reached');
        $this->travel(1)->hour();
        $this->action($this->provider, $id, 'complete', 2)->assertOk()->assertJsonPath('data.status', 'completed');
    }

    public function test_request_allocates_two_listings_rejects_competitors_and_releases_only_owned_reservations(): void
    {
        $anotherWanted = $this->listing($this->other, 'wanted');
        $anotherSupply = $this->listing($this->other, 'donation');
        $main = $this->match($this->buyer, $this->wanted, $this->supply)->assertCreated()
            ->assertJsonPath('data.confirmation', true)->assertJsonPath('data.buyer_id', $this->buyer->id)->json('data.id');
        $competingRequest = $this->match($this->other, $anotherWanted, $this->supply)->assertCreated()->json('data.id');
        $competingOffer = $this->match($this->other, $anotherSupply, $this->wanted)->assertCreated()->json('data.id');
        $browseBuyer = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $browse = $this->browse($browseBuyer, $this->supply)->assertCreated()->json('data.id');

        $this->action($this->provider, $main, 'accept', 1, $this->schedule())->assertOk();
        foreach ([$competingRequest, $competingOffer, $browse] as $id) {
            $this->assertDatabaseHas('listing_requests', ['id' => $id, 'status' => 'rejected', 'rejection_reason' => 'listing_allocated']);
        }
        $this->assertSame('pending', $anotherWanted->fresh()->status);
        $this->assertSame('pending', $anotherSupply->fresh()->status);

        $this->action($this->buyer, $main, 'cancel', 2)->assertOk();
        $notifications = DB::table('notifications')->count();
        $this->action($this->buyer, $main, 'cancel', 2)->assertOk();
        $this->assertDatabaseCount('notifications', $notifications);
        $this->assertSame('active', $this->supply->fresh()->status);
        $this->assertSame('pending', $this->wanted->fresh()->status);
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertDatabaseHas('listing_requests', ['id' => $browse, 'status' => 'rejected']);
        $this->match($this->provider, $this->supply, $this->wanted)->assertCreated();
    }

    public function test_direct_and_reverse_duplicate_rules_preserve_distinct_matched_pairs(): void
    {
        $wantedTwo = $this->listing($this->buyer, 'wanted');
        $first = $this->match($this->provider, $this->supply, $this->wanted)->assertCreated()->json('data.id');
        $this->match($this->buyer, $this->wanted, $this->supply)->assertConflict()->assertJsonPath('code', 'active_pair_exists');
        $this->match($this->provider, $this->supply, $this->wanted)->assertConflict()->assertJsonPath('code', 'active_pair_exists');
        $this->match($this->buyer, $wantedTwo, $this->supply)->assertCreated();
        $this->browse($this->buyer, $this->supply)->assertUnprocessable()->assertJsonValidationErrors('request');
        $this->action($this->buyer, $first, 'reject', 1)->assertOk();
        $this->match($this->buyer, $this->wanted, $this->supply)->assertCreated();

        $secondSupply = $this->listing($this->other, 'sale');
        $this->browse($this->buyer, $secondSupply)->assertCreated();
        $this->match($this->other, $secondSupply, $this->wanted)->assertConflict()->assertJsonPath('code', 'direct_request_exists');
        $this->match($this->buyer, $wantedTwo, $secondSupply)->assertConflict()->assertJsonPath('code', 'direct_request_exists');
    }

    public function test_browse_keeps_waiting_queue_and_listing_scoped_actions_require_exact_revision(): void
    {
        $otherWanted = $this->listing($this->other, 'wanted');
        $match = $this->match($this->other, $otherWanted, $this->supply)->assertCreated()->json('data.id');
        $first = $this->browse($this->buyer, $this->supply)->assertCreated()->assertJsonPath('data.state_version', 1)->json('data.id');
        $waiting = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $second = $this->browse($waiting, $this->supply)->assertCreated()->json('data.id');

        Sanctum::actingAs($this->provider);
        $this->postJson(self::ROOT."/requests/{$first}/accept", $this->schedule() + ['expected_state_version' => 1])->assertOk();
        $this->assertDatabaseHas('listing_requests', ['id' => $match, 'status' => 'rejected']);
        $this->assertDatabaseHas('listing_requests', ['id' => $second, 'status' => 'pending']);
        $this->assertDatabaseCount('marketplace_listing_reservations', 1);

        $url = self::ROOT."/listings/{$this->supply->id}";
        $this->patchJson($url.'/release-schedule')->assertStatus(428);
        $this->patchJson($url.'/release-schedule', ['listing_request_id' => $first, 'expected_state_version' => 2])->assertOk();
        $this->postJson(self::ROOT."/requests/{$second}/accept", $this->schedule() + ['expected_state_version' => 1])->assertOk();

        $this->patchJson($url.'/complete', ['listing_request_id' => $first, 'expected_state_version' => 2])->assertConflict();
        $this->patchJson($url.'/release-schedule', ['listing_request_id' => $first, 'expected_state_version' => 2])->assertConflict();
        $this->assertDatabaseHas('marketplace_listing_reservations', ['listing_id' => $this->supply->id, 'listing_request_id' => $second]);
        $this->travel(2)->hours();
        $this->patchJson($url.'/complete', ['listing_request_id' => $second, 'expected_state_version' => 2])->assertOk()
            ->assertJsonPath('data.status', 'sold');
        Sanctum::actingAs($waiting);
        $this->getJson(self::ROOT.'/my-requests?status=accepted')->assertOk()
            ->assertJsonPath('data.0.id', $second)->assertJsonPath('data.0.status', 'accepted');
        $this->assertDatabaseHas('listing_requests', ['id' => $second, 'status' => 'completed']);
    }

    public function test_terms_changes_and_reserved_edits_delete_and_withdraw_are_guarded(): void
    {
        $offer = $this->match($this->provider, $this->supply, $this->wanted)->assertCreated()->json('data.id');
        Sanctum::actingAs($this->buyer);
        $this->putJson(self::ROOT."/listings/{$this->wanted->id}", ['description' => 'Updated terms'])->assertOk()
            ->assertJsonPath('data.terms_version', 2);
        $this->assertDatabaseHas('listing_requests', ['id' => $offer, 'status' => 'rejected', 'rejection_reason' => 'listing_changed']);
        $this->match($this->buyer, $this->wanted, $this->supply, overrides: ['source_terms_version' => 1])->assertConflict()
            ->assertJsonPath('code', 'listing_terms_changed');
        $match = $this->match($this->buyer, $this->wanted, $this->supply)->assertCreated()->json('data.id');
        $this->action($this->provider, $match, 'accept', 1, $this->schedule())->assertOk();

        Sanctum::actingAs($this->buyer);
        $path = self::ROOT."/listings/{$this->wanted->id}";
        $this->putJson($path, ['title' => 'Different'])->assertConflict()->assertJsonPath('code', 'listing_reserved');
        $this->putJson($path, ['user_id' => $this->other->id])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->deleteJson($path)->assertConflict()->assertJsonPath('code', 'listing_reserved');
        $this->patchJson($path.'/withdraw')->assertConflict();
        $this->action($this->buyer, $match, 'cancel', 2)->assertOk();

        $this->deleteJson($path)->assertConflict()->assertJsonPath('code', 'listing_has_history');
        $this->patchJson($path.'/withdraw')->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertSame('active', $this->supply->fresh()->status);
    }

    public function test_browse_repeat_attempts_keep_terminal_history_and_block_only_active_attempts(): void
    {
        $first = $this->browse($this->buyer, $this->supply)->assertCreated()->json('data.id');
        $this->browse($this->buyer, $this->supply)->assertUnprocessable()->assertJsonValidationErrors('request');
        $this->patchJson(self::ROOT."/requests/{$first}/cancel", ['expected_state_version' => 1])->assertOk();
        $second = $this->browse($this->buyer, $this->supply)->assertCreated()->json('data.id');

        $this->assertNotSame($first, $second);
        $this->assertDatabaseHas('listing_requests', ['id' => $first, 'status' => 'cancelled']);
        $this->assertDatabaseHas('listing_requests', ['id' => $second, 'status' => 'pending', 'source_listing_id' => null]);
        $this->getJson(self::ROOT.'/my-requests?status=cancelled')->assertOk()->assertJsonPath('data.0.id', $first);
    }

    public function test_a_direct_request_hides_the_buyer_supply_combination_in_both_directions(): void
    {
        $this->listing($this->buyer, 'wanted');
        $direct = $this->browse($this->buyer, $this->supply)->assertCreated()->json('data.id');
        $this->getJson(self::ROOT.'/matches/items')->assertOk()->assertJsonPath('meta.returned_match_count', 0);
        Sanctum::actingAs($this->provider);
        $this->getJson(self::ROOT.'/matches/wanted')->assertOk()->assertJsonPath('meta.returned_match_count', 0);
        $this->patchJson(self::ROOT."/requests/{$direct}/status", ['status' => 'rejected', 'expected_state_version' => 1])->assertOk();
        $this->getJson(self::ROOT.'/matches/wanted')->assertOk()->assertJsonPath('meta.returned_match_count', 2);
        Sanctum::actingAs($this->buyer);
        $this->getJson(self::ROOT.'/matches/items')->assertOk()->assertJsonPath('meta.returned_match_count', 2);
    }

    public function test_suspension_keeps_the_reservation_until_an_active_participant_releases_it(): void
    {
        $match = $this->match($this->buyer, $this->wanted, $this->supply)->assertCreated()->json('data.id');
        $this->action($this->provider, $match, 'accept', 1, $this->schedule())->assertOk();
        $this->provider->update(['status' => 'suspended']);
        $this->assertDatabaseCount('marketplace_listing_reservations', 2);
        $this->action($this->provider, $match, 'cancel', 2)->assertForbidden();
        $this->action($this->buyer, $match, 'cancel', 2)->assertOk();
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertSame('closed', $this->supply->fresh()->status);
        $this->assertSame('pending', $this->wanted->fresh()->status);
        Sanctum::actingAs($this->buyer);
        $this->getJson(self::ROOT.'/transactions/'.$match)->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    public function test_only_an_active_administrator_can_resolve_an_unavailable_transaction_through_admin_routes(): void
    {
        $match = $this->match($this->buyer, $this->wanted, $this->supply)->assertCreated()->json('data.id');
        $this->action($this->provider, $match, 'accept', 1, $this->schedule())->assertOk();
        $path = "/api/v1/admin/marketplace/transactions/{$match}/resolve-unavailable";
        Sanctum::actingAs($this->other);
        $this->patchJson($path, ['expected_state_version' => 2])->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $this->patchJson($path, ['expected_state_version' => 2])->assertConflict();
        $this->provider->update(['status' => 'suspended']);
        $this->buyer->update(['status' => 'suspended']);

        $this->assertDatabaseCount('marketplace_listing_reservations', 2);
        $this->patchJson($path, ['expected_state_version' => 2])->assertOk()
            ->assertExactJson(['data' => ['id' => $match, 'status' => 'rejected', 'state_version' => 3]]);
        $this->patchJson($path, ['expected_state_version' => 2])->assertOk();
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertSame('closed', $this->supply->fresh()->status);
        $this->assertSame('closed', $this->wanted->fresh()->status);
    }

    public function test_a_matched_donation_closes_both_listings_after_the_meeting(): void
    {
        $donation = $this->listing($this->provider, 'donation');
        $match = $this->match($this->buyer, $this->wanted, $donation)->assertCreated()->json('data.id');
        $this->action($this->provider, $match, 'accept', 1, $this->schedule())->assertOk();
        $this->travel(1)->hour();
        $this->action($this->provider, $match, 'complete', 2)->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertSame('closed', $this->wanted->fresh()->status);
        $this->assertSame('closed', $donation->fresh()->status);
    }

    public function test_pair_exclusions_clear_after_rejection_and_hide_suspended_owners(): void
    {
        $this->listing($this->buyer, 'wanted');
        $transaction = $this->match($this->provider, $this->supply, $this->wanted)->assertCreated()->json('data.id');

        Sanctum::actingAs($this->buyer);
        $this->getJson(self::ROOT."/matches/listings/{$this->wanted->id}")->assertOk()
            ->assertJsonPath('data.0.match_count', 0)
            ->assertJsonPath('meta.matched_creation_enabled', true);
        $this->getJson(self::ROOT.'/matches/items')->assertOk()->assertJsonPath('meta.returned_match_count', 1);
        Sanctum::actingAs($this->provider);
        $this->getJson(self::ROOT.'/matches/wanted')->assertOk()->assertJsonPath('meta.returned_match_count', 1);

        $this->action($this->buyer, $transaction, 'reject', 1)->assertOk();
        $this->getJson(self::ROOT."/matches/listings/{$this->wanted->id}")->assertOk()->assertJsonPath('data.0.match_count', 1);
        $this->provider->update(['status' => 'suspended']);
        $this->getJson(self::ROOT.'/matches/items')->assertOk()->assertJsonPath('meta.returned_match_count', 0);
    }

    public function test_permissions_rollout_and_legacy_wanted_history(): void
    {
        $this->getJson(self::ROOT.'/transactions')->assertUnauthorized();
        $this->match($this->other, $this->wanted, $this->supply)->assertNotFound();
        $this->match($this->buyer, $this->wanted, $this->listing($this->buyer, 'sale'))->assertUnprocessable();
        $this->match($this->buyer, $this->wanted, $this->listing($this->other, 'wanted'))->assertUnprocessable();
        $this->match($this->buyer, $this->wanted, $this->listing($this->other, 'sale', 'closed'))->assertConflict();
        $this->browse($this->provider, $this->wanted)->assertUnprocessable();
        $legacy = ListingRequest::create([
            'listing_id' => $this->wanted->id, 'requester_id' => $this->provider->id, 'status' => 'pending',
        ]);
        Sanctum::actingAs($this->provider);
        $this->getJson(self::ROOT.'/my-requests')->assertOk()->assertJsonPath('data.0.id', $legacy->id);
        $this->patchJson(self::ROOT."/requests/{$legacy->id}/cancel", ['expected_state_version' => 1])->assertOk();
        $this->browse($this->provider, $this->wanted)->assertUnprocessable();

        config(['marketplace_transactions.matched_creation_enabled' => false]);
        $this->match($this->buyer, $this->wanted, $this->supply)->assertNotFound();
        $this->getJson(self::ROOT.'/matches/items')->assertOk()->assertJsonPath('meta.matched_creation_enabled', false);
        $this->browse($this->buyer, $this->supply)->assertCreated();
    }

    public function test_atomic_rollback_clears_partially_created_allocations_and_notifications(): void
    {
        $id = $this->match($this->buyer, $this->wanted, $this->supply)->assertCreated()->json('data.id');
        DB::unprepared('CREATE TRIGGER reject_second_reservation BEFORE INSERT ON marketplace_listing_reservations WHEN NEW.listing_id = '.$this->supply->id." BEGIN SELECT RAISE(ABORT, 'forced second reservation error'); END");
        $this->action($this->provider, $id, 'accept', 1, $this->schedule())->assertServerError();

        $this->assertDatabaseHas('listing_requests', ['id' => $id, 'status' => 'pending', 'state_version' => 1]);
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame('pending', $this->wanted->fresh()->status);
        $this->assertSame('active', $this->supply->fresh()->status);

        DB::unprepared('DROP TRIGGER reject_second_reservation');
        DB::unprepared("CREATE TRIGGER reject_schedule_notification AFTER INSERT ON notifications
            WHEN json_extract(NEW.data, '$.event') = 'scheduled' BEGIN SELECT RAISE(ABORT, 'forced notification error'); END");
        $this->action($this->provider, $id, 'accept', 1, $this->schedule())->assertServerError();
        $this->assertDatabaseHas('listing_requests', ['id' => $id, 'status' => 'pending', 'state_version' => 1]);
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame('pending', $this->wanted->fresh()->status);
        $this->assertSame('active', $this->supply->fresh()->status);
    }

    private function listing(User $owner, string $type, string $status = 'pending'): MarketplaceListing
    {
        return $owner->marketplaceListings()->create([
            'category_id' => $this->category->id,
            'title' => 'Scientific Calculator',
            'listing_type' => $type,
            'status' => $status,
            'price' => $type === 'sale' ? 5000 : null,
        ])->refresh();
    }

    private function match(User $actor, MarketplaceListing $source, MarketplaceListing $target, ?string $key = null, array $overrides = []): TestResponse
    {
        Sanctum::actingAs($actor);

        return $this->postJson(self::ROOT.'/transactions', $overrides + [
            'intent' => $source->listing_type === 'wanted' ? 'matched_request' : 'matched_offer',
            'source_listing_id' => $source->id,
            'target_listing_id' => $target->id,
            'source_terms_version' => $source->fresh()->terms_version,
            'target_terms_version' => $target->fresh()->terms_version,
        ], ['Idempotency-Key' => $key ?? Str::uuid()->toString()]);
    }

    private function browse(User $actor, MarketplaceListing $listing): TestResponse
    {
        Sanctum::actingAs($actor);

        return $this->postJson(self::ROOT."/listings/{$listing->id}/requests", ['message' => 'May I collect this item?']);
    }

    private function action(User $actor, int $id, string $action, int $version, array $data = []): TestResponse
    {
        Sanctum::actingAs($actor);
        $url = self::ROOT."/transactions/{$id}/{$action}";
        $data += ['expected_state_version' => $version];

        return $action === 'accept' ? $this->postJson($url, $data) : $this->patchJson($url, $data);
    }

    private function schedule(): array
    {
        return [
            'seller_phone' => '09123456789',
            'campus_location_id' => $this->location->id,
            'meeting_at' => now()->addHour()->toIso8601String(),
        ];
    }
}
