<?php

namespace App\Services\Marketplace;

use App\Exceptions\ApiException;
use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Repositories\Contracts\Marketplace\ListingRequestRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class ListingRequestService
{
    public function __construct(
        private readonly ListingRequestRepositoryInterface $repository,
        private readonly MarketplaceTransactionService $transactions,
    ) {}

    public function createRequest(User $requester, MarketplaceListing $listing, array $data): ListingRequest
    {
        try {
            return $this->transactions->createBrowse($requester, (int) $listing->id, $data['message'] ?? null);
        } catch (ApiException $error) {
            if (in_array($error->errorCode, ['listing_unavailable', 'listing_reserved', 'participant_unavailable'], true)) {
                throw ValidationException::withMessages(['listing' => $error->getMessage()]);
            }

            throw $error;
        }
    }

    public function getMyRequests(User $requester, ?string $status = null, ?string $search = null): Collection
    {
        return $this->repository->getMyRequests($requester->id, $status, $search);
    }

    public function getListingRequests(User $owner, MarketplaceListing $listing, ?string $status = null, ?string $search = null): Collection
    {
        if ((int) $listing->user_id !== (int) $owner->id) {
            throw ValidationException::withMessages(['listing' => 'You are not allowed to view these requests.']);
        }

        return $this->repository->getListingRequests($listing->id, $status, $search);
    }

    public function act(User $user, ListingRequest $request, string $action, array $data): ListingRequest
    {
        abort_if($request->isMatched(), 404);

        return $this->transactions->act($user, $request, $action, $data);
    }

    public function actOnListing(User $owner, MarketplaceListing $listing, string $action, array $data): ListingRequest
    {
        abort_unless((int) $listing->user_id === (int) $owner->id, 403);
        $request = ListingRequest::query()->browse()->where('listing_id', $listing->id)->findOrFail($data['listing_request_id']);

        return $this->act($owner, $request, $action, $data);
    }
}
