<?php

namespace Tests\Feature\Marketplace\Matching;

use App\Models\ListingRequest;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\Marketplace\MarketplaceRecommendationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Orchestration-level tests for MarketplaceRecommendationService.
 *
 * Runs against an isolated in-memory SQLite schema, never the development MySQL.
 */
class MarketplaceRecommendationServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('student');
            $table->string('status')->default('active');
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('marketplace_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('marketplace_listings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('category_id');
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->enum('listing_type', ['sale', 'donation', 'wanted']);
            $table->decimal('price', 12, 2)->nullable();
            $table->enum('condition', ['new', 'like_new', 'good', 'fair', 'poor'])->nullable();
            $table->enum('status', ['pending', 'active', 'reserved', 'sold', 'closed', 'rejected'])
                ->default('pending');
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users');
            $table->foreign('category_id')->references('id')->on('marketplace_categories');
        });

        Schema::create('listing_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('intent')->default('browse_request');
            $table->unsignedBigInteger('state_version')->default(1);
            $table->unsignedBigInteger('source_listing_id')->nullable();
            $table->unsignedBigInteger('listing_id');
            $table->unsignedBigInteger('requester_id');
            $table->text('message')->nullable();
            $table->enum('status', ['pending', 'accepted', 'rejected', 'cancelled'])->default('pending');
            $table->timestamps();

            $table->foreign('listing_id')->references('id')->on('marketplace_listings');
            $table->foreign('requester_id')->references('id')->on('users');
        });
    }

    private function user(string $name = 'Student'): User
    {
        static $counter = 0;
        $counter++;

        return User::query()->create([
            'name' => $name,
            'email' => "svc{$counter}@example.test",
            'password' => Hash::make('password'),
            'role' => 'student',
            'status' => 'active',
        ]);
    }

    private function category(string $name): MarketplaceCategory
    {
        return MarketplaceCategory::query()->firstOrCreate(['name' => $name]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function listing(User $owner, MarketplaceCategory $category, array $overrides = []): MarketplaceListing
    {
        return MarketplaceListing::query()->create(array_merge([
            'user_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'Laptop',
            'description' => null,
            'listing_type' => 'sale',
            'price' => 100,
            'condition' => 'good',
            'status' => 'pending',
        ], $overrides));
    }

    private function service(): MarketplaceRecommendationService
    {
        return $this->app->make(MarketplaceRecommendationService::class);
    }

    public function test_for_wanted_listings_returns_direction_a_matches(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $wanted = $this->listing($me, $electronics, [
            'title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null,
        ]);
        $sale = $this->listing($other, $electronics, ['title' => 'Dell Laptop']);

        $result = $this->service()->forWantedListings($me->id);
        $flat = $this->service()->flatten($result);

        $this->assertCount(1, $flat);
        $this->assertSame($wanted->id, $flat[0]['source_listing_id']);
        $this->assertSame($sale->id, $flat[0]['candidate_listing_id']);
        $this->assertSame('request_item', $flat[0]['direction']);
        $this->assertContains($flat[0]['level'], ['strong', 'good']);
        $this->assertGreaterThanOrEqual(60, $flat[0]['score']);
        $this->assertNotEmpty($flat[0]['reasons']);
    }

    public function test_for_sale_and_donation_returns_direction_b_matches(): void
    {
        $me = $this->user();
        $other = $this->user();
        $books = $this->category('Books');

        $donation = $this->listing($me, $books, [
            'title' => 'Database Management Textbook', 'listing_type' => 'donation', 'price' => null,
        ]);
        $wanted = $this->listing($other, $books, [
            'title' => 'Database Management Textbook', 'listing_type' => 'wanted', 'price' => null,
        ]);

        $flat = $this->service()->flatten($this->service()->forSaleAndDonationListings($me->id));

        $this->assertCount(1, $flat);
        $this->assertSame($donation->id, $flat[0]['source_listing_id']);
        $this->assertSame($wanted->id, $flat[0]['candidate_listing_id']);
        $this->assertSame('offer_item', $flat[0]['direction']);
    }

    public function test_for_source_listing_scopes_to_one_source(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $wantedOne = $this->listing($me, $electronics, [
            'title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null,
        ]);
        $this->listing($me, $electronics, [
            'title' => 'Laptop Charger', 'listing_type' => 'wanted', 'price' => null,
        ]);
        $this->listing($other, $electronics, ['title' => 'Dell Laptop']);
        $this->listing($other, $electronics, ['title' => 'Laptop Charger']);

        $flat = $this->service()->flatten($this->service()->forSourceListing($me->id, $wantedOne->id));

        $this->assertNotEmpty($flat);

        foreach ($flat as $row) {
            $this->assertSame($wantedOne->id, $row['source_listing_id']);
        }
    }

    public function test_grouped_by_source_groups_matches(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $wanted = $this->listing($me, $electronics, [
            'title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null,
        ]);
        $this->listing($other, $electronics, ['title' => 'Dell Laptop']);
        $this->listing($other, $electronics, ['title' => 'Lenovo Laptop']);

        $groups = $this->service()->groupedBySource($this->service()->forWantedListings($me->id));

        $this->assertCount(1, $groups);
        $group = $groups->first();
        $this->assertSame($wanted->id, $group['source_listing']->id);
        $this->assertCount(2, $group['matches']);
    }

    public function test_limit_is_clamped_to_configured_bounds(): void
    {
        config([
            'marketplace_matching.min_result_limit' => 1,
            'marketplace_matching.max_result_limit' => 5,
            'marketplace_matching.result_limit' => 3,
        ]);

        $this->assertSame(1, $this->service()->clampLimit(0));
        $this->assertSame(5, $this->service()->clampLimit(999));
        $this->assertSame(3, $this->service()->clampLimit(null));
    }

    public function test_limit_per_source_caps_each_group(): void
    {
        $groups = [[
            'source_listing' => new MarketplaceListing,
            'matches' => [['a'], ['b'], ['c']],
        ]];

        $limited = $this->service()->limitPerSource($groups, 2);

        $this->assertCount(2, $limited[0]['matches']);
    }

    public function test_results_are_stably_ordered_by_score_then_recency(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, [
            'title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null,
        ]);
        $this->listing($other, $electronics, ['title' => 'Dell Laptop']);
        $this->listing($other, $electronics, ['title' => 'Laptop']);

        $first = $this->service()->flatten($this->service()->forWantedListings($me->id));
        $second = $this->service()->flatten($this->service()->forWantedListings($me->id));

        $this->assertSame(
            array_column($first, 'candidate_listing_id'),
            array_column($second, 'candidate_listing_id'),
        );

        $scores = array_column($first, 'score');
        $sorted = $scores;
        rsort($sorted);
        $this->assertSame($sorted, $scores);
    }

    public function test_empty_results_do_not_error(): void
    {
        $me = $this->user();

        $result = $this->service()->forAll($me->id);

        $this->assertSame(0, $result->count());
        $this->assertSame([], $this->service()->flatten($result));
        $this->assertCount(0, $this->service()->groupedBySource($result));
    }

    public function test_unknown_user_returns_empty_result(): void
    {
        $this->assertSame(0, $this->service()->forAll(0)->count());
        $this->assertSame(0, $this->service()->forAll(999_999)->count());
    }

    public function test_recommendations_never_write_data(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, [
            'title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null,
        ]);
        $this->listing($other, $electronics, ['title' => 'Dell Laptop']);

        $listingsBefore = MarketplaceListing::query()->count();
        $requestsBefore = ListingRequest::query()->count();

        $this->service()->forAll($me->id);

        $this->assertSame($listingsBefore, MarketplaceListing::query()->count());
        $this->assertSame($requestsBefore, ListingRequest::query()->count());
    }
}
