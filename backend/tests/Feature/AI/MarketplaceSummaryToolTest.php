<?php

namespace Tests\Feature\AI;

use App\Models\ListingRequest;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\AI\Tools\MarketplaceSummaryTool;
use App\Services\Marketplace\MarketplaceSummaryService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MarketplaceTransactionSchema;
use Tests\TestCase;

/**
 * Tool-level tests for MarketplaceSummaryTool.
 *
 * These call the tool directly (no HTTP, no Gemini) so that argument
 * rejection can be asserted before any database query runs.
 */
final class MarketplaceSummaryToolTest extends TestCase
{
    private User $viewer;

    private User $other;

    private MarketplaceCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertIsolatedSqlite();

        MarketplaceTransactionSchema::legacy();
        MarketplaceTransactionSchema::expandAndBackfill();

        $this->viewer = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $this->other = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $this->category = MarketplaceCategory::create(['name' => 'Electronics']);
    }

    #[Test]
    public function scope_returns_aggregate_counts_for_the_authenticated_user(): void
    {
        $this->listing($this->viewer, 'sale', 'active');
        $this->listing($this->viewer, 'donation', 'active');
        $this->listing($this->viewer, 'wanted', 'active');
        $this->listing($this->other, 'sale', 'active');

        $result = $this->tool()->summarize($this->viewer, ['scope' => 'my_listings']);

        $this->assertSame('my_listings', $result['scope']);
        $this->assertSame(3, $result['total_listings']);
    }

    #[Test]
    public function cross_user_data_is_never_included(): void
    {
        $this->listing($this->viewer, 'sale', 'active');
        $this->listing($this->other, 'sale', 'active');
        $this->listing($this->other, 'wanted', 'active');

        $viewer = $this->tool()->summarize($this->viewer, ['scope' => 'my_listings']);
        $other = $this->tool()->summarize($this->other, ['scope' => 'my_listings']);

        $this->assertSame(1, $viewer['total_listings']);
        $this->assertSame(2, $other['total_listings']);
    }

    #[Test]
    public function unsupported_scope_returns_a_safe_structured_error(): void
    {
        $result = $this->tool()->summarize($this->viewer, ['scope' => 'by_listing_id']);

        $this->assertSame('error', $result['status']);
        $this->assertSame('unsupported_scope', $result['error']);
        $this->assertArrayNotHasKey('total', $result);
    }

    #[Test]
    public function missing_scope_returns_a_safe_structured_error(): void
    {
        $result = $this->tool()->summarize($this->viewer, []);

        $this->assertSame('error', $result['status']);
        $this->assertSame('unsupported_scope', $result['error']);
    }

    #[Test]
    public function id_and_unexpected_arguments_are_rejected_before_any_query(): void
    {
        DB::enableQueryLog();

        $cases = [
            ['scope' => 'sent_offers', 'listing_id' => 1],
            ['scope' => 'sent_offers', 'source_listing_id' => 1],
            ['scope' => 'request_history', 'request_id' => 1],
            ['scope' => 'received_offers', 'offer_id' => 1],
            ['scope' => 'incoming_requests', 'transaction_id' => 1],
            ['scope' => 'my_listings', 'user_id' => 1],
            ['scope' => 'my_listings', 'keyword' => 'laptop'],
        ];

        foreach ($cases as $arguments) {
            $result = $this->tool()->summarize($this->viewer, $arguments);

            $this->assertSame('error', $result['status'], json_encode($arguments));
            $this->assertSame('unexpected_arguments', $result['error'], json_encode($arguments));
            $this->assertArrayNotHasKey('total', $result);
        }

        $this->assertSame([], DB::getQueryLog(), 'No database query should run when arguments are rejected.');

        DB::disableQueryLog();
    }

    #[Test]
    public function results_do_not_contain_ids_or_private_records(): void
    {
        $supply = $this->listing($this->other, 'sale', 'active');
        ListingRequest::create([
            'listing_id' => $supply->id,
            'requester_id' => $this->viewer->id,
            'message' => 'secret message',
            'status' => 'pending',
            'confirmation' => true,
            'intent' => ListingRequest::BROWSE,
            'seller_phone' => '09123456789',
        ]);

        $result = $this->tool()->summarize($this->viewer, ['scope' => 'request_history']);
        $encoded = json_encode($result);

        foreach (['secret message', '09123456789', '"id"', 'listing_id', 'request_id', 'user_id', 'name', 'phone', 'email'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded, "Result leaked {$forbidden}.");
        }
        $this->assertSame(1, $result['total']);
    }

    #[Test]
    public function sent_offers_are_never_counted_as_requests_and_vice_versa(): void
    {
        $supply = $this->listing($this->viewer, 'sale', 'active');
        $wanted = $this->listing($this->other, 'wanted', 'active');

        ListingRequest::create([
            'listing_id' => $wanted->id,
            'source_listing_id' => $supply->id,
            'requester_id' => $this->viewer->id,
            'status' => 'pending',
            'confirmation' => false,
            'intent' => ListingRequest::MATCHED_OFFER,
        ]);

        $history = $this->tool()->summarize($this->viewer, ['scope' => 'request_history']);
        $sent = $this->tool()->summarize($this->viewer, ['scope' => 'sent_offers']);

        $this->assertSame(0, $history['total']);
        $this->assertSame(1, $sent['total']);
        $this->assertSame(1, $sent['intent_counts']['matched_offer']);
    }

    #[Test]
    public function received_offer_summary_separates_exact_status_counts_from_accepted_ui_filter_count(): void
    {
        $wanted = $this->listing($this->viewer, 'wanted');

        foreach ([['accepted', $this->other], ['completed', $this->viewer]] as [$status, $sender]) {
            ListingRequest::create([
                'listing_id' => $wanted->id,
                'requester_id' => $sender->id,
                'status' => $status,
                'confirmation' => false,
                'intent' => ListingRequest::MATCHED_OFFER,
            ]);
        }

        $result = $this->tool()->summarize($this->viewer, ['scope' => 'received_offers']);

        $this->assertSame(1, $result['raw_status_counts']['accepted']);
        $this->assertSame(1, $result['raw_status_counts']['completed']);
        $this->assertSame(2, $result['ui_filter_counts']['accepted']);
        $this->assertSame(1, $result['ui_filter_counts']['completed']);
    }

    #[Test]
    public function only_supported_scopes_are_advertised(): void
    {
        $this->assertSame([
            'my_listings',
            'request_history',
            'incoming_requests',
            'sent_offers',
            'received_offers',
        ], MarketplaceSummaryService::SCOPES);
    }

    private function tool(): MarketplaceSummaryTool
    {
        return $this->app->make(MarketplaceSummaryTool::class);
    }

    private function assertIsolatedSqlite(): void
    {
        $connection = DB::connection();

        $this->assertSame('sqlite', $connection->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME));
        $this->assertSame(':memory:', $connection->getDatabaseName());
    }

    private function listing(User $owner, string $type, string $status = 'active'): MarketplaceListing
    {
        return MarketplaceListing::create([
            'user_id' => $owner->id,
            'category_id' => $this->category->id,
            'title' => ucfirst($type) . ' listing for ' . $owner->id,
            'description' => null,
            'listing_type' => $type,
            'price' => $type === 'sale' ? 15000 : null,
            'condition' => $type === 'wanted' ? null : 'good',
            'status' => $status,
        ]);
    }
}
