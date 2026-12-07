<?php

namespace App\Services\Marketplace;

use App\Exceptions\ApiException;
use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Repositories\Contracts\Marketplace\ListingRequestRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
<<<<<<< HEAD
use Illuminate\Support\Facades\DB;
use App\Services\Notification\NotificationService;
=======
>>>>>>> 4f56b9447a2054fa47cbe52f64f7544deb8a67da

class ListingRequestService
{
    public function __construct(
<<<<<<< HEAD
        protected ListingRequestRepositoryInterface $listingRequestRepository,
        protected NotificationService $notificationService
    ) {}
    
    /**
     * Buyer sends a request for a listing.
     */
    public function createRequest(
        User $requester,
        MarketplaceListing $listing,
        array $data
    ): ListingRequest {
        // Prevent users from requesting their own listing.
        if ($listing->user_id === $requester->id) {
            throw ValidationException::withMessages([
                'listing' => 'You cannot send a request for your own listing.',
            ]);
        }

        if (! in_array($listing->status, ['pending', 'active'], true)) {
            throw ValidationException::withMessages([
                'listing' => 'This listing is no longer available for requests.',
            ]);
        }

        $existingRequest = $this->listingRequestRepository
            ->findByListingAndRequester(
                $listing->id,
                $requester->id
            );

        // Prevent duplicate pending or accepted requests.
        if (
            $existingRequest &&
            in_array($existingRequest->status, ['pending', 'accepted'], true)
        ) {
            throw ValidationException::withMessages([
                'request' => 'You have already submitted a request for this listing.',
            ]);
        }

        // Reuse rejected or cancelled request.
        if ($existingRequest) {
            $request = $this->listingRequestRepository->update(
                $existingRequest,
                [
                    'message' => $data['message'] ?? null,
                    'status' => 'pending',
                    'seller_phone' => null,
                    'campus_location_id' => null,
                    'seller_message' => null,
                    'meeting_at' => null,
                    'confirmation' => true,
                ]
            );
        } else {
            // Create a new request.
            $request = $this->listingRequestRepository->create([
                'listing_id' => $listing->id,
                'requester_id' => $requester->id,
                'message' => $data['message'] ?? null,
                'status' => 'pending',
            ]);
        }

        // Notify the listing owner.
        $owner = $listing->user;

        if ($owner) {
            $this->notificationService->sendToUser(
                $owner,
                'New Listing Request',
                "{$requester->name} requested your marketplace listing.",
                [
                    'type' => 'marketplace_listing_requested',
                    'listing_id' => $listing->id,
                    'request_id' => $request->id,
                    'actor_id' => $requester->id,
                    'actor_name' => $requester->name,
                ]
            );
        }

        return $request;
=======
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
>>>>>>> 4f56b9447a2054fa47cbe52f64f7544deb8a67da
    }

