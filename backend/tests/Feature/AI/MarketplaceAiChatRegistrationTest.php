<?php

namespace Tests\Feature\AI;

use App\Models\ListingRequest;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\Storage\CloudinaryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MarketplaceTransactionSchema;
use Tests\TestCase;

/**
 * End-to-end registration tests for the AI chat endpoint with a mocked
 * Gemini transport. The live Gemini API is never called.
 */
final class MarketplaceAiChatRegistrationTest extends TestCase
{
    private const ENDPOINT = '/api/v1/ai/chat';

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertIsolatedSqlite();

        MarketplaceTransactionSchema::legacy();
        MarketplaceTransactionSchema::expandAndBackfill();
        $this->createAiTables();

        config(['services.gemini.api_key' => 'test-key']);
        $this->mock(CloudinaryService::class);

        $this->viewer = User::factory()->create(['role' => 'student', 'status' => 'active']);
        MarketplaceCategory::create(['name' => 'Electronics']);
    }

    #[Test]
    public function tool_registry_preserves_unrelated_tools_and_replaces_legacy_private_summaries(): void
    {
        $names = $this->captureToolNames();

        $this->assertContains('get_marketplace_summary', $names);
        $this->assertContains('browse_marketplace', $names);
        $this->assertContains('browse_study_materials', $names);
        $this->assertContains('search_study_materials', $names);
        $this->assertContains('search_public_listings', $names);
        $this->assertContains('search_mentors', $names);

        // Inaccurate legacy private tools must not be registered anymore.
        $this->assertNotContains('get_seller_overview', $names);
        $this->assertNotContains('get_my_purchase_requests', $names);
        // Raw source-code retrieval is not connected.
        $this->assertNotContains('search_project_knowledge', $names);

        $this->assertSame(count($names), count(array_unique($names)));
    }

    #[Test]
    public function gemini_receives_current_marketplace_navigation_and_previous_name_aliases(): void
    {
        $endpoint = config('services.gemini.base_url').'/models/'.config('services.gemini.model').':generateContent';
        Http::preventStrayRequests();
        Http::fake([$endpoint => Http::response($this->textResponse('Check Sent Requests.'))]);
        Sanctum::actingAs($this->viewer);

        $this->postJson(self::ENDPOINT, ['message' => 'Where did Item Requests go?'])->assertOk();

        Http::assertSentCount(1);
        [$request] = Http::recorded()->sole();
        $instruction = $request->data()['systemInstruction']['parts'][0]['text'];
        foreach ([
            'Campus Marketplace, Browse Marketplace | **Explore Marketplace**',
            'My Item Listings, My Listings, My Items | **My Posts**',
            'Matched Items | **Find Matches**',
            'Item Requests, Request History | **Sent Requests**',
            'Wishlist, Saved Listings | **Saved Posts**',
            'My Posts > Incoming Requests',
            'My Posts > Offers > Sent',
            'My Posts > Offers > Received',
            'The request_history scope maps to Sent Requests (outgoing Browse and Matched Requests).',
        ] as $navigation) {
            $this->assertStringContainsString($navigation, $instruction);
        }
    }

    #[Test]
    public function summary_tool_declaration_has_no_id_parameters(): void
    {
        $declarations = $this->captureDeclarations();
        $summary = collect($declarations)->firstWhere('name', 'get_marketplace_summary');

        $this->assertNotNull($summary);
        $this->assertSame(['scope'], array_keys($summary['parameters']['properties']));
        $this->assertSame(['scope'], $summary['parameters']['required']);
        $this->assertSame(
            ['my_listings', 'request_history', 'incoming_requests', 'sent_offers', 'received_offers'],
            $summary['parameters']['properties']['scope']['enum']
        );

        foreach ($declarations as $declaration) {
            foreach (array_keys($declaration['parameters']['properties'] ?? []) as $property) {
                $this->assertDoesNotMatchRegularExpression(
                    '/(^|_)id$/',
                    $property,
                    "Tool {$declaration['name']} exposes an ID parameter: {$property}"
                );
            }
        }
    }

    #[Test]
    public function personal_tool_declarations_expose_only_the_supported_filters(): void
    {
        $declarations = array_column($this->captureDeclarations(), 'parameters', 'name');
        $listings = $declarations['get_my_marketplace_listings'];
        $transactions = $declarations['get_my_marketplace_transactions'];

        $this->assertSame(['listing_title', 'listing_type', 'status'], array_keys($listings['properties']));
        $this->assertSame([], $listings['required'] ?? []);
        $this->assertSame(['sale', 'donation', 'wanted'], $listings['properties']['listing_type']['enum']);
        $this->assertSame(['pending', 'active', 'reserved', 'sold', 'closed', 'rejected'], $listings['properties']['status']['enum']);
        $this->assertSame(['scope', 'listing_title', 'listing_type', 'status'], array_keys($transactions['properties']));
        $this->assertSame(['scope'], $transactions['required']);
        $this->assertSame(
            ['incoming_requests', 'request_history', 'sent_offers', 'received_offers'],
            $transactions['properties']['scope']['enum'],
        );
        $this->assertSame(['pending', 'waiting', 'accepted', 'rejected', 'cancelled', 'completed'], $transactions['properties']['status']['enum']);
    }

    #[Test]
    public function gemini_receives_authorized_personal_rows_and_the_existing_aggregate_result(): void
    {
        $buyer = User::factory()->create(['name' => 'Phone Requester', 'role' => 'student', 'status' => 'active']);
        $other = User::factory()->create(['name' => 'Unrelated Student', 'role' => 'student', 'status' => 'active']);
        foreach ([$this->viewer, $buyer] as $owner) {
            $listing = MarketplaceListing::create([
                'user_id' => $owner->id,
                'category_id' => MarketplaceCategory::query()->value('id'),
                'title' => 'Phone',
                'listing_type' => 'sale',
                'price' => 1000,
                'status' => 'reserved',
            ]);
            ListingRequest::create([
                'listing_id' => $listing->id,
                'requester_id' => $owner->is($this->viewer) ? $buyer->id : $other->id,
                'message' => 'Private message',
                'seller_phone' => '0987654321',
                'status' => 'pending',
            ]);
        }

        Http::preventStrayRequests();
        $calls = [
            'get_my_marketplace_listings' => ['listing_title' => 'Phone'],
            'get_my_marketplace_transactions' => ['scope' => 'incoming_requests', 'listing_title' => 'Phone', 'listing_type' => 'sale'],
            'get_marketplace_summary' => ['scope' => 'incoming_requests'],
        ];
        $results = [];
        Http::fake(function ($request) use ($calls, &$results) {
            $body = $request->data();
            $latest = end($body['contents']);

            if (isset($latest['parts'][0]['functionResponse'])) {
                foreach ($latest['parts'] as $part) {
                    $response = $part['functionResponse'];
                    $results[$response['name']] = $response['response']['result'];
                }

                return Http::response($this->textResponse('Phone Requester is waiting.'));
            }

            return Http::response(['candidates' => [['content' => [
                'role' => 'model',
                'parts' => collect($calls)->map(fn (array $args, string $name): array => [
                    'functionCall' => ['name' => $name, 'args' => $args],
                ])->values()->all(),
            ]]]]);
        });

        Sanctum::actingAs($this->viewer);
        $this->postJson(self::ENDPOINT, ['message' => 'Who requested my Phone sale post?'])
            ->assertOk()
            ->assertJsonPath('data.assistant_message.content', 'Phone Requester is waiting.');

        Http::assertSentCount(2);
        $this->assertSame(array_keys($calls), array_keys($results));
        $this->assertSame([
            ['listing_title' => 'Phone', 'listing_type' => 'sale', 'status' => 'reserved'],
        ], $results['get_my_marketplace_listings']['results']);
        $this->assertSame([[
            'listing_title' => 'Phone',
            'listing_type' => 'sale',
            'counterparty_name' => 'Phone Requester',
            'intent' => 'browse_request',
            'raw_status' => 'pending',
            'ui_status' => 'waiting',
        ]], $results['get_my_marketplace_transactions']['results']);
        $this->assertSame(1, $results['get_marketplace_summary']['total']);
        $this->assertSame(1, $results['get_marketplace_summary']['ui_filter_counts']['waiting']);
        $this->assertArrayNotHasKey('results', $results['get_marketplace_summary']);
    }

    #[Test]
    public function gemini_function_call_is_executed_against_the_authenticated_user(): void
    {
        MarketplaceListing::create([
            'user_id' => $this->viewer->id,
            'category_id' => MarketplaceCategory::query()->value('id'),
            'title' => 'Owned sale listing',
            'listing_type' => 'sale',
            'price' => 1000,
            'condition' => 'good',
            'status' => 'active',
        ]);

        $round = 0;
        Http::fake(function ($request) use (&$round) {
            $round++;

            if ($round === 1) {
                return Http::response([
                    'candidates' => [[
                        'content' => [
                            'role' => 'model',
                            'parts' => [[
                                'functionCall' => [
                                    'name' => 'get_marketplace_summary',
                                    'args' => ['scope' => 'my_listings'],
                                ],
                            ]],
                        ],
                    ]],
                ], 200);
            }

            return Http::response($this->textResponse('Done.'), 200);
        });

        Sanctum::actingAs($this->viewer);
        $this->postJson(self::ENDPOINT, ['message' => 'How many sale listings do I have?'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.assistant_message.content', 'Done.');
    }

    #[Test]
    public function suspended_users_cannot_invoke_the_ai_endpoint(): void
    {
        $suspended = User::factory()->create(['role' => 'student', 'status' => 'suspended']);
        Http::preventStrayRequests();

        Sanctum::actingAs($suspended);
        $this->postJson(self::ENDPOINT, ['message' => 'How many requests have I sent?'])
            ->assertForbidden();
    }

    #[Test]
    public function guests_cannot_invoke_the_ai_endpoint(): void
    {
        Http::preventStrayRequests();

        $this->postJson(self::ENDPOINT, ['message' => 'How many requests have I sent?'])
            ->assertUnauthorized();
    }

    /** @return list<string> */
    private function captureToolNames(): array
    {
        return array_column($this->captureDeclarations(), 'name');
    }

    /** @return array<int, array<string, mixed>> */
    private function captureDeclarations(): array
    {
        $captured = [];

        Http::fake(function ($request) use (&$captured) {
            $captured = $request->data()['tools'][0]['functionDeclarations'] ?? [];

            return Http::response($this->textResponse('Done.'), 200);
        });

        Sanctum::actingAs($this->viewer);
        $this->postJson(self::ENDPOINT, ['message' => 'Hello'])->assertOk();

        return $captured;
    }

    /** @return array<string, mixed> */
    private function textResponse(string $text): array
    {
        return [
            'candidates' => [[
                'content' => [
                    'role' => 'model',
                    'parts' => [['text' => $text]],
                ],
            ]],
        ];
    }

    private function createAiTables(): void
    {
        DB::statement('CREATE TABLE IF NOT EXISTS ai_conversations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            title TEXT NULL,
            created_at TEXT NULL,
            updated_at TEXT NULL
        )');

        DB::statement('CREATE TABLE IF NOT EXISTS ai_messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            conversation_id INTEGER NOT NULL,
            role TEXT NOT NULL,
            content TEXT NOT NULL,
            metadata TEXT NULL,
            created_at TEXT NULL,
            updated_at TEXT NULL
        )');
    }

    private function assertIsolatedSqlite(): void
    {
        $connection = DB::connection();

        $this->assertSame('sqlite', $connection->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME));
        $this->assertSame(':memory:', $connection->getDatabaseName());
    }
}
