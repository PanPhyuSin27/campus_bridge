<?php

namespace Tests\Feature\Marketplace\Matching;

use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\Marketplace\MarketplaceRecommendationService;
use App\Services\Matching\Strategies\MarketplaceMatchingStrategy;
use App\Services\Matching\Support\HybridListingPairScorer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * M3.1 regression tests.
 *
 * Covers the four correctness defects fixed after the first M3 pass:
 *   1. equal scores must rank the NEWER listing first;
 *   2. per-source limits must be independent (no global truncation starving a
 *      source), covering more than ten source listings;
 *   3. the database-backed tests must actually run on an isolated in-memory
 *      SQLite database, not the development MySQL.
 */
class MarketplaceMatchingRegressionTest extends TestCase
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
            'email' => "reg{$counter}@example.test",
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
            'status' => 'active',
        ], $overrides));
    }

    private function strategy(): MarketplaceMatchingStrategy
    {
        return $this->app->make(MarketplaceMatchingStrategy::class);
    }

    private function service(): MarketplaceRecommendationService
    {
        return $this->app->make(MarketplaceRecommendationService::class);
    }

    public function test_hybrid_ranks_lexical_first_and_batches_only_compatible_visible_candidates(): void
    {
        $me = $this->user();
        $seller = $this->user();
        $electronics = $this->category('Electronics');
        $books = $this->category('Books');
        $wanted = ['listing_type' => 'wanted', 'price' => null];
        $firstSource = $this->listing($me, $electronics, $wanted);
        $secondSource = $this->listing($me, $electronics, $wanted);
        $rescue = $this->listing($seller, $electronics, ['title' => 'Notebook Computer']);
        $lexical = $this->listing($seller, $electronics, ['title' => 'Dell Laptop']);
        $this->listing($seller, $electronics, ['title' => 'Laptop Charger']);
        $this->listing($seller, $electronics, ['title' => 'Sold laptop', 'status' => 'sold']);
        $this->listing($seller, $electronics, ['title' => 'Foreign wanted'] + $wanted);
        $this->listing($seller, $books, ['title' => 'Laptop catalogue']);
        $this->listing($me, $electronics, ['title' => 'Self owned laptop']);

        config(['marketplace_matching.ai.enabled' => true]);
        Http::preventStrayRequests();
        Http::fake(['http://127.0.0.1:8001/v1/embeddings' => function (Request $request) {
            $vector = [1, ...array_fill(0, 383, 0)];

            return Http::response(config('marketplace_matching.ai.identity') + [
                'embeddings' => array_fill(0, count($request['texts']), $vector),
            ]);
        }]);

        $service = $this->service();
        $result = $service->forWantedListings($me->id, 2);
        $groups = $service->groupedBySource($result)->keyBy('source_listing.id');
        $this->assertCount(2, $groups);
        foreach ([$firstSource, $secondSource] as $source) {
            $matches = $groups[$source->id]['matches'];
            $this->assertSame([$lexical->id, $rescue->id], array_column($matches, 'candidate_listing_id'));
            $this->assertSame(['both', 'semantic'], array_column($matches, 'evidence'));
            $this->assertSame(['evaluated', 'evaluated'], array_column($matches, 'semantic_status'));
            $this->assertContains('semantic_similarity', $matches[1]['reasons']);
        }
        $limitOne = $service->flatten($service->forWantedListings($me->id, 1));
        $this->assertSame([$lexical->id, $lexical->id], array_column($limitOne, 'candidate_listing_id'));
        $this->assertSame($result->matches[0]->candidate->groupKey, $service->forWantedListings($me->id, 2)->matches[0]->candidate->groupKey);
        Http::assertSentCount(1);
        $sent = Http::recorded()->first()[0]['texts'];
        $this->assertEqualsCanonicalizing(['Laptop', 'Notebook Computer', 'Dell Laptop'], $sent);
        $this->assertSame([], $service->flatten($service->forSourceListing($seller->id, $firstSource->id)));
        $this->assertSame(0, DB::table('listing_requests')->count());
    }

    public function test_offer_direction_respects_the_other_users_requested_variant(): void
    {
        $me = $this->user();
        $other = $this->user();
        $category = $this->category('Phones');
        $this->listing($me, $category, ['title' => 'iPhone 15', 'listing_type' => 'donation', 'price' => null]);
        $wanted = ['listing_type' => 'wanted', 'price' => null];
        $this->listing($other, $category, ['title' => 'iPhone 15 Pro'] + $wanted);
        $rescue = $this->listing($other, $category, ['title' => 'Apple smartphone'] + $wanted);

        config(['marketplace_matching.ai.enabled' => true]);
        Http::preventStrayRequests();
        Http::fake(['http://127.0.0.1:8001/v1/embeddings' => Http::response(config('marketplace_matching.ai.identity') + [
            'embeddings' => array_fill(0, 2, [1, ...array_fill(0, 383, 0)]),
        ])]);

        $rows = $this->service()->flatten($this->service()->forSaleAndDonationListings($me->id));
        $this->assertSame([$rescue->id], array_column($rows, 'candidate_listing_id'));
        $this->assertSame(['semantic'], array_column($rows, 'evidence'));
        $this->assertSame(['offer_item'], array_column($rows, 'direction'));
        Http::assertSentCount(1);
        $this->assertSame(['iPhone 15', 'Apple smartphone'], Http::recorded()->first()[0]['texts']);
    }

    #[DataProvider('productCompatibilityCases')]
    public function test_high_cosine_cannot_override_explicit_product_conflicts(
        string $wanted, string $offered, ?string $wantedDescription, ?string $offeredDescription, bool $accepted,
    ): void {
        $hybrid = app(HybridListingPairScorer::class);
        foreach ([true, false] as $wantedFirst) {
            $rule = $wantedFirst
                ? $hybrid->prepare($wanted, $wantedDescription, 1, $offered, $offeredDescription, 1, true)
                : $hybrid->prepare($offered, $offeredDescription, 1, $wanted, $wantedDescription, 1, false);

            $this->assertSame($accepted, $hybrid->decide($rule, 1.0) !== null);
        }
    }

    public static function productCompatibilityCases(): array
    {
        return [
            'main product and charger' => ['Laptop', 'Laptop Charger', null, null, false],
            'Burmese camera bag' => ['Camera', 'ကင်မရာအိတ်', null, null, false],
            'mixed camera bag' => ['Camera', 'Camera အိတ်', null, null, false],
            'calculator case' => ['Calculator', 'Calculator Case', null, null, false],
            'explicit MacBook variant' => ['MacBook Air M2', 'MacBook Pro M2', null, null, false],
            'explicit iPhone Pro requirement' => ['iPhone 15 Pro', 'iPhone 15', null, null, false],
            'generic iPhone generation request' => ['iPhone 15', 'iPhone 15 Pro', null, null, true],
            'calculator model across title and description' => ['Casio FX-991ES Calculator', 'Casio Calculator', null, 'Model FX-82MS.', false],
            'misleading description' => ['Laptop', 'Dell Laptop', null, 'Only the charger is included.', false],
            'included charger' => ['Laptop', 'Dell Laptop', null, 'The laptop includes a charger.', true],
            'dock only' => ['Laptop', 'Dell Laptop', null, 'Dock only. The laptop is not included.', false],
            'dock included' => ['Laptop', 'Dell Laptop', null, 'Includes a USB-C dock.', true],
            'different stationery' => ['ခဲဖျက် အနီ', 'ပေတံ အနီ', null, null, false],
            'mixed camera bags agree' => ['Nikon D3500 Camera အိတ်', 'Nikon D3500 ကင်မရာအိတ်', null, null, true],
            'bag suffix inside unrelated Burmese clothing' => ['Wool gloves', 'Wool လက်အိတ်', null, null, true],
            'camera bag for another model' => ['Nikon D3500 Camera အိတ်', 'Nikon D5600 ကင်မရာအိတ်', null, null, false],
            'generic request and brand' => ['Laptop', 'MacBook Air M2', null, null, true],
            'matching accessories' => ['Laptop Bag', 'Laptop အိတ်', null, null, true],
            'different accessory types' => ['Laptop Case', 'Laptop Charger', null, null, false],
        ];
    }

    public function test_unavailable_ai_preserves_lexical_and_bilingual_fallback(): void
    {
        $me = $this->user();
        $other = $this->user();
        $category = $this->category('Stationery');
        $this->listing($me, $category, ['title' => 'Calculator', 'listing_type' => 'wanted', 'price' => null]);
        $this->listing($other, $category, ['title' => 'Casio Calculator']);
        $this->listing($other, $category, ['title' => 'ဂဏန်းတွက်စက်']);
        $service = $this->service();
        $lexical = $service->flatten($service->forWantedListings($me->id));
        $this->assertCount(2, $lexical);
        $this->assertSame(['disabled', 'disabled'], array_column($lexical, 'semantic_status'));
        $this->assertContains('bilingual_synonym', $lexical[1]['reasons']);

        config(['marketplace_matching.ai.enabled' => true]);
        Http::preventStrayRequests();
        Http::fake(['http://127.0.0.1:8001/v1/embeddings' => Http::response([], 503)]);
        $fallback = array_map(static fn (array $row): array => [...$row, 'semantic_status' => 'rule_fallback'], $lexical);
        $this->assertEquals($fallback, $service->flatten($service->forWantedListings($me->id)));
        $this->assertEquals($fallback, $service->flatten($service->forWantedListings($me->id)));
        Http::assertSentCount(1);
    }

    public function test_real_ai_service_when_explicitly_requested(): void
    {
        if (getenv('CAMPUSBRIDGE_M34_REAL_AI') !== '1') {
            $this->markTestSkipped('Run separately with the pinned local inference service.');
        }

        $me = $this->user();
        $other = $this->user();
        $category = $this->category('Electronics');
        $this->listing($me, $category, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);
        $editable = $this->listing($other, $category);
        for ($index = 1; $index <= 64; $index++) {
            $this->listing($other, $category, ['title' => "Dell Laptop campus sale listing {$index}"]);
        }

        $batches = [];
        Event::listen(RequestSending::class, static function (RequestSending $event) use (&$batches): void {
            if (str_ends_with($event->request->url(), '/v1/embeddings')) {
                $batches[] = count($event->request['texts']);
            }
        });
        $service = $this->service();
        $baseline = $service->flatten($service->forWantedListings($me->id));
        $this->assertSame([], $batches);
        $this->assertSame(['disabled'], array_column($baseline, 'semantic_status'));
        $healthyUrl = config('marketplace_matching.ai.url');
        $cacheSeconds = config('marketplace_matching.ai.cache_seconds');
        config(['marketplace_matching.ai.enabled' => true, 'marketplace_matching.ai.budget' => 3.0]);

        $started = hrtime(true);
        $first = $service->flatten($service->forWantedListings($me->id));
        $coldMs = (hrtime(true) - $started) / 1_000_000;
        $coldBatches = $batches;
        $this->assertSame([32, 32, 1], $coldBatches);
        $this->assertContains('semantic_similarity', $first[0]['reasons']);
        $batches = [];
        $started = hrtime(true);
        $second = $service->flatten($service->forWantedListings($me->id));
        $warmMs = (hrtime(true) - $started) / 1_000_000;
        $this->assertEquals($first, $second);
        $this->assertSame([], $batches);

        $unavailable = getenv('CAMPUSBRIDGE_M34_UNREACHABLE_URL');
        $this->assertIsString($unavailable);
        config(['marketplace_matching.ai.url' => $unavailable, 'marketplace_matching.ai.cache_seconds' => 0]);
        $started = hrtime(true);
        $fallback = $service->flatten($service->forWantedListings($me->id));
        $fallbackMs = (hrtime(true) - $started) / 1_000_000;
        $expectedFallback = array_map(static fn (array $row): array => [...$row, 'semantic_status' => 'rule_fallback'], $baseline);
        $this->assertEquals($expectedFallback, $fallback);
        $this->assertSame([32], $batches);
        $fallbackBatches = $batches;

        $invalidUrl = getenv('CAMPUSBRIDGE_M35_INVALID_URL');
        if (is_string($invalidUrl)) {
            $batches = [];
            config(['marketplace_matching.ai.url' => $invalidUrl]);
            $this->assertEquals($expectedFallback, $service->flatten($service->forWantedListings($me->id)));
            $this->assertSame([32], $batches);
        }

        config(['marketplace_matching.ai.url' => $healthyUrl, 'marketplace_matching.ai.cache_seconds' => $cacheSeconds]);
        $batches = [];
        $this->listing($me, $category, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);
        $groups = $service->groupedBySource($service->forWantedListings($me->id, 1));
        $this->assertCount(2, $groups);
        $this->assertTrue($groups->every(static fn (array $group): bool => count($group['matches']) === 1));
        $this->assertSame([], $batches);

        $editable->update(['title' => 'Campus Laptop']);
        $started = hrtime(true);
        $service->forWantedListings($me->id, 1);
        $editMs = (hrtime(true) - $started) / 1_000_000;
        $this->assertSame([1], $batches);
        $editBatches = $batches;

        $batches = [];
        $this->listing($me, $category, ['title' => 'Scientific Calculator']);
        $this->listing($other, $category, ['title' => 'Scientific Calculator', 'listing_type' => 'wanted', 'price' => null]);
        $offers = $service->flatten($service->forSaleAndDonationListings($me->id));
        $this->assertSame(['offer_item'], array_column($offers, 'direction'));
        $this->assertSame(['both'], array_column($offers, 'evidence'));
        $this->assertSame([1], $batches);
        $this->assertSame(0, DB::table('listing_requests')->count());

        file_put_contents((string) getenv('CAMPUSBRIDGE_M34_SMOKE_REPORT'), json_encode([
            'cold_ms' => $coldMs, 'warm_ms' => $warmMs, 'fallback_ms' => $fallbackMs,
            'cold_batches' => $coldBatches, 'warm_batches' => [], 'fallback_batches' => $fallbackBatches,
            'edited_title_ms' => $editMs, 'edited_title_batches' => $editBatches, 'offer_batches' => $batches,
            'source_groups_with_limit_one' => count($groups),
            'invalid_http_fallback' => is_string($invalidUrl),
            'warm_cache_hit_rate' => 1.0, 'unique_titles' => 65, 'matches' => count($first),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
    }

    public function test_equal_scores_rank_the_newer_listing_first(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);

        $older = $this->listing($other, $electronics, ['title' => 'Dell Laptop']);
        $older->forceFill(['created_at' => now()->subDays(3)])->save();

        $newer = $this->listing($other, $electronics, ['title' => 'Dell Laptop']);
        $newer->forceFill(['created_at' => now()->subHour()])->save();

        // Same title => same score; recency must break the tie newest-first.
        $ranked = $this->strategy()->candidates([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ]);

        $scores = array_map(static fn ($c): int => (int) $c->payload['score'], $ranked);
        $this->assertCount(2, $ranked);
        $this->assertSame($scores[0], $scores[1], 'Titles must produce equal scores for this tie-break test.');

        usort($ranked, function ($a, $b): int {
            return $this->strategy()->rank($a, []) <=> $this->strategy()->rank($b, []);
        });

        $this->assertSame($newer->id, (int) $ranked[0]->payload['listing']->id, 'Newer listing must rank first.');
        $this->assertSame($older->id, (int) $ranked[1]->payload['listing']->id);
    }

    public function test_rank_is_newest_first_for_created_at_component(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        $this->listing($me, $electronics, ['title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null]);
        $old = $this->listing($other, $electronics, ['title' => 'Dell Laptop']);
        $old->forceFill(['created_at' => now()->subDays(10)])->save();
        $new = $this->listing($other, $electronics, ['title' => 'Dell Laptop']);
        $new->forceFill(['created_at' => now()])->save();

        $candidates = $this->strategy()->candidates([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
        ]);

        $ranked = [];
        foreach ($candidates as $c) {
            $ranked[(int) $c->payload['listing']->id] = $this->strategy()->rank($c, []);
        }

        // Negated timestamp: a newer listing has the SMALLER (i.e. earlier) key.
        $this->assertLessThan($ranked[$old->id][1], $ranked[$new->id][1]);
    }

    public function test_per_source_limits_are_independent_across_many_sources(): void
    {
        // 12 source listings (more than ten), each with 5 candidate matches.
        // With a shared global cap equal to the per-source limit, only the first
        // source would survive. Per-source limits must keep every source.
        config([
            'marketplace_matching.result_limit' => 2,
            'marketplace_matching.min_result_limit' => 1,
            'marketplace_matching.max_result_limit' => 50,
        ]);

        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        for ($s = 0; $s < 12; $s++) {
            $this->listing($me, $electronics, [
                'title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null,
            ]);
        }

        for ($c = 0; $c < 5; $c++) {
            $this->listing($other, $electronics, ['title' => 'Dell Laptop']);
        }

        $flat = $this->service()->flatten($this->service()->forWantedListings($me->id));

        $bySource = [];
        foreach ($flat as $row) {
            $bySource[$row['source_listing_id']] = ($bySource[$row['source_listing_id']] ?? 0) + 1;
        }

        $this->assertCount(12, $bySource, 'Every one of the 12 sources must be represented.');

        foreach ($bySource as $count) {
            $this->assertLessThanOrEqual(2, $count, 'No source may exceed the per-source limit.');
        }
    }

    public function test_strategy_honours_explicit_per_source_limit_from_criteria(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');

        for ($s = 0; $s < 3; $s++) {
            $this->listing($me, $electronics, [
                'title' => 'Laptop', 'listing_type' => 'wanted', 'price' => null,
            ]);
        }

        for ($c = 0; $c < 4; $c++) {
            $this->listing($other, $electronics, ['title' => 'Dell Laptop']);
        }

        $candidates = $this->strategy()->candidates([
            'user_id' => $me->id,
            'direction' => MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
            'per_source_limit' => 1,
        ]);

        $bySource = [];
        foreach ($candidates as $candidate) {
            $sid = (int) $candidate->payload['source']->id;
            $bySource[$sid] = ($bySource[$sid] ?? 0) + 1;
        }

        $this->assertCount(3, $bySource);
        foreach ($bySource as $count) {
            $this->assertSame(1, $count);
        }
    }

    public function test_each_source_keeps_its_matches_beyond_one_hundred_sources(): void
    {
        $me = $this->user();
        $other = $this->user();
        $electronics = $this->category('Electronics');
        $books = $this->category('Books');
        $expected = [];

        $sale = $this->listing($other, $electronics);
        $donation = $this->listing($other, $electronics, ['listing_type' => 'donation', 'price' => null]);
        $book = $this->listing($other, $books, ['title' => 'Physics Textbook']);

        for ($index = 0; $index < 100; $index++) {
            $source = $this->listing($me, $electronics, ['listing_type' => 'wanted', 'price' => null]);
            $expected[$source->id] = [$sale->id, $donation->id];
        }

        $source = $this->listing($me, $books, [
            'title' => 'Physics Textbook', 'listing_type' => 'wanted', 'price' => null,
        ]);
        $expected[$source->id] = [$book->id];

        $service = $this->service();
        $result = $service->forWantedListings($me->id, 2);
        $actual = [];
        foreach ($service->flatten($result) as $match) {
            $actual[$match['source_listing_id']][] = $match['candidate_listing_id'];
        }

        ksort($actual);
        foreach ($actual as &$ids) {
            sort($ids);
        }
        unset($ids);

        $this->assertSame($expected, $actual);
        $keys = static fn ($matches): array => array_map(static fn ($match): string => $match->candidate->groupKey, $matches);
        $this->assertSame($keys($result->matches), $keys($service->forWantedListings($me->id, 2)->matches));
    }

    public function test_wanted_recommendations_respect_the_marketplace_view_policy(): void
    {
        $viewer = $this->user();
        $seller = $this->user();
        $category = $this->category('Electronics');
        $this->listing($viewer, $category, ['listing_type' => 'wanted', 'price' => null]);
        $this->listing($seller, $category);

        $service = $this->service();
        $this->assertCount(1, $service->forWantedListings($viewer->id)->matches);

        $viewer->forceFill(['status' => 'suspended'])->save();
        $this->assertSame([], $service->forWantedListings($viewer->id)->matches);

        $viewer->forceFill(['status' => 'active', 'role' => 'guest'])->save();
        $this->assertSame([], $service->forWantedListings($viewer->id)->matches);
    }

    public function test_database_backed_tests_run_on_isolated_in_memory_sqlite(): void
    {
        // Prove the test connection is SQLite in-memory, never the dev MySQL.
        $this->assertSame('sqlite', DB::connection()->getDriverName());

        $database = (string) DB::connection()->getDatabaseName();
        $this->assertSame(':memory:', $database, 'Tests must use an isolated in-memory SQLite database.');

        // Writes in one test must never survive into another test class.
        $this->assertSame(0, MarketplaceListing::query()->count());
    }

    public function test_created_listing_persists_within_the_isolated_test_database(): void
    {
        $me = $this->user();
        $electronics = $this->category('Electronics');

        $created = $this->listing($me, $electronics, ['title' => 'Isolation Probe']);

        $this->assertSame(1, MarketplaceListing::query()->whereKey($created->id)->count());
        $this->assertSame($created->title, MarketplaceListing::query()->findOrFail($created->id)->title);
    }
}