    public function act(User $user, ListingRequest $request, string $action, array $data): ListingRequest
    {
        abort_if($request->isMatched(), 404);

        return $this->transactions->act($user, $request, $action, $data);
    }

<<<<<<< HEAD
    /**
     * Seller releases an accepted schedule.
     */
    public function releaseSchedule(
        User $seller,
        MarketplaceListing $listing
    ): ListingRequest {
        $releasedRequest = DB::transaction(function () use ($seller, $listing) {

            // Lock listing to prevent concurrent operations.
            $lockedListing = MarketplaceListing::query()
                ->lockForUpdate()
                ->findOrFail($listing->id);

            // Check listing owner.
            if ($lockedListing->user_id !== $seller->id) {
                throw ValidationException::withMessages([
                    'listing' => 'You are not allowed to release this schedule.',
                ]);
            }

            // Listing must be reserved.
            if ($lockedListing->status !== 'reserved') {
                throw ValidationException::withMessages([
                    'listing' => 'Only reserved listings can release a schedule.',
                ]);
            }

            // Find the accepted request.
            $acceptedRequest = ListingRequest::query()
                ->where('listing_id', $lockedListing->id)
                ->where('status', 'accepted')
                ->lockForUpdate()
                ->first();

            if (! $acceptedRequest) {
                throw ValidationException::withMessages([
                    'request' => 'No accepted request was found for this listing.',
                ]);
            }

            // Reject the previously accepted request.
            $acceptedRequest->update([
                'status' => 'rejected',
                'seller_message' => 'The seller has released the scheduled meeting. You can submit a new request if the listing is still available.',
            ]);

            // Reopen listing for other buyers.
            $lockedListing->update([
                'status' => 'pending',
            ]);

            return $acceptedRequest->fresh([
                'listing',
                'requester',
                'campusLocation',
            ]);
        });

        // Notify the previously scheduled buyer.
        $buyer = $releasedRequest->requester;
        $releasedListing = $releasedRequest->listing;

        if ($buyer && $releasedListing) {
            $this->notificationService->sendToUser(
                $buyer,
                'Schedule Released',
                "{$seller->name} has released the scheduled meeting for your {$releasedListing->title} request.",
                [
                    'type' => 'marketplace_schedule_released',
                    'listing_id' => $releasedListing->id,
                    'request_id' => $releasedRequest->id,
                    'actor_id' => $seller->id,
                    'actor_name' => $seller->name,
                ]
            );
        }

        return $releasedRequest;
    }

    /**
     * Seller completes a reserved listing.
     */
    public function completeListing(
        User $seller,
        MarketplaceListing $listing
    ): MarketplaceListing {
        [$completedListing, $acceptedRequest] = DB::transaction(function () use ($seller, $listing) {

            // Lock listing.
            $lockedListing = MarketplaceListing::query()
                ->lockForUpdate()
                ->findOrFail($listing->id);

            // Check ownership.
            if ($lockedListing->user_id !== $seller->id) {
                throw ValidationException::withMessages([
                    'listing' => 'You are not allowed to complete this listing.',
                ]);
            }

            // Listing must be reserved.
            if ($lockedListing->status !== 'reserved') {
                throw ValidationException::withMessages([
                    'listing' => 'Only reserved listings can be completed.',
                ]);
            }

            // Ensure an accepted buyer exists.
            $acceptedRequest = ListingRequest::query()
                ->where('listing_id', $lockedListing->id)
                ->where('status', 'accepted')
                ->lockForUpdate()
                ->first();

            if (! $acceptedRequest) {
                throw ValidationException::withMessages([
                    'request' => 'No accepted buyer was found for this listing.',
                ]);
            }

            // Mark listing as sold.
            $lockedListing->update([
                'status' => 'sold',
            ]);

            // Reject all other pending requests.
            ListingRequest::query()
                ->where('listing_id', $lockedListing->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'rejected',
                    'seller_message' => 'This listing has been marked as sold. Your request is no longer available.',
                ]);

            return [
                $lockedListing->fresh([
                    'user',
                    'category',
                    'listingRequests.requester',
                ]),
                $acceptedRequest->fresh(['requester']),
            ];
        });

        // Notify the scheduled buyer.
        $buyer = $acceptedRequest->requester;

        if ($buyer) {
            $this->notificationService->sendToUser(
                $buyer,
                'Listing Completed',
                "{$seller->name} has marked the {$completedListing->title} listing as completed.",
                [
                    'type' => 'marketplace_listing_completed',
                    'listing_id' => $completedListing->id,
                    'request_id' => $acceptedRequest->id,
                    'actor_id' => $seller->id,
                    'actor_name' => $seller->name,
                ]
            );
        }

