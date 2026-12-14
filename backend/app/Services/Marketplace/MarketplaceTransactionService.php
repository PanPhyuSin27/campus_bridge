<?php

namespace App\Services\Marketplace;

use App\Exceptions\ApiException;
use App\Models\CampusLocation;
use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Notifications\MarketplaceTransactionNotification;
use App\Policies\MarketplaceTransactionPolicy;
use App\Services\Matching\Support\HybridListingPairScorer;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

final class MarketplaceTransactionService
{
    public function __construct(
        private readonly MarketplaceTransactionPolicy $policy,
        private readonly HybridListingPairScorer $compatibility,
        private readonly MarketplaceNotificationDestination $notificationDestination,
    ) {}

    /** @return array{ListingRequest, bool} */
    public function createMatched(User $actor, array $data, string $key): array
    {
        abort_unless(config('marketplace_transactions.matched_creation_enabled'), 404);

        $sourceId = (int) $data['source_listing_id'];
        $targetId = (int) $data['target_listing_id'];
        $intent = $data['intent'];
        $key = strtolower($key);
        $message = $data['message'] ?? null;

        if ($sourceId === $targetId) {
            throw ValidationException::withMessages(['target_listing_id' => 'Choose a different target listing.']);
        }

        try {
            return $this->transaction(function () use ($actor, $data, $key, $sourceId, $targetId, $intent, $message): array {
                $listings = $this->lockListings([$sourceId, $targetId]);
                $source = $listings[$sourceId];
                $target = $listings[$targetId];
                abort_unless((int) $source->user_id === (int) $actor->id, 404);
                $accounts = $this->lockAccounts([(int) $actor->id, (int) $target->user_id]);
                $this->assertActiveActor($actor, $accounts, true);

                $existing = $this->replay($actor, $data, $key);
                if ($existing !== null) {
                    return [$existing, false];
                }

                $this->assertAvailableAccount($accounts[(int) $target->user_id] ?? null, true);
                abort_unless(Gate::forUser($actor)->allows('view', $source) && Gate::forUser($actor)->allows('view', $target), 404);
                $this->assertTerms($source, $target, $data['source_terms_version'], $data['target_terms_version']);
                $this->assertCompatiblePair($source, $target, $intent);

                [$wanted, $supply] = $intent === ListingRequest::MATCHED_REQUEST ? [$source, $target] : [$target, $source];
                $this->assertPairIsNew((int) $wanted->id, (int) $supply->id);
                $this->assertAvailable($listings);
                if (ListingRequest::query()->browse()->where('listing_id', $supply->id)
                    ->where('requester_id', $wanted->user_id)->whereIn('status', ListingRequest::ACTIVE_STATUSES)->exists()) {
                    throw new ApiException('A Browse request already exists for this buyer and item.', 'direct_request_exists');
                }

                $request = ListingRequest::query()->create([
                    'source_listing_id' => $sourceId,
                    'listing_id' => $targetId,
                    'requester_id' => $actor->id,
                    'intent' => $intent,
                    'create_key' => $key,
                    'message' => $message,
                    'status' => 'pending',
                    'confirmation' => $intent === ListingRequest::MATCHED_REQUEST,
                    'terms_snapshot' => ['source' => $this->snapshot($source), 'target' => $this->snapshot($target)],
                ]);
                $this->notify($request, $intent === ListingRequest::MATCHED_OFFER ? 'offer_created' : 'request_created', [(int) $target->user_id]);

                return [$request, true];
            });
        } catch (UniqueConstraintViolationException $error) {
            $existing = $this->replay($actor, $data, $key);
            if ($existing !== null) {
                return [$existing, false];
            }

            [$wantedId, $supplyId] = $intent === ListingRequest::MATCHED_REQUEST ? [$sourceId, $targetId] : [$targetId, $sourceId];
            $this->assertPairIsNew($wantedId, $supplyId);
            throw $error;
        }
    }

