<?php

namespace App\Repositories\Contracts\Marketplace;

use App\Models\ListingRequest;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface ListingRequestRepositoryInterface
{
    public function findByListingAndRequester(
        int $listingId,
        int $requesterId
    ): ?ListingRequest;

    public function create(array $data): ListingRequest;

    public function update(
        ListingRequest $listingRequest,
        array $data
    ): ListingRequest;

    public function getMyRequests(
        int $requesterId,
        ?string $status = null,
        ?string $search = null,
        bool $includeMatched = false,
        ?int $requestId = null,
        ?int $perPage = null
    ): Collection|LengthAwarePaginator;

    public function getListingRequests(
        int $listingId,
        ?string $status = null,
        ?string $search = null,
        bool $includeMatched = false,
        ?int $requestId = null,
        ?int $perPage = null
    ): Collection|LengthAwarePaginator;

    public function getIncomingRequests(
        int $ownerId,
        ?string $status,
        ?string $search,
        bool $includeMatched,
        ?int $requestId,
        int $perPage,
    ): LengthAwarePaginator;

    public function findById(int $id): ?ListingRequest;
}
