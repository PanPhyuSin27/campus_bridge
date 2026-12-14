<?php

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Marketplace\AcceptListingRequestRequest;
use App\Http\Requests\Marketplace\IndexListingRequestsRequest;
use App\Http\Requests\Marketplace\StoreListingRequestRequest;
use App\Http\Requests\Marketplace\UpdateListingRequestStatusRequest;
use App\Http\Resources\Marketplace\ListingRequestResource;
use App\Http\Resources\Marketplace\MarketplaceRequestHistoryResource;
use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Services\Marketplace\ListingRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListingRequestController extends Controller
{
    public function __construct(
        protected ListingRequestService $listingRequestService
    ) {}

    /**
     * Buyer sends a request.
     */
    public function store(
        StoreListingRequestRequest $request,
        MarketplaceListing $listing
    ): ListingRequestResource {
        $listingRequest = $this->listingRequestService->createRequest(
            $request->user(),
            $listing,
            $request->validated()
        );

        return new ListingRequestResource($listingRequest);
    }

    public function accept(
        AcceptListingRequestRequest $request,
        ListingRequest $listingRequest
    ): ListingRequestResource {
        $acceptedRequest = $this->listingRequestService->acceptRequest(
            $request->user(),
            $listingRequest,
            $request->validated()
        );

        return new ListingRequestResource($acceptedRequest);
    }

    public function releaseSchedule(
        Request $request,
        MarketplaceListing $listing
    ): JsonResponse {
        $data = $this->validateReservationAction($request);
        $releasedRequest = $this->listingRequestService->releaseSchedule(
            $request->user(),
            $listing,
            (int) $data['listing_request_id'],
            (int) $data['expected_state_version']
        );

        return response()->json([
            'message' => 'Schedule released successfully. The listing is available for new requests.',
            'data' => new ListingRequestResource($releasedRequest),
        ]);
    }

    public function complete(
        Request $request,
        MarketplaceListing $listing
    ): JsonResponse {
        $data = $this->validateReservationAction($request);
        $completedListing = $this->listingRequestService->completeListing(
            $request->user(),
            $listing,
            (int) $data['listing_request_id'],
            (int) $data['expected_state_version']
        );

        return response()->json([
            'message' => 'Listing marked as completed successfully.',
            'data' => [
                'id' => $completedListing->id,
                'title' => $completedListing->title,
                'status' => $completedListing->status,
            ],
        ]);
    }

    /**
     * View requests sent by the user or received on their own listings.
     */
    public function myRequests(
        IndexListingRequestsRequest $request
    ): AnonymousResourceCollection {
        $incoming = $request->validated('box') === 'incoming';
        $includeMatched = $request->boolean('include_matched', $incoming);
        $user = $request->user();
        $status = $request->validated('status');
        $search = $request->validated('search');
        $requestId = $request->has('request_id') ? (int) $request->validated('request_id') : null;
        $perPage = (int) $request->validated('per_page', 10);

        $requests = $incoming
            ? $this->listingRequestService->getIncomingRequests($user, $status, $search, $includeMatched, $requestId, $perPage)
            : $this->listingRequestService->getMyRequests(
                $user,
                $status,
                $search,
                $includeMatched,
                $requestId,
                $includeMatched && $request->has('page') ? $perPage : null,
            );

        return $includeMatched ? MarketplaceRequestHistoryResource::collection($requests) : ListingRequestResource::collection($requests);
    }

    /**
     * Seller views requests for their listing.
     */
    public function index(
        IndexListingRequestsRequest $request,
        MarketplaceListing $listing
    ): AnonymousResourceCollection {
        $includeMatched = $request->boolean('include_matched');
        $requests = $this->listingRequestService->getListingRequests(
            $request->user(),
            $listing,
            $request->validated('status'),
            $request->validated('search'),
            $includeMatched,
            $request->has('request_id') ? (int) $request->validated('request_id') : null,
            $includeMatched && $request->has('page') ? $request->validated('per_page', 10) : null,
        );

        return $includeMatched ? MarketplaceRequestHistoryResource::collection($requests) : ListingRequestResource::collection($requests);
    }

    /**
     * Seller accepts or rejects a request.
     */
    public function updateStatus(
        UpdateListingRequestStatusRequest $request,
        ListingRequest $listingRequest
    ): ListingRequestResource {
        $updatedRequest = $this->listingRequestService->updateRequestStatus(
            $request->user(),
            $listingRequest,
            $request->validated()
        );

        return new ListingRequestResource($updatedRequest);
    }

    /**
     * Buyer cancels their pending request.
     */
    public function cancel(
        ListingRequest $listingRequest
    ): JsonResponse {
        $cancelledRequest = $this->listingRequestService->cancelRequest(
            request()->user(),
            $listingRequest
        );

        return response()->json([
            'message' => 'Listing request cancelled successfully.',
            'data' => new ListingRequestResource($cancelledRequest),
        ]);
    }

    /**
     * Buyer confirms an updated listing.
     */
    public function confirm(
        Request $request,
        ListingRequest $listingRequest
    ): ListingRequestResource {
        if (! $request->has('expected_state_version')) {
            throw new ApiException('Refresh and submit the expected request revision.', 'precondition_required', 428);
        }

        $data = $request->validate([
            'expected_state_version' => ['required', 'integer', 'min:1'],
        ]);
        $confirmedRequest = $this->listingRequestService->confirmRequest(
            $request->user(),
            $listingRequest,
            (int) $data['expected_state_version'],
        );

        return new ListingRequestResource($confirmedRequest);
    }

    /** @return array{listing_request_id: int|string, expected_state_version: int|string} */
    private function validateReservationAction(Request $request): array
    {
        if (! $request->has(['listing_request_id', 'expected_state_version'])) {
            throw new ApiException(
                'Refresh and submit the expected request identity and revision.',
                'precondition_required',
                428
            );
        }

        return $request->validate([
            'listing_request_id' => ['required', 'integer', 'min:1'],
            'expected_state_version' => ['required', 'integer', 'min:1'],
        ]);
    }
}