    public function createBrowse(User $actor, int $listingId, ?string $message): ListingRequest
    {
        return $this->transaction(function () use ($actor, $listingId, $message): ListingRequest {
            $listings = $this->lockListings([$listingId]);
            $listing = $listings[$listingId];
            $accounts = $this->lockAccounts([(int) $actor->id, (int) $listing->user_id]);
            $this->assertActiveActor($actor, $accounts, false);

            if ((int) $listing->user_id === (int) $actor->id || $listing->listing_type === 'wanted') {
                throw ValidationException::withMessages(['listing' => 'Choose another user’s Sale or Donation listing.']);
            }

            $this->assertAvailableAccount($accounts[(int) $listing->user_id] ?? null);
            $this->assertAvailable($listings);

            if (ListingRequest::query()->where('listing_id', $listingId)->where('browse_requester_id', $actor->id)->exists()) {
                throw ValidationException::withMessages(['request' => 'You have already submitted a request for this listing.']);
            }

            $matches = ListingRequest::query()->where('active_supply_id', $listingId)->with('listing:id,user_id')->get();
            if ($matches->contains(fn (ListingRequest $match): bool => $match->buyerId() === (int) $actor->id)) {
                throw ValidationException::withMessages(['request' => 'You already have an active matched transaction for this listing.']);
            }

            $values = ['message' => $message, 'status' => 'pending', 'confirmation' => true];
            $request = ListingRequest::query()->create(
                $values + ['listing_id' => $listingId, 'requester_id' => $actor->id]
            );

            $this->notify($request, 'request_created', [(int) $listing->user_id]);

            return $request;
        });
    }

    public function act(User $actor, ListingRequest $hint, string $action, array $data): ListingRequest
    {
        try {
            return $this->transaction(function () use ($actor, $hint, $action, $data): ListingRequest {
                $listings = $this->lockListings(array_filter([(int) $hint->listing_id, (int) $hint->source_listing_id]));
                $target = $listings[(int) $hint->listing_id];
                $accounts = $this->lockAccounts([(int) $hint->requester_id, (int) $target->user_id, (int) $actor->id]);
                $adminResolution = $action === 'resolve_unavailable';
                $this->assertActiveActor($actor, $accounts, $hint->isMatched() && ! $adminResolution);

                $scheduledAt = $action === 'accept'
                    ? CarbonImmutable::parse($data['meeting_at'])->setTimezone(config('app.timezone'))
                    : null;
                $location = $action === 'accept'
                    ? CampusLocation::query()->whereKey($data['campus_location_id'])->sharedLock()->first()
                    : null;

                $locked = $this->lockRequests(array_keys($listings), $action, $hint);
                $request = $locked->get((int) $hint->id);
                abort_unless($request !== null, 404);
                $request->setRelation('listing', $target);
                if ($adminResolution) {
                    abort_unless($accounts[(int) $actor->id]->role === 'admin', 403);
                } else {
                    $this->policy->authorize($actor, $request, $action);
                }

                $revision = (int) $data['expected_state_version'];
                if ($request->state_version !== $revision) {
                    if ($request->state_version === $revision + 1 && $this->isReplay($request, $action, $data, $scheduledAt)) {
                        if ($action === 'release' && DB::table('marketplace_listing_reservations')
                            ->whereIn('listing_id', array_keys($listings))->where('listing_request_id', '!=', $request->id)->exists()) {
                            throw new ApiException('A newer request now owns the reservation.', 'stale_transaction');
                        }

                        return $request;
                    }

                    throw new ApiException('This transaction has changed. Refresh it before trying again.', 'stale_transaction');
                }

                if (in_array($action, ['confirm', 'accept', 'complete'], true)) {
                    $this->assertAvailableAccount($accounts[$request->buyerId()] ?? null, $request->isMatched());
                    $this->assertAvailableAccount($accounts[$request->providerId()] ?? null, $request->isMatched());
                }

                if ($request->isMatched() && in_array($action, ['confirm', 'accept', 'complete'], true)) {
                    $source = $listings[(int) $request->source_listing_id];
                    if ((int) $source->user_id !== (int) $request->requester_id) {
                        throw new ApiException('The source ownership changed.', 'listing_terms_changed');
                    }
                    abort_unless(Gate::forUser($actor)->allows('view', $source) && Gate::forUser($actor)->allows('view', $target), 404);
                    $this->assertTerms($source, $target, $request->terms_snapshot['source']['version'], $request->terms_snapshot['target']['version']);
                    $this->assertCompatiblePair($source, $target, $request->intent);
                    if ($action === 'confirm') {
                        $this->assertTerms($source, $target, $data['source_terms_version'] ?? null, $data['target_terms_version'] ?? null);
                    }
                }

                $other = (int) $actor->id === $request->buyerId() ? $request->providerId() : $request->buyerId();

                match ($action) {
                    'confirm' => $this->confirm($request, $listings),
                    'accept' => $this->accept($request, $listings, $locked, $data, $scheduledAt, $location),
                    'complete' => $this->complete($request, $listings, $locked),
                    'release', 'cancel' => $this->close($request, $listings, $accounts, $action, $other),
                    'reject' => $this->rejectPending($request, $data['seller_message'] ?? null),
                    'resolve_unavailable' => $this->resolveUnavailable($request, $listings, $accounts),
                };

                return $request;
            });
        } catch (UniqueConstraintViolationException $error) {
            if (DB::table('marketplace_listing_reservations')
                ->whereIn('listing_id', array_filter([$hint->listing_id, $hint->source_listing_id]))->exists()) {
                throw new ApiException('A listing is already reserved.', 'listing_reserved');
            }

            throw $error;
        }
    }

