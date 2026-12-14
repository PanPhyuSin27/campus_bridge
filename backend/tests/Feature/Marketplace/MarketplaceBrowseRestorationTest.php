<?php

namespace Tests\Feature\Marketplace;

use App\Models\CampusLocation;
use App\Models\ListingRequest;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Notifications\GlobalNotification;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PDO;
use Tests\Support\MarketplaceTransactionSchema;
use Tests\TestCase;

final class MarketplaceBrowseRestorationTest extends TestCase
{
    private const ROOT = '/api/v1/marketplace';

    private User $buyer;

    private User $seller;

    private User $otherBuyer;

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
        Http::preventStrayRequests();

        [$this->buyer, $this->seller, $this->otherBuyer] = User::factory()
            ->count(3)
            ->create(['role' => 'student', 'status' => 'active']);
        $this->category = MarketplaceCategory::create(['name' => 'Electronics']);
        $this->location = CampusLocation::create([
            'name' => 'Library',
            'building' => 'Main',
            'is_active' => true,
        ]);
    }

    public function test_browse_request_can_be_cancelled_and_retried_without_transaction_revisions(): void
    {
        $listing = $this->listing($this->seller);

        $requestId = $this->browse($this->buyer, $listing)
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->json('data.id');

        $this->browse($this->buyer, $listing)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['request']);

        Sanctum::actingAs($this->buyer);
        $this->patchJson(self::ROOT."/requests/{$requestId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $retryId = $this->browse($this->buyer, $listing)
            ->assertOk()
            ->json('data.id');

        $this->assertNotSame($requestId, $retryId);
        $this->assertDatabaseHas('listing_requests', [
            'id' => $requestId,
            'intent' => ListingRequest::BROWSE,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('listing_requests', [
            'id' => $retryId,
            'intent' => ListingRequest::BROWSE,
            'status' => 'pending',
        ]);

        Sanctum::actingAs($this->seller);
        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonFragment([
                'action_url' => '/seller/requests?tab=requests&item='.$listing->id.'&request='.$retryId,
                'message' => 'A student has requested your listing.',
            ]);
    }

    public function test_browse_broadcast_matches_the_notification_persisted_at_commit(): void
    {
        Event::fake([BroadcastNotificationCreated::class]);
        $listing = $this->listing($this->seller);

        DB::transaction(function () use ($listing): void {
            $this->browse($this->buyer, $listing)->assertOk();
            Event::assertNotDispatched(BroadcastNotificationCreated::class);
        });

        $this->browse($this->buyer, $listing)->assertUnprocessable();
        $this->assertDatabaseCount('notifications', 1);
        $notification = DB::table('notifications')->sole();
        $data = json_decode($notification->data, true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame($listing->id, $data['listing_id']);
        $this->assertSame('A student has requested your listing.', $data['message']);
        Event::assertDispatchedTimes(BroadcastNotificationCreated::class);
        Event::assertDispatched(
            BroadcastNotificationCreated::class,
            fn (BroadcastNotificationCreated $event): bool => $event->notification->id === $notification->id
                && $event->notifiable->is($this->seller)
                && $event->data === $data
        );
    }

    public function test_browse_broadcast_is_discarded_when_the_outer_transaction_rolls_back(): void
    {
        Event::fake([BroadcastNotificationCreated::class]);
        $listing = $this->listing($this->seller);

        DB::beginTransaction();
        try {
            $this->browse($this->buyer, $listing)->assertOk();
            $this->assertDatabaseCount('notifications', 1);
            Event::assertNotDispatched(BroadcastNotificationCreated::class);
        } finally {
            DB::rollBack();
        }

        $this->assertDatabaseCount('listing_requests', 0);
        $this->assertDatabaseCount('notifications', 0);
        Event::assertNotDispatched(BroadcastNotificationCreated::class);

        $this->browse($this->buyer, $listing)->assertOk();
        $this->assertDatabaseCount('notifications', 1);
        Event::assertDispatchedTimes(BroadcastNotificationCreated::class, 1);
    }

    public function test_account_notification_pages_counts_and_read_all_share_the_same_scope(): void
    {
        $listing = $this->listing($this->seller);
        $this->browse($this->buyer, $listing)->assertOk();
        $transactionNotification = $this->seller->notifications()->sole();
        $this->seller->notify(new GlobalNotification(
            'New Listing Save',
            'A student saved your listing.',
            ['type' => 'marketplace_listing_saved'],
        ));
        $saveNotification = $this->seller->notifications()->where('type', GlobalNotification::class)->sole();
        $saveNotification->forceFill(['created_at' => now()->addSecond()])->save();
        $this->otherBuyer->notify(new GlobalNotification('Other inbox', 'Another account only.'));

        Sanctum::actingAs($this->otherBuyer);
        $this->patchJson('/api/v1/notifications/'.$transactionNotification->id.'/read')->assertNotFound();

        Sanctum::actingAs($this->seller);
        $this->getJson('/api/v1/notifications?per_page=1&page=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', $saveNotification->id);
        $this->getJson('/api/v1/notifications?per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('data.0.id', $transactionNotification->id);
        $this->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 2);
        $this->patchJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('updated_count', 2);
        $this->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);

        $this->assertSame(1, $this->otherBuyer->unreadNotifications()->count());
    }

    public function test_browse_request_history_excludes_matched_transactions(): void
    {
        $listing = $this->listing($this->seller);
        $wantedListing = $this->listing($this->buyer, 'wanted');

        $browse = ListingRequest::query()->create([
            'listing_id' => $listing->id,
            'requester_id' => $this->buyer->id,
            'intent' => ListingRequest::BROWSE,
            'message' => 'Browse message',
            'status' => 'pending',
        ]);
        ListingRequest::query()->create([
            'listing_id' => $listing->id,
            'source_listing_id' => $wantedListing->id,
            'requester_id' => $this->buyer->id,
            'intent' => ListingRequest::MATCHED_REQUEST,
            'message' => 'Matched message',
            'status' => 'pending',
            'confirmation' => false,
        ]);

        Sanctum::actingAs($this->buyer);
        $this->getJson(self::ROOT.'/my-requests')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $browse->id)
            ->assertJsonMissing(['message' => 'Matched message']);

        Sanctum::actingAs($this->seller);
        $this->getJson(self::ROOT.'/listings/'.$listing->id.'/requests')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $browse->id);
    }

    public function test_marketplace_request_history_returns_numbered_server_pages_and_totals(): void
    {
        for ($index = 0; $index < 11; $index++) {
            $listing = $this->listing($this->seller);
            ListingRequest::query()->create([
                'listing_id' => $listing->id,
                'requester_id' => $this->buyer->id,
                'intent' => ListingRequest::BROWSE,
                'status' => 'pending',
                'confirmation' => true,
                'created_at' => now()->addSeconds($index),
                'updated_at' => now()->addSeconds($index),
            ]);
        }

        Sanctum::actingAs($this->buyer);
        $outgoing = self::ROOT.'/my-requests?include_matched=1&per_page=10';
        $outgoingFirstPage = $this->getJson($outgoing.'&page=1')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 11)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2);
        $this->assertIsString($outgoingFirstPage->json('links.next'));
        $this->getJson($outgoing.'&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 11)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2);

        $incomingListing = $this->listing($this->seller);
        for ($index = 0; $index < 11; $index++) {
            $requester = User::factory()->create(['role' => 'student', 'status' => 'active']);
            ListingRequest::query()->create([
                'listing_id' => $incomingListing->id,
                'requester_id' => $requester->id,
                'intent' => ListingRequest::BROWSE,
                'status' => 'pending',
                'confirmation' => true,
                'created_at' => now()->addSeconds($index),
                'updated_at' => now()->addSeconds($index),
            ]);
        }

        Sanctum::actingAs($this->seller);
        $incoming = self::ROOT."/listings/{$incomingListing->id}/requests?include_matched=1&per_page=10";
        $this->getJson($incoming.'&page=1')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 11)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2);
        $this->getJson($incoming.'&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 11)
            ->assertJsonPath('meta.current_page', 2);
    }

    public function test_pending_history_filter_includes_waiting_for_item_availability_when_paged(): void
    {
        $listing = $this->listing($this->seller, status: 'reserved');
        $waitingRequest = ListingRequest::query()->create([
            'listing_id' => $listing->id,
            'requester_id' => $this->buyer->id,
            'intent' => ListingRequest::BROWSE,
            'status' => 'pending',
            'confirmation' => false,
        ]);
        $activeListing = $this->listing($this->seller, status: 'active');
        $pendingRequest = ListingRequest::query()->create([
            'listing_id' => $activeListing->id,
            'requester_id' => $this->otherBuyer->id,
            'intent' => ListingRequest::BROWSE,
            'status' => 'pending',
            'confirmation' => true,
        ]);
        Sanctum::actingAs($this->seller);

        // Pending filter includes waiting-for-item-availability rows (backward compat status=waiting still accepted).
        $this->getJson(self::ROOT."/listings/{$listing->id}/requests?include_matched=1&per_page=10&page=1&status=waiting")->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $waitingRequest->id);
        $this->getJson(self::ROOT."/listings/{$listing->id}/requests?include_matched=1&per_page=10&page=1&status=pending")->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $waitingRequest->id);
        $this->getJson(self::ROOT."/listings/{$activeListing->id}/requests?include_matched=1&per_page=10&page=1&status=pending")->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $pendingRequest->id);
    }

    public function test_browse_completion_before_the_meeting_keeps_history_and_notifies_once(): void
    {
        $listing = $this->listing($this->seller, 'sale', 'active');
        $buyerRequestId = $this->browse($this->buyer, $listing)->assertOk()->json('data.id');
        $queuedRequestId = $this->browse($this->otherBuyer, $listing)->assertOk()->json('data.id');
        $matchedBuyer = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $matchedWanted = $this->listing($matchedBuyer, 'wanted', 'active');
        $matchedRequest = ListingRequest::query()->create([
            'listing_id' => $listing->id,
            'source_listing_id' => $matchedWanted->id,
            'requester_id' => $matchedBuyer->id,
            'intent' => ListingRequest::MATCHED_REQUEST,
            'status' => 'pending',
            'confirmation' => true,
        ]);

        $meeting = now()->addHour();
        $this->schedule($this->seller, $buyerRequestId, $meeting->toIso8601String())
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        Sanctum::actingAs($this->buyer);
        $this->patchJson(self::ROOT."/requests/{$buyerRequestId}/cancel")
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson(self::ROOT."/transactions/{$buyerRequestId}/cancel", ['expected_state_version' => 2])
            ->assertForbidden()->assertJsonPath('code', 'action_forbidden');
        $this->getJson(self::ROOT."/transactions/{$buyerRequestId}")->assertOk()
            ->assertJsonPath('data.allowed_actions', [])
            ->assertJsonPath('data.schedule.campus_location.name', $this->location->name);

        $this->assertDatabaseHas('marketplace_listing_reservations', [
            'listing_id' => $listing->id,
            'listing_request_id' => $buyerRequestId,
            'reopen_status' => 'active',
        ]);
        $this->assertDatabaseHas('listing_requests', [
            'id' => $queuedRequestId,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('listing_requests', [
            'id' => $matchedRequest->id,
            'status' => 'pending',
        ]);

        $completePath = self::ROOT.'/listings/'.$listing->id.'/complete';
        $payload = ['listing_request_id' => $buyerRequestId, 'expected_state_version' => 2];

        Sanctum::actingAs($this->buyer);
        $this->patchJson($completePath, $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('listing');

        Sanctum::actingAs($this->seller);
        $this->patchJson($completePath, ['listing_request_id' => $buyerRequestId])
            ->assertStatus(428)->assertJsonPath('code', 'precondition_required');
        $this->patchJson($completePath, ['expected_state_version' => 2])
            ->assertStatus(428)->assertJsonPath('code', 'precondition_required');
        $this->patchJson($completePath, [...$payload, 'expected_state_version' => 1])
            ->assertConflict()
            ->assertJsonPath('code', 'stale_transaction');
        $this->assertDatabaseCount('marketplace_listing_reservations', 1);

        $this->assertTrue(now()->lt($meeting));
        $this->patchJson($completePath, $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'sold');

        $this->assertDatabaseHas('marketplace_listings', [
            'id' => $listing->id,
            'status' => 'sold',
        ]);
        $this->assertDatabaseHas('listing_requests', [
            'id' => $buyerRequestId,
            'status' => 'completed',
            'state_version' => 3,
        ]);
        $this->assertDatabaseHas('listing_requests', [
            'id' => $queuedRequestId,
            'status' => 'rejected',
            'rejection_reason' => 'listing_allocated',
            'seller_message' => 'This listing has been marked as sold. Your request is no longer available.',
        ]);
        $this->assertDatabaseHas('listing_requests', [
            'id' => $matchedRequest->id,
            'intent' => ListingRequest::MATCHED_REQUEST,
            'status' => 'rejected',
            'rejection_reason' => 'listing_allocated',
        ]);
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);

        $completion = $this->buyer->notifications()
            ->where('data->event', 'completed')
            ->sole();
        $this->patchJson($completePath, $payload)->assertConflict();
        $this->assertSame($completion->id, $this->buyer->notifications()->where('data->event', 'completed')->sole()->id);
        $this->getJson(self::ROOT.'/listings/'.$listing->id.'/requests?include_matched=1&status=completed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'completed');

        Sanctum::actingAs($this->buyer);
        $inbox = $this->getJson('/api/v1/notifications')->assertOk();
        $completedEvent = collect($inbox->json('data'))->firstWhere('id', $completion->id);
        $this->assertSame('completed', $completedEvent['data']['event'] ?? null);
        $this->assertSame('/my-requests?request='.$buyerRequestId, $completedEvent['data']['action_url'] ?? null);
        $this->getJson(self::ROOT.'/my-requests?include_matched=1&status=completed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'completed');
        $this->getJson(self::ROOT.'/my-requests?status=accepted')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $buyerRequestId)
            ->assertJsonPath('data.0.status', 'accepted')
            ->assertJsonPath('data.0.listing.status', 'sold');
    }

    public function test_browse_completion_requires_an_existing_confirmed_schedule(): void
    {
        $listing = $this->listing($this->seller, 'sale', 'active');
        $id = $this->browse($this->buyer, $listing)->assertOk()->json('data.id');
        $path = self::ROOT.'/listings/'.$listing->id.'/complete';

        Sanctum::actingAs($this->seller);
        $this->patchJson($path, ['listing_request_id' => $id, 'expected_state_version' => 1])
            ->assertConflict()->assertJsonPath('code', 'reservation_inconsistent');
        $meeting = now()->addHour();
        $this->schedule($this->seller, $id, $meeting->toIso8601String())->assertOk();
        $payload = ['listing_request_id' => $id, 'expected_state_version' => 2];

        $request = ListingRequest::findOrFail($id);
        $request->update(['meeting_at' => null]);
        $this->patchJson($path, $payload)->assertConflict()->assertJsonPath('code', 'invalid_transition');
        $request->update(['meeting_at' => $meeting, 'confirmation' => false]);
        $this->patchJson($path, $payload)->assertUnprocessable()->assertJsonValidationErrors('confirmation');

        $this->assertDatabaseHas('listing_requests', ['id' => $id, 'status' => 'accepted', 'state_version' => 2]);
        $this->assertDatabaseHas('marketplace_listing_reservations', ['listing_id' => $listing->id, 'listing_request_id' => $id]);
        $this->assertSame(0, $this->buyer->notifications()->where('data->event', 'completed')->count());
    }

    public function test_browse_release_requires_the_seller_and_the_reviewed_request_revision(): void
    {
        $listing = $this->listing($this->seller, 'sale', 'active');
        $requestId = $this->browse($this->buyer, $listing)->assertOk()->json('data.id');
        $this->schedule($this->seller, $requestId, now()->addHour()->toIso8601String())
            ->assertOk()->assertJsonPath('data.state_version', 2);
        $releasePath = self::ROOT.'/listings/'.$listing->id.'/release-schedule';
        $payload = ['listing_request_id' => $requestId, 'expected_state_version' => 2];
        $notificationCount = DB::table('notifications')->count();

        Sanctum::actingAs($this->otherBuyer);
        $this->patchJson($releasePath, $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('listing');

        Sanctum::actingAs($this->seller);
        $this->patchJson($releasePath, ['listing_request_id' => $requestId])
            ->assertStatus(428)->assertJsonPath('code', 'precondition_required');
        $this->patchJson($releasePath, ['expected_state_version' => 2])
            ->assertStatus(428)->assertJsonPath('code', 'precondition_required');
        $this->patchJson($releasePath, ['listing_request_id' => $requestId, 'expected_state_version' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('expected_state_version');
        $this->patchJson($releasePath, ['listing_request_id' => $requestId, 'expected_state_version' => 1])
            ->assertConflict()->assertJsonPath('code', 'stale_transaction');

        $this->assertSame('reserved', $listing->fresh()->status);
        $this->assertDatabaseHas('listing_requests', [
            'id' => $requestId, 'status' => 'accepted', 'state_version' => 2,
        ]);
        $this->assertDatabaseHas('marketplace_listing_reservations', [
            'listing_id' => $listing->id, 'listing_request_id' => $requestId, 'reopen_status' => 'active',
        ]);
        $this->assertDatabaseCount('marketplace_listing_reservations', 1);
        $this->assertDatabaseCount('notifications', $notificationCount);
    }

    public function test_browse_actions_cannot_release_or_complete_a_matched_reservation(): void
    {
        $supply = $this->listing($this->seller, 'sale', 'reserved');
        $wanted = $this->listing($this->buyer, 'wanted', 'reserved');
        $matched = ListingRequest::query()->create([
            'listing_id' => $supply->id,
            'source_listing_id' => $wanted->id,
            'requester_id' => $this->buyer->id,
            'intent' => ListingRequest::MATCHED_REQUEST,
            'status' => 'accepted',
            'confirmation' => true,
            'meeting_at' => now()->addHour(),
            'seller_phone' => '09123456789',
            'campus_location_id' => $this->location->id,
        ]);
        DB::table('marketplace_listing_reservations')->insert([
            [
                'listing_id' => $supply->id,
                'listing_request_id' => $matched->id,
                'reopen_status' => 'active',
            ],
            [
                'listing_id' => $wanted->id,
                'listing_request_id' => $matched->id,
                'reopen_status' => 'active',
            ],
        ]);

        Sanctum::actingAs($this->seller);
        $payload = ['listing_request_id' => $matched->id, 'expected_state_version' => $matched->state_version];
        $this->patchJson(self::ROOT.'/listings/'.$supply->id.'/release-schedule', $payload)->assertConflict();
        $this->patchJson(self::ROOT.'/listings/'.$supply->id.'/complete', $payload)->assertConflict();

        $this->assertDatabaseHas('listing_requests', [
            'id' => $matched->id,
            'intent' => ListingRequest::MATCHED_REQUEST,
            'status' => 'accepted',
            'state_version' => $matched->state_version,
        ]);
        $this->assertDatabaseCount('marketplace_listing_reservations', 2);
        $this->assertDatabaseHas('marketplace_listing_reservations', [
            'listing_id' => $supply->id, 'listing_request_id' => $matched->id,
        ]);
        $this->assertDatabaseHas('marketplace_listing_reservations', [
            'listing_id' => $wanted->id, 'listing_request_id' => $matched->id,
        ]);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame('reserved', $supply->fresh()->status);
        $this->assertSame('reserved', $wanted->fresh()->status);
    }

    public function test_owner_delete_closes_listing_and_retains_images_and_request_history(): void
    {
        $listing = $this->listing($this->seller);
        $image = $listing->images()->create([
            'cloudinary_public_id' => 'campusbridge/marketplace/restoration-test',
            'cloudinary_asset_id' => 'restoration-test-asset',
            'cloudinary_resource_type' => 'image',
            'cloudinary_delivery_type' => 'upload',
            'url' => 'https://example.test/restoration-test.jpg',
            'sort_order' => 1,
        ]);
        $requestId = $this->browse($this->buyer, $listing)->assertOk()->json('data.id');

        Sanctum::actingAs($this->seller);
        $this->deleteJson(self::ROOT.'/listings/'.$listing->id)->assertOk();

        $this->assertDatabaseHas('marketplace_listings', [
            'id' => $listing->id,
            'status' => 'closed',
        ]);
        $this->assertDatabaseHas('marketplace_listing_images', ['id' => $image->id]);
        $this->assertDatabaseHas('listing_requests', [
            'id' => $requestId,
            'status' => 'rejected',
            'rejection_reason' => 'listing_withdrawn',
            'seller_message' => 'This listing has been closed by the seller. Your request is no longer available.',
        ]);
    }

    private function listing(User $owner, string $type = 'sale', string $status = 'active'): MarketplaceListing
    {
        return MarketplaceListing::query()->create([
            'user_id' => $owner->id,
            'category_id' => $this->category->id,
            'title' => ucfirst($type).' listing',
            'description' => 'Listing used by an isolated Marketplace restoration test.',
            'listing_type' => $type,
            'price' => $type === 'sale' ? 15000 : null,
            'condition' => $type === 'wanted' ? null : 'good',
            'status' => $status,
        ]);
    }

    private function browse(User $buyer, MarketplaceListing $listing, array $data = []): TestResponse
    {
        Sanctum::actingAs($buyer);

        return $this->postJson(self::ROOT.'/listings/'.$listing->id.'/requests', $data + [
            'message' => 'Please let me know if this listing is available.',
        ]);
    }

    private function schedule(User $seller, int $requestId, string $meetingAt): TestResponse
    {
        Sanctum::actingAs($seller);

        return $this->postJson(self::ROOT.'/requests/'.$requestId.'/accept', [
            'seller_phone' => '09123456789',
            'campus_location_id' => $this->location->id,
            'seller_message' => 'Meet at the library entrance.',
            'meeting_at' => $meetingAt,
        ]);
    }
}
