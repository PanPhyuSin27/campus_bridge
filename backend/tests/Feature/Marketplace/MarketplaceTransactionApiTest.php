<?php

namespace Tests\Feature\Marketplace;

use App\Models\CampusLocation;
use App\Models\ListingRequest;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PDO;
use Ramsey\Uuid\Uuid;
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
        $this->action($this->provider, $offer, 'complete', 1)
            ->assertConflict()->assertJsonPath('code', 'invalid_transition');
        $this->action($this->provider, $offer, 'accept', 1, $this->schedule())
            ->assertConflict()->assertJsonPath('code', 'buyer_confirmation_required');

        $versions = ['source_terms_version' => 1, 'target_terms_version' => 1];
        $this->action($this->buyer, $offer, 'confirm', 1, $versions)->assertOk()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.state_version', 2);
        Sanctum::actingAs($this->provider);
        $sent = self::ROOT.'/transactions?intent=matched_offer&box=outgoing&source_listing_id='.$this->supply->id;
        $this->getJson($sent)->assertOk()->assertJsonPath('data.0.allowed_actions', ['cancel', 'accept']);
        $sentDestination = '/seller/requests?tab=offers&direction=sent&item='.$this->supply->id.'&transaction='.$offer;
        $this->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.0.data.action_url', $sentDestination);
        $this->assertSame($sentDestination, $this->provider->notifications()->firstOrFail()->data['action_url']);
        $this->action($this->buyer, $offer, 'confirm', 1, $versions)->assertOk();
        $this->action($this->provider, $offer, 'accept', 2, $this->schedule())->assertOk()
            ->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.schedule.seller_phone', '09123456789');
        $this->action($this->provider, $offer, 'accept', 2, $this->schedule())->assertOk();
        $this->assertSame([$offer, $offer], DB::table('marketplace_listing_reservations')->orderBy('listing_id')->pluck('listing_request_id')->all());
        $this->assertSame('reserved', $this->wanted->fresh()->status);
        $this->assertSame('reserved', $this->supply->fresh()->status);

        Sanctum::actingAs($this->buyer);
        $this->getJson(self::ROOT.'/transactions/'.$offer)->assertOk()
            ->assertJsonPath('data.allowed_actions', [])
            ->assertJsonPath('data.schedule.seller_phone', '09123456789')
            ->assertJsonPath('data.schedule.campus_location.name', $this->location->name);
        $this->action($this->buyer, $offer, 'cancel', 3)->assertForbidden()->assertJsonPath('code', 'action_forbidden');
        $this->action($this->buyer, $offer, 'release', 3)->assertForbidden();
        $this->action($this->buyer, $offer, 'complete', 3)->assertForbidden();
        $this->action($this->other, $offer, 'complete', 3)->assertNotFound();
        Sanctum::actingAs($this->provider);
        $this->getJson($sent)->assertOk()->assertJsonPath('data.0.allowed_actions', ['release', 'complete']);
        $this->action($this->provider, $offer, 'complete', 2)->assertConflict()->assertJsonPath('code', 'stale_transaction');
        $this->action($this->provider, $offer, 'complete', 3)->assertOk()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.schedule.seller_phone', null);
        $this->action($this->provider, $offer, 'complete', 3)->assertOk()->assertJsonPath('data.state_version', 4);
        $this->action($this->buyer, $offer, 'cancel', 4)->assertForbidden();
        $this->assertSame('sold', $this->supply->fresh()->status);
        $this->assertSame('closed', $this->wanted->fresh()->status);
        Sanctum::actingAs($this->provider);
        $this->getJson($sent.'&status=completed')->assertOk()->assertJsonPath('data.0.id', $offer)
            ->assertJsonPath('data.0.allowed_actions', []);
        Sanctum::actingAs($this->buyer);
        $this->getJson(self::ROOT.'/transactions?intent=matched_offer&box=incoming&status=completed&target_listing_id='.$this->wanted->id)
            ->assertOk()->assertJsonPath('data.0.id', $offer)
            ->assertJsonPath('data.0.allowed_actions', []);
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertDatabaseCount('notifications', 4);
        $this->assertSame([$this->buyer->id, $this->provider->id, $this->buyer->id, $this->buyer->id],
            DB::table('notifications')->get()->sortBy(fn ($row) => array_search(json_decode($row->data, true)['event'], ['offer_created', 'buyer_confirmed', 'scheduled', 'completed']))->pluck('notifiable_id')->values()->all());
    }

    public function test_notification_uuids_are_recipient_specific_and_stable_on_safe_replay(): void
    {
        Event::fake([BroadcastNotificationCreated::class]);
        $key = Str::uuid()->toString();
        $offer = $this->match($this->provider, $this->supply, $this->wanted, $key)
            ->assertCreated()
            ->json('data.id');
        $initial = DB::table('notifications')->sole();
        $initialKey = "campusbridge:marketplace:{$offer}:1:offer_created:{$this->buyer->id}";
        $this->assertSame($this->buyer->id, $initial->notifiable_id);
        $this->assertSame(Uuid::uuid5(Uuid::NAMESPACE_URL, $initialKey)->toString(), $initial->id);

        $this->match($this->provider, $this->supply, $this->wanted, $key)
            ->assertOk()
            ->assertJsonPath('data.id', $offer);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame($initial->id, DB::table('notifications')->sole()->id);
        Event::assertDispatchedTimes(BroadcastNotificationCreated::class, 1);

        Sanctum::actingAs($this->buyer);
        $this->putJson(self::ROOT."/listings/{$this->wanted->id}", ['description' => 'Revised exchange terms.'])
            ->assertOk()
            ->assertJsonPath('data.terms_version', 2);

        $rejections = DB::table('notifications')->where('data->event', 'rejected')->get()->keyBy('notifiable_id');
        $this->assertCount(2, $rejections);
        $this->assertNotSame($rejections[$this->buyer->id]->id, $rejections[$this->provider->id]->id);
        foreach ([$this->buyer, $this->provider] as $recipient) {
            $stored = $rejections[$recipient->id];
            $payload = json_decode($stored->data, true, flags: JSON_THROW_ON_ERROR);
            $notificationKey = "campusbridge:marketplace:{$offer}:2:rejected:{$recipient->id}";
            $this->assertSame($recipient->id, $stored->notifiable_id);
            $this->assertSame(Uuid::uuid5(Uuid::NAMESPACE_URL, $notificationKey)->toString(), $stored->id);
            $this->assertSame($offer, $payload['transaction_id']);
            Event::assertDispatched(
                BroadcastNotificationCreated::class,
                fn (BroadcastNotificationCreated $event): bool => $event->notifiable->is($recipient)
                    && $event->notification->id === $stored->id
                    && $event->data === $payload,
            );
        }
        $this->assertDatabaseCount('notifications', 3);
        Event::assertDispatchedTimes(BroadcastNotificationCreated::class, 3);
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
            ->assertJsonPath('data.0.data.action_url', '/seller/requests?tab=offers&direction=received&item='.$this->wanted->id.'&transaction='.$id)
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

    public function test_original_request_tables_include_only_acquisition_requests_in_their_own_scope(): void
    {
        $otherSupply = $this->listing($this->other, 'donation');
        $buyerSupply = $this->listing($this->buyer, 'sale');
        $offerTarget = $this->listing($this->provider, 'wanted');
        $otherWanted = $this->listing($this->other, 'wanted');
        $match = $this->match($this->buyer, $this->wanted, $this->supply, overrides: ['message' => 'Unique matched enquiry'])
            ->assertCreated()->json('data.id');
        $browse = $this->browse($this->buyer, $otherSupply)->assertOk()->json('data.id');
        $incomingBrowse = $this->browse($this->other, $this->supply)->assertOk()->json('data.id');
        $incomingMatch = $this->match($this->other, $otherWanted, $buyerSupply)->assertCreated()->json('data.id');
        $offer = $this->match($this->buyer, $buyerSupply, $offerTarget)->assertCreated()->json('data.id');

        Sanctum::actingAs($this->buyer);
        $outgoing = self::ROOT.'/my-requests?include_matched=1';
        $this->getJson($outgoing)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $browse, 'intent' => 'browse_request'])
            ->assertJsonFragment(['id' => $match, 'intent' => 'matched_request']);
        $this->getJson($outgoing.'&search=unique%20matched&status=pending')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $match);
        $this->getJson($outgoing.'&status=rejected')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($outgoing.'&request_id='.$incomingMatch)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($outgoing.'&request_id='.$offer)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::ROOT.'/my-requests')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $browse)->assertJsonMissingPath('data.0.intent');
        $this->getJson(self::ROOT."/listings/{$this->supply->id}/requests?include_matched=1&request_id={$match}")
            ->assertUnprocessable();

        Sanctum::actingAs($this->provider);
        $incoming = self::ROOT."/listings/{$this->supply->id}/requests?include_matched=1";
        $this->getJson($incoming)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $incomingBrowse, 'intent' => 'browse_request'])
            ->assertJsonFragment(['id' => $match, 'intent' => 'matched_request']);
        $this->getJson($incoming.'&request_id='.$match)->assertOk()->assertJsonPath('data.0.source_listing.id', $this->wanted->id);
        $this->getJson($incoming.'&request_id='.$browse)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::ROOT."/listings/{$offerTarget->id}/requests?include_matched=1")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonFragment([
            'event' => 'request_created',
            'transaction_id' => $match,
            'action_url' => "/seller/requests?tab=requests&item={$this->supply->id}&transaction={$match}",
        ]);

        $this->action($this->provider, $match, 'accept', 1, $this->schedule())->assertOk();
        Sanctum::actingAs($this->buyer);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonFragment([
            'event' => 'scheduled',
            'transaction_id' => $match,
            'action_url' => "/my-requests?transaction={$match}",
        ]);
    }

    public function test_sent_and_received_offers_scope_ownership_type_and_listing_before_paging(): void
    {
        $otherSource = $this->listing($this->provider, 'donation');
        $anotherWanted = $this->listing($this->buyer, 'wanted');
        $main = $this->match($this->provider, $this->supply, $this->wanted)->assertCreated()->json('data.id');
        $other = $this->match($this->provider, $otherSource, $anotherWanted)->assertCreated()->json('data.id');
        for ($index = 0; $index < 13; $index++) {
            $target = $this->listing($this->other, 'wanted');
            ListingRequest::query()->create([
                'source_listing_id' => $otherSource->id,
                'listing_id' => $target->id,
                'requester_id' => $this->provider->id,
                'intent' => ListingRequest::MATCHED_OFFER,
                'status' => 'pending',
            ]);
        }

        $path = self::ROOT.'/transactions?intent=matched_offer';
        $sent = $path.'&box=outgoing&source_listing_id=';
        $received = $path.'&box=incoming&target_listing_id=';
        Sanctum::actingAs($this->provider);
        $this->getJson($sent.$this->supply->id)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $main)->assertJsonPath('data.0.viewer_role', 'provider')
            ->assertJsonPath('data.0.allowed_actions', ['cancel']);
        $this->getJson($sent.$otherSource->id)->assertOk()->assertJsonCount(12, 'data');
        $this->getJson($sent.$otherSource->id.'&page=2')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $other, 'state_version' => 1]);
        $this->getJson($sent.$otherSource->id.'&per_page=10&page=1')->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 14)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2);
        $this->getJson($sent.$otherSource->id.'&per_page=10&page=2')->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('meta.total', 14)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2);
        $this->getJson($sent.$this->wanted->id)->assertNotFound();
        $this->getJson($received.$this->wanted->id)->assertNotFound();
        $this->getJson($path.'&box=incoming&source_listing_id='.$this->supply->id)->assertUnprocessable();

        Sanctum::actingAs($this->buyer);
        $this->getJson($received.$this->wanted->id)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $main)->assertJsonPath('data.0.viewer_role', 'buyer')
            ->assertJsonPath('data.0.allowed_actions', ['reject', 'confirm']);
        $this->getJson($received.$anotherWanted->id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $other);
        $this->getJson($sent.$this->supply->id)->assertNotFound();
        $this->action($this->buyer, $main, 'reject', 1)->assertOk();
        $this->getJson($received.$this->wanted->id.'&status=rejected')->assertOk()
            ->assertJsonPath('data.0.id', $main)->assertJsonPath('data.0.allowed_actions', []);

        $this->action($this->provider, $other, 'cancel', 1)->assertOk();
        $this->getJson($sent.$otherSource->id.'&status=cancelled')->assertOk()
            ->assertJsonPath('data.0.id', $other)->assertJsonPath('data.0.allowed_actions', []);
    }

    public function test_incoming_request_history_filters_owned_listings_before_pagination(): void
    {
        $this->supply->update(['status' => 'reserved', 'title' => 'Campus Laptop']);
        $this->wanted->update(['title' => 'Wanted Student Laptop']);
        $donation = $this->listing($this->provider, 'donation', 'active');
        $wanted = $this->listing($this->provider, 'wanted');
        $foreign = $this->listing($this->other, 'sale', 'active');
        $browse = ListingRequest::create([
            'listing_id' => $this->supply->id,
            'requester_id' => $this->buyer->id,
            'message' => 'Shared enquiry',
            'status' => 'pending',
        ]);
        $matched = ListingRequest::create([
            'listing_id' => $donation->id,
            'source_listing_id' => $this->wanted->id,
            'requester_id' => $this->buyer->id,
            'intent' => ListingRequest::MATCHED_REQUEST,
            'status' => 'pending',
        ]);
        $legacy = ListingRequest::create([
            'listing_id' => $wanted->id,
            'requester_id' => $this->other->id,
            'status' => 'cancelled',
        ]);
        $accepted = ListingRequest::create([
            'listing_id' => $donation->id,
            'requester_id' => $this->other->id,
            'status' => 'accepted',
        ]);
        $completed = ListingRequest::create([
            'listing_id' => $this->supply->id,
            'requester_id' => $this->other->id,
            'status' => 'completed',
        ]);
        $retypedRequest = ListingRequest::create([
            'listing_id' => $wanted->id,
            'source_listing_id' => $this->wanted->id,
            'requester_id' => $this->buyer->id,
            'intent' => ListingRequest::MATCHED_REQUEST,
            'status' => 'rejected',
        ]);
        $offer = ListingRequest::create([
            'listing_id' => $wanted->id,
            'source_listing_id' => $foreign->id,
            'requester_id' => $this->other->id,
            'intent' => ListingRequest::MATCHED_OFFER,
            'status' => 'pending',
        ]);
        $foreignRequest = ListingRequest::create([
            'listing_id' => $foreign->id,
            'requester_id' => $this->buyer->id,
            'message' => 'Shared enquiry',
            'status' => 'pending',
        ]);
        $sent = ListingRequest::create([
            'listing_id' => $foreign->id,
            'requester_id' => $this->provider->id,
            'message' => 'Shared enquiry',
            'status' => 'pending',
        ]);

        $incoming = self::ROOT.'/my-requests?box=incoming';
        $this->getJson($incoming)->assertUnauthorized();

        Sanctum::actingAs($this->provider);
        $this->getJson($incoming.'&per_page=2')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $completed->id)
            ->assertJsonPath('data.0.status', 'completed')
            ->assertJsonPath('data.1.id', $accepted->id)
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 3);
        $this->getJson($incoming.'&include_matched=1&per_page=2&page=2')->assertOk()
            ->assertJsonPath('data.0.id', $legacy->id)
            ->assertJsonPath('data.0.listing.id', $wanted->id)
            ->assertJsonPath('data.0.intent', ListingRequest::BROWSE)
            ->assertJsonPath('data.1.id', $matched->id)
            ->assertJsonPath('data.1.target_listing.id', $donation->id)
            ->assertJsonPath('data.1.source_listing.id', $this->wanted->id)
            ->assertJsonPath('meta.total', 5);
        $this->getJson($incoming.'&per_page=2&page=3')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $browse->id)
            ->assertJsonPath('data.0.listing.id', $this->supply->id);

        $this->getJson($incoming.'&status=pending')->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('data.0.id', $matched->id)
            ->assertJsonPath('data.1.id', $browse->id);
        $this->getJson($incoming.'&status=waiting')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $browse->id)
            ->assertJsonPath('data.0.status', 'pending');
        $this->getJson($incoming.'&status=accepted')->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.status', 'completed')
            ->assertJsonPath('data.1.status', 'accepted');
        $this->getJson($incoming.'&search=Campus%20Laptop')->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $completed->id)
            ->assertJsonPath('data.1.id', $browse->id);
        $this->getJson($incoming.'&search=Shared%20enquiry')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $browse->id);
        $this->getJson($incoming.'&search=Wanted%20Student%20Laptop')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $matched->id);
        $this->getJson($incoming.'&search='.urlencode($this->buyer->email))->assertOk()
            ->assertJsonPath('meta.total', 2);
        foreach ([$foreignRequest, $sent, $offer, $retypedRequest] as $excluded) {
            $this->getJson($incoming.'&request_id='.$excluded->id)->assertOk()
                ->assertJsonPath('meta.total', 0);
        }

        $this->getJson($incoming.'&include_matched=0')->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('data.0.status', 'accepted')
            ->assertJsonMissingPath('data.0.intent');
        $this->getJson(self::ROOT.'/my-requests')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $sent->id)
            ->assertJsonMissingPath('data.0.intent')
            ->assertJsonMissingPath('meta');
        $this->getJson(self::ROOT.'/my-requests?box=outgoing&include_matched=1&page=1')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $sent->id)
            ->assertJsonPath('data.0.intent', ListingRequest::BROWSE);
        $this->getJson(self::ROOT.'/my-requests?box=all')->assertUnprocessable()
            ->assertJsonValidationErrors('box');

        $this->provider->update(['role' => 'admin']);
        Sanctum::actingAs($this->provider);
        $this->getJson($incoming.'&include_matched=1')->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('data.0.id', $completed->id);

        $this->provider->update(['status' => 'suspended']);
        Sanctum::actingAs($this->provider);
        $this->getJson($incoming)->assertForbidden();
    }

    public function test_outgoing_matched_request_history_scopes_by_owned_wanted_source_before_pagination(): void
    {
        $secondTarget = $this->listing($this->provider, 'donation', 'active');
        $otherWanted = $this->listing($this->buyer, 'wanted');
        $first = $this->match($this->buyer, $this->wanted, $this->supply)->assertCreated()->json('data.id');
        $second = $this->match($this->buyer, $this->wanted, $secondTarget)->assertCreated()->json('data.id');
        $other = $this->match($this->buyer, $otherWanted, $this->supply)->assertCreated()->json('data.id');
        ListingRequest::findOrFail($first)->update(['status' => 'completed']);

        $path = self::ROOT.'/transactions?intent=matched_request';
        $source = '&source_listing_id='.$this->wanted->id;
        $this->getJson($path.$source.'&box=outgoing&per_page=1&page=1')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second)
            ->assertJsonPath('data.0.source_listing.id', $this->wanted->id)
            ->assertJsonPath('data.0.target_listing.id', $secondTarget->id)
            ->assertJsonPath('data.0.viewer_side', 'outgoing')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2);
        $this->getJson($path.$source.'&per_page=1&page=2')->assertOk()
            ->assertJsonPath('data.0.id', $first)
            ->assertJsonPath('meta.total', 2);
        $this->getJson($path.$source.'&status=accepted&per_page=1')->assertOk()
            ->assertJsonPath('data.0.id', $first)
            ->assertJsonPath('data.0.status', 'completed')
            ->assertJsonPath('meta.total', 1);
        $this->getJson($path.$source.'&status=pending&per_page=1')->assertOk()
            ->assertJsonPath('data.0.id', $second)
            ->assertJsonPath('meta.total', 1);
        $this->getJson($path.'&source_listing_id='.$otherWanted->id)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $other);
        $this->getJson($path.'&box=outgoing&per_page=10')->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_matched_request_listing_filter_rejects_foreign_sources_types_and_invalid_combinations(): void
    {
        $sale = $this->listing($this->buyer, 'sale');
        $donation = $this->listing($this->buyer, 'donation');
        $foreignWanted = $this->listing($this->other, 'wanted');
        $path = self::ROOT.'/transactions?intent=matched_request';
        $source = '&source_listing_id='.$this->wanted->id;
        $target = '&target_listing_id='.$this->supply->id;

        Sanctum::actingAs($this->buyer);
        foreach ([$sale, $donation, $foreignWanted] as $invalidSource) {
            $this->getJson($path.'&source_listing_id='.$invalidSource->id)->assertNotFound();
        }
        foreach ([
            $path.'&box=incoming'.$source,
            $path.'&box=incoming'.$target,
            $path.'&box=outgoing'.$target,
            $path.$source.$target,
            self::ROOT.'/transactions?intent=browse_request'.$source,
        ] as $invalidFilter) {
            $this->getJson($invalidFilter)->assertUnprocessable()->assertJsonValidationErrors('listing');
        }

        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        Sanctum::actingAs($admin);
        $this->getJson($path.$source)->assertForbidden();
    }

    public function test_wanted_listing_menu_can_retain_access_to_legacy_direct_requests(): void
    {
        $empty = $this->listing($this->buyer, 'wanted');
        $legacy = ListingRequest::query()->create([
            'listing_id' => $this->wanted->id,
            'requester_id' => $this->other->id,
            'intent' => ListingRequest::BROWSE,
            'status' => 'cancelled',
        ]);
        Sanctum::actingAs($this->buyer);
        $this->getJson(self::ROOT.'/my-listings')->assertOk()
            ->assertJsonFragment(['id' => $this->wanted->id, 'has_legacy_requests' => true])
            ->assertJsonFragment(['id' => $empty->id, 'has_legacy_requests' => false]);
        $this->getJson(self::ROOT."/listings/{$this->wanted->id}/requests?include_matched=1&request_id={$legacy->id}")
            ->assertOk()->assertJsonPath('data.0.id', $legacy->id);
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

    public function test_matched_history_lists_requests_and_offers_in_both_participant_boxes(): void
    {
        $matchedRequest = $this->match($this->buyer, $this->wanted, $this->supply)
            ->assertCreated()->json('data.id');
        $offerSupply = $this->listing($this->provider, 'donation', 'active');
        $offerWanted = $this->listing($this->other, 'wanted');
        $matchedOffer = $this->match($this->provider, $offerSupply, $offerWanted)
            ->assertCreated()->json('data.id');
        $path = self::ROOT.'/transactions';

        Sanctum::actingAs($this->buyer);
        $this->getJson($path.'?box=outgoing&intent=matched_request')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchedRequest)
            ->assertJsonPath('data.0.viewer_side', 'outgoing')
            ->assertJsonPath('data.0.viewer_role', 'buyer')
            ->assertJsonPath('data.0.allowed_actions', ['cancel']);

        Sanctum::actingAs($this->provider);
        $this->getJson($path.'?box=incoming&intent=matched_request')->assertOk()
            ->assertJsonPath('data.0.id', $matchedRequest)
            ->assertJsonPath('data.0.viewer_side', 'incoming')
            ->assertJsonPath('data.0.viewer_role', 'provider')
            ->assertJsonPath('data.0.allowed_actions', ['reject', 'accept']);
        $this->getJson($path.'?box=outgoing&intent=matched_offer')->assertOk()
            ->assertJsonPath('data.0.id', $matchedOffer)
            ->assertJsonPath('data.0.viewer_side', 'outgoing')
            ->assertJsonPath('data.0.viewer_role', 'provider')
            ->assertJsonPath('data.0.allowed_actions', ['cancel']);

        Sanctum::actingAs($this->other);
        $this->getJson($path.'?box=incoming&intent=matched_offer')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchedOffer)
            ->assertJsonPath('data.0.viewer_side', 'incoming')
            ->assertJsonPath('data.0.viewer_role', 'buyer')
            ->assertJsonPath('data.0.allowed_actions', ['reject', 'confirm']);
    }

    public function test_meeting_offsets_are_persisted_as_utc_and_completion_can_be_recorded_at_the_meeting(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 03:00:00', 'UTC'));
        $id = $this->match($this->buyer, $this->wanted, $this->supply)->assertCreated()->json('data.id');
        $this->action($this->provider, $id, 'accept', 1, [
            'meeting_at' => '2026-12-07T10:30:00+06:30',
        ] + $this->schedule())->assertOk()
            ->assertJsonPath('data.schedule.meeting_at', '2026-12-07T04:00:00.000000Z');
        $this->assertDatabaseHas('listing_requests', ['id' => $id, 'meeting_at' => '2026-12-07 04:00:00']);
        $this->travel(1)->hour();
        $this->action($this->provider, $id, 'complete', 2)->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.completed_at', '2026-12-07T04:00:00.000000Z');
    }

    public function test_matched_completion_requires_an_existing_confirmed_schedule(): void
    {
        $id = $this->match($this->buyer, $this->wanted, $this->supply)->assertCreated()->json('data.id');
        $this->action($this->provider, $id, 'accept', 1, $this->schedule())->assertOk();
        $request = ListingRequest::findOrFail($id);
        $meeting = $request->meeting_at;

        $request->update(['meeting_at' => null]);
        $this->getJson(self::ROOT.'/transactions/'.$id)->assertOk()->assertJsonPath('data.allowed_actions', []);
        $this->action($this->provider, $id, 'complete', 2)
            ->assertConflict()->assertJsonPath('code', 'invalid_transition');
        $this->action($this->provider, $id, 'release', 2)
            ->assertConflict()->assertJsonPath('code', 'invalid_transition');

        $request->update(['meeting_at' => $meeting, 'confirmation' => false]);
        $this->getJson(self::ROOT.'/transactions/'.$id)->assertOk()->assertJsonPath('data.allowed_actions', []);
        $this->action($this->provider, $id, 'complete', 2)
            ->assertConflict()->assertJsonPath('code', 'buyer_confirmation_required');
        $this->action($this->provider, $id, 'release', 2)
            ->assertConflict()->assertJsonPath('code', 'buyer_confirmation_required');

        $this->assertDatabaseHas('listing_requests', ['id' => $id, 'status' => 'accepted', 'state_version' => 2]);
        $this->assertSame([$id, $id], DB::table('marketplace_listing_reservations')->orderBy('listing_id')->pluck('listing_request_id')->all());
        $this->assertSame(0, $this->buyer->notifications()->where('data->event', 'completed')->count());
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
        $browse = $this->browse($browseBuyer, $this->supply)->assertOk()->json('data.id');

        $this->action($this->provider, $main, 'accept', 1, $this->schedule())->assertOk();
        foreach ([$competingRequest, $competingOffer, $browse] as $id) {
            $this->assertDatabaseHas('listing_requests', ['id' => $id, 'status' => 'rejected', 'rejection_reason' => 'listing_allocated']);
        }
        $this->assertSame('pending', $anotherWanted->fresh()->status);
        $this->assertSame('pending', $anotherSupply->fresh()->status);

        Sanctum::actingAs($this->buyer);
        $this->getJson(self::ROOT.'/transactions/'.$main)->assertOk()->assertJsonPath('data.allowed_actions', []);
        $this->action($this->buyer, $main, 'cancel', 2)->assertForbidden();
        $this->action($this->buyer, $main, 'release', 2)->assertForbidden();
        $this->action($this->provider, $main, 'cancel', 2)->assertForbidden();
        $this->action($this->provider, $main, 'release', 1)->assertConflict()->assertJsonPath('code', 'stale_transaction');
        $this->action($this->provider, $main, 'release', 2)->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.reason', 'schedule_released')
            ->assertJsonPath('data.state_version', 3);
        $this->action($this->provider, $main, 'release', 2)->assertOk()->assertJsonPath('data.state_version', 3);
        $this->assertSame(1, $this->buyer->notifications()->where('data->event', 'schedule_released')->count());
        $this->assertSame('active', $this->supply->fresh()->status);
        $this->assertSame('pending', $this->wanted->fresh()->status);
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertDatabaseHas('listing_requests', ['id' => $browse, 'status' => 'rejected']);
        $this->match($this->provider, $this->supply, $this->wanted)->assertCreated();
    }

    public function test_provider_releases_a_scheduled_donation_offer_and_reopens_both_listings(): void
    {
        $donation = $this->listing($this->provider, 'donation', 'active');
        $offer = $this->match($this->provider, $donation, $this->wanted)->assertCreated()->json('data.id');
        $this->action($this->buyer, $offer, 'confirm', 1, ['source_terms_version' => 1, 'target_terms_version' => 1])
            ->assertOk();
        $this->action($this->provider, $offer, 'accept', 2, $this->schedule())->assertOk();

        $this->action($this->provider, $offer, 'release', 3)->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.reason', 'schedule_released')
            ->assertJsonPath('data.state_version', 4)
            ->assertJsonPath('data.allowed_actions', []);
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertSame('active', $donation->fresh()->status);
        $this->assertSame('pending', $this->wanted->fresh()->status);
        $this->assertSame(1, $this->buyer->notifications()->where('data->event', 'schedule_released')->count());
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
        $this->browse($this->buyer, $secondSupply)->assertOk();
        $this->match($this->other, $secondSupply, $this->wanted)->assertConflict()->assertJsonPath('code', 'direct_request_exists');
        $this->match($this->buyer, $wantedTwo, $secondSupply)->assertConflict()->assertJsonPath('code', 'direct_request_exists');
    }

    public function test_browse_keeps_waiting_queue_and_listing_scoped_actions_require_exact_revision(): void
    {
        $otherWanted = $this->listing($this->other, 'wanted');
        $match = $this->match($this->other, $otherWanted, $this->supply)->assertCreated()->json('data.id');
        $first = $this->browse($this->buyer, $this->supply)->assertOk()->assertJsonPath('data.state_version', 1)->json('data.id');
        $waiting = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $second = $this->browse($waiting, $this->supply)->assertOk()->json('data.id');

        Sanctum::actingAs($this->provider);
        $this->postJson(self::ROOT."/requests/{$first}/accept", $this->schedule() + ['expected_state_version' => 1])->assertOk();
        $this->assertDatabaseHas('listing_requests', ['id' => $match, 'status' => 'pending']);
        $this->assertDatabaseHas('listing_requests', ['id' => $second, 'status' => 'pending']);
        $this->assertDatabaseCount('marketplace_listing_reservations', 1);
        $this->getJson(self::ROOT."/transactions/{$match}")->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.allowed_actions', ['reject']);

        $url = self::ROOT."/listings/{$this->supply->id}";
        $this->patchJson($url.'/release-schedule')->assertStatus(428)->assertJsonPath('code', 'precondition_required');
        $this->patchJson($url.'/release-schedule', ['listing_request_id' => $first, 'expected_state_version' => 2])
            ->assertOk()
            ->assertJsonPath('data.id', $first)
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.state_version', 3);
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertSame('active', $this->supply->fresh()->status);
        $this->getJson(self::ROOT."/transactions/{$match}")->assertOk()
            ->assertJsonPath('data.allowed_actions', ['reject', 'accept']);
        $this->postJson(self::ROOT."/requests/{$second}/accept", $this->schedule() + ['expected_state_version' => 1])->assertOk();
        $this->assertDatabaseHas('listing_requests', ['id' => $match, 'status' => 'pending']);

        $this->travel(2)->hours();
        $notificationCount = DB::table('notifications')->count();
        $this->patchJson($url.'/complete', ['listing_request_id' => $first, 'expected_state_version' => 2])->assertConflict();
        $this->patchJson($url.'/complete', ['listing_request_id' => $second, 'expected_state_version' => 1])
            ->assertConflict()->assertJsonPath('code', 'stale_transaction');
        $this->patchJson($url.'/release-schedule', ['listing_request_id' => $first, 'expected_state_version' => 2])->assertConflict();
        $this->assertDatabaseHas('marketplace_listing_reservations', ['listing_id' => $this->supply->id, 'listing_request_id' => $second]);
        $this->assertDatabaseCount('marketplace_listing_reservations', 1);
        $this->assertDatabaseHas('listing_requests', ['id' => $first, 'status' => 'rejected', 'state_version' => 3]);
        $this->assertDatabaseHas('listing_requests', ['id' => $second, 'status' => 'accepted', 'state_version' => 2]);
        $this->assertSame('reserved', $this->supply->fresh()->status);
        $this->assertDatabaseCount('notifications', $notificationCount);
        $this->patchJson($url.'/complete', ['listing_request_id' => $second, 'expected_state_version' => 2])->assertOk()
            ->assertJsonPath('data.status', 'sold');
        $this->assertDatabaseHas('listing_requests', [
            'id' => $match,
            'status' => 'rejected',
            'rejection_reason' => 'listing_allocated',
        ]);
        Sanctum::actingAs($waiting);
        $this->getJson(self::ROOT.'/my-requests?status=accepted')->assertOk()
            ->assertJsonPath('data.0.id', $second)->assertJsonPath('data.0.status', 'accepted');
        $this->assertDatabaseHas('listing_requests', ['id' => $second, 'status' => 'completed']);
    }

    public function test_student_cannot_change_or_close_another_users_listing(): void
    {
        $listing = $this->listing($this->provider, 'wanted');
        $request = ListingRequest::query()->create([
            'listing_id' => $listing->id,
            'requester_id' => $this->buyer->id,
            'intent' => ListingRequest::BROWSE,
            'status' => 'pending',
        ])->refresh();
        $path = self::ROOT."/listings/{$listing->id}";

        Sanctum::actingAs($this->buyer);
        $this->patchJson($path, ['title' => 'Unauthorized edit'])->assertForbidden();
        $this->deleteJson($path)->assertForbidden();
        $this->patchJson($path.'/withdraw')->assertNotFound();

        $this->assertSame($listing->getAttributes(), $listing->fresh()?->getAttributes());
        $this->assertSame($request->getAttributes(), $request->fresh()?->getAttributes());
    }

    public function test_admin_cannot_edit_or_delete_another_users_listing(): void
    {
        $this->buyer->update(['role' => 'admin']);
        $listing = $this->listing($this->provider, 'wanted');
        $path = self::ROOT."/listings/{$listing->id}";

        Sanctum::actingAs($this->buyer);
        $this->putJson($path, ['title' => 'Unauthorized admin edit'])->assertForbidden();
        $this->deleteJson($path)->assertForbidden();
        $this->patchJson($path.'/withdraw')->assertForbidden();

        $this->assertSame($listing->getAttributes(), $listing->fresh()?->getAttributes());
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
        $this->action($this->provider, $match, 'release', 2)->assertOk();
        Sanctum::actingAs($this->buyer);

        $this->deleteJson($path)->assertOk();
        $this->assertDatabaseHas('marketplace_listings', ['id' => $this->wanted->id, 'status' => 'closed']);
        $this->assertDatabaseHas('listing_requests', ['id' => $match, 'status' => 'rejected', 'rejection_reason' => 'schedule_released']);
        $this->patchJson($path.'/withdraw')->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertSame('active', $this->supply->fresh()->status);
    }

    public function test_browse_repeat_attempts_keep_terminal_history_and_block_only_active_attempts(): void
    {
        $first = $this->browse($this->buyer, $this->supply)->assertOk()->json('data.id');
        $this->browse($this->buyer, $this->supply)->assertUnprocessable()->assertJsonValidationErrors('request');
        $this->patchJson(self::ROOT."/requests/{$first}/cancel", ['expected_state_version' => 1])->assertOk();
        $second = $this->browse($this->buyer, $this->supply)->assertOk()->json('data.id');

        $this->assertNotSame($first, $second);
        $this->assertDatabaseHas('listing_requests', ['id' => $first, 'status' => 'cancelled']);
        $this->assertDatabaseHas('listing_requests', ['id' => $second, 'status' => 'pending', 'source_listing_id' => null]);
        $this->getJson(self::ROOT.'/my-requests?status=cancelled')->assertOk()->assertJsonPath('data.0.id', $first);
    }

    public function test_a_direct_request_hides_the_buyer_supply_combination_in_both_directions(): void
    {
        $this->listing($this->buyer, 'wanted');
        $direct = $this->browse($this->buyer, $this->supply)->assertOk()->json('data.id');
        $this->getJson(self::ROOT.'/matches/items')->assertOk()->assertJsonPath('meta.returned_match_count', 0);
        Sanctum::actingAs($this->provider);
        $this->getJson(self::ROOT.'/matches/wanted')->assertOk()->assertJsonPath('meta.returned_match_count', 0);
        $this->patchJson(self::ROOT."/requests/{$direct}/status", ['status' => 'rejected', 'expected_state_version' => 1])->assertOk();
        $this->getJson(self::ROOT.'/matches/wanted')->assertOk()->assertJsonPath('meta.returned_match_count', 2);
        Sanctum::actingAs($this->buyer);
        $this->getJson(self::ROOT.'/matches/items')->assertOk()->assertJsonPath('meta.returned_match_count', 2);
    }

    public function test_scheduled_buyer_cannot_cancel_even_if_the_provider_is_suspended(): void
    {
        $match = $this->match($this->buyer, $this->wanted, $this->supply)->assertCreated()->json('data.id');
        $this->action($this->provider, $match, 'accept', 1, $this->schedule())->assertOk();
        $this->provider->update(['status' => 'suspended']);
        $this->assertDatabaseCount('marketplace_listing_reservations', 2);
        $this->action($this->provider, $match, 'release', 2)->assertForbidden();
        $this->action($this->buyer, $match, 'cancel', 2)->assertForbidden();
        $this->assertDatabaseCount('marketplace_listing_reservations', 2);
        Sanctum::actingAs($this->buyer);
        $this->getJson(self::ROOT.'/transactions/'.$match)->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.allowed_actions', []);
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
        $this->travel(2)->hours();
        $this->action($this->provider, $match, 'complete', 2)->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertSame('closed', $this->wanted->fresh()->status);
        $this->assertSame('closed', $donation->fresh()->status);
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
    }

    public function test_the_transaction_endpoint_completes_a_browse_donation_before_the_meeting(): void
    {
        $donation = $this->listing($this->provider, 'donation');
        $id = $this->browse($this->buyer, $donation)->assertOk()->json('data.id');
        Sanctum::actingAs($this->provider);
        $this->postJson(self::ROOT."/requests/{$id}/accept", $this->schedule())->assertOk();

        $this->action($this->provider, $id, 'complete', 2)->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.target_listing.status', 'sold');
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);
        $this->assertSame(1, $this->buyer->notifications()->where('data->event', 'completed')->count());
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
        $this->browse($this->buyer, $this->supply)->assertOk();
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

    public function test_my_request_history_prioritizes_browse_requests_needing_confirmation(): void
    {
        $extraSellers = User::factory()->count(2)->create(['role' => 'student', 'status' => 'active']);
        $listings = [
            $this->listing($this->provider, 'sale', 'active'),
            $this->listing($extraSellers[0], 'sale', 'active'),
            $this->listing($extraSellers[1], 'sale', 'active'),
        ];

        $requests = [];
        foreach ($listings as $index => $listing) {
            $requests[$index] = ListingRequest::create([
                'listing_id' => $listing->id,
                'requester_id' => $this->buyer->id,
                'status' => 'pending',
                'confirmation' => true,
                'message' => 'Request '.$index,
            ]);
        }

        foreach ([1, 2] as $index) {
            $listing = $listings[$index];
            $listing->update([
                'title' => $listing->title.' Updated',
                'terms_version' => $listing->terms_version + 1,
            ]);
            $requests[$index]->update([
                'confirmation' => false,
                'terms_snapshot' => ['browse' => [
                    'id' => $listing->id,
                    'version' => $listing->terms_version - 1,
                    'title' => $listing->title.' Old',
                    'description' => $listing->description,
                    'listing_type' => $listing->listing_type,
                    'price' => $listing->price,
                    'category_id' => $listing->category_id,
                    'category' => ['id' => $this->category->id, 'name' => $this->category->name],
                    'condition' => $listing->condition,
                    'images' => [],
                ]],
            ]);
        }

        $normal = ListingRequest::create([
            'listing_id' => $this->listing($this->provider, 'donation', 'active')->id,
            'requester_id' => $this->buyer->id,
            'status' => 'pending',
            'confirmation' => true,
            'message' => 'Normal pending',
        ]);

        // Initial matched-offer confirmation (never confirmed before edit) must not be prioritized.
        $matchedSource = $this->listing($this->buyer, 'sale', 'active');
        $matchedTarget = $this->listing($this->provider, 'wanted', 'active');
        $initialMatchedOffer = ListingRequest::create([
            'source_listing_id' => $matchedSource->id,
            'listing_id' => $matchedTarget->id,
            'requester_id' => $this->provider->id,
            'intent' => ListingRequest::MATCHED_OFFER,
            'status' => 'pending',
            'confirmation' => false,
            'message' => 'Initial matched offer',
            'terms_snapshot' => [
                'source' => ['id' => $matchedSource->id, 'version' => $matchedSource->terms_version, 'title' => $matchedSource->title, 'listing_type' => $matchedSource->listing_type, 'price' => $matchedSource->price],
                'target' => ['id' => $matchedTarget->id, 'version' => $matchedTarget->terms_version, 'title' => $matchedTarget->title, 'listing_type' => $matchedTarget->listing_type, 'price' => $matchedTarget->price],
            ],
        ]);

        Sanctum::actingAs($this->buyer);
        $response = $this->getJson(self::ROOT.'/my-requests?include_matched=1&per_page=2&page=1')
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertSame([$requests[2]->id, $requests[1]->id], $ids);
        $this->assertSame(4, $response->json('meta.total'));

        $page2 = $this->getJson(self::ROOT.'/my-requests?include_matched=1&per_page=2&page=2')
            ->assertOk();
        $page2Ids = collect($page2->json('data'))->pluck('id')->all();
        $allIds = array_merge($ids, $page2Ids, collect($this->getJson(self::ROOT.'/my-requests?include_matched=1&per_page=2&page=3')->assertOk()->json('data'))->pluck('id')->all());
        $this->assertSame([$requests[2]->id, $requests[1]->id], array_slice($allIds, 0, 2));
        $this->assertContains($requests[0]->id, $allIds);
        $this->assertContains($normal->id, $allIds);
        $this->assertNotContains($initialMatchedOffer->id, $ids); // initial matched-offer confirmation is not review-priority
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
