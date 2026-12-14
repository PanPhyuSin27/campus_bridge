<?php

namespace App\Services\Marketplace;

use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only, aggregate-only Marketplace statistics for the authenticated user.
 *
 * Every query is scoped to the given User. No record identifiers are accepted
 * or returned. No row-level data (titles, names, phones, schedules, messages)
 * is exposed; only integer counts and fixed enum keys.
 *
 * Group semantics (mirrors the existing Marketplace UI/API):
 * - request_history:   outgoing Browse and matched_request rows (requester = user)
 * - incoming_requests: Browse and matched_request rows received by the user
 *                      (listing owner = user)
 * - sent_offers:       outgoing matched_offer rows (requester = user, i.e. provider)
 * - received_offers:   incoming matched_offer rows (target listing owner = user,
 *                      i.e. the Wanted owner who receives the offer)
 *
 * A matched_request is initiated by the Wanted owner and received by the
 * Sale/Donation owner. A matched_offer is initiated by the Sale/Donation owner
 * and received by the Wanted owner. Sent offers are never counted as requests.
 */
final class MarketplaceSummaryService
{
    public const SCOPES = [
        'my_listings',
        'request_history',
        'incoming_requests',
        'sent_offers',
        'received_offers',
    ];

    public function supports(string $scope): bool
    {
        return in_array($scope, self::SCOPES, true);
    }

    /**
     * Build the aggregate summary for the requested scope.
     *
     * @return array<string, mixed>
     */
    public function summary(User $user, string $scope): array
    {
        return match ($scope) {
            'my_listings' => $this->myListings($user),
            'request_history' => $this->requestHistory($user),
            'incoming_requests' => $this->incomingRequests($user),
            'sent_offers' => $this->sentOffers($user),
            'received_offers' => $this->receivedOffers($user),
            default => throw new \InvalidArgumentException('Unsupported marketplace summary scope.'),
        };
    }

    /**
     * Owned listing counts grouped by listing type and listing status.
     *
     * @return array<string, mixed>
     */
    private function myListings(User $user): array
    {
        $rows = MarketplaceListing::query()
            ->where('user_id', $user->id)
            ->selectRaw('listing_type, status, COUNT(*) as total')
            ->groupBy('listing_type', 'status')
            ->get();

        $byType = [];
        foreach (['sale', 'donation', 'wanted'] as $type) {
            $byType[$type] = ['total' => 0, 'status_counts' => []];
        }

        $statusCounts = [];

        foreach ($rows as $row) {
            $type = (string) $row->listing_type;
            $status = (string) $row->status;
            $total = (int) $row->total;

            $byType[$type]['total'] += $total;
            $byType[$type]['status_counts'][$status] = $total;
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + $total;
        }

        return [
            'scope' => 'my_listings',
            'total_listings' => array_sum(array_column($byType, 'total')),
            'by_listing_type' => $byType,
            'listing_status_counts' => $statusCounts,
        ];
    }

    /** @return array<string, mixed> */
    private function requestHistory(User $user): array
    {
        $base = ListingRequest::query()
            ->where('requester_id', $user->id)
            ->whereIn('intent', [ListingRequest::BROWSE, ListingRequest::MATCHED_REQUEST]);

        return [
            'scope' => 'request_history',
            ...$this->transactionCounts($user, $base),
        ];
    }

    /** @return array<string, mixed> */
    private function incomingRequests(User $user): array
    {
        $base = ListingRequest::query()
            ->whereIn('intent', [ListingRequest::BROWSE, ListingRequest::MATCHED_REQUEST])
            ->whereHas('listing', fn (Builder $listing): Builder => $listing->where('user_id', $user->id));

        return [
            'scope' => 'incoming_requests',
            ...$this->transactionCounts($user, $base),
        ];
    }

    /** @return array<string, mixed> */
    private function sentOffers(User $user): array
    {
        $base = ListingRequest::query()
            ->where('requester_id', $user->id)
            ->where('intent', ListingRequest::MATCHED_OFFER);

        return [
            'scope' => 'sent_offers',
            ...$this->transactionCounts($user, $base),
        ];
    }

    /** @return array<string, mixed> */
    private function receivedOffers(User $user): array
    {
        // matched_offer: source = Sale/Donation (owned by the sender), target = Wanted.
        // listing_id always represents the target, so the recipient (the Wanted
        // owner) is the owner of the target listing. Requester_id belongs to the
        // source owner, i.e. the sender.
        $base = ListingRequest::query()
            ->where('intent', ListingRequest::MATCHED_OFFER)
            ->whereHas('listing', fn (Builder $listing): Builder => $listing->where('user_id', $user->id));

        return [
            'scope' => 'received_offers',
            ...$this->transactionCounts($user, $base),
        ];
    }

    /**
     * Compute raw status counts, intent breakdown, and derived UI filter counts.
     *
     * @param  Builder<ListingRequest>  $base
     * @return array<string, mixed>
     */
    private function transactionCounts(User $user, Builder $base): array
    {
        $rawCounts = (clone $base)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total): int => (int) $total)
            ->all();

        $intentCounts = (clone $base)
            ->selectRaw('intent, COUNT(*) as total')
            ->groupBy('intent')
            ->pluck('total', 'intent')
            ->map(fn ($total): int => (int) $total)
            ->all();

        $waitingCount = (clone $base)
            ->where('intent', ListingRequest::BROWSE)
            ->where('status', 'pending')
            ->whereHas('listing', fn (Builder $listing): Builder => $listing->where('status', 'reserved'))
            ->count();

        return [
            'intent_counts' => [
                ListingRequest::BROWSE => (int) ($intentCounts[ListingRequest::BROWSE] ?? 0),
                ListingRequest::MATCHED_REQUEST => (int) ($intentCounts[ListingRequest::MATCHED_REQUEST] ?? 0),
                ListingRequest::MATCHED_OFFER => (int) ($intentCounts[ListingRequest::MATCHED_OFFER] ?? 0),
            ],
            ...MarketplaceHistoryStatusFilter::summarize($rawCounts, (int) $waitingCount),
        ];
    }
}
