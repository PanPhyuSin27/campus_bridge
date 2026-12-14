<?php

namespace App\Repositories\Eloquent\Marketplace;

use App\Models\ListingRequest;
use App\Repositories\Contracts\Marketplace\ListingRequestRepositoryInterface;
use App\Services\Marketplace\MarketplaceHistoryStatusFilter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ListingRequestRepository implements ListingRequestRepositoryInterface
{
    public function findByListingAndRequester(
        int $listingId,
        int $requesterId
    ): ?ListingRequest {
        return ListingRequest::query()->browse()
            ->where('listing_id', $listingId)
            ->where('requester_id', $requesterId)
            ->first();
    }

    public function create(array $data): ListingRequest
    {
        return ListingRequest::create($data);
    }

    public function update(
        ListingRequest $listingRequest,
        array $data
    ): ListingRequest {
        $listingRequest->update($data);

        return $listingRequest->refresh();
    }

    public function getMyRequests(
        int $requesterId,
        ?string $status = null,
        ?string $search = null,
        bool $includeMatched = false,
        ?int $requestId = null,
        ?int $perPage = null
    ): Collection|LengthAwarePaginator {
        $query = $this->requestHistory($includeMatched, $requestId)
            ->where('requester_id', $requesterId)
            ->when($status, function ($query) use ($status) {
                if ($status === 'waiting') {
                    $query->where('intent', ListingRequest::BROWSE)
                        ->where('status', 'pending')
                        ->whereHas('listing', fn (Builder $listing) => $listing->where('status', 'reserved'));
                    return;
                }
                // "pending" includes Waiting for Item Availability (browse pending on reserved listing).
                $query->whereIn('status', $status === 'accepted' ? ['accepted', 'completed'] : [$status]);
            })
            ->when($search !== null && $search !== '', function ($query) use ($search, $includeMatched) {
                $query->where(function ($query) use ($search, $includeMatched) {
                    $query->where('id', $search)
                        ->orWhere('message', 'like', "%{$search}%")
                        ->orWhere('seller_message', 'like', "%{$search}%")
                        ->orWhere('status', 'like', "%{$search}%")
                        ->orWhereHas('listing', function ($listingQuery) use ($search) {
                            $listingQuery->where('title', 'like', "%{$search}%")
                                ->orWhere('listing_type', 'like', "%{$search}%");
                        });
                    if ($includeMatched) {
                        $query->orWhereHas('sourceListing', fn (Builder $listing) => $listing->where('title', 'like', "%{$search}%"));
                    }
                });
            })
            ->orderByRaw(
                "case when status = 'pending' and confirmation = 0 and intent = ? then 0 else 1 end asc",
                [ListingRequest::BROWSE]
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        return $perPage === null ? $query->get() : $query->paginate($perPage)->withQueryString();
    }

    public function getListingRequests(
        int $listingId,
        ?string $status = null,
        ?string $search = null,
        bool $includeMatched = false,
        ?int $requestId = null,
        ?int $perPage = null
    ): Collection|LengthAwarePaginator {
        $query = $this->requestHistory($includeMatched, $requestId)
            ->where('listing_id', $listingId);
        $this->applyIncomingFilters($query, $status, $search, $includeMatched);
        $query->latest();

        return $perPage === null ? $query->get() : $query->paginate($perPage)->withQueryString();
    }

    public function getIncomingRequests(
        int $ownerId,
        ?string $status,
        ?string $search,
        bool $includeMatched,
        ?int $requestId,
        int $perPage,
    ): LengthAwarePaginator {
        $query = $this->requestHistory($includeMatched, $requestId)
            ->whereHas('listing', fn (Builder $listing): Builder => $listing->where('user_id', $ownerId));

        if ($includeMatched) {
            $query->where(function (Builder $requests): void {
                $requests->where('intent', ListingRequest::BROWSE)
                    ->orWhereHas('listing', fn (Builder $listing): Builder => $listing->whereIn('listing_type', ['sale', 'donation']));
            });
        }

        $this->applyIncomingFilters($query, $status, $search, $includeMatched, searchTarget: true);

        return $query
            ->latest()
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findById(int $id): ?ListingRequest
    {
        return ListingRequest::query()
            ->with([
                'listing',
                'requester',
            ])
            ->find($id);
    }

    /** @param  Builder<ListingRequest>  $query */
    private function applyIncomingFilters(Builder $query, ?string $status, ?string $search, bool $includeMatched, bool $searchTarget = false): void
    {
        MarketplaceHistoryStatusFilter::apply($query, $status);
        if ($search === null || $search === '') {
            return;
        }

        $term = "%{$search}%";
        $query->where(function (Builder $matches) use ($search, $term, $includeMatched, $searchTarget): void {
            $matches->where('id', $search)
                ->orWhere('message', 'like', $term)
                ->orWhere('seller_message', 'like', $term)
                ->orWhere('status', 'like', $term)
                ->orWhereHas('requester', function (Builder $requester) use ($term): void {
                    $requester->where('name', 'like', $term)->orWhere('email', 'like', $term);
                });
            if ($includeMatched) {
                $matches->orWhereHas('sourceListing', fn (Builder $listing): Builder => $listing->where('title', 'like', $term));
            }
            if ($searchTarget) {
                $matches->orWhereHas('listing', function (Builder $listing) use ($term): void {
                    $listing->where('title', 'like', $term)->orWhere('listing_type', 'like', $term);
                });
            }
        });
    }

    /** @return Builder<ListingRequest> */
    private function requestHistory(bool $includeMatched, ?int $requestId): Builder
    {
        $query = ListingRequest::query()->with([
            'listing.user',
            'listing.category',
            'listing.images',
            'requester',
            'campusLocation',
        ]);

        if ($includeMatched) {
            $query->whereIn('intent', [ListingRequest::BROWSE, ListingRequest::MATCHED_REQUEST])
                ->with('sourceListing');
        } else {
            $query->browse();
        }

        if ($requestId !== null) {
            $query->whereKey($requestId);
        }

        return $query;
    }
}
