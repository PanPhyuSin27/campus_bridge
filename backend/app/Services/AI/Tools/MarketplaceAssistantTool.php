<?php

namespace App\Services\AI\Tools;

use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class MarketplaceAssistantTool
{
    /**
     * Get accurate marketplace statistics for the authenticated seller.
     *
     * Supported filters:
     * - search: listing title
     * - listingType: sale, donation, wanted
     * - status: pending, active, reserved, sold, closed
     * - date: today
     */
    public function getSellerOverview(
        User $seller,
        ?string $search = null,
        ?string $listingType = null,
        ?string $status = null,
        ?string $date = null
    ): array {
        $search = trim((string) $search);
        $listingType = strtolower(trim((string) $listingType));
        $status = strtolower(trim((string) $status));
        $date = strtolower(trim((string) $date));

        $allowedTypes = ['sale', 'donation', 'wanted'];
        $allowedStatuses = [
            'pending',
            'active',
            'reserved',
            'sold',
            'closed',
        ];

        if (!in_array($listingType, $allowedTypes, true)) {
            $listingType = '';
        }

        if (!in_array($status, $allowedStatuses, true)) {
            $status = '';
        }

        if ($date !== 'today') {
            $date = '';
        }

        // All listings belonging to the authenticated seller.
        $baseQuery = MarketplaceListing::query()
            ->where('user_id', $seller->id);

        // Overall statistics: no search or filters applied.
        $overallTotalListings = (clone $baseQuery)->count();

        $overallTypeCounts = $this->getGroupedCounts(
            clone $baseQuery,
            'listing_type'
        );

        $overallStatusCounts = $this->getGroupedCounts(
            clone $baseQuery,
            'status'
        );

        $overallRequestStatusCounts = $this->getRequestStatusCounts(
            $seller,
            clone $baseQuery
        );

        // Apply the requested filters.
        $filteredQuery = clone $baseQuery;

        if ($search !== '') {
            $filteredQuery->where(
                'title',
                'like',
                '%' . $search . '%'
            );
        }

        if ($listingType !== '') {
            $filteredQuery->where('listing_type', $listingType);
        }

        if ($status !== '') {
            $filteredQuery->where('status', $status);
        }

        if ($date === 'today') {
            $filteredQuery->whereDate('created_at', today());
        }

        // Exact count after applying all filters.
        $matchingListingsCount = (clone $filteredQuery)->count();

        // Listing type and status counts within filtered results.
        $filteredTypeCounts = $this->getGroupedCounts(
            clone $filteredQuery,
            'listing_type'
        );

        $filteredStatusCounts = $this->getGroupedCounts(
            clone $filteredQuery,
            'status'
        );

        // Request counts only for listings matching the filters.
        $filteredRequestStatusCounts = $this->getRequestStatusCounts(
            $seller,
            clone $filteredQuery
        );

        // Get matching listings with their individual request counts.
        $listings = (clone $filteredQuery)
            ->withCount([
                'listingRequests',

                'listingRequests as pending_requests_count' =>
                fn(Builder $query) => $query->where(
                    'status',
                    'pending'
                ),

                'listingRequests as accepted_requests_count' =>
                fn(Builder $query) => $query->where(
                    'status',
                    'accepted'
                ),

                'listingRequests as rejected_requests_count' =>
                fn(Builder $query) => $query->where(
                    'status',
                    'rejected'
                ),

                'listingRequests as cancelled_requests_count' =>
                fn(Builder $query) => $query->where(
                    'status',
                    'cancelled'
                ),
            ])
            ->orderByDesc('listing_requests_count')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get([
                'id',
                'title',
                'listing_type',
                'price',
                'status',
                'created_at',
            ]);

        $formattedListings = $listings
            ->map(fn(MarketplaceListing $listing): array => [
                'listing_id' => $listing->id,
                'title' => $listing->title,
                'listing_type' => $listing->listing_type,
                'price' => $listing->price,
                'listing_status' => $listing->status,

                'total_requests' => (int) $listing->listing_requests_count,
                'pending_requests' => (int) $listing->pending_requests_count,
                'accepted_requests' => (int) $listing->accepted_requests_count,
                'rejected_requests' => (int) $listing->rejected_requests_count,
                'cancelled_requests' => (int) $listing->cancelled_requests_count,

                'created_at' => $listing->created_at?->toDateTimeString(),
            ])
            ->values()
            ->all();

        return [
            'seller_id' => $seller->id,

            'overall_summary' => [
                'total_listings' => $overallTotalListings,
                'listing_type_counts' => $overallTypeCounts,
                'listing_status_counts' => $overallStatusCounts,
                'total_requests' => array_sum($overallRequestStatusCounts),
                'request_status_counts' => $overallRequestStatusCounts,
            ],

            'filters_applied' => [
                'search' => $search !== '' ? $search : null,
                'listing_type' => $listingType !== '' ? $listingType : null,
                'status' => $status !== '' ? $status : null,
                'date' => $date !== '' ? $date : null,
            ],

            'filtered_summary' => [
                'matching_listings_count' => $matchingListingsCount,
                'listing_type_counts' => $filteredTypeCounts,
                'listing_status_counts' => $filteredStatusCounts,
                'total_requests' => array_sum($filteredRequestStatusCounts),
                'request_status_counts' => $filteredRequestStatusCounts,
            ],

            'listings' => $formattedListings,

            'most_requested_listing' => $formattedListings[0] ?? null,

            'listings_returned' => count($formattedListings),
            'listings_truncated' => $matchingListingsCount > count($formattedListings),
        ];
    }

    /**
     * Count records grouped by a trusted database column.
     */
    private function getGroupedCounts(
        Builder $query,
        string $column
    ): array {
        return $query
            ->selectRaw("{$column}, COUNT(*) as total")
            ->groupBy($column)
            ->pluck('total', $column)
            ->map(fn($count) => (int) $count)
            ->all();
    }

    /**
     * Count requests belonging only to the seller's matching listings.
     */
    private function getRequestStatusCounts(
        User $seller,
        Builder $listingsQuery
    ): array {
        return ListingRequest::query()
            ->whereHas('listing', function (Builder $query) use (
                $seller,
                $listingsQuery
            ) {
                $query->where('user_id', $seller->id);

                // Apply the same listing filters to the request query.
                $query->whereIn(
                    'id',
                    (clone $listingsQuery)->select('id')
                );
            })
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn($count) => (int) $count)
            ->all();
    }
}
