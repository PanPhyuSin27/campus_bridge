<?php

namespace Tests\Feature\AI;

use App\Models\CampusLocation;
use App\Models\ListingRequest;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\AI\Tools\MarketplacePersonalDataTool;
use App\Services\AI\Tools\MarketplaceOwnPostIncomingRequestsTool;
use App\Services\AI\Tools\MarketplaceOwnPostIncomingOffersTool;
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

    private MarketplaceOwnPostIncomingRequestsTool $incomingRequestsTool;

    private MarketplaceOwnPostIncomingOffersTool $incomingOffersTool;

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
        $this->incomingRequestsTool = app(MarketplaceOwnPostIncomingRequestsTool::class);
        $this->incomingOffersTool = app(MarketplaceOwnPostIncomingOffersTool::class);
    }

    #[Test]
    public function own_wanted_post_offer_lookup_returns_total_sender_names_and_lifecycle_statuses(): void
    {
        $wanted = $this->listing($this->owner, 'Blackwater', 'wanted');
        $this->transaction($this->buyer, $wanted, ListingRequest::MATCHED_OFFER, status: 'pending');
        $this->transaction($this->other, $wanted, ListingRequest::MATCHED_OFFER, status: 'accepted');
        $this->transaction($this->buyer, $wanted, ListingRequest::MATCHED_OFFER, status: 'rejected');
        $foreignWanted = $this->listing($this->other, 'Other wanted post', 'wanted');
        $this->transaction($this->owner, $foreignWanted, ListingRequest::MATCHED_OFFER, status: 'accepted');

        $result = $this->incomingOffersTool->lookup($this->owner, [
            'post_title' => 'Blackwater', 'listing_type' => 'wanted',
        ]);

        $this->assertSame('ok', $result['status']);
        $this->assertSame('Blackwater', $result['post_title']);
        $this->assertSame(3, $result['total_count']);
        $this->assertSame([
            ['post_title' => 'Blackwater', 'sender_name' => 'Omar', 'status' => 'rejected'],
            ['post_title' => 'Blackwater', 'sender_name' => 'Lena', 'status' => 'accepted'],
            ['post_title' => 'Blackwater', 'sender_name' => 'Omar', 'status' => 'pending'],
        ], $result['offers']);
        $this->assertSame(['post_title', 'sender_name', 'status'], array_keys($result['offers'][0]));
    }

    #[Test]
    public function own_wanted_posts_can_be_searched_for_accepted_incoming_offers_without_a_title(): void
    {
        $firstWanted = $this->listing($this->owner, 'Blackwater', 'wanted');
        $secondWanted = $this->listing($this->owner, 'Phone', 'wanted');
        $this->transaction($this->buyer, $firstWanted, ListingRequest::MATCHED_OFFER, status: 'accepted');
        $this->transaction($this->other, $secondWanted, ListingRequest::MATCHED_OFFER, status: 'accepted');
        $this->transaction($this->buyer, $secondWanted, ListingRequest::MATCHED_OFFER, status: 'pending');
        $this->transaction($this->other, $firstWanted, ListingRequest::MATCHED_OFFER, status: 'completed');

        $foreignWanted = $this->listing($this->other, 'Foreign wanted post', 'wanted');
        $this->transaction($this->owner, $foreignWanted, ListingRequest::MATCHED_OFFER, status: 'accepted');

        $result = $this->incomingOffersTool->lookup($this->owner, ['status' => 'accepted']);

        $this->assertSame('ok', $result['status']);
        $this->assertSame(2, $result['total_count']);
        $this->assertSame([
            ['post_title' => 'Phone', 'sender_name' => 'Lena', 'status' => 'accepted'],
            ['post_title' => 'Blackwater', 'sender_name' => 'Omar', 'status' => 'accepted'],
        ], $result['offers']);
        $this->assertArrayNotHasKey('post_title', $result);
    }

    #[Test]
    public function accepted_history_filter_includes_completed_offers_but_exact_offer_lookup_does_not(): void
    {
        $wanted = $this->listing($this->owner, 'Laptop', 'wanted');
        $this->transaction($this->buyer, $wanted, ListingRequest::MATCHED_OFFER, status: 'accepted');
        $this->transaction($this->other, $wanted, ListingRequest::MATCHED_OFFER, status: 'completed');

        $exactAccepted = $this->incomingOffersTool->lookup($this->owner, ['status' => 'accepted']);
        $acceptedHistory = $this->history($this->owner, 'received_offers', ['status' => 'accepted']);

        $this->assertSame(1, $exactAccepted['total_count']);
        $this->assertSame(['accepted'], array_column($exactAccepted['offers'], 'status'));
        $this->assertSame(['completed', 'accepted'], array_column($acceptedHistory['results'], 'raw_status'));
        $this->assertSame(2, $acceptedHistory['returned_count']);
    }

    #[Test]
    public function dedicated_incoming_request_and_offer_lookups_return_at_most_100_rows(): void
    {
        $sale = $this->listing($this->owner, 'Sale item');
        $needed = $this->listing($this->owner, 'Needed item', 'wanted');

        for ($number = 1; $number <= 101; $number++) {
            $sender = User::factory()->create([
                'name' => "Sender {$number}",
                'role' => 'student',
                'status' => 'active',
            ]);
            $this->transaction($sender, $sale, status: 'pending');
            $this->transaction($sender, $needed, ListingRequest::MATCHED_OFFER, status: 'pending');
        }

        $requests = $this->incomingRequestsTool->lookup($this->owner, ['post_title' => 'Sale item']);
        $offers = $this->incomingOffersTool->lookup($this->owner, ['post_title' => 'Needed item']);

        foreach ([$requests, $offers] as $result) {
            $this->assertSame(101, $result['total_count']);
            $this->assertSame(100, $result['returned_count']);
            $this->assertTrue($result['truncated']);
        }
    }

    #[Test]
    public function accepted_offer_filter_reports_no_accepted_offers_across_owned_posts(): void
    {
        $wanted = $this->listing($this->owner, 'Blackwater', 'wanted');
        $this->transaction($this->buyer, $wanted, ListingRequest::MATCHED_OFFER, status: 'pending');
        $this->transaction($this->other, $wanted, ListingRequest::MATCHED_OFFER, status: 'rejected');

        $result = $this->incomingOffersTool->lookup($this->owner, ['status' => 'accepted']);

        $this->assertSame('empty', $result['status']);
        $this->assertSame(0, $result['total_count']);
        $this->assertSame([], $result['offers']);
    }

    #[Test]
    public function own_wanted_post_offer_lookup_handles_ambiguity_and_listing_type_disambiguation(): void
    {
        $wanted = $this->listing($this->owner, 'Phone', 'wanted');
        $this->listing($this->owner, 'PHONE', 'sale');
        $this->listing($this->owner, 'Duplicate', 'wanted');
        $this->listing($this->owner, 'DUPLICATE', 'wanted');

        $this->assertSame('ambiguous_post_title', $this->incomingOffersTool
            ->lookup($this->owner, ['post_title' => 'Duplicate'])['error']);
        $this->assertSame('ambiguous_post_title', $this->incomingOffersTool
            ->lookup($this->owner, ['post_title' => 'Phone'])['error']);
        $this->assertSame('incoming_offers_require_wanted_post', $this->incomingOffersTool
            ->lookup($this->owner, ['post_title' => 'Phone', 'listing_type' => 'sale'])['error']);

        $this->assertSame('Phone', $this->incomingOffersTool->lookup($this->owner, [
            'post_title' => 'Phone', 'listing_type' => 'wanted',
        ])['post_title']);
        $this->assertGreaterThan(0, $wanted->id);
    }

    #[Test]
    public function incoming_offer_lookup_explains_owned_sale_and_donation_titles(): void
    {
        $this->listing($this->owner, 'Selling headphones', 'sale');
        $this->listing($this->owner, 'Donating a desk', 'donation');

        foreach (['Selling headphones', 'Donating a desk'] as $title) {
            $result = $this->incomingOffersTool->lookup($this->owner, ['post_title' => $title]);

            $this->assertSame('error', $result['status']);
            $this->assertSame('incoming_offers_require_wanted_post', $result['error']);
            $this->assertStringContainsString('Sale and Donation posts send offers', $result['message']);
            $this->assertStringContainsString('Incoming offers are received on Needed posts', $result['message']);
            $this->assertArrayNotHasKey('offers', $result);
        }
    }

    #[Test]
    public function own_wanted_post_offer_lookup_hides_other_owners_offers_and_handles_empty_results(): void
    {
        $foreignWanted = $this->listing($this->other, 'Private Wanted Post', 'wanted');
        $this->transaction($this->buyer, $foreignWanted, ListingRequest::MATCHED_OFFER, status: 'pending');
        $foreignTitle = $this->incomingOffersTool->lookup($this->owner, [
            'post_title' => 'Private Wanted Post',
        ]);
        $notFound = $this->incomingOffersTool->lookup($this->owner, [
            'post_title' => 'No such owned post',
        ]);
        $this->assertSame('empty', $foreignTitle['status']);
        $this->assertSame(0, $foreignTitle['total_count']);
        $this->assertSame('empty', $notFound['status']);
        $this->assertSame(0, $notFound['total_count']);

        $ownedWanted = $this->listing($this->owner, 'Empty Wanted Post', 'wanted');
        $empty = $this->incomingOffersTool->lookup($this->owner, ['post_title' => $ownedWanted->title]);
        $this->assertSame('empty', $empty['status']);
        $this->assertSame(0, $empty['total_count']);
        $this->assertSame([], $empty['offers']);
    }

    #[Test]
    public function own_wanted_post_offer_lookup_rejects_unauthorized_accounts_and_identifier_arguments(): void
    {
        $this->listing($this->owner, 'Wanted Phone', 'wanted');
        foreach (['listing_id', 'user_id', 'transaction_id', 'source_listing_id'] as $key) {
            $result = $this->incomingOffersTool->lookup($this->owner, [
                'post_title' => 'Wanted Phone', $key => 1,
            ]);
            $this->assertSame('unexpected_arguments', $result['error']);
        }

        $this->owner->status = 'suspended';
        $this->assertSame('forbidden', $this->incomingOffersTool
            ->lookup($this->owner, ['post_title' => 'Wanted Phone'])['error']);
        $this->owner->status = 'active';

        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->assertSame('forbidden', $this->incomingOffersTool
            ->lookup($admin, ['post_title' => 'Wanted Phone'])['error']);
    }

    #[Test]
    public function own_post_incoming_request_lookup_returns_total_names_and_statuses_only(): void
    {
        $post = $this->listing($this->owner, 'Phone', 'sale', 'active');
        $this->transaction($this->buyer, $post, status: 'pending');
        $this->transaction($this->other, $post, status: 'accepted');
        $foreignPost = $this->listing($this->other, 'Phone');
        $this->transaction($this->owner, $foreignPost, status: 'rejected');

        $result = $this->incomingRequestsTool->lookup($this->owner, ['post_title' => ' phone ']);

        $this->assertSame('ok', $result['status']);
        $this->assertSame('Phone', $result['post_title']);
        $this->assertSame(2, $result['total_count']);
        $this->assertSame(2, $result['returned_count']);
        $this->assertFalse($result['truncated']);
        $this->assertSame([
            ['requester_name' => 'Lena', 'status' => 'accepted'],
            ['requester_name' => 'Omar', 'status' => 'pending'],
        ], $result['requests']);
        $this->assertSame(
            ['status', 'post_title', 'total_count', 'requests', 'returned_count', 'truncated'],
            array_keys($result),
        );
        $this->assertSame(['requester_name', 'status'], array_keys($result['requests'][0]));
    }

    #[Test]
    public function own_post_request_lookup_requires_clarification_for_duplicate_titles(): void
    {
        $this->listing($this->owner, 'Phone', 'sale');
        $this->listing($this->owner, 'PHONE', 'donation');

        $this->assertSame('ambiguous_post_title', $this->incomingRequestsTool
            ->lookup($this->owner, ['post_title' => 'Phone'])['error']);
        $this->assertSame('Phone', $this->incomingRequestsTool
            ->lookup($this->owner, ['post_title' => 'Phone', 'listing_type' => 'sale'])['post_title']);
    }

    #[Test]
    public function own_post_request_lookup_does_not_reveal_foreign_posts_and_reports_empty_posts(): void
    {
        $foreign = $this->listing($this->other, 'Private phone post');
        $this->transaction($this->buyer, $foreign, status: 'accepted');

        $foreignResult = $this->incomingRequestsTool->lookup($this->owner, ['post_title' => 'Private phone post']);
        $this->assertSame('empty', $foreignResult['status']);
        $this->assertSame(0, $foreignResult['total_count']);
        $this->assertSame([], $foreignResult['requests']);

        $own = $this->listing($this->owner, 'My empty post');
        $emptyResult = $this->incomingRequestsTool->lookup($this->owner, ['post_title' => $own->title]);
        $this->assertSame('empty', $emptyResult['status']);
        $this->assertSame(0, $emptyResult['total_count']);
        $this->assertSame([], $emptyResult['requests']);
    }

    #[Test]
    public function own_post_request_lookup_rejects_inactive_users_and_all_id_arguments(): void
    {
        $this->listing($this->owner, 'Phone');
        $this->owner->status = 'suspended';
        $this->assertSame('forbidden', $this->incomingRequestsTool
            ->lookup($this->owner, ['post_title' => 'Phone'])['error']);

        $this->owner->status = 'active';
        foreach (['listing_id', 'user_id', 'transaction_id', 'source_listing_id'] as $key) {
            $result = $this->incomingRequestsTool->lookup($this->owner, [
                'post_title' => 'Phone', $key => 1,
            ]);
            $this->assertSame('unexpected_arguments', $result['error']);
        }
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