    public function editTerms(MarketplaceListing $listing): void
    {
        $this->assertAvailable([(int) $listing->id => $listing]);

        foreach ($this->lockRequests([(int) $listing->id], 'edit') as $request) {
            if ($request->status !== 'pending') {
                continue;
            }
            if ($request->isMatched() || ($listing->isDirty('listing_type') && $listing->listing_type === 'wanted')) {
                $this->reject($request, 'listing_changed', $this->participants($request));
            } elseif ($request->confirmation) {
                $this->updateState($request, ['confirmation' => false]);
                $this->notify($request, 'listing_changed', [(int) $request->requester_id]);
            }
        }

        $listing->terms_version++;
    }

    public function rejectMatchedCompetitors(Collection $locked, ?ListingRequest $winner): void
    {
        if ($winner?->isMatched()) {
            throw new ApiException('A Browse reservation cannot resolve a matched transaction.', 'action_forbidden', 409);
        }

        $this->rejectCompetitors($locked, $winner, false, 'listing_allocated');
    }

    public function notifyBrowse(ListingRequest $request, string $event, array $recipients, ?string $message = null): void
    {
        abort_if($request->isMatched(), 404);

        $this->notify($request, $event, $recipients, $message);
    }

    public function withdraw(User $actor, int $id): MarketplaceListing
    {
        return $this->transaction(function () use ($actor, $id): MarketplaceListing {
            $listing = $this->lockListings([$id])[$id];
            abort_unless((int) $actor->id === (int) $listing->user_id, 404);
            $this->assertActiveActor($actor, $this->lockAccounts([(int) $actor->id]), true);
            if ($listing->status === 'closed') {
                return $listing;
            }
            $this->assertAvailable([$id => $listing]);
            $pending = $this->lockRequests([$id], 'withdraw');
            foreach ($pending as $request) {
                $values = ! $request->isMatched()
                    ? ['seller_message' => 'This listing has been closed by the seller. Your request is no longer available.']
                    : [];
                $this->reject($request, 'listing_withdrawn', $this->participants($request), $values);
            }
            $listing->update(['status' => 'closed']);

            return $listing;
        });
    }

