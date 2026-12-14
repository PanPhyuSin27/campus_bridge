<?php

namespace Tests\Feature\AI;

use App\Models\CampusLocation;
use App\Models\ListingRequest;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\AI\Tools\MarketplacePersonalDataTool;
use Illuminate\Support\Facades\DB;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MarketplaceTransactionSchema;
use Tests\TestCase;

final class MarketplacePersonalDataToolTest extends TestCase
{
    private User $owner;

    private User $buyer;

    private User $other;

    private int $categoryId;

    private MarketplacePersonalDataTool $tool;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('sqlite', DB::connection()->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME));
        $this->assertSame('', DB::selectOne('PRAGMA database_list')->file);

        MarketplaceTransactionSchema::legacy();
        MarketplaceTransactionSchema::expandAndBackfill();

        $this->travelTo(now()->startOfSecond());
        $this->owner = User::factory()->create(['name' => 'Nora', 'role' => 'student', 'status' => 'active']);
        $this->buyer = User::factory()->create(['name' => 'Omar', 'role' => 'student', 'status' => 'active']);
        $this->other = User::factory()->create(['name' => 'Lena', 'role' => 'student', 'status' => 'active']);
        $this->categoryId = MarketplaceCategory::create(['name' => 'Electronics'])->id;
        $this->tool = app(MarketplacePersonalDataTool::class);
    }

    #[Test]
    public function owned_listings_include_nonpublic_statuses_and_only_the_allowed_fields(): void
    {
        $this->listing($this->owner, 'Phone', 'sale', 'reserved');
        $this->listing($this->owner, 'Spare charger', 'donation', 'pending');
        $this->listing($this->owner, 'Need headphones', 'wanted', 'closed');
        $this->listing($this->other, 'Phone');

        $result = $this->tool->listings($this->owner, []);

        $this->assertSame([
            'status' => 'ok',
            'scope' => 'my_listings',
            'results' => [
                ['listing_title' => 'Need headphones', 'listing_type' => 'wanted', 'status' => 'closed'],
                ['listing_title' => 'Spare charger', 'listing_type' => 'donation', 'status' => 'pending'],
                ['listing_title' => 'Phone', 'listing_type' => 'sale', 'status' => 'reserved'],
            ],
            'returned_count' => 3,
            'truncated' => false,
        ], $result);
        $this->assertSame([$result['results'][2]], $this->tool->listings($this->owner, [
            'listing_title' => '  pHoNe  ', 'listing_type' => 'sale', 'status' => 'reserved',
        ])['results']);
        $this->assertSame([$result['results'][1]], $this->tool->listings($this->owner, ['status' => 'pending'])['results']);
        $this->assertSame('empty', $this->tool->listings($this->owner, ['listing_title' => 'Phone', 'status' => 'sold'])['status']);
        $this->assertSame('empty', $this->tool->listings($this->owner, ['listing_title' => '%'])['status']);
        $this->assertSame('empty', $this->tool->listings($this->owner, ['listing_title' => 'Phon'])['status']);
    }

    #[Test]
    public function each_history_uses_the_correct_listing_side_and_counterparty(): void
    {
        $phone = $this->listing($this->owner, 'Phone');
        $wanted = $this->listing($this->buyer, 'Wanted phone', 'wanted');
        $this->transaction($this->other, $phone, status: 'accepted');
        $this->transaction($this->buyer, $phone, ListingRequest::MATCHED_REQUEST, $wanted);
        $this->transaction($this->owner, $wanted, ListingRequest::MATCHED_OFFER, $phone, 'rejected');

        $this->assertSame([
            $this->row('Phone', 'sale', 'Omar', ListingRequest::MATCHED_REQUEST, 'pending'),
            $this->row('Phone', 'sale', 'Lena', ListingRequest::BROWSE, 'accepted'),
        ], $this->history($this->owner, 'incoming_requests', ['listing_title' => 'Phone', 'listing_type' => 'sale'])['results']);
        $this->assertSame([
            $this->row('Phone', 'sale', 'Nora', ListingRequest::MATCHED_REQUEST, 'pending'),
        ], $this->history($this->buyer, 'request_history', ['listing_title' => 'Phone', 'listing_type' => 'sale'])['results']);
        $this->assertSame([
            $this->row('Phone', 'sale', 'Nora', ListingRequest::BROWSE, 'accepted'),
        ], $this->history($this->other, 'request_history')['results']);
        $this->assertSame([
            $this->row('Phone', 'sale', 'Omar', ListingRequest::MATCHED_OFFER, 'rejected'),
        ], $this->history($this->owner, 'sent_offers', ['listing_title' => 'Phone', 'listing_type' => 'sale'])['results']);
        $this->assertSame([
            $this->row('Wanted phone', 'wanted', 'Nora', ListingRequest::MATCHED_OFFER, 'rejected'),
        ], $this->history($this->buyer, 'received_offers', ['listing_title' => 'Wanted phone', 'listing_type' => 'wanted'])['results']);

        $this->assertSame('empty', $this->history($this->owner, 'incoming_requests', ['listing_title' => 'Wanted phone'])['status']);
        $this->assertSame('empty', $this->history($this->buyer, 'request_history', ['listing_title' => 'Wanted phone'])['status']);
        $this->assertSame('empty', $this->history($this->owner, 'sent_offers', ['listing_title' => 'Wanted phone'])['status']);
        $this->assertSame('empty', $this->history($this->buyer, 'received_offers', ['listing_title' => 'Phone'])['status']);
        $this->assertSame('empty', $this->history($this->buyer, 'received_offers', ['listing_type' => 'sale'])['status']);
    }

    #[Test]
    public function unrelated_history_is_empty_even_for_a_viewer_with_matching_owned_titles(): void
    {
        $phone = $this->listing($this->owner, 'Phone', status: 'closed');
        $wanted = $this->listing($this->buyer, 'Wanted phone', 'wanted');
        $this->listing($this->other, 'Phone');
        $this->listing($this->other, 'Wanted phone', 'wanted');
        $this->transaction($this->buyer, $phone, ListingRequest::MATCHED_REQUEST, $wanted, 'completed');
        $this->transaction($this->owner, $wanted, ListingRequest::MATCHED_OFFER, $phone, 'rejected');

        foreach ([
            'incoming_requests' => 'Phone',
            'request_history' => 'Phone',
            'sent_offers' => 'Phone',
            'received_offers' => 'Wanted phone',
        ] as $scope => $title) {
            $expected = ['status' => 'empty', 'scope' => $scope, 'results' => [], 'returned_count' => 0, 'truncated' => false];
            $this->assertSame($expected, $this->history($this->other, $scope));
            $this->assertSame($expected, $this->history($this->other, $scope, ['listing_title' => $title]));
        }
        $this->assertSame([
            'status' => 'empty', 'scope' => 'my_listings', 'results' => [], 'returned_count' => 0, 'truncated' => false,
        ], $this->tool->listings($this->buyer, ['listing_title' => 'Phone']));
    }

    #[Test]
    public function duplicate_titles_require_a_distinguishing_listing_type_before_status_filters(): void
    {
        $first = $this->listing($this->owner, 'Phone', 'sale', 'reserved');
        $second = $this->listing($this->owner, 'PHONE', 'donation');
        $foreign = $this->listing($this->other, 'Phone');
        $wanted = $this->listing($this->buyer, 'Wanted phone', 'wanted');
        $this->listing($this->buyer, 'Wanted phone', 'wanted');
        $this->transaction($this->buyer, $first, status: 'cancelled');
        $this->transaction($this->buyer, $first, status: 'pending');
        $this->transaction($this->buyer, $second, status: 'rejected');
        $this->transaction($this->owner, $foreign, status: 'rejected');
        $this->transaction($this->owner, $wanted, ListingRequest::MATCHED_OFFER, $first, 'rejected');

        $this->assertSame('ambiguous_listing_title', $this->tool->listings($this->owner, [
            'listing_title' => 'Phone', 'status' => 'reserved',
        ])['error']);
        $this->assertSame('ambiguous_listing_title', $this->history($this->owner, 'incoming_requests', [
            'listing_title' => 'Phone', 'status' => 'waiting',
        ])['error']);
        $this->assertSame('ambiguous_listing_title', $this->history($this->buyer, 'request_history', [
            'listing_title' => 'Phone', 'status' => 'waiting',
        ])['error']);
        $this->assertSame('ambiguous_listing_title', $this->history($this->owner, 'sent_offers', ['listing_title' => 'Phone'])['error']);
        $this->assertSame('ambiguous_listing_title', $this->history($this->buyer, 'received_offers', [
            'listing_title' => 'Wanted phone', 'listing_type' => 'wanted',
        ])['error']);
        $this->assertSame(1, $this->tool->listings($this->owner, ['listing_title' => 'Phone', 'listing_type' => 'sale'])['returned_count']);
        $this->assertSame(1, $this->history($this->owner, 'sent_offers', ['listing_title' => 'Phone', 'listing_type' => 'sale'])['returned_count']);
        $this->assertSame(2, $this->history($this->buyer, 'request_history', ['listing_title' => 'Phone', 'listing_type' => 'sale'])['returned_count']);
    }

    #[Test]
    public function history_filters_preserve_raw_and_display_statuses(): void
    {
        $reserved = $this->listing($this->owner, 'Phone', status: 'reserved');
        $active = $this->listing($this->owner, 'Headphones');
        $wanted = $this->listing($this->buyer, 'Wanted phone', 'wanted');
        $this->transaction($this->buyer, $reserved);
        $this->transaction($this->other, $active);
        $this->transaction($this->buyer, $reserved, ListingRequest::MATCHED_REQUEST, $wanted);
        $this->transaction($this->other, $reserved, status: 'accepted');
        $this->transaction($this->buyer, $active, status: 'completed');

        $this->assertSame([
            $this->row('Phone', 'sale', 'Omar', ListingRequest::BROWSE, 'pending', 'waiting'),
        ], $this->history($this->owner, 'incoming_requests', ['status' => 'waiting'])['results']);
        $this->assertSame(['pending', 'pending', 'waiting'], array_column(
            $this->history($this->owner, 'incoming_requests', ['status' => 'pending'])['results'],
            'ui_status',
        ));
        $accepted = $this->history($this->owner, 'incoming_requests', ['status' => 'accepted'])['results'];
        $this->assertSame(['completed', 'accepted'], array_column($accepted, 'raw_status'));
        $this->assertSame(['completed', 'accepted'], array_column($accepted, 'ui_status'));
        $this->assertSame(1, $this->history($this->owner, 'incoming_requests', ['status' => 'completed'])['returned_count']);
        $this->assertSame('empty', $this->history($this->owner, 'received_offers', ['status' => 'waiting'])['status']);
    }

    #[Test]
    public function invalid_keys_and_values_are_rejected_without_database_queries(): void
    {
        DB::enableQueryLog();

        foreach (['listing_id', 'source_listing_id', 'target_listing_id', 'request_id', 'offer_id', 'transaction_id', 'user_id', 'limit', 'keyword', 0] as $key) {
            $this->assertSame('unexpected_arguments', $this->tool->listings($this->owner, [$key => 1])['error']);
            $this->assertSame('unexpected_arguments', $this->history($this->owner, 'incoming_requests', [$key => 1])['error']);
        }
        foreach ([
            ['listing_title' => 1],
            ['listing_title' => ['Phone']],
            ['listing_title' => str_repeat('x', 181)],
            ['listing_title' => " \t "],
            ['listing_title' => null],
            ['listing_type' => false],
            ['listing_type' => 'Sale'],
            ['status' => 'waiting'],
        ] as $arguments) {
            $this->assertSame('invalid_arguments', $this->tool->listings($this->owner, $arguments)['error']);
        }
        foreach ([
            [],
            ['scope' => ['sent_offers']],
            ['scope' => 'my_listings'],
            ['scope' => 'sent_offers', 'status' => 'reserved'],
            ['scope' => 'sent_offers', 'status' => ''],
            ['scope' => 'sent_offers', 'listing_type' => 'barter'],
        ] as $arguments) {
            $this->assertSame('invalid_arguments', $this->tool->transactions($this->owner, $arguments)['error']);
        }

        $this->assertSame([], DB::getQueryLog());
    }

    #[Test]
    public function personal_lookup_respects_account_role_and_legacy_browse_visibility(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $wanted = $this->listing($admin, 'Old wanted post', 'wanted');
        $phone = $this->listing($this->owner, 'Phone');
        $this->transaction($this->owner, $wanted);
        $this->transaction($this->owner, $wanted, ListingRequest::MATCHED_OFFER, $phone);
        $this->transaction($admin, $phone, ListingRequest::MATCHED_REQUEST, $wanted, 'rejected');

        $this->assertSame(1, $this->tool->listings($admin, [])['returned_count']);
        $this->assertSame([ListingRequest::BROWSE], array_column($this->history($admin, 'incoming_requests')['results'], 'intent'));
        $this->assertSame('empty', $this->history($admin, 'request_history')['status']);
        $this->assertSame('forbidden', $this->history($admin, 'received_offers')['error']);

        $admin->status = 'suspended';
        $this->assertSame('forbidden', $this->tool->listings($admin, [])['error']);
        $this->assertSame('forbidden', $this->history($admin, 'incoming_requests')['error']);
    }

    #[Test]
    public function both_lookups_report_the_cutoff_and_break_timestamp_ties_deterministically(): void
    {
        for ($number = 1; $number <= 20; $number++) {
            $post = $this->listing($this->owner, "Phone {$number}");
            $this->transaction($this->buyer, $post);
        }

        $this->assertFalse($this->tool->listings($this->owner, [])['truncated']);
        $this->assertFalse($this->history($this->owner, 'incoming_requests')['truncated']);

        $post = $this->listing($this->owner, 'Phone 21');
        $this->transaction($this->buyer, $post);

        foreach ([$this->tool->listings($this->owner, []), $this->history($this->owner, 'incoming_requests')] as $result) {
            $this->assertTrue($result['truncated']);
            $this->assertSame(20, $result['returned_count']);
            $this->assertSame('Phone 21', $result['results'][0]['listing_title']);
            $this->assertSame('Phone 2', $result['results'][19]['listing_title']);
        }
    }

    private function listing(User $owner, string $title, string $type = 'sale', string $status = 'active'): MarketplaceListing
    {
        return MarketplaceListing::create([
            'user_id' => $owner->id,
            'category_id' => $this->categoryId,
            'title' => $title,
            'description' => 'Private fixture description',
            'listing_type' => $type,
            'price' => $type === 'sale' ? 1000 : null,
            'status' => $status,
        ]);
    }

    private function transaction(
        User $requester,
        MarketplaceListing $target,
        string $intent = ListingRequest::BROWSE,
        ?MarketplaceListing $source = null,
        string $status = 'pending',
    ): void {
        $location = CampusLocation::firstOrCreate(['name' => 'Private meeting location']);

        ListingRequest::create([
            'requester_id' => $requester->id,
            'listing_id' => $target->id,
            'source_listing_id' => $source?->id,
            'intent' => $intent,
            'status' => $status,
            'message' => 'Private request message',
            'seller_phone' => '0987654321',
            'seller_message' => 'Private response message',
            'campus_location_id' => $location->id,
            'meeting_at' => now(),
            'terms_snapshot' => ['target' => ['title' => 'Previous title']],
        ]);
    }

    private function history(User $viewer, string $scope, array $filters = []): array
    {
        return $this->tool->transactions($viewer, ['scope' => $scope, ...$filters]);
    }

    private function row(string $title, string $type, string $name, string $intent, string $raw, ?string $ui = null): array
    {
        return [
            'listing_title' => $title,
            'listing_type' => $type,
            'counterparty_name' => $name,
            'intent' => $intent,
            'raw_status' => $raw,
            'ui_status' => $ui ?? $raw,
        ];
    }
}
