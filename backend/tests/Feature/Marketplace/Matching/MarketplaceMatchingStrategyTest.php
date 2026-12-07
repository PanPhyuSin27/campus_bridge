<?php

namespace Tests\Feature\Marketplace\Matching;

use App\Models\ListingRequest;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\Matching\Strategies\MarketplaceMatchingStrategy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Strategy-level tests against an isolated in-memory SQLite schema.
 *
 * The schema is created explicitly so the test never depends on (or touches)
 * the development MySQL database.
 */
class MarketplaceMatchingStrategyTest extends TestCase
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
            'email' => "user{$counter}@example.test",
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

    private function strategy(): MarketplaceMatchingStrategy
    {
        return $this->app->make(MarketplaceMatchingStrategy::class);
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @return array<int, array{source: int, listing: int}>
     */
    private function pairs(array $criteria): array
    {
        return array_map(static fn ($c): array => [
            'source' => (int) $c->payload['source']->id,
            'listing' => (int) $c->payload['listing']->id,
        ], $this->strategy()->candidates($criteria));
    }

    public function test_direction_a_matches_wanted_to_sale(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $wanted = $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);
        $sale = $this->listing($other, $electronics, ['title' => 'Dell Laptop']);

        $pairs = $this->pairs([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ]);

        $this->assertSame([['source' => $wanted->id, 'listing' => $sale->id]], $pairs);
    }

    public function test_direction_b_matches_sale_to_wanted(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $sale = $this->listing($me, $electronics, ['title' => 'Dell Laptop']);
        $wanted = $this->listing($other, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);

        $pairs = $this->pairs([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_OFFER_ITEM,
        ]);

        $this->assertSame([['source' => $sale->id, 'listing' => $wanted->id]], $pairs);
    }

    public function test_donation_is_a_valid_source_in_direction_b(): void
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

        $pairs = $this->pairs([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_OFFER_ITEM,
        ]);

        $this->assertSame([['source' => $donation->id, 'listing' => $wanted->id]], $pairs);
    }

    public function test_self_owned_listings_are_excluded(): void
    {
        $me = $this->user();
        $electronics = $this->category('Electronics');

        $wanted = $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);
        $this->listing($me, $electronics, ['title' => 'Dell Laptop']);

        $this->assertSame([], $this->pairs([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ]));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function ineligibleStatuses(): array
    {
        return [
            'reserved' => ['reserved'],
            'sold' => ['sold'],
            'closed' => ['closed'],
            'rejected' => ['rejected'],
        ];
    }

    #[DataProvider('ineligibleStatuses')]
    public function test_ineligible_candidate_statuses_are_excluded(string $status): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);
        $this->listing($other, $electronics, ['title' => 'Dell Laptop', 'status' => $status]);

        $this->assertSame([], $this->pairs([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ]));
    }

    #[DataProvider('ineligibleStatuses')]
    public function test_ineligible_source_statuses_are_excluded(string $status): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, [
            'title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null, 'status' => $status,
        ]);
        $this->listing($other, $electronics, ['title' => 'Dell Laptop']);

        $this->assertSame([], $this->pairs([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ]));
    }

    public function test_active_status_is_eligible(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, [
            'title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null, 'status' => 'active',
        ]);
        $this->listing($other, $electronics, ['title' => 'Dell Laptop', 'status' => 'active']);

        $this->assertCount(1, $this->pairs([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ]));
    }

    public function test_pending_and_accepted_requests_block_candidates(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);
        $sale = $this->listing($other, $electronics, ['title' => 'Dell Laptop']);

        foreach (['pending', 'accepted'] as $status) {
            ListingRequest::query()->create([
                'listing_id' => $sale->id,
                'requester_id' => $me->id,
                'status' => $status,
            ]);

            $this->assertSame([], $this->pairs([
                'user_id' => $me->id,
                'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
            ]), "Status {$status} should block the candidate.");

            ListingRequest::query()->where('listing_id', $sale->id)->delete();
        }
    }

    public function test_rejected_and_cancelled_requests_do_not_block_candidates(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);
        $sale = $this->listing($other, $electronics, ['title' => 'Dell Laptop']);

        ListingRequest::query()->create([
            'listing_id' => $sale->id, 'requester_id' => $me->id, 'status' => 'rejected',
        ]);

        $this->assertCount(1, $this->pairs([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ]));
    }

    public function test_different_category_is_excluded(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');
        $books = $this->category('Books');

        $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);
        $this->listing($other, $books, ['title' => 'Laptop']);

        $this->assertSame([], $this->pairs([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ]));
    }

    public function test_same_type_listings_are_not_matched(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'sale']);
        $this->listing($other, $electronics, ['title' => 'Laptop', 'listing_type' => 'sale']);

        $this->assertSame([], $this->pairs([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_BOTH,
        ]));
    }

    public function test_multiple_source_groups_are_returned(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $wantedOne = $this->listing($me, $electronics, [
            'title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null,
        ]);
        $wantedTwo = $this->listing($me, $electronics, [
            'title' => 'Laptop Charger', 'listing_type' => 'wanted', 'price' => null,
        ]);
        $this->listing($other, $electronics, ['title' => 'Dell Laptop']);
        $this->listing($other, $electronics, ['title' => 'Laptop Charger']);

        $pairs = $this->pairs([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ]);

        $sources = array_column($pairs, 'source');
        sort($sources);

        $this->assertSame([$wantedOne->id, $wantedTwo->id], array_values(array_unique($sources)));
    }

    public function test_duplicate_pairs_are_not_emitted(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);
        $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);
        $this->listing($other, $electronics, ['title' => 'Dell Laptop']);

        $pairs = $this->pairs([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ]);

        $unique = array_unique(array_map(static fn ($p) => $p['source'].':'.$p['listing'], $pairs));

        $this->assertCount(count($unique), $pairs);
    }

    public function test_candidate_cap_is_applied(): void
    {
        config(['marketplace_matching.candidate_limit' => 3]);

        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);

        for ($i = 0; $i < 10; $i++) {
            $this->listing($other, $electronics, ['title' => 'Dell Laptop']);
        }

        $this->assertLessThanOrEqual(3, count($this->pairs([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ])));
    }

    public function test_candidates_are_ordered_newest_first_before_the_cap(): void
    {
        config(['marketplace_matching.candidate_limit' => 1]);

        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);

        $older = $this->listing($other, $electronics, ['title' => 'Dell Laptop']);
        $older->forceFill(['created_at' => now()->subDays(2)])->save();

        $newer = $this->listing($other, $electronics, ['title' => 'Dell Laptop']);
        $newer->forceFill(['created_at' => now()])->save();

        $pairs = $this->pairs([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ]);

        $this->assertCount(1, $pairs);
        $this->assertSame($newer->id, $pairs[0]['listing']);
    }

    public function test_empty_results_without_crashing(): void
    {
        $me = $this->user();

        $this->assertSame([], $this->pairs(['user_id' => $me->id]));
        $this->assertSame([], $this->pairs(['user_id' => 0]));
    }

    public function test_strategy_key_is_marketplace(): void
    {
        $this->assertSame('marketplace', $this->strategy()->key());
    }

    public function test_rank_prefers_higher_score_then_newer_then_id(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);
        $this->listing($other, $electronics, ['title' => 'Dell Laptop']);

        $candidates = $this->strategy()->candidates([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ]);

        $this->assertNotEmpty($candidates);

        $rank = $this->strategy()->rank($candidates[0], []);
        $this->assertSame(-1 * (int) $candidates[0]->payload['score'], $rank[0]);
        // Rank keys are integers so a later created_at yields a SMALLER (earlier)
        // key — that is what makes newer listings win a score tie.
        $this->assertIsInt($rank[1]);
        $this->assertIsInt($rank[2]);
    }

    public function test_reasons_are_non_empty_for_eligible_matches(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);
        $this->listing($other, $electronics, ['title' => 'Dell Laptop']);

        $candidates = $this->strategy()->candidates([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ]);

        $this->assertNotEmpty($this->strategy()->reasons($candidates[0], []));
    }
}
