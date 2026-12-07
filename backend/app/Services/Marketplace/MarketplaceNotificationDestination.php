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
            ->get(['id', 'requester_id', 'listing_id', 'source_listing_id', 'intent'])
            ->keyBy('id');

        $destinations = [];
        foreach ($events as $event) {
            $request = $requests->get((int) ($event->data['transaction_id'] ?? 0));
            if ($request !== null) {
                $destination = $this->destination($request, (int) $user->id);
                if ($destination !== null) {
                    $destinations[$event->id] = $destination;
                }
            }
        }

        return $destinations;
    }

    private function destination(ListingRequest $request, int $viewer): ?string
    {
        $outgoing = (int) $request->requester_id === $viewer;
        if ($request->intent === ListingRequest::MATCHED_OFFER) {
            $listing = $outgoing ? $request->source_listing_id : $request->listing_id;
            $view = $outgoing ? 'sent-offers' : 'received-offers';

            return $listing === null ? null : "/marketplace/my-listings/{$listing}/requests?view={$view}&transaction={$request->id}";
        }

        $parameter = $request->isMatched() ? 'transaction' : 'request';
        $path = $outgoing ? '/my-requests' : "/marketplace/my-listings/{$request->listing_id}/requests";

        return "{$path}?{$parameter}={$request->id}";
    }
}
