<?php

namespace Tests\Feature\Marketplace;

use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Notifications\GlobalNotification;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PDO;
use Tests\Support\MarketplaceTransactionSchema;
use Tests\TestCase;

class MarketplaceListingPaginationTest extends TestCase
{

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME));
        $this->assertSame(':memory:', $connection->getDatabaseName());
        MarketplaceTransactionSchema::legacy();

        \Illuminate\Support\Facades\Schema::create('marketplace_listing_saves', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('marketplace_listing_id')
                ->constrained('marketplace_listings')
                ->cascadeOnDelete();

            $table->unique([
                'user_id',
                'marketplace_listing_id',
            ]);

            $table->timestamps();
        });

        \Illuminate\Support\Facades\Schema::create('marketplace_listing_reservations', function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->foreignId('listing_id')->primary()->constrained('marketplace_listings')->restrictOnDelete();
            $table->foreignId('listing_request_id')->constrained('listing_requests')->restrictOnDelete();
            $table->index('listing_request_id', 'idx_marketplace_reservation_request');
            $table->enum('reopen_status', ['pending', 'active']);
        });
        $this->student = User::factory()->create(['role' => 'student', 'status' => 'active']);
    }

    private function listing(string $title, array $attrs = []): MarketplaceListing
    {
        $category = $attrs['category_id'] ?? MarketplaceCategory::create(['name' => 'Books '.uniqid()])->id;
        return MarketplaceListing::create(array_merge([
            'user_id' => $this->student->id,
            'category_id' => $category,
            'title' => $title,
            'description' => 'desc',
            'listing_type' => 'sale',
            'price' => 1000,
            'condition' => 'good',
            'status' => 'pending',
        ], $attrs, ['category_id' => $category]));
    }

    public function test_marketplace_listings_are_paginated_server_side_with_meta(): void
    {
        $other = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $otherOwner = ['user_id' => $other->id];
        Sanctum::actingAs($this->student);
        $this->listing('My own pending listing');
        $this->listing('Closed listing', $otherOwner + ['status' => 'closed']);

        $this->getJson('/api/v1/marketplace/listings?per_page=10')->assertOk()
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.total', 0)
            ->assertJsonCount(0, 'data');

        $listing = $this->listing('Only one', $otherOwner);
        $one = $this->getJson('/api/v1/marketplace/listings?per_page=10')->assertOk();
        $one->assertJsonPath('meta.total', 1)->assertJsonPath('meta.last_page', 1)->assertJsonCount(1, 'data');
        $one->assertJsonPath('data.0.id', $listing->id);
        $this->getJson('/api/v1/marketplace/listings/'.$listing->id)
            ->assertOk()
            ->assertJsonPath('data.user.id', $other->id);
        $this->getJson('/api/v1/marketplace/listings?user_id='.$this->student->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        foreach (range(2, 10) as $i) {
            $this->listing('Item '.$i, $otherOwner);
        }
        $ten = $this->getJson('/api/v1/marketplace/listings?per_page=10&page=1')->assertOk();
        $ten->assertJsonCount(10, 'data')->assertJsonPath('meta.total', 10)->assertJsonPath('meta.last_page', 1);

        $this->listing('Item 11', $otherOwner);
        $page1 = $this->getJson('/api/v1/marketplace/listings?per_page=10&page=1')->assertOk();
        $page1->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 11)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 10);

        $page2 = $this->getJson('/api/v1/marketplace/listings?per_page=10&page=2')->assertOk();
        $page2->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 11)->assertJsonPath('meta.current_page', 2);

        foreach (range(12, 25) as $i) {
            $this->listing('Item '.$i, $otherOwner);
        }
        $twentyFive = $this->getJson('/api/v1/marketplace/listings?per_page=10&page=3')->assertOk();
        $twentyFive->assertJsonCount(5, 'data')->assertJsonPath('meta.total', 25)->assertJsonPath('meta.last_page', 3);
    }

    public function test_marketplace_listing_search_and_filters_apply_before_pagination(): void
    {
        $other = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $otherOwner = ['user_id' => $other->id];
        Sanctum::actingAs($this->student);
        $books = MarketplaceCategory::create(['name' => 'Books']);
        $tools = MarketplaceCategory::create(['name' => 'Tools']);

        foreach (range(1, 11) as $i) {
            $this->listing('Alpha Book '.$i, $otherOwner + ['category_id' => $books->id, 'listing_type' => 'sale']);
        }
        $this->listing('Beta Tool', $otherOwner + ['category_id' => $tools->id, 'listing_type' => 'donation']);

        $filtered = $this->getJson('/api/v1/marketplace/listings?per_page=10&page=2&search=Alpha&category_id='.$books->id.'&listing_type=sale&user_id='.$other->id)
            ->assertOk();
        $filtered->assertJsonPath('meta.total', 11)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(1, 'data');
        $this->assertStringContainsString('Alpha Book', $filtered->json('data.0.title'));

        $none = $this->getJson('/api/v1/marketplace/listings?per_page=10&search=Beta&category_id='.$books->id.'&listing_type=sale')
            ->assertOk();
        $none->assertJsonPath('meta.total', 0)->assertJsonCount(0, 'data');
    }

    public function test_my_listings_are_paginated_and_scoped_to_owner(): void
    {
        $other = User::factory()->create(['role' => 'student', 'status' => 'active']);
        Sanctum::actingAs($this->student);

        foreach (range(1, 11) as $i) {
            $this->listing('Calculator '.$i);
        }
        $this->travel(1)->minutes();
        $foreignListing = $this->listing('Calculator from another user', ['user_id' => $other->id]);

        $url = '/api/v1/marketplace/my-listings?per_page=10&search=Calculator&user_id='.$other->id.'&exclude_user_id='.$this->student->id;
        $page1 = $this->getJson($url.'&page=1')->assertOk();
        $page1->assertJsonCount(10, 'data')->assertJsonPath('meta.total', 11)->assertJsonPath('meta.last_page', 2)
            ->assertJsonMissing(['id' => $foreignListing->id, 'title' => $foreignListing->title]);
        $this->assertTrue(collect($page1->json('data'))->every(fn ($row) => ($row['user']['id'] ?? null) === $this->student->id));

        $this->getJson($url.'&page=2')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 11)
            ->assertJsonPath('data.0.user.id', $this->student->id);

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/marketplace/my-listings?search=Calculator')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $foreignListing->id);
    }

    public function test_saved_listings_are_paginated_and_filter_before_pagination(): void
    {
        $other = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $books = MarketplaceCategory::create(['name' => 'Books']);
        $tools = MarketplaceCategory::create(['name' => 'Tools']);

        $saved = [];
        foreach (range(1, 11) as $i) {
            $listing = $this->listing('Saved '.$i, ['user_id' => $other->id, 'category_id' => $books->id, 'listing_type' => 'sale']);
            $this->student->savedMarketplaceListings()->attach($listing->id);
            $saved[] = $listing;
        }
        $unsaved = $this->listing('Not saved', ['user_id' => $other->id, 'category_id' => $tools->id, 'listing_type' => 'donation']);

        Sanctum::actingAs($this->student);
        $page1 = $this->getJson('/api/v1/marketplace/saved-listings?per_page=10&page=1')->assertOk();
        $page1->assertJsonCount(10, 'data')->assertJsonPath('meta.total', 11)->assertJsonPath('meta.last_page', 2);

        $page2 = $this->getJson('/api/v1/marketplace/saved-listings?per_page=10&page=2')->assertOk();
        $page2->assertJsonCount(1, 'data')->assertJsonPath('meta.current_page', 2);

        $filtered = $this->getJson('/api/v1/marketplace/saved-listings?per_page=10&search=Saved 1&category_id='.$books->id.'&listing_type=sale')->assertOk();
        $this->assertSame(3, $filtered->json('meta.total')); // Saved 1,10,11
        $this->assertTrue(collect($filtered->json('data'))->every(fn ($row) => str_contains($row['title'], 'Saved 1')));
        $this->assertFalse(collect($filtered->json('data'))->contains(fn ($row) => $row['id'] === $unsaved->id));

        $this->deleteJson('/api/v1/marketplace/listings/'.$saved[0]->id.'/save')->assertOk();
        $afterDelete = $this->getJson('/api/v1/marketplace/saved-listings?per_page=10&page=2')->assertOk();
        $afterDelete->assertJsonPath('meta.total', 10)->assertJsonPath('meta.last_page', 1);
    }

    public function test_saving_another_students_post_creates_a_private_bookmark(): void
    {
        $owner = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $listing = $this->listing('Campus book', ['user_id' => $owner->id, 'status' => 'active']);
        Sanctum::actingAs($this->student);
        Event::fake([BroadcastNotificationCreated::class]);

        $this->postJson('/api/v1/marketplace/listings/'.$listing->id.'/save')
            ->assertCreated()
            ->assertJsonPath('message', 'Listing saved successfully.');

        $this->assertDatabaseHas('marketplace_listing_saves', [
            'user_id' => $this->student->id,
            'marketplace_listing_id' => $listing->id,
        ]);
        $this->assertDatabaseCount('notifications', 0);
        Event::assertNotDispatched(BroadcastNotificationCreated::class);
    }

    public function test_unsaving_a_post_leaves_the_existing_owner_inbox_intact(): void
    {
        $owner = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $listing = $this->listing('Campus book', ['user_id' => $owner->id, 'status' => 'active']);
        $this->student->savedMarketplaceListings()->attach($listing->id);
        $existing = $owner->notifications()->create([
            'id' => Str::uuid()->toString(),
            'type' => GlobalNotification::class,
            'data' => ['type' => 'marketplace_listing_saved', 'listing_id' => $listing->id],
            'created_at' => now(),
        ]);
        Sanctum::actingAs($this->student);
        Event::fake([BroadcastNotificationCreated::class]);

        $this->deleteJson('/api/v1/marketplace/listings/'.$listing->id.'/save')
            ->assertOk()
            ->assertJsonPath('message', 'Listing removed from saved listings.');

        $this->assertDatabaseMissing('marketplace_listing_saves', [
            'user_id' => $this->student->id,
            'marketplace_listing_id' => $listing->id,
        ]);
        $this->assertModelExists($existing);
        $this->assertDatabaseCount('notifications', 1);
        Event::assertNotDispatched(BroadcastNotificationCreated::class);
    }

    public function test_repeated_save_and_unsave_preserve_api_responses_and_saved_posts(): void
    {
        $owner = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $listing = $this->listing('Campus book', ['user_id' => $owner->id, 'status' => 'active']);
        $url = '/api/v1/marketplace/listings/'.$listing->id.'/save';
        Sanctum::actingAs($this->student);

        $this->postJson($url)->assertCreated();
        $this->postJson($url)->assertOk()->assertJsonPath('message', 'Listing is already saved.');
        $this->getJson('/api/v1/marketplace/saved-listings')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $listing->id);

        $this->deleteJson($url)->assertOk();
        $this->deleteJson($url)->assertNotFound()->assertJsonPath('message', 'Listing was not saved.');
        $this->getJson('/api/v1/marketplace/saved-listings')->assertOk()->assertJsonCount(0, 'data');

        $this->postJson($url)->assertCreated();
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseCount('marketplace_listing_saves', 0);
    }

    public function test_filtered_my_listings_last_page_shrinks_after_delete(): void
    {
        Sanctum::actingAs($this->student);
        $listings = [];
        foreach (range(1, 11) as $i) {
            $listings[] = $this->listing('Mine '.$i);
        }

        $page2 = $this->getJson('/api/v1/marketplace/my-listings?per_page=10&page=2&status=pending')->assertOk();
        $page2->assertJsonCount(1, 'data')->assertJsonPath('meta.last_page', 2);

        $this->deleteJson('/api/v1/marketplace/listings/'.$listings[10]->id)->assertOk();

        $this->assertDatabaseHas('marketplace_listings', [
            'id' => $listings[10]->id,
            'status' => 'closed',
        ]);

        $this->getJson('/api/v1/marketplace/my-listings?per_page=10')
            ->assertOk()
            ->assertJsonPath('meta.total', 11);

        $this->getJson('/api/v1/marketplace/my-listings?status=closed')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->getJson('/api/v1/marketplace/my-listings?exclude_closed=1&per_page=10')
            ->assertOk()
            ->assertJsonPath('meta.total', 10)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonCount(10, 'data')
            ->assertJsonMissing(['id' => $listings[10]->id]);

        $after = $this->getJson('/api/v1/marketplace/my-listings?per_page=10&page=2&status=pending')->assertOk();
        $after->assertJsonPath('meta.total', 10)->assertJsonPath('meta.last_page', 1)->assertJsonCount(0, 'data');
    }
}