        return $completedListing;
    }
    
    /**
     * Buyer confirms that they accept the updated listing.
     */
    public function confirmRequest(
        User $buyer,
        ListingRequest $listingRequest
    ): ListingRequest {
        $confirmedRequest = DB::transaction(function () use ($buyer, $listingRequest) {

            MarketplaceListing::query()
                ->whereKey($listingRequest->listing_id)
                ->lockForUpdate()
                ->firstOrFail();

            $request = ListingRequest::query()
                ->whereKey($listingRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($request->requester_id !== $buyer->id) {
                throw ValidationException::withMessages([
                    'request' => 'You are not allowed to confirm this request.',
                ]);
            }

            if ($request->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Only pending requests can be confirmed.',
                ]);
            }

            // Prevent unnecessary repeated confirmation.
            if ($request->confirmation) {
                return $request->fresh([
                    'listing',
                    'requester',
                    'campusLocation',
                ]);
            }

            $request->update([
                'confirmation' => true,
            ]);

            return $request->fresh([
                'listing',
                'requester',
                'campusLocation',
                'listing.user',
            ]);
        });

        // Notify the seller after successful confirmation.
        if ($confirmedRequest->confirmation) {
            $listing = $confirmedRequest->listing;
            $seller = $listing?->user;

            if ($seller) {
                $this->notificationService->sendToUser(
                    $seller,
                    'Listing Update Confirmed',
                    "{$buyer->name} confirmed the updated {$listing->title} listing.",
                    [
                        'type' => 'marketplace_listing_update_confirmed',
                        'listing_id' => $listing->id,
                        'request_id' => $confirmedRequest->id,
                        'actor_id' => $buyer->id,
                        'actor_name' => $buyer->name,
                    ]
                );
            }
        }

        return $confirmedRequest;
    }

    /**
     * Get requests received for a listing.
     * Only the listing owner can view these requests.
     */
    public function getListingRequests(
        User $seller,
        MarketplaceListing $listing,
        ?string $status = null,
        ?string $search = null
    ): Collection {
        if ($listing->user_id !== $seller->id) {
            throw ValidationException::withMessages([
                'listing' => 'You are not allowed to view these requests.',
            ]);
        }

        return $this->listingRequestRepository
            ->getListingRequests($listing->id, $status, $search);
    }

    /**
     * Seller rejects a request.
     */
    public function updateRequestStatus(
        User $seller,
        ListingRequest $listingRequest,
        array $data
    ): ListingRequest {
        $rejectedRequest = DB::transaction(function () use ($seller, $listingRequest, $data) {
            $listing = MarketplaceListing::query()
                ->whereKey($listingRequest->listing_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($listing->user_id !== $seller->id) {
                throw ValidationException::withMessages([
                    'request' => 'You are not allowed to update this request.',
                ]);
            }

            $request = ListingRequest::query()
                ->whereKey($listingRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($request->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Only pending requests can be updated.',
                ]);
            }

            // Accepting must use the separate accept and schedule flow.
            if (($data['status'] ?? null) !== 'rejected') {
                throw ValidationException::withMessages([
                    'status' => 'Use the schedule form to accept a request.',
                ]);
            }

            $request->update([
                'status' => 'rejected',
                'seller_message' => $data['seller_message']
                    ?? 'The seller has rejected your request for this listing.',
            ]);

            return $request->fresh([
                'listing',
                'requester',
                'campusLocation',
            ]);
        });

        // Notify requester.
        $requester = $rejectedRequest->requester;
        $listing = $rejectedRequest->listing;

        if ($requester && $listing) {
            $this->notificationService->sendToUser(
                $requester,
                'Listing Request Rejected',
                "{$seller->name} has rejected your request for the {$listing->title} listing.",
                [
                    'type' => 'marketplace_request_rejected',
                    'listing_id' => $listing->id,
                    'request_id' => $rejectedRequest->id,
                    'actor_id' => $seller->id,
                    'actor_name' => $seller->name,
                ]
            );
        }

        return $rejectedRequest;
    }

    /**
     * Buyer cancels their own pending request.
     */
    public function cancelRequest(
        User $requester,
        ListingRequest $listingRequest
    ): ListingRequest {
        if ($listingRequest->requester_id !== $requester->id) {
            throw ValidationException::withMessages([
                'request' => 'You are not allowed to cancel this request.',
            ]);
        }

        if ($listingRequest->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => 'Only pending requests can be cancelled.',
            ]);
        }

        $cancelledRequest = $this->listingRequestRepository->update(
            $listingRequest,
            ['status' => 'cancelled']
        );

        // Find listing owner.
        $listing = MarketplaceListing::with('user')
            ->find($cancelledRequest->listing_id);

        // Notify seller.
        if ($listing && $listing->user) {
            $this->notificationService->sendToUser(
                $listing->user,
                'Listing Request Cancelled',
                "{$requester->name} has cancelled their request for your {$listing->title} listing.",
                [
                    'type' => 'marketplace_request_cancelled',
                    'listing_id' => $listing->id,
                    'request_id' => $cancelledRequest->id,
                    'actor_id' => $requester->id,
                    'actor_name' => $requester->name,
                ]
            );
        }

        return $cancelledRequest;
    }

    /**
     * Seller accepts a request and schedules a meeting.
     */
    public function acceptRequest(
        User $seller,
        ListingRequest $listingRequest,
        array $data
    ): ListingRequest {
        $scheduledRequest = DB::transaction(function () use ($seller, $listingRequest, $data) {

            // 1. Lock the listing row first.
            $listing = MarketplaceListing::query()
                ->whereKey($listingRequest->listing_id)
                ->lockForUpdate()
                ->firstOrFail();

            // 2. Check listing ownership.
            if ($listing->user_id !== $seller->id) {
                throw ValidationException::withMessages([
                    'listing' => 'You are not allowed to accept requests for this listing.',
                ]);
            }

            // 3. Only available listings can be scheduled.
            if (! in_array($listing->status, ['pending', 'active'], true)) {
                throw ValidationException::withMessages([
                    'listing' => 'This listing is not available for scheduling.',
                ]);
            }

            // 4. Lock and retrieve the selected request.
            $request = ListingRequest::query()
                ->whereKey($listingRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            // 5. Only pending requests can be accepted.
            if ($request->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Only pending requests can be accepted.',
                ]);
            }

            // 6. Buyer must confirm the updated listing.
            if (! $request->confirmation) {
                throw ValidationException::withMessages([
                    'confirmation' => [
                        'Buyer must confirm the updated listing before scheduling.',
                    ],
                ]);
            }

            // 7. Save schedule details and accept the request.
            $request->update([
                'seller_phone' => $data['seller_phone'],
                'campus_location_id' => $data['campus_location_id'],
                'seller_message' => $data['seller_message'] ?? null,
                'meeting_at' => $data['meeting_at'],
                'status' => 'accepted',
            ]);

            // 8. Mark the listing as reserved.
            $listing->update([
                'status' => 'reserved',
            ]);

            // 9. Return the request with required relationships.
            return $request->fresh([
                'listing',
                'requester',
                'campusLocation',
            ]);
        });

        // 10. Notify the scheduled buyer after the transaction succeeds.
        $buyer = $scheduledRequest->requester;
        $listing = $scheduledRequest->listing;

        if ($buyer && $listing) {
            $this->notificationService->sendToUser(
                $buyer,
                'Listing Scheduled',
                "{$seller->name} has scheduled a meeting for your {$listing->title} request.",
                [
                    'type' => 'marketplace_listing_scheduled',
                    'listing_id' => $listing->id,
                    'request_id' => $scheduledRequest->id,
                    'actor_id' => $seller->id,
                    'actor_name' => $seller->name,
                    'meeting_at' => $scheduledRequest->meeting_at,
                ]
            );
        }

        return $scheduledRequest;
=======
    public function actOnListing(User $owner, MarketplaceListing $listing, string $action, array $data): ListingRequest
    {
        abort_unless((int) $listing->user_id === (int) $owner->id, 403);
        $request = ListingRequest::query()->browse()->where('listing_id', $listing->id)->findOrFail($data['listing_request_id']);

        return $this->act($owner, $request, $action, $data);
>>>>>>> 4f56b9447a2054fa47cbe52f64f7544deb8a67da
    }
}