    public function transaction(Closure $callback): mixed
    {
        try {
            return DB::transaction($callback, 3);
        } catch (QueryException $error) {
            if (app(ConcurrencyErrorDetector::class)->causedByConcurrencyError($error)) {
                throw new ApiException('Marketplace transactions are busy. Please retry.', 'transaction_busy', 503);
            }

            throw $error;
        }
    }

    /** @return array<int, MarketplaceListing> */
    private function lockListings(array $ids): array
    {
        sort($ids, SORT_NUMERIC);
        $listings = [];
        foreach (array_unique($ids) as $id) {
            $listings[$id] = MarketplaceListing::query()->whereKey($id)->lockForUpdate()->first()
                ?? abort(404, 'Listing not found.');
        }

        return $listings;
    }

    /** @return array<int, ?User> */
    private function lockAccounts(array $ids): array
    {
        sort($ids, SORT_NUMERIC);
        $accounts = [];
        foreach (array_unique($ids) as $id) {
            $accounts[$id] = User::withTrashed()->whereKey($id)->sharedLock()->first();
        }

        return $accounts;
    }

    /** @return Collection<int, ListingRequest> */
    private function lockRequests(array $listingIds, string $action, ?ListingRequest $primary = null): Collection
    {
        $ids = in_array($action, ['accept', 'complete', 'edit', 'withdraw'], true)
            ? ListingRequest::query()->touching($listingIds)->where('status', 'pending')->pluck('id')->all()
            : [];
        if ($primary !== null) {
            $ids[] = (int) $primary->id;
        }

        sort($ids, SORT_NUMERIC);
        $requests = new Collection;
        foreach (array_unique($ids) as $id) {
            $request = ListingRequest::query()->whereKey($id)->lockForUpdate()->first();
            if ($request !== null) {
                $requests->put((int) $request->id, $request);
            }
        }

        return $requests->loadMissing('listing:id,user_id');
    }

    private function active(?User $account, bool $student = false): bool
    {
        return $account !== null && ! $account->trashed() && $account->status === 'active'
            && (! $student || $account->role === 'student');
    }

    private function assertActiveActor(User $user, array $accounts, bool $student): void
    {
        abort_unless($this->active($accounts[(int) $user->id] ?? null, $student), 403);
    }

    private function assertAvailableAccount(?User $account, bool $student = false): void
    {
        if (! $this->active($account, $student)) {
            throw new ApiException('A participant is no longer available.', 'participant_unavailable');
        }
    }

    private function assertAvailable(array $listings): void
    {
        foreach ($listings as $listing) {
            if ($listing->status === 'reserved') {
                throw new ApiException('A listing is already reserved.', 'listing_reserved');
            }
            if (! in_array($listing->status, MarketplaceListing::AVAILABLE_STATUSES, true)) {
                throw new ApiException('A listing is no longer available.', 'listing_unavailable');
            }
        }

        if (DB::table('marketplace_listing_reservations')->whereIn('listing_id', array_keys($listings))->exists()) {
            throw new ApiException('A listing is already reserved.', 'listing_reserved');
        }
    }

    private function assertTerms(MarketplaceListing $source, MarketplaceListing $target, mixed $sourceVersion, mixed $targetVersion): void
    {
        if ($source->terms_version !== (int) $sourceVersion || $target->terms_version !== (int) $targetVersion) {
            throw new ApiException('The listing details changed. Review both listings again.', 'listing_terms_changed');
        }
    }

