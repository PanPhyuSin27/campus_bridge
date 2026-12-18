<?php

namespace Tests\Feature\AI;

use App\Models\ListingRequest;
use App\Models\AIConversation;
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
        $this->assertContains('get_my_post_incoming_requests', $names);
        $this->assertContains('get_my_post_incoming_offers', $names);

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
            'Use get_my_post_incoming_offers when asked who sent offers',
            'Explain the listing type as Needed; its unchanged backend/API listing_type value is wanted.',
            'Needed posts receive offers; Sale and Donation posts send offers to Needed posts.',
            'For "Who sent offers for my accepted post(s)?" or "How many accepted offers did my posts receive?", use status=accepted and omit post_title',
            'Do not ask for a title for a general accepted-offer question',
            'get_my_post_incoming_offers status=accepted is exact and excludes completed',
            'get_my_marketplace_transactions status=accepted includes completed',
            'Dedicated post incoming-request and incoming-offer tools return up to 100 rows each',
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
        $allDeclarations = $this->captureDeclarations();
        $declarationDetails = collect($allDeclarations)->keyBy('name');
        $declarations = array_column($allDeclarations, 'parameters', 'name');
        $listings = $declarations['get_my_marketplace_listings'];
        $transactions = $declarations['get_my_marketplace_transactions'];
        $postRequests = $declarations['get_my_post_incoming_requests'];
        $postOffers = $declarations['get_my_post_incoming_offers'];

        $this->assertSame(['listing_title', 'listing_type', 'status'], array_keys($listings['properties']));
        $this->assertSame([], $listings['required'] ?? []);
        $this->assertSame(['sale', 'donation', 'wanted'], $listings['properties']['listing_type']['enum']);
        $this->assertStringContainsString('Needed', $declarationDetails['get_my_marketplace_listings']['description']);
        $this->assertSame(['pending', 'active', 'reserved', 'sold', 'closed', 'rejected'], $listings['properties']['status']['enum']);
        $this->assertSame(['scope', 'listing_title', 'listing_type', 'status'], array_keys($transactions['properties']));
        $this->assertSame(['scope'], $transactions['required']);
        $this->assertSame(
            ['incoming_requests', 'request_history', 'sent_offers', 'received_offers'],
            $transactions['properties']['scope']['enum'],
        );
        $this->assertSame(['pending', 'waiting', 'accepted', 'rejected', 'cancelled', 'completed'], $transactions['properties']['status']['enum']);
        $this->assertSame(['post_title', 'listing_type'], array_keys($postRequests['properties']));
        $this->assertSame(['post_title'], $postRequests['required']);
        $this->assertSame(['post_title', 'listing_type', 'status'], array_keys($postOffers['properties']));
        $this->assertSame([], $postOffers['required']);
        $this->assertSame(['pending', 'accepted', 'rejected', 'cancelled', 'completed'], $postOffers['properties']['status']['enum']);
        $this->assertStringContainsString('Needed', $declarationDetails['get_my_post_incoming_offers']['description']);
        $this->assertStringContainsString('backend/API listing_type wanted', $declarationDetails['get_my_post_incoming_offers']['description']);
        $this->assertStringContainsString('excludes completed', $declarationDetails['get_my_post_incoming_offers']['description']);
    }

    #[Test]
    public function greeting_after_a_tool_answer_gets_a_greeting_without_calling_gemini(): void
    {
        $conversation = $this->conversationWithHistory(
            'Show my marketplace statistics.',
            'You have 5 listings and 3 incoming requests.'
        );
        Http::preventStrayRequests();
        Sanctum::actingAs($this->viewer);

        $response = $this->postJson(self::ENDPOINT, [
            'message' => 'Hello',
            'conversation_id' => $conversation->id,
        ])->assertOk();

        $this->assertStringContainsString(
            'Hello!',
            $response->json('data.assistant_message.content')
        );
        $this->assertStringNotContainsString(
            '5 listings',
            $response->json('data.assistant_message.content')
        );

        $this->postJson(self::ENDPOINT, [
            'message' => 'Hi!',
            'conversation_id' => $conversation->id,
        ])->assertOk()
            ->assertJsonPath('data.assistant_message.content', 'Hello! How can I help you with CampusBridge today?');

        Http::assertSentCount(0);
    }

    #[Test]
    public function capability_question_after_a_tool_answer_is_answered_without_calling_gemini(): void
    {
        $conversation = $this->conversationWithHistory(
            'Show my marketplace statistics.',
            'You have 5 listings and 3 incoming requests.'
        );
        Http::preventStrayRequests();
        Sanctum::actingAs($this->viewer);

        $response = $this->postJson(self::ENDPOINT, [
            'message' => 'What can you do?',
            'conversation_id' => $conversation->id,
        ])->assertOk();

        $content = $response->json('data.assistant_message.content');
        $this->assertStringContainsString('I can', $content);
        $this->assertStringContainsString('Marketplace', $content);
        $this->assertStringNotContainsString('5 listings', $content);
        Http::assertSentCount(0);
    }

    #[Test]
    public function contextual_follow_up_keeps_the_previous_conversation_history(): void
    {
        $conversation = $this->conversationWithHistory(
            'Show me three mentors for Python.',
            'The second mentor focuses on backend development.'
        );
        $captured = null;
        Http::fake(function ($request) use (&$captured) {
            $captured = $request->data()['contents'];

            return Http::response($this->textResponse('The second mentor teaches backend Python.'));
        });
        Sanctum::actingAs($this->viewer);

        $this->postJson(self::ENDPOINT, [
            'message' => 'What about the second one?',
            'conversation_id' => $conversation->id,
        ])->assertOk();

        Http::assertSentCount(1);
        $this->assertSame('Show me three mentors for Python.', $captured[0]['parts'][0]['text']);
        $this->assertSame('The second mentor focuses on backend development.', $captured[1]['parts'][0]['text']);
        $this->assertSame('What about the second one?', end($captured)['parts'][0]['text']);
    }

    #[Test]
    public function implicit_platform_scenario_follow_ups_keep_relevant_history(): void
    {
        $cases = [
            [
                'How does mentor matching work?',
                'The process creates a pending match for review.',
                'What happens if nobody accepts?',
            ],
            [
                'Can learners send multiple requests?',
                'Each request is created with a pending status.',
                'What if two mentors accept?',
            ],
            [
                'How does scheduling work?',
                'The proposed session remains pending until reviewed.',
                'Can they change the date later?',
            ],
        ];
        $capturedContents = [];
        Http::fake(function ($request) use (&$capturedContents) {
            $capturedContents[] = $request->data()['contents'];

            return Http::response($this->textResponse('Here is what happens next.'));
        });
        Sanctum::actingAs($this->viewer);

        foreach ($cases as [$previousQuestion, $previousAnswer, $followUp]) {
            $conversation = $this->conversationWithHistory($previousQuestion, $previousAnswer);

            $this->postJson(self::ENDPOINT, [
                'message' => $followUp,
                'conversation_id' => $conversation->id,
            ])->assertOk();
        }

        Http::assertSentCount(3);
        $this->assertCount(3, $capturedContents);

        foreach ($cases as $index => [$previousQuestion, $previousAnswer, $followUp]) {
            $contents = $capturedContents[$index];
            $this->assertCount(3, $contents, "History was omitted for: {$followUp}");
            $this->assertSame($previousQuestion, $contents[0]['parts'][0]['text']);
            $this->assertSame($previousAnswer, $contents[1]['parts'][0]['text']);
            $this->assertSame($followUp, $contents[2]['parts'][0]['text']);
        }
    }

    #[Test]
    public function unrelated_new_topic_is_sent_without_stale_tool_answer_context(): void
    {
        $conversation = $this->conversationWithHistory(
            'Show my marketplace statistics.',
            'You have 5 listings and 3 incoming requests.'
        );
        $captured = null;
        Http::fake(function ($request) use (&$captured) {
            $captured = $request->data()['contents'];

            return Http::response($this->textResponse('Photosynthesis converts light into chemical energy.'));
        });
        Sanctum::actingAs($this->viewer);

        $this->postJson(self::ENDPOINT, [
            'message' => 'Explain photosynthesis.',
            'conversation_id' => $conversation->id,
        ])->assertOk();

        Http::assertSentCount(1);
        $this->assertCount(1, $captured);
        $this->assertSame('Explain photosynthesis.', $captured[0]['parts'][0]['text']);
        $this->assertStringNotContainsString('5 listings', json_encode($captured));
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
    public function owned_post_request_tool_uses_authenticated_owner_and_returns_minimal_request_rows(): void
    {
        $requester = User::factory()->create(['name' => 'Requester Name', 'role' => 'student', 'status' => 'active']);
        $owned = MarketplaceListing::create([
            'user_id' => $this->viewer->id,
            'category_id' => MarketplaceCategory::query()->value('id'),
            'title' => 'Phone',
            'listing_type' => 'sale',
            'price' => 1000,
            'condition' => 'good',
            'status' => 'active',
        ]);
        $foreign = MarketplaceListing::create([
            'user_id' => $requester->id,
            'category_id' => MarketplaceCategory::query()->value('id'),
            'title' => 'Phone',
            'listing_type' => 'sale',
            'price' => 1000,
            'condition' => 'good',
            'status' => 'active',
        ]);
        ListingRequest::create([
            'listing_id' => $owned->id,
            'requester_id' => $requester->id,
            'message' => 'Do not expose this message',
            'seller_phone' => '0987654321',
            'status' => 'pending',
        ]);
        ListingRequest::create([
            'listing_id' => $foreign->id,
            'requester_id' => $this->viewer->id,
            'message' => 'Foreign request message',
            'seller_phone' => '0911111111',
            'status' => 'accepted',
        ]);

        $toolResult = null;
        $round = 0;
        Http::fake(function ($request) use (&$round, &$toolResult) {
            $round++;
            if ($round === 1) {
                return Http::response(['candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [[
                        'functionCall' => [
                            'name' => 'get_my_post_incoming_requests',
                            'args' => ['post_title' => 'Phone', 'listing_type' => 'sale'],
                        ],
                    ]]],
                ]]], 200);
            }

            foreach ($request->data()['contents'] as $content) {
                foreach ($content['parts'] ?? [] as $part) {
                    if (isset($part['functionResponse']['response']['result'])) {
                        $toolResult = $part['functionResponse']['response']['result'];
                    }
                }
            }

            return Http::response($this->textResponse('Your Phone post has one request.'), 200);
        });

        Sanctum::actingAs($this->viewer);
        $this->postJson(self::ENDPOINT, ['message' => 'How many requests does my Phone sale post have, and who sent them?'])
            ->assertOk()
            ->assertJsonPath('data.assistant_message.content', 'Your Phone post has one request.');

        $this->assertSame(1, $toolResult['total_count']);
        $this->assertSame([['requester_name' => 'Requester Name', 'status' => 'pending']], $toolResult['requests']);
        $this->assertSame(['requester_name', 'status'], array_keys($toolResult['requests'][0]));
    }

    #[Test]
    public function owned_wanted_post_offer_tool_returns_only_offers_for_the_authenticated_owner(): void
    {
        $sender = User::factory()->create(['name' => 'Offer Sender', 'role' => 'student', 'status' => 'active']);
        $ownedWanted = MarketplaceListing::create([
            'user_id' => $this->viewer->id,
            'category_id' => MarketplaceCategory::query()->value('id'),
            'title' => 'Blackwater',
            'listing_type' => 'wanted',
            'price' => null,
            'status' => 'active',
        ]);
        $foreignWanted = MarketplaceListing::create([
            'user_id' => $sender->id,
            'category_id' => MarketplaceCategory::query()->value('id'),
            'title' => 'Blackwater',
            'listing_type' => 'wanted',
            'price' => null,
            'status' => 'active',
        ]);
        ListingRequest::create([
            'listing_id' => $ownedWanted->id,
            'requester_id' => $sender->id,
            'intent' => ListingRequest::MATCHED_OFFER,
            'message' => 'Private offer message',
            'seller_phone' => '0987654321',
            'status' => 'accepted',
        ]);
        ListingRequest::create([
            'listing_id' => $foreignWanted->id,
            'requester_id' => $this->viewer->id,
            'intent' => ListingRequest::MATCHED_OFFER,
            'message' => 'Foreign private offer message',
            'seller_phone' => '0911111111',
            'status' => 'pending',
        ]);

        $toolResult = null;
        $round = 0;
        Http::fake(function ($request) use (&$round, &$toolResult) {
            $round++;
            if ($round === 1) {
                return Http::response(['candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [[
                        'functionCall' => [
                            'name' => 'get_my_post_incoming_offers',
                            'args' => ['status' => 'accepted'],
                        ],
                    ]]],
                ]]], 200);
            }

            foreach ($request->data()['contents'] as $content) {
                foreach ($content['parts'] ?? [] as $part) {
                    if (isset($part['functionResponse']['response']['result'])) {
                        $toolResult = $part['functionResponse']['response']['result'];
                    }
                }
            }

            return Http::response($this->textResponse('Your Blackwater post received one offer.'), 200);
        });

        Sanctum::actingAs($this->viewer);
        $this->postJson(self::ENDPOINT, ['message' => 'Who sent offers for my accepted post?'])
            ->assertOk()
            ->assertJsonPath('data.assistant_message.content', 'Your Blackwater post received one offer.');

        $this->assertSame(1, $toolResult['total_count']);
        $this->assertSame([['post_title' => 'Blackwater', 'sender_name' => 'Offer Sender', 'status' => 'accepted']], $toolResult['offers']);
        $this->assertSame(['post_title', 'sender_name', 'status'], array_keys($toolResult['offers'][0]));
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
        $this->postJson(self::ENDPOINT, ['message' => 'Where did Item Requests go?'])->assertOk();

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

    private function conversationWithHistory(string $userText, string $assistantText): AIConversation
    {
        $conversation = $this->viewer->aiConversations()->create(['title' => 'Earlier topic']);
        $conversation->messages()->create(['role' => 'user', 'content' => $userText]);
        $conversation->messages()->create(['role' => 'assistant', 'content' => $assistantText]);

        return $conversation;
    }

    private function assertIsolatedSqlite(): void
    {
        $connection = DB::connection();

        $this->assertSame('sqlite', $connection->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME));
        $this->assertSame(':memory:', $connection->getDatabaseName());
    }
}
