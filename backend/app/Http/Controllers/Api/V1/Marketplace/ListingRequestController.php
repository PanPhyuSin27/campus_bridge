<?php

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Marketplace\AcceptListingRequestRequest;
use App\Http\Requests\Marketplace\IndexListingRequestsRequest;
use App\Http\Requests\Marketplace\StoreListingRequestRequest;
use App\Http\Requests\Marketplace\UpdateListingRequestStatusRequest;
use App\Http\Resources\Marketplace\ListingRequestResource;
use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Services\Marketplace\ListingRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class ListingRequestController extends Controller
{
    public function __construct(private readonly ListingRequestService $service) {}

    public function store(StoreListingRequestRequest $request, MarketplaceListing $listing): ListingRequestResource
    {
        return new ListingRequestResource(
            $this->service->createRequest($request->user(), $listing, $request->validated()),
        );
    }

    public function myRequests(IndexListingRequestsRequest $request): AnonymousResourceCollection
    {
        return ListingRequestResource::collection($this->service->getMyRequests($request->user(), $request->validated('status'), $request->validated('search')));
    }

    public function index(IndexListingRequestsRequest $request, MarketplaceListing $listing): AnonymousResourceCollection
    {
        return ListingRequestResource::collection($this->service->getListingRequests($request->user(), $listing, $request->validated('status'), $request->validated('search')));
    }

    public function accept(AcceptListingRequestRequest $request, ListingRequest $listingRequest): ListingRequestResource
    {
        $data = $request->validated() + $this->revision($request);

        return new ListingRequestResource($this->service->act($request->user(), $listingRequest, 'accept', $data));
    }

    public function updateStatus(UpdateListingRequestStatusRequest $request, ListingRequest $listingRequest): ListingRequestResource
    {
        if ($request->validated('status') !== 'rejected') {
            throw ValidationException::withMessages(['status' => 'Use the schedule form to accept a request.']);
        }

        return new ListingRequestResource($this->service->act($request->user(), $listingRequest, 'reject', $request->validated() + $this->revision($request)));
    }

    public function cancel(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $cancelled = $this->service->act($request->user(), $listingRequest, 'cancel', $this->revision($request));

        return response()->json([
            'message' => 'Listing request cancelled successfully.',
            'data' => new ListingRequestResource($cancelled),
        ]);
    }

    public function confirm(Request $request, ListingRequest $listingRequest): ListingRequestResource
    {
        return new ListingRequestResource($this->service->act($request->user(), $listingRequest, 'confirm', $this->revision($request)));
    }

    public function releaseSchedule(Request $request, MarketplaceListing $listing): JsonResponse
    {
        $released = $this->service->actOnListing($request->user(), $listing, 'release', $this->revision($request, listingScoped: true));

        return response()->json([
            'message' => 'Schedule released successfully. The listing is available for new requests.',
            'data' => new ListingRequestResource($released),
        ]);
    }

    public function complete(Request $request, MarketplaceListing $listing): JsonResponse
    {
        $completed = $this->service->actOnListing($request->user(), $listing, 'complete', $this->revision($request, listingScoped: true));

        return response()->json([
            'message' => 'Listing marked as completed successfully.',
            'data' => $completed->listing->only(['id', 'title', 'status']),
        ]);
    }

    private function revision(Request $request, bool $listingScoped = false): array
    {
        if (! $request->exists('expected_state_version') || ($listingScoped && ! $request->exists('listing_request_id'))) {
            throw new ApiException('Refresh and submit the intended request and revision.', 'precondition_required', 428);
        }

        $rules = ['expected_state_version' => ['required', 'integer', 'min:1']];
        if ($listingScoped) {
            $rules['listing_request_id'] = ['required', 'integer', 'min:1'];
        }

        return $request->validate($rules);
    }
}