    private function assertCompatiblePair(MarketplaceListing $source, MarketplaceListing $target, string $intent): void
    {
        $sourceIsWanted = $intent === ListingRequest::MATCHED_REQUEST;
        [$wanted, $supply] = $sourceIsWanted ? [$source, $target] : [$target, $source];
        if ((int) $source->user_id === (int) $target->user_id
            || $wanted->listing_type !== 'wanted'
            || ! in_array($supply->listing_type, ['sale', 'donation'], true)) {
            throw ValidationException::withMessages(['target_listing_id' => 'Choose an opposite listing type owned by another student.']);
        }

        $result = $this->compatibility->prepare(
            $source->title, $source->description, (int) $source->category_id,
            $target->title, $target->description, (int) $target->category_id, $sourceIsWanted,
        );
        if ($result['incompatibility'] !== null) {
            throw ValidationException::withMessages(['target_listing_id' => 'These listings are incompatible.']);
        }
    }

    private function assertPairIsNew(int $wanted, int $supply): void
    {
        if (ListingRequest::query()->where('active_wanted_id', $wanted)->where('active_supply_id', $supply)->exists()) {
            throw new ApiException('An active transaction already exists for these listings.', 'active_pair_exists');
        }
    }

    private function snapshot(MarketplaceListing $listing): array
    {
        return $listing->only(['id', 'title', 'listing_type', 'category_id', 'condition', 'price'])
            + ['version' => $listing->terms_version];
    }

    private function replay(User $actor, array $data, string $key): ?ListingRequest
    {
        $request = ListingRequest::query()->useWritePdo()->where('requester_id', $actor->id)->where('create_key', $key)->first();
        if ($request === null) {
            return null;
        }
        if ($request->intent !== $data['intent']
            || (int) $request->source_listing_id !== (int) $data['source_listing_id']
            || (int) $request->listing_id !== (int) $data['target_listing_id']
            || $request->terms_snapshot['source']['version'] !== (int) $data['source_terms_version']
            || $request->terms_snapshot['target']['version'] !== (int) $data['target_terms_version']
            || $request->message !== ($data['message'] ?? null)) {
            throw new ApiException('The creation key already belongs to a different request.', 'idempotency_key_reused');
        }

        return $request;
    }

    private function confirm(ListingRequest $request, array $listings): void
    {
        $this->assertStatus($request, 'pending');
        $this->assertAvailable($listings);
        if (! $request->confirmation) {
            $this->updateState($request, ['confirmation' => true]);
            $this->notify($request, 'buyer_confirmed', [$request->providerId()]);
        }
    }

    private function accept(ListingRequest $request, array $listings, Collection $locked, array $data, CarbonImmutable $meeting, ?CampusLocation $location): void
    {
        $this->assertStatus($request, 'pending');
        $this->assertAvailable($listings);
        if (! $request->confirmation) {
            throw new ApiException('The buyer must confirm the reviewed listing before scheduling.', 'buyer_confirmation_required');
        }
        if (! $location?->is_active) {
            throw ValidationException::withMessages(['campus_location_id' => 'The selected campus location is unavailable.']);
        }
        if (! $meeting->isFuture()) {
            throw ValidationException::withMessages(['meeting_at' => 'Meeting date and time must be in the future.']);
        }

        foreach ($listings as $id => $listing) {
            DB::table('marketplace_listing_reservations')->insert([
                'listing_id' => $id,
                'listing_request_id' => $request->id,
                'reopen_status' => $request->isMatched() ? $listing->status : 'pending',
            ]);
            $listing->update(['status' => 'reserved']);
        }

        $this->updateState($request, [
            'status' => 'accepted',
            'meeting_at' => $meeting,
            'campus_location_id' => $location->id,
            'seller_phone' => $data['seller_phone'],
            'seller_message' => $data['seller_message'] ?? null,
        ]);
        $this->rejectCompetitors($locked, $request, $request->isMatched(), 'listing_allocated');
        $this->notify($request, 'scheduled', [$request->buyerId()]);
    }

