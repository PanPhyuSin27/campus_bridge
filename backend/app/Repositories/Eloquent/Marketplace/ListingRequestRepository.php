<?php

namespace App\Repositories\Eloquent\Marketplace;

use App\Models\ListingRequest;
use App\Repositories\Contracts\Marketplace\ListingRequestRepositoryInterface;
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
        ?int $requestId = null
    ): Collection {
        return $this->requestHistory($includeMatched, $requestId)
            ->where('requester_id', $requesterId)
            ->when($status, fn ($query) => $query->whereIn('status', $status === 'accepted' ? ['accepted', 'completed'] : [$status]))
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
            ->latest()
            ->get();
    }

    public function getListingRequests(
        int $listingId,
        ?string $status = null,
        ?string $search = null,
        bool $includeMatched = false,
        ?int $requestId = null
    ): Collection {
        return $this->requestHistory($includeMatched, $requestId)
            ->where('listing_id', $listingId)
            ->when($status, fn ($query) => $query->whereIn('status', $status === 'accepted' ? ['accepted', 'completed'] : [$status]))
            ->when($search !== null && $search !== '', function ($query) use ($search, $includeMatched) {
                $query->where(function ($query) use ($search, $includeMatched) {
                    $query->where('id', $search)
                        ->orWhere('message', 'like', "%{$search}%")
                        ->orWhere('seller_message', 'like', "%{$search}%")
                        ->orWhere('status', 'like', "%{$search}%")
                        ->orWhereHas('requester', function ($requesterQuery) use ($search) {
                            $requesterQuery
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        });
                    if ($includeMatched) {
                        $query->orWhereHas('sourceListing', fn (Builder $listing) => $listing->where('title', 'like', "%{$search}%"));
                    }
                });
            })
            ->latest()
            ->get();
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
