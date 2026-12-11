<?php

namespace Tests\Feature\Marketplace;

use App\Jobs\DeliverMarketplaceMatchNotifications;
use App\Jobs\DiscoverMarketplaceMatches;
use App\Models\ListingRequest;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\Storage\CloudinaryService;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MarketplaceTransactionSchema;
use Tests\TestCase;

final class MarketplaceMatchNotificationTest extends TestCase
{
    private const MARKETPLACE = '/api/v1/marketplace';

    private const EMBEDDINGS = 'http://matching.test/v1/embeddings';

    private MarketplaceCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME));
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertSame('', $connection->selectOne('PRAGMA database_list')->file);

        MarketplaceTransactionSchema::legacy();
        MarketplaceTransactionSchema::expandAndBackfill();
        config(['marketplace_matching.ai.enabled' => false]);
        Http::preventStrayRequests();
        Event::fake([BroadcastNotificationCreated::class]);

        $this->category = MarketplaceCategory::create(['name' => 'Electronics']);
    }

    #[DataProvider('supplyTypes')]
    public function test_new_supply_notifies_both_owners_with_persisted_payloads_and_private_broadcasts(string $type): void
    {
        [$seller, $buyer, $unrelated] = $this->students(3);
        $title = 'Dell Laptop <b>15</b>';
        $this->listing($buyer, 'wanted', $title);
        $this->fakeImageUpload();

        $this->postListing($seller, $type, $title);
        $this->assertDatabaseCount('notifications', 0);
        Http::assertNothingSent();
        $this->runNextJob(DiscoverMarketplaceMatches::class);
        $this->runNextJob(DeliverMarketplaceMatchNotifications::class);

        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('listing_requests', 0);
        $this->assertDatabaseCount('marketplace_listing_reservations', 0);

        $item = $buyer->notifications()->sole();
        $wanted = $seller->notifications()->sole();
        $this->assertSame('marketplace_matching_item_found', $item->type);
        $this->assertSame('marketplace_matching_wanted_found', $wanted->type);
        $this->assertNotSame($item->id, $wanted->id);
        $this->assertSame([
            'title' => 'New Matching Item Found',
            'message' => "A new {$type} listing matches your Wanted post \"{$title}\".",
            'action_url' => '/marketplace/matched-items?direction=items',
            'action_label' => 'View Match',
        ], $item->data);
        $this->assertSame([
            'title' => 'New Matching Wanted Post',
            'message' => "A student is looking for an item that matches your {$type} post \"{$title}\".",
            'action_url' => '/marketplace/matched-items?direction=wanted',
            'action_label' => 'View Match',
        ], $wanted->data);
        Event::assertDispatchedTimes(BroadcastNotificationCreated::class, 2);
        foreach ([$item, $wanted] as $notification) {
            Event::assertDispatched(BroadcastNotificationCreated::class, fn ($event) => $event->notification->id === $notification->id
                && $event->broadcastWith() === [...$notification->data, 'id' => $notification->id, 'type' => $notification->type]
                && $event->broadcastOn()[0]->name === "private-App.Models.User.{$notification->notifiable_id}");
        }

        Sanctum::actingAs($buyer);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $item->id)->assertJsonPath('data.0.data', $item->data);
        $this->getJson('/api/v1/notifications/unread-count')->assertExactJson(['data' => ['unread_count' => 1]]);
        $this->patchJson("/api/v1/notifications/{$wanted->id}/read")->assertNotFound();

        Sanctum::actingAs($seller);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $wanted->id)->assertJsonPath('data.0.data', $wanted->data);

        Sanctum::actingAs($unrelated);
        $this->getJson('/api/v1/notifications')->assertJsonCount(0, 'data');
    }

    public static function supplyTypes(): array
    {
        return ['sale' => ['sale'], 'donation' => ['donation']];
    }

    public function test_new_wanted_discovers_both_supply_types_beyond_the_ui_limit_in_paced_batches(): void
    {
        [$buyer, $seller, $donor] = $this->students(3);
        for ($index = 0; $index < 12; $index++) {
            $this->listing($seller, 'sale');
        }
        $this->listing($donor, 'donation')->forceFill(['created_at' => now()->subDay()])->save();
        $this->listing($seller, 'sale')->forceFill(['created_at' => now()->subDays(2)])->save();
        config(['marketplace_matching.candidate_limit' => 13]);

        $this->postListing($buyer, 'wanted');
        $this->runNextJob(DiscoverMarketplaceMatches::class);
        $this->runNextJob(DeliverMarketplaceMatchNotifications::class);

        $this->assertSame(12, $buyer->notifications()->count());
        $this->assertSame(0, $donor->notifications()->count());
        $this->assertNull(Queue::connection('database')->pop());
        $this->travel(60)->seconds();
        $this->runNextJob(DeliverMarketplaceMatchNotifications::class);
        $this->assertSame(13, $buyer->notifications()->count());
        $this->assertSame(1, $donor->notifications()->count());
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_material_update_discovers_a_pair_and_both_directions_and_retries_preserve_read_rows(): void
    {
        [$buyer, $seller] = $this->students(2);
        $wanted = $this->listing($buyer, 'wanted', 'Laptop Charger');
        $supply = $this->listing($seller, 'sale');
        Sanctum::actingAs($buyer);
        $this->getJson(self::MARKETPLACE.'/matches/items')->assertOk()->assertJsonCount(0, 'data.0.matches');

        $this->putJson(self::MARKETPLACE."/listings/{$wanted->id}", ['title' => 'Dell Laptop'])->assertOk();
        $this->runNextJob(DiscoverMarketplaceMatches::class);
        $delivery = $this->runNextJob(DeliverMarketplaceMatchNotifications::class);
        $notification = $buyer->notifications()->sole();
        $this->patchJson("/api/v1/notifications/{$notification->id}/read")->assertOk();

        $this->app->call([$delivery, 'handle']);
        $this->putJson(self::MARKETPLACE."/listings/{$wanted->id}", ['description' => 'Materials for class'])->assertOk();
        $this->runNextJob(DiscoverMarketplaceMatches::class);
        $this->runNextJob(DeliverMarketplaceMatchNotifications::class);
        $this->putJson(self::MARKETPLACE."/listings/{$wanted->id}", ['description' => 'Materials for class'])->assertOk();
        $this->assertDatabaseCount('jobs', 0);

        $this->runDiscoveryFor($supply);
        $this->runNextJob(DeliverMarketplaceMatchNotifications::class);
        $this->getJson(self::MARKETPLACE.'/matches/items')->assertOk()->assertJsonCount(1, 'data.0.matches');
        $this->getJson(self::MARKETPLACE.'/matches/items')->assertOk();

        $this->assertDatabaseCount('notifications', 2);
        Event::assertDispatchedTimes(BroadcastNotificationCreated::class, 2);
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_refresh_and_discovery_exclude_own_incompatible_unavailable_and_inaccessible_listings(): void
    {
        [$buyer, $seller, $suspended, $admin] = $this->students(4);
        $suspended->update(['status' => 'suspended']);
        $admin->update(['role' => 'admin']);
        $this->listing($buyer, 'sale');
        $this->listing($seller, 'sale', 'Laptop Charger');
        $this->listing($seller, 'sale', attributes: ['status' => 'closed']);
        $this->listing($seller, 'sale', attributes: ['status' => 'reserved']);
        $this->listing($suspended, 'sale');
        $this->listing($admin, 'sale');

        $this->postListing($buyer, 'wanted');
        $this->runNextJob(DiscoverMarketplaceMatches::class);
        $this->getJson(self::MARKETPLACE.'/matches/items')->assertOk()->assertJsonCount(0, 'data.0.matches');
        $this->getJson(self::MARKETPLACE.'/matches/items')->assertOk();

        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('notifications', 0);
        Event::assertNotDispatched(BroadcastNotificationCreated::class);
    }

    public function test_refreshing_eligible_historical_pairs_never_enqueues_discovery_or_sends_notifications(): void
    {
        [$buyer, $seller] = $this->students(2);
        $this->listing($buyer, 'wanted');
        $this->listing($seller, 'sale');
        Sanctum::actingAs($buyer);
        $this->getJson(self::MARKETPLACE.'/matches/items')->assertOk()->assertJsonCount(1, 'data.0.matches');
        $this->getJson(self::MARKETPLACE.'/matches/items')->assertOk();
        Sanctum::actingAs($seller);
        $this->getJson(self::MARKETPLACE.'/matches/wanted')->assertOk()->assertJsonCount(1, 'data.0.matches');

        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('notifications', 0);
        Event::assertNotDispatched(BroadcastNotificationCreated::class);
    }

    public function test_delivery_skips_candidates_that_changed_after_scoring_and_stops_for_an_inactive_source_owner(): void
    {
        [$buyer, $seller] = $this->students(2);
        $wanted = $this->listing($buyer, 'wanted');
        $edited = $this->listing($seller, 'sale');
        $deleted = $this->listing($seller, 'sale');
        $closed = $this->listing($seller, 'sale');
        $this->runDiscoveryFor($wanted);
        $edited->update(['title' => 'Laptop Charger']);
        $deleted->delete();
        $closed->update(['status' => 'closed']);
        $this->runNextJob(DeliverMarketplaceMatchNotifications::class);
        $this->assertDatabaseCount('notifications', 0);

        $this->listing($seller, 'donation');
        $this->runDiscoveryFor($wanted);
        $buyer->update(['status' => 'suspended']);
        $this->runNextJob(DeliverMarketplaceMatchNotifications::class);

        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    #[DataProvider('blockingRequests')]
    public function test_delivery_rechecks_requests_created_after_discovery(string $intent, bool $discoverFromWanted): void
    {
        [$buyer, $seller] = $this->students(2);
        $wanted = $this->listing($buyer, 'wanted');
        $supply = $this->listing($seller, 'sale');
        $this->runDiscoveryFor($discoverFromWanted ? $wanted : $supply);

        DB::table('listing_requests')->insert([
            'listing_id' => $supply->id,
            'source_listing_id' => $intent === ListingRequest::MATCHED_REQUEST ? $wanted->id : null,
            'requester_id' => $buyer->id,
            'intent' => $intent,
            'status' => 'pending',
        ]);
        $this->runNextJob(DeliverMarketplaceMatchNotifications::class);

        $this->assertDatabaseCount('notifications', 0);
        Event::assertNotDispatched(BroadcastNotificationCreated::class);
    }

    public static function blockingRequests(): array
    {
        return [
            'buyer has a Browse request' => [ListingRequest::BROWSE, true],
            'supply has a Browse requester' => [ListingRequest::BROWSE, false],
            'the pair has a matched request' => [ListingRequest::MATCHED_REQUEST, false],
        ];
    }

    public function test_listing_and_notification_rollbacks_discard_their_after_commit_work(): void
    {
        [$buyer, $seller] = $this->students(2);
        $wanted = $this->listing($buyer, 'wanted');
        $supply = $this->listing($seller, 'sale');

        DB::beginTransaction();
        $this->postListing($buyer, 'wanted');
        $this->putJson(self::MARKETPLACE."/listings/{$wanted->id}", ['title' => 'Updated Laptop'])->assertOk();
        $this->assertDatabaseCount('jobs', 0);
        DB::rollBack();

        $this->assertDatabaseCount('marketplace_listings', 2);
        $this->assertSame('Dell Laptop', $wanted->fresh()->title);
        $this->assertDatabaseCount('jobs', 0);

        $this->runDiscoveryFor($supply);
        DB::beginTransaction();
        $this->runNextJob(DeliverMarketplaceMatchNotifications::class);
        $this->assertDatabaseCount('notifications', 2);
        Event::assertNotDispatched(BroadcastNotificationCreated::class);
        DB::rollBack();

        $this->assertDatabaseCount('notifications', 0);
        Event::assertNotDispatched(BroadcastNotificationCreated::class);
        $this->runNextJob(DeliverMarketplaceMatchNotifications::class);
        Event::assertDispatchedTimes(BroadcastNotificationCreated::class, 2);
    }

    #[DataProvider('inferenceAvailability')]
    public function test_discovery_preserves_semantic_matches_and_rule_fallback(bool $available): void
    {
        [$buyer, $seller, $donor] = $this->students(3);
        $wanted = $this->listing($buyer, 'wanted', 'Laptop');
        $this->listing($seller, 'sale', 'Dell Laptop');
        $this->listing($donor, 'donation', 'Notebook Computer');

        config(['marketplace_matching.ai.enabled' => true, 'marketplace_matching.ai.url' => 'http://matching.test']);
        $identity = config('marketplace_matching.ai.identity');
        $vector = array_fill(0, $identity['dimensions'], 0);
        $vector[0] = 1;
        Http::fake([self::EMBEDDINGS => $available
            ? fn (Request $request) => Http::response($identity + ['embeddings' => array_fill(0, count($request['texts']), $vector)])
            : Http::response([], 503)]);

        $this->runDiscoveryFor($wanted);
        $this->runNextJob(DeliverMarketplaceMatchNotifications::class);

        Http::assertSentCount(1);
        $this->assertSame($available ? 2 : 1, $buyer->notifications()->count());
        $this->assertSame(1, $seller->notifications()->count());
        $this->assertSame($available ? 1 : 0, $donor->notifications()->count());
        $this->assertDatabaseCount('jobs', 0);
    }

    public static function inferenceAvailability(): array
    {
        return ['available' => [true], 'unavailable' => [false]];
    }

    private function runDiscoveryFor(MarketplaceListing $listing): void
    {
        DiscoverMarketplaceMatches::dispatch($listing->id);
        $this->runNextJob(DiscoverMarketplaceMatches::class);
    }

    private function runNextJob(string $class): object
    {
        $job = Queue::connection('database')->pop();
        $this->assertNotNull($job, "Expected a queued {$class} job.");
        $this->assertSame($class, $job->payload()['displayName']);
        $job->fire();

        return unserialize($job->payload()['data']['command'], ['allowed_classes' => [$class]]);
    }

    private function students(int $count): array
    {
        return User::factory()->count($count)->create(['role' => 'student', 'status' => 'active'])->all();
    }

    private function listing(User $owner, string $type, string $title = 'Dell Laptop', array $attributes = []): MarketplaceListing
    {
        return MarketplaceListing::query()->create($attributes + [
            'user_id' => $owner->id,
            'category_id' => $this->category->id,
            'listing_type' => $type,
            'title' => $title,
            'price' => $type === 'sale' ? '15.00' : null,
            'status' => 'pending',
        ]);
    }

    private function postListing(User $owner, string $type, string $title = 'Dell Laptop'): void
    {
        Sanctum::actingAs($owner);
        $data = [
            'category_id' => $this->category->id,
            'title' => $title,
            'listing_type' => $type,
        ];
        if ($type === 'sale') {
            $data['price'] = 15;
        }
        if ($type !== 'wanted') {
            $data['images'] = [UploadedFile::fake()->image('item.jpg')];
        }
        $this->post(self::MARKETPLACE.'/listings', $data, ['Accept' => 'application/json'])->assertCreated();
    }

    private function fakeImageUpload(): void
    {
        $this->mock(CloudinaryService::class)->shouldReceive('uploadImage')->once()->andReturn([
            'public_id' => 'test-image',
            'asset_id' => 'test-asset',
            'secure_url' => 'https://example.test/item.jpg',
            'resource_type' => 'image',
            'delivery_type' => 'upload',
        ]);
    }
}