    private function complete(ListingRequest $request, array $listings, Collection $locked): void
    {
        $this->assertConfirmedSchedule($request);
        $this->ownedReservations($request, $listings);
        foreach ($listings as $listing) {
            $listing->update(['status' => $request->isMatched() && $listing->listing_type !== 'sale' ? 'closed' : 'sold']);
        }
        DB::table('marketplace_listing_reservations')->where('listing_request_id', $request->id)
            ->whereIn('listing_id', array_keys($listings))->delete();

        $this->updateState($request, ['status' => 'completed', 'completed_at' => now()]);
        $this->rejectCompetitors($locked, $request, true, 'listing_allocated');
        $this->notify($request, 'completed', [$request->buyerId()]);
    }

    private function close(ListingRequest $request, array $listings, array $accounts, string $action, int $other): void
    {
        if ($action === 'release') {
            $this->assertConfirmedSchedule($request);
            $this->releaseReservations($request, $listings, $accounts);
        } else {
            $this->assertStatus($request, 'pending');
        }

        $this->updateState($request, $action === 'release'
            ? ['status' => 'rejected', 'rejection_reason' => 'schedule_released']
            : ['status' => 'cancelled']);
        $this->notify($request, $action === 'release' ? 'schedule_released' : 'cancelled', [$other]);
    }

    private function assertConfirmedSchedule(ListingRequest $request): void
    {
        $this->assertStatus($request, 'accepted');
        if (! $request->confirmation) {
            throw new ApiException('The buyer must confirm the reviewed listing first.', 'buyer_confirmation_required');
        }
        if ($request->meeting_at === null) {
            throw new ApiException('A meeting must be scheduled before taking this action.', 'invalid_transition');
        }
    }

    private function resolveUnavailable(ListingRequest $request, array $listings, array $accounts): void
    {
        if ($this->active($accounts[$request->buyerId()] ?? null, $request->isMatched())
            && $this->active($accounts[$request->providerId()] ?? null, $request->isMatched())) {
            throw new ApiException('Both participants are active. A participant must close this transaction.', 'invalid_transition');
        }

        if ($request->status === 'accepted') {
            $this->releaseReservations($request, $listings, $accounts);
        } else {
            $this->assertStatus($request, 'pending');
        }
        $this->reject($request, 'participant_unavailable', $this->participants($request));
    }

    private function releaseReservations(ListingRequest $request, array $listings, array $accounts): void
    {
        $reservations = $this->ownedReservations($request, $listings);
        foreach ($listings as $id => $listing) {
            $available = $this->active($accounts[(int) $listing->user_id] ?? null, $request->isMatched());
            $listing->update(['status' => $available ? $reservations[$id]->reopen_status : 'closed']);
        }
        DB::table('marketplace_listing_reservations')->where('listing_request_id', $request->id)
            ->whereIn('listing_id', array_keys($listings))->delete();
    }

    private function ownedReservations(ListingRequest $request, array $listings): array
    {
        $owned = [];
        foreach ($listings as $id => $listing) {
            $reservation = DB::table('marketplace_listing_reservations')->where('listing_id', $id)->lockForUpdate()->first();
            if ((int) ($reservation->listing_request_id ?? 0) !== (int) $request->id || $listing->status !== 'reserved') {
                throw new ApiException('This transaction does not own the expected reservation.', 'reservation_inconsistent');
            }
            $owned[$id] = $reservation;
        }
        if (DB::table('marketplace_listing_reservations')->where('listing_request_id', $request->id)->count() !== count($owned)) {
            throw new ApiException('This transaction has unexpected reservations.', 'reservation_inconsistent');
        }

        return $owned;
    }

    private function rejectPending(ListingRequest $request, ?string $message): void
    {
        $this->assertStatus($request, 'pending');
        $values = ! $request->isMatched() && $message !== null ? ['seller_message' => $message] : [];
        $this->reject($request, 'recipient_declined', [(int) $request->requester_id], $values);
    }

