<?php

namespace App\Services\Marketplace;

use App\Models\ListingRequest;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class MarketplaceNotificationDestination
{
    public const REQUEST_ATTRIBUTE = 'marketplace_notification_destinations';

    /**
     * @param  array<int, Notification>  $notifications
     * @return array<string, string>
     */
    public function forInboxPage(User $user, array $notifications): array
    {
        $events = collect($notifications)->where('type', 'marketplace_transaction');
        $requestIds = $events->map(fn (Notification $notification) => (int) ($notification->data['transaction_id'] ?? 0))
            ->filter()->unique()->values();
        if ($requestIds->isEmpty()) {
            return [];
        }

        $requests = ListingRequest::query()
            ->whereKey($requestIds->all())
            ->where(function (Builder $participants) use ($user): void {
                $participants->where('requester_id', $user->id)
                    ->orWhereHas('listing', fn (Builder $listing) => $listing->where('user_id', $user->id));
            })
            ->with(['listing:id,user_id,listing_type', 'sourceListing:id,user_id,listing_type'])
            ->get(['id', 'requester_id', 'listing_id', 'source_listing_id', 'intent'])
            ->keyBy('id');

        $destinations = [];
        foreach ($events as $event) {
            $request = $requests->get((int) ($event->data['transaction_id'] ?? 0));
            if ($request !== null) {
                $destination = $this->forParticipant($request, (int) $user->id);
                if ($destination !== null) {
                    $destinations[$event->id] = $destination;
                }
            }
        }

        return $destinations;
    }

    public function forParticipant(ListingRequest $request, int $viewer): ?string
    {
        $outgoing = (int) $request->requester_id === $viewer;
        if (! $outgoing && (int) $request->listing?->user_id !== $viewer) {
            return null;
        }

        if ($request->intent === ListingRequest::MATCHED_OFFER) {
            $listing = $outgoing ? $request->sourceListing : $request->listing;
            $allowedTypes = $outgoing ? ['sale', 'donation'] : ['wanted'];
            if ($listing === null || (int) $listing->user_id !== $viewer || ! in_array($listing->listing_type, $allowedTypes, true)) {
                return null;
            }

            $direction = $outgoing ? 'sent' : 'received';

            return "/seller/requests?tab=offers&direction={$direction}&item={$listing->id}&transaction={$request->id}";
        }

        $parameter = $request->isMatched() ? 'transaction' : 'request';

        return $outgoing
            ? "/my-requests?{$parameter}={$request->id}"
            : "/seller/requests?tab=requests&item={$request->listing_id}&{$parameter}={$request->id}";
    }
}
