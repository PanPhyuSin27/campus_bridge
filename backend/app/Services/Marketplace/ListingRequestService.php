<?php

namespace App\Services\Marketplace;

use App\Exceptions\ApiException;
use App\Models\CampusLocation;
use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Repositories\Contracts\Marketplace\ListingRequestRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class ListingRequestService
{
    public function __construct(
        protected ListingRequestRepositoryInterface $listingRequestRepository,
        protected MarketplaceTransactionService $transactionSupport,
    ) {}

    /**
     * Buyer sends a Browse request for a Sale or Donation listing.
     */
    public function createRequest(
        User $requester,
        MarketplaceListing $listing,
        array $data
    ): ListingRequest {
        try {
            return DB::transaction(function () use ($requester, $listing, $data): ListingRequest {
                $lockedListing = MarketplaceListing::query()
                    ->whereKey($listing->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((int) $lockedListing->user_id === (int) $requester->id) {
                    throw ValidationException::withMessages([
                        'listing' => 'You cannot send a request for your own listing.',
                    ]);
                }

                if ($lockedListing->listing_type === 'wanted') {
                    throw ValidationException::withMessages([
                        'listing' => 'Choose another user’s Sale or Donation listing.',
                    ]);
                }

                if (! in_array($lockedListing->status, MarketplaceListing::AVAILABLE_STATUSES, true)) {
                    throw ValidationException::withMessages([
                        'listing' => 'This listing is no longer available for requests.',
                    ]);
                }

                $listingOwner = User::withTrashed()
                    ->whereKey($lockedListing->user_id)
                    ->sharedLock()
                    ->first();

                if ($listingOwner === null || $listingOwner->trashed() || $listingOwner->status !== 'active') {
                    throw ValidationException::withMessages([
                        'listing' => 'A participant is no longer available.',
                    ]);
                }

                if (DB::table('marketplace_listing_reservations')
                    ->where('listing_id', $lockedListing->id)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'listing' => 'A listing is already reserved.',
                    ]);
                }

                $hasActiveBrowseRequest = ListingRequest::query()
                    ->browse()
                    ->where('listing_id', $lockedListing->id)
                    ->where('requester_id', $requester->id)
                    ->whereIn('status', ListingRequest::ACTIVE_STATUSES)
                    ->exists();

                if ($hasActiveBrowseRequest) {
                    throw ValidationException::withMessages([
                        'request' => 'You have already submitted a request for this listing.',
                    ]);
                }

                $activeMatches = ListingRequest::query()
                    ->where('active_supply_id', $lockedListing->id)
                    ->with('listing:id,user_id')
                    ->get();

                if ($activeMatches->contains(
                    fn (ListingRequest $match): bool => $match->buyerId() === (int) $requester->id
                )) {
                    throw ValidationException::withMessages([
                        'request' => 'You already have an active matched transaction for this listing.',
                    ]);
                }

                $listingRequest = $this->listingRequestRepository->create([
                    'listing_id' => $lockedListing->id,
                    'requester_id' => $requester->id,
                    'message' => $data['message'] ?? null,
                    'status' => 'pending',
                    'confirmation' => true,
                    'terms_snapshot' => ['browse' => $this->browseTermsSnapshot($lockedListing)],
                ]);

                $this->notifyBrowse(
                    $listingRequest,
                    'request_created',
                    [(int) $lockedListing->user_id],
                    'A student has requested your listing.'
                );

                return $listingRequest->fresh([
                    'listing',
                    'requester',
                    'campusLocation',
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages([
                'request' => 'You have already submitted a request for this listing.',
            ]);
        }
    }

    /**
     * Get requests submitted by the authenticated buyer.
     */
    public function getMyRequests(
        User $requester,
        ?string $status = null,
        ?string $search = null,
        bool $includeMatched = false,
        ?int $requestId = null,
        ?int $perPage = null
    ): Collection|LengthAwarePaginator {
        $requests = $this->listingRequestRepository
            ->getMyRequests($requester->id, $status, $search, $includeMatched && $requester->role === 'student', $requestId, $perPage);

        $relations = [
            'listing.user',
            'listing.category',
            'listing.images',
            'requester',
            'campusLocation',
        ];
        if ($requests instanceof LengthAwarePaginator) {
            $requests->getCollection()->load($relations);
        } else {
            $requests->load($relations);
        }

        return $requests;
    }

    public function getIncomingRequests(
        User $owner,
        ?string $status,
        ?string $search,
        bool $includeMatched,
        ?int $requestId,
        int $perPage,
    ): LengthAwarePaginator {
        return $this->listingRequestRepository->getIncomingRequests(
            $owner->id,
            $status,
            $search,
            $includeMatched && $owner->role === 'student',
            $requestId,
            $perPage,
        );
    }

    /**
     * Seller releases an accepted Browse schedule.
     */
    public function releaseSchedule(
        User $seller,
        MarketplaceListing $listing,
        int $listingRequestId,
        int $expectedStateVersion
    ): ListingRequest {
        return DB::transaction(function () use ($seller, $listing, $listingRequestId, $expectedStateVersion): ListingRequest {
            $lockedListing = MarketplaceListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedListing->user_id !== (int) $seller->id) {
                throw ValidationException::withMessages([
                    'listing' => 'You are not allowed to release this schedule.',
                ]);
            }

            [$acceptedRequest, $reservation] = $this->lockBrowseReservation($lockedListing, $listingRequestId, $expectedStateVersion);

            $reopenStatus = $reservation->reopen_status;
            if (! in_array($reopenStatus, MarketplaceListing::AVAILABLE_STATUSES, true)) {
                throw new ApiException('The reservation could not be verified.', 'reservation_inconsistent', 409);
            }

            $sellerMessage = 'The seller has released the scheduled meeting. You can submit a new request if the listing is still available.';
            $this->updateBrowseRequest($acceptedRequest, [
                'status' => 'rejected',
                'rejection_reason' => 'schedule_released',
                'seller_message' => $sellerMessage,
            ]);
            $lockedListing->update(['status' => $reopenStatus]);
            DB::table('marketplace_listing_reservations')
                ->where('listing_id', $lockedListing->id)
                ->where('listing_request_id', $acceptedRequest->id)
                ->delete();

            $this->notifyBrowse(
                $acceptedRequest,
                'schedule_released',
                [(int) $acceptedRequest->requester_id],
                $sellerMessage
            );

            return $acceptedRequest->fresh([
                'listing',
                'requester',
                'campusLocation',
            ]);
        }, 3);
    }

    /**
     * Seller completes an accepted Browse listing.
     */
    public function completeListing(
        User $seller,
        MarketplaceListing $listing,
        int $listingRequestId,
        int $expectedStateVersion
    ): MarketplaceListing {
        return DB::transaction(function () use ($seller, $listing, $listingRequestId, $expectedStateVersion): MarketplaceListing {
            $lockedListing = MarketplaceListing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedListing->user_id !== (int) $seller->id) {
                throw ValidationException::withMessages([
                    'listing' => 'You are not allowed to complete this listing.',
                ]);
            }

            [$acceptedRequest] = $this->lockBrowseReservation($lockedListing, $listingRequestId, $expectedStateVersion);

            if (! $acceptedRequest->confirmation) {
                throw ValidationException::withMessages([
                    'confirmation' => 'The buyer must confirm the updated listing before completion.',
                ]);
            }

            if ($acceptedRequest->meeting_at === null) {
                throw new ApiException('A meeting must be scheduled before completion.', 'invalid_transition');
            }

            $buyer = User::withTrashed()
                ->whereKey($acceptedRequest->requester_id)
                ->sharedLock()
                ->first();

            if ($buyer === null || $buyer->trashed() || $buyer->status !== 'active') {
                throw new ApiException('A participant is no longer available.', 'participant_unavailable');
            }

            $pendingRequests = $this->lockRequestsTouching([(int) $lockedListing->id]);
            $this->transactionSupport->rejectMatchedCompetitors($pendingRequests, $acceptedRequest);

            $lockedListing->update(['status' => 'sold']);
            $this->updateBrowseRequest($acceptedRequest, [
                'status' => 'completed',
                'completed_at' => now(),
            ]);
            DB::table('marketplace_listing_reservations')
                ->where('listing_id', $lockedListing->id)
                ->where('listing_request_id', $acceptedRequest->id)
                ->delete();

            $sellerMessage = 'This listing has been marked as sold. Your request is no longer available.';
            foreach ($pendingRequests as $pendingRequest) {
                if ($pendingRequest->isMatched()) {
                    continue;
                }

                $this->updateBrowseRequest($pendingRequest, [
                    'status' => 'rejected',
                    'rejection_reason' => 'listing_allocated',
                    'seller_message' => $sellerMessage,
                ]);
                $this->notifyBrowse(
                    $pendingRequest,
                    'rejected',
                    [(int) $pendingRequest->requester_id],
                    $sellerMessage
                );
            }

            $this->notifyBrowse(
                $acceptedRequest,
                'completed',
                [(int) $acceptedRequest->requester_id],
                'The listing handover has been recorded as complete.'
            );

            return $lockedListing->fresh([
                'user',
                'category',
                'listingRequests.requester',
            ]);
        }, 3);
    }

    /**
     * Buyer confirms that they accept the updated listing.
     */
    public function confirmRequest(
        User $buyer,
        ListingRequest $listingRequest,
        int $expectedStateVersion
    ): ListingRequest {
        return DB::transaction(function () use ($buyer, $listingRequest, $expectedStateVersion): ListingRequest {
            $listing = MarketplaceListing::query()
                ->whereKey($listingRequest->listing_id)
                ->lockForUpdate()
                ->firstOrFail();

            $request = $this->lockBrowseRequest($listingRequest);

            if ((int) $request->requester_id !== (int) $buyer->id) {
                throw ValidationException::withMessages([
                    'request' => 'You are not allowed to confirm this request.',
                ]);
            }

            if ($request->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Only pending requests can be confirmed.',
                ]);
            }

            if ($request->state_version !== $expectedStateVersion) {
                throw new ApiException('This request has changed. Review the latest listing before confirming.', 'stale_transaction');
            }

            if (! $request->confirmation) {
                $this->updateBrowseRequest($request, [
                    'confirmation' => true,
                    'terms_snapshot' => ['browse' => $this->browseTermsSnapshot($listing)],
                ]);
                $this->notifyBrowse(
                    $request,
                    'buyer_confirmed',
                    [(int) $request->listing->user_id],
                    'The buyer confirmed the updated listing details.'
                );
            }

            return $request->fresh([
                'listing',
                'requester',
                'campusLocation',
            ]);
        }, 3);
    }

    /**
     * @return array{id: int, version: int, title: string, description: ?string, listing_type: string, price: ?string, category_id: int, category: array{id: int, name: string}|null, condition: ?string, images: array<int, array{id: int, url: ?string, sort_order: int}>}
     */
    private function browseTermsSnapshot(MarketplaceListing $listing): array
    {
        $listing->loadMissing(['category:id,name', 'images']);

        return [
            'id' => (int) $listing->id,
            'version' => (int) ($listing->terms_version ?? 1),
            'title' => $listing->title,
            'description' => $listing->description,
            'listing_type' => $listing->listing_type,
            'price' => $listing->price,
            'category_id' => (int) $listing->category_id,
            'category' => $listing->category === null ? null : [
                'id' => (int) $listing->category->id,
                'name' => $listing->category->name,
            ],
            'condition' => $listing->condition,
            'images' => $listing->images
                ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
                ->values()
                ->map(fn ($image): array => [
                    'id' => (int) $image->id,
                    'url' => $image->url,
                    'sort_order' => (int) $image->sort_order,
                ])
                ->all(),
        ];
    }

    /**
     * Get requests received for a listing. Only the listing owner can view them.
     */
    public function getListingRequests(
        User $seller,
        MarketplaceListing $listing,
        ?string $status = null,
        ?string $search = null,
        bool $includeMatched = false,
        ?int $requestId = null,
        ?int $perPage = null
    ): Collection|LengthAwarePaginator {
        if ((int) $listing->user_id !== (int) $seller->id) {
            throw ValidationException::withMessages([
                'listing' => 'You are not allowed to view these requests.',
            ]);
        }

        return $this->listingRequestRepository
            ->getListingRequests(
                $listing->id,
                $status,
                $search,
                $includeMatched && $seller->role === 'student' && $listing->listing_type !== 'wanted',
                $requestId,
                $perPage,
            );
    }

    /**
     * Seller rejects a Browse request.
     */
    public function updateRequestStatus(
        User $seller,
        ListingRequest $listingRequest,
        array $data
    ): ListingRequest {
        return DB::transaction(function () use ($seller, $listingRequest, $data): ListingRequest {
            $listing = MarketplaceListing::query()
                ->whereKey($listingRequest->listing_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $listing->user_id !== (int) $seller->id) {
                throw ValidationException::withMessages([
                    'request' => 'You are not allowed to update this request.',
                ]);
            }

            $request = $this->lockBrowseRequest($listingRequest);
            if ($request->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Only pending requests can be updated.',
                ]);
            }

            if (($data['status'] ?? null) !== 'rejected') {
                throw ValidationException::withMessages([
                    'status' => 'Use the schedule form to accept a request.',
                ]);
            }

            $sellerMessage = $data['seller_message']
                ?? 'The seller has rejected your request for this listing.';
            $this->updateBrowseRequest($request, [
                'status' => 'rejected',
                'rejection_reason' => 'recipient_declined',
                'seller_message' => $sellerMessage,
            ]);
            $this->notifyBrowse(
                $request,
                'rejected',
                [(int) $request->requester_id],
                $sellerMessage
            );

            return $request->fresh([
                'listing',
                'requester',
                'campusLocation',
            ]);
        }, 3);
    }

    /**
     * Buyer cancels their own pending Browse request.
     */
    public function cancelRequest(
        User $requester,
        ListingRequest $listingRequest
    ): ListingRequest {
        return DB::transaction(function () use ($requester, $listingRequest): ListingRequest {
            MarketplaceListing::query()
                ->whereKey($listingRequest->listing_id)
                ->lockForUpdate()
                ->firstOrFail();

            $request = $this->lockBrowseRequest($listingRequest);
            if ((int) $request->requester_id !== (int) $requester->id) {
                throw ValidationException::withMessages([
                    'request' => 'You are not allowed to cancel this request.',
                ]);
            }

            if ($request->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Only pending requests can be cancelled.',
                ]);
            }

            $this->updateBrowseRequest($request, ['status' => 'cancelled']);
            $this->notifyBrowse(
                $request,
                'cancelled',
                [(int) $request->listing->user_id],
                'The buyer cancelled this request.'
            );

            return $request->fresh([
                'listing',
                'requester',
                'campusLocation',
            ]);
        }, 3);
    }

    /**
     * Seller accepts a Browse request and schedules a meeting.
     */
    public function acceptRequest(
        User $seller,
        ListingRequest $listingRequest,
        array $data
    ): ListingRequest {
        return DB::transaction(function () use ($seller, $listingRequest, $data): ListingRequest {
            $listing = MarketplaceListing::query()
                ->whereKey($listingRequest->listing_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $listing->user_id !== (int) $seller->id) {
                throw ValidationException::withMessages([
                    'listing' => 'You are not allowed to accept requests for this listing.',
                ]);
            }

            if ($listing->listing_type === 'wanted') {
                throw ValidationException::withMessages([
                    'listing' => 'Choose a Sale or Donation request to schedule.',
                ]);
            }

            if (! in_array($listing->status, MarketplaceListing::AVAILABLE_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'listing' => 'This listing is not available for scheduling.',
                ]);
            }

            $requests = $this->lockRequestsTouching([(int) $listing->id], (int) $listingRequest->id);
            $request = $requests->get((int) $listingRequest->id);
            if ($request === null || $request->isMatched() || (int) $request->listing_id !== (int) $listing->id) {
                abort(404);
            }

            if ($request->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Only pending requests can be accepted.',
                ]);
            }

            if (! $request->confirmation) {
                throw ValidationException::withMessages([
                    'confirmation' => ['Buyer must confirm the updated listing before scheduling.'],
                ]);
            }

            $location = CampusLocation::query()
                ->whereKey($data['campus_location_id'])
                ->sharedLock()
                ->first();
            if ($location === null || ! $location->is_active) {
                throw ValidationException::withMessages([
                    'campus_location_id' => 'The selected campus location is unavailable.',
                ]);
            }

            $meetingAt = Carbon::parse($data['meeting_at'], config('app.timezone'));
            if ($meetingAt->isPast()) {
                throw ValidationException::withMessages([
                    'meeting_at' => 'Meeting date and time must be in the future.',
                ]);
            }

            $buyer = User::withTrashed()
                ->whereKey($request->requester_id)
                ->sharedLock()
                ->first();
            if ($buyer === null || $buyer->trashed() || $buyer->status !== 'active') {
                throw new ApiException('A participant is no longer available.', 'participant_unavailable');
            }

            if (DB::table('marketplace_listing_reservations')
                ->where('listing_id', $listing->id)
                ->lockForUpdate()
                ->exists()) {
                throw new ApiException('A listing is already reserved.', 'listing_reserved');
            }

            DB::table('marketplace_listing_reservations')->insert([
                'listing_id' => $listing->id,
                'listing_request_id' => $request->id,
                'reopen_status' => $listing->status,
            ]);

            $listing->update(['status' => 'reserved']);
            $this->updateBrowseRequest($request, [
                'seller_phone' => $data['seller_phone'],
                'campus_location_id' => $location->id,
                'seller_message' => $data['seller_message'] ?? null,
                'meeting_at' => $meetingAt,
                'status' => 'accepted',
            ]);
            $this->notifyBrowse(
                $request,
                'scheduled',
                [(int) $request->requester_id],
                'Your request was accepted and a meeting was scheduled.'
            );

            return $request->fresh([
                'listing',
                'requester',
                'campusLocation',
            ]);
        }, 3);
    }

    private function lockBrowseRequest(ListingRequest $hint): ListingRequest
    {
        if ($hint->isMatched()) {
            abort(404);
        }

        return ListingRequest::query()
            ->browse()
            ->whereKey($hint->id)
            ->where('listing_id', $hint->listing_id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function lockRequestsTouching(array $listingIds, ?int $primaryId = null): Collection
    {
        $ids = ListingRequest::query()
            ->touching($listingIds)
            ->where('status', 'pending')
            ->pluck('id')
            ->all();

        if ($primaryId !== null) {
            $ids[] = $primaryId;
        }

        sort($ids, SORT_NUMERIC);
        $requests = new Collection;
        foreach (array_unique($ids) as $id) {
            $request = ListingRequest::query()
                ->whereKey($id)
                ->lockForUpdate()
                ->first();
            if ($request !== null) {
                $requests->put((int) $request->id, $request);
            }
        }

        return $requests->loadMissing('listing:id,user_id');
    }

    /** @return array{ListingRequest, stdClass} */
    private function lockBrowseReservation(MarketplaceListing $listing, int $listingRequestId, int $expectedStateVersion): array
    {
        $reservation = DB::table('marketplace_listing_reservations')
            ->where('listing_id', $listing->id)
            ->where('listing_request_id', $listingRequestId)
            ->lockForUpdate()
            ->first();

        if ($listing->status !== 'reserved' || $reservation === null) {
            throw new ApiException('This request no longer owns the listing reservation.', 'reservation_inconsistent');
        }

        $request = ListingRequest::query()
            ->browse()
            ->whereKey($listingRequestId)
            ->where('listing_id', $listing->id)
            ->lockForUpdate()
            ->first();

        if ($request === null || $request->status !== 'accepted' || $request->state_version !== $expectedStateVersion) {
            throw new ApiException('This request has changed. Please review the latest schedule and try again.', 'stale_transaction');
        }

        if (DB::table('marketplace_listing_reservations')->where('listing_request_id', $request->id)->count() !== 1) {
            throw new ApiException('This transaction does not own the expected reservation.', 'reservation_inconsistent');
        }

        return [$request, $reservation];
    }

    private function updateBrowseRequest(ListingRequest $request, array $values): void
    {
        if ($request->isMatched()) {
            throw new ApiException('A matched transaction cannot be changed through Browse.', 'action_forbidden', 409);
        }

        $request->update($values + [
            'state_version' => (int) $request->state_version + 1,
        ]);
    }

    private function notifyBrowse(ListingRequest $request, string $event, array $recipients, string $message): void
    {
        $this->transactionSupport->notifyBrowse($request, $event, $recipients, $message);
    }
}