    private function rejectCompetitors(Collection $locked, ?ListingRequest $winner, bool $includeBrowse, string $reason): void
    {
        foreach ($locked as $request) {
            if ($request->id !== $winner?->id && $request->status === 'pending' && ($includeBrowse || $request->isMatched())) {
                $this->reject($request, $reason, $this->participants($request));
            }
        }
    }

    private function reject(ListingRequest $request, string $reason, array $recipients, array $values = []): void
    {
        $this->updateState($request, ['status' => 'rejected', 'rejection_reason' => $reason] + $values);
        $this->notify($request, 'rejected', $recipients, $values['seller_message'] ?? null);
    }

    private function assertStatus(ListingRequest $request, string $status): void
    {
        if ($request->status !== $status) {
            throw new ApiException('This transaction is no longer in the required state.', 'invalid_transition');
        }
    }

    private function isReplay(ListingRequest $request, string $action, array $data, ?CarbonImmutable $meeting): bool
    {
        return match ($action) {
            'confirm' => $request->status === 'pending' && $request->confirmation
                && (! $request->isMatched() || (
                    (int) ($data['source_terms_version'] ?? 0) === $request->terms_snapshot['source']['version']
                    && (int) ($data['target_terms_version'] ?? 0) === $request->terms_snapshot['target']['version']
                )),
            'accept' => $request->status === 'accepted' && $meeting?->equalTo($request->meeting_at)
                && (int) $request->campus_location_id === (int) $data['campus_location_id']
                && $request->seller_phone === $data['seller_phone']
                && $request->seller_message === ($data['seller_message'] ?? null),
            'cancel' => $request->status === 'cancelled',
            'reject' => $request->status === 'rejected' && $request->rejection_reason === 'recipient_declined',
            'release' => $request->status === 'rejected' && $request->rejection_reason === 'schedule_released',
            'resolve_unavailable' => $request->status === 'rejected' && $request->rejection_reason === 'participant_unavailable',
            'complete' => $request->status === 'completed',
            default => false,
        };
    }

    private function updateState(ListingRequest $request, array $values): void
    {
        $request->update($values + ['state_version' => $request->state_version + 1]);
    }

    private function participants(ListingRequest $request): array
    {
        return [(int) $request->requester_id, (int) $request->listing->user_id];
    }

    private function notify(ListingRequest $request, string $event, array $recipients, ?string $message = null): void
    {
        $active = User::query()
            ->whereIn('id', array_unique($recipients))
            ->where('status', 'active')
            ->get();

        if ($active->isNotEmpty()) {
            $request->loadMissing($request->intent === ListingRequest::MATCHED_OFFER ? ['listing', 'sourceListing'] : 'listing');
        }

        foreach ($active as $recipient) {
            $recipientId = (int) $recipient->id;

            $key = "campusbridge:marketplace:{$request->id}:{$request->state_version}:{$event}:{$recipientId}";

            $notificationId = Uuid::uuid5(Uuid::NAMESPACE_URL, $key)->toString();

            $data = [
                'transaction_id' => $request->id,
                'intent' => $request->intent,
                'event' => $event,
                'reason' => $request->rejection_reason,
            ];

            if (! $request->isMatched()) {
                $data['listing_id'] = (int) $request->listing_id;
            }

            if ($message !== null) {
                $data['message'] = $message;
            }
            $destination = $this->notificationDestination->forParticipant($request, $recipientId);
            if ($destination !== null) {
                $data['action_url'] = $destination;
            }

            DB::table('notifications')->insert([
                'id' => $notificationId,
                'type' => 'marketplace_transaction',
                'notifiable_type' => (new User)->getMorphClass(),
                'notifiable_id' => $recipientId,
                'data' => json_encode($data, JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            DB::afterCommit(function () use ($recipient, $notificationId, $data): void {
                $notification = new MarketplaceTransactionNotification($notificationId);

                event(new BroadcastNotificationCreated($recipient, $notification, $data));
            });
        }
    }
}
