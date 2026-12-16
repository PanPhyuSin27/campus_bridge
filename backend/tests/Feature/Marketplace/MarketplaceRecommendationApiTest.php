<?php

namespace Tests\Feature\Marketplace;

use App\Models\ListingRequest;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MarketplaceRecommendationApiTest extends TestCase
{
    private const MATCHES = '/api/v1/marketplace/matches';

    private const AI_ENDPOINT = 'http://127.0.0.1:8001/v1/embeddings';

    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertSame('sqlite', $connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME));
        $this->assertSame('', $connection->selectOne('PRAGMA database_list')->file);
        $this->assertSame('array', config('cache.default'));
        $this->assertFalse(config('marketplace_matching.ai.enabled'));
        $this->createSchema();

        Http::preventStrayRequests();
    }

    public function test_guests_and_restricted_accounts_are_rejected_on_all_routes(): void
    {
        $student = $this->students()->create();
        $listing = $this->listing($student, $this->category(), 'wanted');
        $paths = ['/items', '/wanted', '/listings/'.$listing->id];

        foreach ($paths as $path) {
            $this->getJson(self::MATCHES.$path)->assertUnauthorized();
        }

        Sanctum::actingAs($this->students()->create(['status' => 'suspended']));
        foreach ($paths as $path) {
            $this->getJson(self::MATCHES.$path)->assertForbidden()
                ->assertJsonPath('message', 'Your account is not active.');
        }

        Sanctum::actingAs($this->students()->create(['role' => 'admin']));
        foreach ($paths as $path) {
            $this->getJson(self::MATCHES.$path)->assertForbidden()
                ->assertJsonPath('message', 'You are not authorized to access this resource.');
        }
    }

    public function test_matching_items_include_both_offer_types_and_public_listing_details(): void
    {
        $this->freezeSecond();
        [$viewer, $seller] = $this->students()->count(2)->create();
        $category = $this->category();
        $wanted = $this->listing($viewer, $category, 'wanted');
        $empty = $this->listing($viewer, $this->category('Books'), 'wanted');
        $sale = $this->listing($seller, $category, 'sale', ['price' => 25000, 'condition' => 'good']);
        $donation = $this->listing($seller, $category, 'donation', ['status' => 'active']);
        $this->image($sale, 2);
        $firstImage = $this->image($sale, 1);
        $this->image($sale, 3, 'authenticated');
        $this->image($wanted, 1);
        Sanctum::actingAs($viewer);
        Http::fake();

        $response = $this->getJson(self::MATCHES.'/items')->assertOk()
            ->assertJsonStructure(['data' => [['source_listing' => [
                'id', 'title', 'description', 'listing_type', 'price', 'terms_version', 'condition', 'status',
                'user', 'category', 'images', 'created_at', 'updated_at',
            ], 'matches', 'match_count']]])
            ->assertJsonPath('meta', [
                'source_count' => 2,
                'returned_match_count' => 2,
                'limit' => 12,
                'matched_creation_enabled' => false,
                'pagination' => ['current_page' => 1, 'per_page' => 12, 'next_page' => null],
            ])
            ->assertJsonPath('data.0.source_listing.id', $empty->id)
            ->assertJsonPath('data.0.matches', [])
            ->assertJsonPath('data.0.match_count', 0)
            ->assertJsonPath('data.1.source_listing.id', $wanted->id)
            ->assertJsonPath('data.1.source_listing.user', ['id' => $viewer->id, 'name' => $viewer->name])
            ->assertJsonCount(1, 'data.1.source_listing.images')
            ->assertJsonPath('data.1.match_count', 2)
            ->assertJsonPath('data.1.matches.0.listing.id', $donation->id)
            ->assertJsonPath('data.1.matches.0.listing.listing_type', 'donation')
            ->assertJsonPath('data.1.matches.1.listing.id', $sale->id)
            ->assertJsonPath('data.1.matches.1.listing.price', '25000.00')
            ->assertJsonPath('data.1.matches.1.listing.condition', 'good')
            ->assertJsonPath('data.1.matches.1.listing.user', ['id' => $seller->id, 'name' => $seller->name])
            ->assertJsonPath('data.1.matches.1.listing.category', ['id' => $category->id, 'name' => $category->name])
            ->assertJsonCount(2, 'data.1.matches.1.listing.images')
            ->assertJsonPath('data.1.matches.1.listing.images.0', [
                'id' => $firstImage,
                'url' => 'https://example.test/listing-'.$sale->id.'-1.jpg',
                'sort_order' => 1,
            ])
            ->assertJsonPath('data.1.matches.1.match', [
                'score' => 100,
                'evidence' => 'lexical',
                'semantic_status' => 'disabled',
                'reasons' => ['exact_title', 'shared_terms', 'same_category'],
            ]);

        $this->getJson(self::MATCHES.'/items')->assertExactJson($response->json());
        $this->getJson(self::MATCHES.'/listings/'.$wanted->id)->assertOk()
            ->assertJsonPath('data.0', $response->json('data.1'))
            ->assertJsonPath('meta.pagination', null);
        Http::assertNothingSent();
    }

    public function test_sanctum_bearer_token_scopes_grouped_results_to_the_authenticated_student(): void
    {
        [$viewer, $other] = $this->students()->count(2)->create();
        $category = $this->category();
        $source = $this->listing($viewer, $category, 'wanted');
        $this->listing($other, $category, 'wanted');
        $token = $viewer->createToken('Marketplace test');

        $this->withToken('invalid')->getJson(self::MATCHES.'/items')->assertUnauthorized();
        $this->withToken($token->plainTextToken)->getJson(self::MATCHES.'/items?user_id='.$other->id)->assertOk()
            ->assertJsonPath('meta.source_count', 1)
            ->assertJsonPath('data.0.source_listing.id', $source->id)
            ->assertJsonPath('data.0.matches', []);
    }

    public function test_matching_wanted_groups_sale_and_donation_and_resolves_single_source_direction(): void
    {
        [$viewer, $buyer] = $this->students()->count(2)->create();
        $category = $this->category();
        $sale = $this->listing($viewer, $category, 'sale');
        $donation = $this->listing($viewer, $category, 'donation');
        $wanted = $this->listing($buyer, $category, 'wanted');
        $this->listing($buyer, $category, 'wanted', ['status' => 'closed']);
        $this->listing($viewer, $category, 'wanted');
        $this->listing($buyer, $category, 'sale');
        Sanctum::actingAs($viewer);

        $response = $this->getJson(self::MATCHES.'/wanted?limit=1')->assertOk()
            ->assertJsonPath('meta.returned_match_count', 2)
            ->assertJsonPath('meta.limit', 1);
        $this->assertSame([$donation->id, $sale->id], array_column($response->json('data.*.source_listing'), 'id'));
        $this->assertSame([$wanted->id, $wanted->id], $response->json('data.*.matches.0.listing.id'));

        $this->getJson(self::MATCHES.'/listings/'.$donation->id.'?limit=1')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0', $response->json('data.0'))
            ->assertJsonPath('meta.pagination', null);
    }

    public function test_missing_foreign_ineligible_and_policy_denied_sources_are_concealed(): void
    {
        [$viewer, $other] = $this->students()->count(2)->create();
        $category = $this->category();
        $foreign = $this->listing($other, $category, 'wanted');
        $closed = $this->listing($viewer, $category, 'wanted', ['status' => 'closed']);
        $denied = $this->listing($viewer, $category, 'wanted');
        Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'view'
            && ($arguments[0] ?? null) instanceof MarketplaceListing
            && $arguments[0]->id === $denied->id ? false : null);
        Sanctum::actingAs($viewer);

        foreach ([$foreign->id.'?user_id='.$other->id, $closed->id, $denied->id, 9999, '9999999999999999999999999'] as $id) {
            $this->getJson(self::MATCHES.'/listings/'.$id)->assertNotFound()
                ->assertJsonPath('message', 'Listing not found.');
        }

        $this->getJson(self::MATCHES.'/items?user_id='.$other->id)->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.source_count', 0);
    }

    public function test_marketplace_eligibility_filters_candidates_and_retains_empty_source_groups(): void
    {
        [$viewer, $seller] = $this->students()->count(2)->create();
        $category = $this->category();
        $source = $this->listing($viewer, $category, 'wanted');
        $this->listing($viewer, $category, 'sale');
        $this->listing($seller, $category, 'wanted');
        $this->listing($seller, $category, 'sale', ['status' => 'reserved']);
        $this->listing($seller, $category, 'sale', ['title' => 'Laptop Charger']);
        $this->listing($seller, $this->category('Other'), 'sale');
        $denied = $this->listing($seller, $category, 'donation');
        Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'view'
            && ($arguments[0] ?? null) instanceof MarketplaceListing
            && $arguments[0]->id === $denied->id ? false : null);
        foreach (['pending', 'accepted'] as $status) {
            $candidate = $this->listing($seller, $category, 'sale');
            ListingRequest::create(['listing_id' => $candidate->id, 'requester_id' => $viewer->id, 'status' => $status]);
        }
        Sanctum::actingAs($viewer);

        $this->getJson(self::MATCHES.'/items')->assertOk()
            ->assertJsonPath('meta.source_count', 1)
            ->assertJsonPath('meta.returned_match_count', 0)
            ->assertJsonPath('data.0.source_listing.id', $source->id)
            ->assertJsonPath('data.0.matches', [])
            ->assertJsonPath('data.0.match_count', 0);
        $this->getJson(self::MATCHES.'/listings/'.$source->id)->assertOk()
            ->assertJsonPath('data.0.matches', []);
    }

    public function test_empty_directions_return_an_empty_array_and_zero_counts(): void
    {
        Sanctum::actingAs($this->students()->create());

        foreach (['/items', '/wanted'] as $path) {
            $this->getJson(self::MATCHES.$path)->assertOk()->assertExactJson([
                'data' => [],
                'meta' => [
                    'source_count' => 0,
                    'returned_match_count' => 0,
                    'limit' => 12,
                    'matched_creation_enabled' => false,
                    'pagination' => ['current_page' => 1, 'per_page' => 12, 'next_page' => null],
                ],
            ]);
        }
    }

    public function test_invalid_queries_return_422_and_limit_bounds_come_from_configuration(): void
    {
        $viewer = $this->students()->create();
        $source = $this->listing($viewer, $this->category(), 'wanted');
        Sanctum::actingAs($viewer);
        foreach ([
            ['limit=0', 'limit'], ['limit=51', 'limit'], ['limit=2.5', 'limit'],
            ['limit%5B%5D=1', 'limit'], ['limit=', 'limit'],
            ['page=0', 'page'], ['page=a', 'page'], ['page=9223372036854775807', 'page'],
        ] as [$query, $field]) {
            $this->getJson(self::MATCHES.'/items?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        $this->getJson(self::MATCHES.'/listings/'.$source->id.'?page=1')->assertUnprocessable()
            ->assertJsonValidationErrors('page');

        config(['marketplace_matching.max_result_limit' => 3]);
        $this->getJson(self::MATCHES.'/wanted?limit=4')->assertUnprocessable()->assertJsonValidationErrors('limit');
        $this->getJson(self::MATCHES.'/wanted')->assertOk()->assertJsonPath('meta.limit', 3);
    }

    public function test_page_query_count_stays_flat_for_sources_sharing_candidates(): void
    {
        $this->freezeSecond();
        $viewer = $this->students()->create();
        $sellers = $this->students()->count(6)->create();
        $category = $this->category();
        Sanctum::actingAs($viewer);

        $this->measure('/items', 'empty', 1)->assertJsonPath('data', []);

        for ($index = 1; $index <= 120; $index++) {
            $candidate = $this->listing($sellers[$index % 6], $category, 'sale', [
                'title' => $index <= 30 ? "Dell Inspiron {$index} Laptop" : "Laptop Charger listing {$index}",
            ]);
            if ($index <= 30) {
                $this->image($candidate, 1);
                $this->image($candidate, 2);
            }
        }

        $source = $this->listing($viewer, $category, 'wanted');
        $this->measure('/listings/'.$source->id, 'one_source', 6)->assertJsonPath('meta.source_count', 1)
            ->assertJsonPath('meta.returned_match_count', 12);

        $ids = [$source->id];
        for ($index = 2; $index <= 14; $index++) {
            $ids[] = $this->listing($viewer, $category, 'wanted')->id;
            if ($index === 4) {
                $this->measure('/items', 'four_sources', 6)
                    ->assertJsonPath('meta.returned_match_count', 48);
            }
        }

        $first = $this->measure('/items', 'twelve_sources', 6)
            ->assertJsonPath('meta.source_count', 12)
            ->assertJsonPath('meta.returned_match_count', 144)
            ->assertJsonPath('meta.pagination.next_page', 2);
        $second = $this->measure('/items?page=2', 'two_remaining_sources', 6)
            ->assertJsonPath('meta.source_count', 2)
            ->assertJsonPath('meta.returned_match_count', 24)
            ->assertJsonPath('meta.pagination.next_page', null);
        $this->assertSame(array_reverse($ids), array_merge(
            $first->json('data.*.source_listing.id'), $second->json('data.*.source_listing.id'),
        ));
        $this->assertCount(1, array_unique($first->json('data.*.matches.0.listing.id')));
        $first->assertJsonCount(2, 'data.11.matches.11.listing.images');
        $this->measure('/items?page=3', 'past_last_page', 1)->assertJsonPath('data', [])
            ->assertJsonPath('meta.pagination.current_page', 3)->assertJsonPath('meta.pagination.next_page', null);

        $this->fakeEmbeddings();
        $cold = $this->measure('/items', 'ai_fixture_cold_cache', 6)
            ->assertJsonPath('data.11.matches.0.match.evidence', 'both');
        Http::assertSentCount(1);
        $this->assertCount(31, Http::recorded()->first()[0]['texts']);
        $this->measure('/items', 'ai_fixture_warm_cache', 6)->assertExactJson($cold->json());
        Http::assertSentCount(1);
    }

    public function test_multiple_categories_hydrate_all_returned_listings_in_one_set_of_queries(): void
    {
        [$viewer, $seller] = $this->students()->count(2)->create();
        foreach (['Electronics', 'Office', 'Other'] as $name) {
            $category = $this->category($name);
            $this->listing($viewer, $category, 'wanted');
            $this->image($this->listing($seller, $category, 'sale'), 1);
        }
        Sanctum::actingAs($viewer);

        $this->measure('/items', 'three_categories', 8)
            ->assertJsonPath('meta.source_count', 3)
            ->assertJsonPath('meta.returned_match_count', 3)
            ->assertJsonCount(1, 'data.2.matches.0.listing.images');
    }

    public function test_api_serializes_semantic_rescue_after_lexical_matches_and_reuses_embeddings(): void
    {
        [$viewer, $seller] = $this->students()->count(2)->create();
        $category = $this->category();
        $this->listing($viewer, $category, 'wanted');
        $this->listing($viewer, $category, 'wanted');
        $lexical = $this->listing($seller, $category, 'sale', ['title' => 'Dell Laptop']);
        $semantic = $this->listing($seller, $category, 'sale', ['title' => 'Notebook Computer']);
        $this->fakeEmbeddings();
        Sanctum::actingAs($viewer);

        $response = $this->getJson(self::MATCHES.'/items')->assertOk()
            ->assertJsonPath('data.0.matches.0.listing.id', $lexical->id)
            ->assertJsonPath('data.0.matches.0.match.evidence', 'both')
            ->assertJsonPath('data.0.matches.1.listing.id', $semantic->id)
            ->assertJsonPath('data.0.matches.1.match.evidence', 'semantic')
            ->assertJsonPath('data.0.matches.1.match.semantic_status', 'evaluated')
            ->assertJsonMissingPath('data.0.matches.1.match.semantic_similarity');
        $this->assertLessThan(60, $response->json('data.0.matches.1.match.score'));
        $this->assertContains('semantic_similarity', $response->json('data.0.matches.1.match.reasons'));
        $this->getJson(self::MATCHES.'/items')->assertExactJson($response->json());
        Http::assertSentCount(1);
        $this->assertEqualsCanonicalizing(['Laptop', 'Dell Laptop', 'Notebook Computer'], Http::recorded()->first()[0]['texts']);
    }

    #[DataProvider('aiFailures')]
    public function test_ai_failures_return_the_same_lexical_candidates_with_fallback_status(string $failure): void
    {
        [$viewer, $seller] = $this->students()->count(2)->create();
        $category = $this->category();
        $this->listing($viewer, $category, 'wanted');
        $this->listing($seller, $category, 'sale');
        Sanctum::actingAs($viewer);
        $baseline = $this->getJson(self::MATCHES.'/items')->assertOk()->json();
        $baseline['data'][0]['matches'][0]['match']['semantic_status'] = 'rule_fallback';

        config(['marketplace_matching.ai.enabled' => true, 'marketplace_matching.ai.url' => 'http://127.0.0.1:8001']);
        Http::fake([self::AI_ENDPOINT => match ($failure) {
            'timeout' => Http::failedConnection('cURL error 28: Operation timed out'),
            'overload' => Http::response(['detail' => 'Internal server capacity'], 429),
            'offline' => Http::failedConnection('cURL error 7: Connection refused'),
            'bad_vector' => Http::response(config('marketplace_matching.ai.identity') + ['embeddings' => [[0]]]),
            'wrong_model' => Http::response(['model' => 'unexpected-model'] + config('marketplace_matching.ai.identity') + [
                'embeddings' => [[1, ...array_fill(0, 383, 0)]],
            ]),
        }]);

        $this->getJson(self::MATCHES.'/items')->assertOk()->assertExactJson($baseline);
        $this->getJson(self::MATCHES.'/items')->assertOk()->assertExactJson($baseline);
        Http::assertSentCount(1);
    }

    public static function aiFailures(): array
    {
        return [
            'connection timeout' => ['timeout'],
            'HTTP 429' => ['overload'],
            'connection refused' => ['offline'],
            'invalid embedding' => ['bad_vector'],
            'incompatible model' => ['wrong_model'],
        ];
    }

    public function test_match_reads_leave_marketplace_records_untouched_and_existing_routes_work(): void
    {
        [$viewer, $seller, $requester] = $this->students()->count(3)->create();
        $category = $this->category();
        $source = $this->listing($viewer, $category, 'sale');
        $wanted = $this->listing($seller, $category, 'wanted');
        ListingRequest::create(['listing_id' => $source->id, 'requester_id' => $requester->id, 'status' => 'pending']);
        Sanctum::actingAs($viewer);
        Notification::fake();

        $this->measure('/wanted', 'reverse_direction', 6)->assertJsonPath('data.0.matches.0.listing.id', $wanted->id);
        $this->measure('/listings/'.$source->id, 'reverse_single', 6)->assertJsonPath('data.0.match_count', 1);
        $this->measure('/items', 'empty_other_direction', 1)->assertJsonPath('data', []);
        $this->assertDatabaseCount('listing_requests', 1);
        $this->assertDatabaseHas('listing_requests', ['listing_id' => $source->id, 'status' => 'pending']);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('marketplace_listings', 2);
        $this->assertDatabaseHas('marketplace_listings', ['id' => $source->id, 'status' => 'pending']);
        $this->assertDatabaseHas('marketplace_listings', ['id' => $wanted->id, 'status' => 'pending']);
        Notification::assertNothingSent();

        $this->getJson('/api/v1/marketplace/listings')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $wanted->id);
        $this->getJson('/api/v1/marketplace/listings/'.$source->id)->assertOk()->assertJsonPath('data.id', $source->id);
        $this->getJson('/api/v1/marketplace/categories')->assertOk()->assertJsonPath('data.0.id', $category->id);
        $this->getJson('/api/v1/marketplace/my-listings')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $source->id);
        $this->getJson('/api/v1/marketplace/listings/'.$source->id.'/requests')->assertOk()
            ->assertJsonCount(1, 'data');
    }

    private function measure(string $path, string $label, int $expectedQueries): TestResponse
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $started = hrtime(true);
        $response = $this->getJson(self::MATCHES.$path)->assertOk();
        $elapsed = (hrtime(true) - $started) / 1_000_000;
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount($expectedQueries, $queries);
        $this->assertStringNotContainsString('count(', strtolower(implode(' ', array_column($queries, 'query'))));
        foreach ($queries as $query) {
            $this->assertStringStartsWith('select ', strtolower($query['query']));
        }
        if (getenv('CAMPUSBRIDGE_M4_REPORT') === '1') {
            fwrite(STDOUT, PHP_EOL.json_encode([
                'scenario' => $label,
                'api_ms' => round($elapsed, 3),
                'sql_ms' => round(array_sum(array_column($queries, 'time')), 3),
                'queries' => count($queries),
                'bytes' => strlen($response->getContent()),
            ]).PHP_EOL);
        }

        return $response;
    }

    private function fakeEmbeddings(): void
    {
        config([
            'marketplace_matching.ai.enabled' => true,
            'marketplace_matching.ai.url' => 'http://127.0.0.1:8001',
            'marketplace_matching.ai.batch_size' => 32,
            'marketplace_matching.ai.cache_seconds' => 60,
        ]);

        Http::fake([self::AI_ENDPOINT => fn (Request $request) => Http::response(
            config('marketplace_matching.ai.identity') + [
                'embeddings' => array_fill(0, count($request['texts']), [1, ...array_fill(0, 383, 0)]),
            ],
        )]);
    }

    private function students(): UserFactory
    {
        return User::factory()->state(['role' => 'student', 'status' => 'active']);
    }

    private function category(string $name = 'Electronics'): MarketplaceCategory
    {
        return MarketplaceCategory::create(['name' => $name]);
    }

    private function listing(User $owner, MarketplaceCategory $category, string $type, array $attributes = []): MarketplaceListing
    {
        return $owner->marketplaceListings()->create($attributes + [
            'category_id' => $category->id,
            'title' => 'Laptop',
            'listing_type' => $type,
            'status' => 'pending',
        ]);
    }

    private function image(MarketplaceListing $listing, int $position, string $delivery = 'upload'): int
    {
        $key = 'listing-'.$listing->id.'-'.$position;

        return $listing->images()->create([
            'url' => 'https://example.test/'.$key.'.jpg',
            'cloudinary_public_id' => $key,
            'cloudinary_asset_id' => $key,
            'cloudinary_delivery_type' => $delivery,
            'sort_order' => $position,
        ])->id;
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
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
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });
        Schema::create('marketplace_listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('category_id')->constrained('marketplace_categories');
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('listing_type');
            $table->decimal('price', 12, 2)->nullable();
            $table->string('condition')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedBigInteger('terms_version')->default(1);
            $table->timestamps();
        });
        Schema::create('marketplace_listing_images', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained('marketplace_listings');
            $table->string('url');
            $table->string('cloudinary_public_id');
            $table->string('cloudinary_asset_id');
            $table->string('cloudinary_resource_type')->default('image');
            $table->string('cloudinary_delivery_type')->default('upload');
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();
        });
        Schema::create('listing_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('intent')->default('browse_request');
            $table->unsignedBigInteger('state_version')->default(1);
            $table->unsignedBigInteger('source_listing_id')->nullable();
            $table->foreignId('listing_id')->constrained('marketplace_listings');
            $table->foreignId('requester_id')->constrained('users');
            $table->foreignId('campus_location_id')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }
}
