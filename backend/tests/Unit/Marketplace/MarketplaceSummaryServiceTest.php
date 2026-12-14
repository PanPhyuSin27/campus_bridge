<?php

namespace Tests\Unit\Marketplace;

use App\Models\ListingRequest;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\Marketplace\MarketplaceSummaryService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MarketplaceTransactionSchema;
use Tests\TestCase;

final class MarketplaceSummaryServiceTest extends TestCase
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
    public function owned_listings_are_grouped_by_type_and_status(): void
    {
        $this->listing($this->viewer, 'sale', 'pending');
        $this->listing($this->viewer, 'sale', 'active');
        $this->listing($this->viewer, 'sale', 'sold');
        $this->listing($this->viewer, 'donation', 'closed');
        $this->listing($this->viewer, 'wanted', 'active');
        // Foreign listing must not be counted.
        $this->listing($this->other, 'sale', 'active');

        $result = $this->service()->summary($this->viewer, 'my_listings');

        $this->assertSame('my_listings', $result['scope']);
        $this->assertSame(5, $result['total_listings']);
        $this->assertSame(3, $result['by_listing_type']['sale']['total']);
        $this->assertEqualsCanonicalizing(
            ['pending' => 1, 'active' => 1, 'sold' => 1],
            $result['by_listing_type']['sale']['status_counts']
        );
        $this->assertSame(1, $result['by_listing_type']['donation']['total']);
        $this->assertSame(1, $result['by_listing_type']['wanted']['total']);
        $this->assertEqualsCanonicalizing(
            ['pending' => 1, 'active' => 2, 'sold' => 1, 'closed' => 1],
            $result['listing_status_counts']
        );
    }

    #[Test]
    public function request_history_counts_outgoing_browse_and_matched_requests_only(): void
    {
        $foreignSupply = $this->listing($this->other, 'sale', 'active');
        $foreignWanted = $this->listing($this->other, 'wanted', 'active');

        $this->browseRequest($this->viewer, $foreignSupply, 'pending');
        $this->browseRequest($this->viewer, $this->listing($this->other, 'sale', 'active'), 'rejected');
        // matched_request: source = Wanted, target = Sale/Donation.
        $this->matchedRow($this->viewer, ListingRequest::MATCHED_REQUEST, $this->listing($this->viewer, 'wanted'), $foreignSupply, 'pending');
        // Sent offer must NOT be counted as an outgoing request.
        $this->matchedRow($this->viewer, ListingRequest::MATCHED_OFFER, $this->listing($this->viewer, 'sale'), $foreignWanted, 'pending');
        // Incoming matched_request must not appear in outgoing history.
        $this->matchedRow($this->other, ListingRequest::MATCHED_REQUEST, $foreignWanted, $this->listing($this->viewer, 'sale', 'active'), 'pending');

        $result = $this->service()->summary($this->viewer, 'request_history');

        $this->assertSame('request_history', $result['scope']);
        $this->assertSame(3, $result['total']);
        $this->assertSame(2, $result['intent_counts']['browse_request']);
        $this->assertSame(1, $result['intent_counts']['matched_request']);
        $this->assertSame(0, $result['intent_counts']['matched_offer']);
    }

    #[Test]
    public function incoming_requests_count_browse_and_matched_requests_received_on_own_listings(): void
    {
        $ownSupply = $this->listing($this->viewer, 'sale', 'active');
        $ownSupplyAccepted = $this->listing($this->viewer, 'sale', 'active');
        $ownWantedReceived = $this->listing($this->viewer, 'wanted', 'active');
        $ownWantedForOffer = $this->listing($this->viewer, 'wanted', 'active');
        $otherSupply = $this->listing($this->other, 'sale', 'active');
        $otherWanted = $this->listing($this->other, 'wanted', 'active');
        $otherSupplyForOffer = $this->listing($this->other, 'sale', 'active');

        // Browse requests received on the viewer's own listings.
        $this->browseRequest($this->other, $ownSupply, 'pending');
        $this->browseRequest($this->other, $ownSupplyAccepted, 'accepted');
        // matched_request: source = Wanted (sender is the viewer here, -> outgoing),
        // so for incoming we want the viewer on the target (Sale/Donation) side.
        $this->matchedRow($this->viewer, ListingRequest::MATCHED_REQUEST, $ownWantedReceived, $otherSupply, 'pending');
        $this->matchedRow($this->other, ListingRequest::MATCHED_REQUEST, $otherWanted, $ownSupply, 'pending');
        // Received offer on own wanted listing must not be counted as a request.
        $this->matchedRow($this->other, ListingRequest::MATCHED_OFFER, $otherSupplyForOffer, $ownWantedForOffer, 'pending');

        $result = $this->service()->summary($this->viewer, 'incoming_requests');

        // 2 browse + 1 incoming matched_request. The viewer-initiated
        // matched_request (source = own wanted) is outgoing, so excluded.
        $this->assertSame(3, $result['total']);
        $this->assertSame(2, $result['intent_counts']['browse_request']);
        $this->assertSame(1, $result['intent_counts']['matched_request']);
        $this->assertSame(0, $result['intent_counts']['matched_offer']);
    }

    #[Test]
    public function sent_offers_count_outgoing_matched_offers_only(): void
    {
        $ownSupplyA = $this->listing($this->viewer, 'sale', 'active');
        $ownSupplyB = $this->listing($this->viewer, 'donation', 'active');
        $foreignWantedA = $this->listing($this->other, 'wanted', 'active');
        $foreignWantedB = $this->listing($this->other, 'wanted', 'active');

        // matched_offer: source = Sale/Donation (sender), target = Wanted.
        $this->matchedRow($this->viewer, ListingRequest::MATCHED_OFFER, $ownSupplyA, $foreignWantedA, 'pending');
        $this->matchedRow($this->viewer, ListingRequest::MATCHED_OFFER, $ownSupplyB, $foreignWantedB, 'rejected');
        // An incoming matched_request to the viewer's listing is NOT a sent offer.
        $this->matchedRow($this->other, ListingRequest::MATCHED_REQUEST, $foreignWantedA, $this->listing($this->viewer, 'sale', 'active'), 'pending');

        $result = $this->service()->summary($this->viewer, 'sent_offers');

        $this->assertSame(2, $result['total']);
        $this->assertSame(0, $result['intent_counts']['browse_request']);
        $this->assertSame(0, $result['intent_counts']['matched_request']);
        $this->assertSame(2, $result['intent_counts']['matched_offer']);
    }

    #[Test]
    public function received_offers_count_incoming_matched_offers_on_own_wanted_targets(): void
    {
        $ownWanted = $this->listing($this->viewer, 'wanted', 'active');
        $ownWantedB = $this->listing($this->viewer, 'wanted', 'active');
        $otherSupplyA = $this->listing($this->other, 'sale', 'active');
        $otherSupplyB = $this->listing($this->other, 'donation', 'active');

        // matched_offer: source = Sale/Donation sent by the other user,
        // target = the viewer's Wanted listing (recipient).
        $this->matchedRow($this->other, ListingRequest::MATCHED_OFFER, $otherSupplyA, $ownWanted, 'pending');
        $this->matchedRow($this->other, ListingRequest::MATCHED_OFFER, $otherSupplyB, $ownWantedB, 'accepted');
        // Offer sent by the viewer must not appear in received offers.
        $this->matchedRow($this->viewer, ListingRequest::MATCHED_OFFER, $this->listing($this->viewer, 'sale', 'active'), $this->listing($this->other, 'wanted', 'active'), 'pending');

        $result = $this->service()->summary($this->viewer, 'received_offers');

        $this->assertSame(2, $result['total']);
        $this->assertSame(2, $result['intent_counts']['matched_offer']);
        $this->assertSame(['pending' => 1, 'accepted' => 1, 'rejected' => 0, 'cancelled' => 0, 'completed' => 0], $result['raw_status_counts']);
    }

    #[Test]
    public function one_sent_offer_is_one_received_offer_for_the_recipient_only(): void
    {
        // Sender owns the Sale/Donation source; recipient owns the Wanted target.
        $sender = $this->viewer;
        $recipient = $this->other;

        $supply = $this->listing($sender, 'sale', 'active');
        $wanted = $this->listing($recipient, 'wanted', 'active');

        // Exactly one matched_offer row, created by the sender.
        $this->matchedRow($sender, ListingRequest::MATCHED_OFFER, $supply, $wanted, 'pending');

        $senderSent = $this->service()->summary($sender, 'sent_offers');
        $senderReceived = $this->service()->summary($sender, 'received_offers');
        $recipientSent = $this->service()->summary($recipient, 'sent_offers');
        $recipientReceived = $this->service()->summary($recipient, 'received_offers');

        $this->assertSame(1, $senderSent['total'], 'Sender must see one sent offer.');
        $this->assertSame(0, $senderReceived['total'], 'Sender does not receive their own offer.');
        $this->assertSame(0, $recipientSent['total'], 'Recipient did not send the offer.');
        $this->assertSame(1, $recipientReceived['total'], 'Recipient must see one received offer.');

        // The single row must not be double-counted across the sender and recipient.
        $this->assertSame(1, $senderSent['total'] + $recipientSent['total']);
        $this->assertSame(1, $senderReceived['total'] + $recipientReceived['total']);
    }

    #[Test]
    public function empty_scopes_return_zero_counts(): void
    {
        foreach (MarketplaceSummaryService::SCOPES as $scope) {
            $result = $this->service()->summary($this->viewer, $scope);

            $this->assertSame($scope, $result['scope']);
            $this->assertSame(0, $result['total'] ?? 0, "Scope {$scope} should be empty.");
        }
    }

    #[Test]
    public function pending_and_derived_waiting_semantics_match_the_ui(): void
    {
        $supply = $this->listing($this->other, 'sale', 'reserved');
        $plainSupply = $this->listing($this->other, 'sale', 'active');

        // Pending browse request on a reserved listing = waiting (still pending in raw status).
        $this->browseRequest($this->viewer, $supply, 'pending');
        // Pending browse request on an available listing = pending only.
        $this->browseRequest($this->viewer, $plainSupply, 'pending');

        $result = $this->service()->summary($this->viewer, 'request_history');

        $this->assertSame(2, $result['raw_status_counts']['pending']);
        $this->assertSame(1, $result['ui_filter_counts']['waiting']);
        // The pending filter includes waiting rows, so it stays at 2.
        $this->assertSame(2, $result['ui_filter_counts']['pending']);
    }

    #[Test]
    public function accepted_filter_includes_completed_but_raw_counts_stay_separate(): void
    {
        // One Browse request reaching the underlying "accepted" status.
        $this->browseRequest($this->viewer, $this->listing($this->other, 'sale', 'active'), 'accepted');

        // One matched_request (wanted owner initiated) reaching "completed".
        $this->matchedRow(
            $this->viewer,
            ListingRequest::MATCHED_REQUEST,
            $this->listing($this->viewer, 'wanted'),
            $this->listing($this->other, 'sale', 'active'),
            'completed'
        );

        $result = $this->service()->summary($this->viewer, 'request_history');

        $this->assertSame(1, $result['raw_status_counts']['accepted']);
        $this->assertSame(1, $result['raw_status_counts']['completed']);
        $this->assertSame(2, $result['ui_filter_counts']['accepted']);
        $this->assertSame(1, $result['ui_filter_counts']['completed']);
        $this->assertSame(2, $result['total']);
    }

    #[Test]
    public function rejected_and_cancelled_counts_are_reported_per_raw_status(): void
    {
        $this->browseRequest($this->viewer, $this->listing($this->other, 'sale', 'active'), 'rejected');
        $this->browseRequest($this->viewer, $this->listing($this->other, 'sale', 'active'), 'cancelled');

        // A second outgoing rejects row via a matched_request
        // (source = viewer's Wanted, target = other's Sale).
        $this->matchedRow($this->viewer, ListingRequest::MATCHED_REQUEST, $this->listing($this->viewer, 'wanted'), $this->listing($this->other, 'sale', 'active'), 'rejected');

        $result = $this->service()->summary($this->viewer, 'request_history');

        $this->assertSame(2, $result['raw_status_counts']['rejected']);
        $this->assertSame(1, $result['raw_status_counts']['cancelled']);
        $this->assertSame(2, $result['ui_filter_counts']['rejected']);
        $this->assertSame(1, $result['ui_filter_counts']['cancelled']);
    }

    #[Test]
    public function summaries_never_expose_record_identifiers(): void
    {
        $this->listing($this->viewer, 'sale', 'active');

        foreach (MarketplaceSummaryService::SCOPES as $scope) {
            $payload = $this->service()->summary($this->viewer, $scope);
            $encoded = json_encode($payload);

            foreach (['"id"', 'listing_id', 'source_listing_id', 'request_id', 'offer_id', 'transaction_id', 'user_id'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $encoded, "Scope {$scope} leaked {$forbidden}.");
            }
        }
    }

    #[Test]
    public function unsupported_scope_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->service()->summary($this->viewer, 'transactions_by_id');
    }

    private function service(): MarketplaceSummaryService
    {
        return $this->app->make(MarketplaceSummaryService::class);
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
            'title' => ucfirst($type).' listing for '.$owner->id,
            'description' => null,
            'listing_type' => $type,
            'price' => $type === 'sale' ? 15000 : null,
            'condition' => $type === 'wanted' ? null : 'good',
            'status' => $status,
        ]);
    }

    private function browseRequest(User $requester, MarketplaceListing $listing, string $status): ListingRequest
    {
        return ListingRequest::create([
            'listing_id' => $listing->id,
            'requester_id' => $requester->id,
            'message' => 'Please reserve this item.',
            'status' => $status,
            'confirmation' => true,
            'intent' => ListingRequest::BROWSE,
        ]);
    }

    /**
     * Create a matched transaction row with the real source/target layout:
     * listing_id always represents the target, source_listing_id the source.
     *
     * matched_request: source = Wanted, target = Sale/Donation
     * matched_offer:   source = Sale/Donation, target = Wanted
     *
     * The requester (actor) must own the source listing.
     */
    private function matchedRow(
        User $requester,
        string $intent,
        MarketplaceListing $source,
        MarketplaceListing $target,
        string $status
    ): ListingRequest {
        $this->assertSame(
            $requester->id,
            $source->user_id,
            'The requester must own the source listing.'
        );

        if ($intent === ListingRequest::MATCHED_REQUEST) {
            $this->assertSame('wanted', $source->listing_type);
            $this->assertContains($target->listing_type, ['sale', 'donation']);
        } else {
            $this->assertContains($source->listing_type, ['sale', 'donation']);
            $this->assertSame('wanted', $target->listing_type);
        }

        return ListingRequest::create([
            'listing_id' => $target->id,
            'source_listing_id' => $source->id,
            'requester_id' => $requester->id,
            'message' => null,
            'status' => $status,
            'confirmation' => $intent === ListingRequest::MATCHED_REQUEST,
            'intent' => $intent,
        ]);
    }
}
