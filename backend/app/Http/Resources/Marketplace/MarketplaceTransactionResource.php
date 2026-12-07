<?php

namespace App\Http\Resources\Marketplace;

use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MarketplaceTransactionResource extends JsonResource
{
    public const RELATIONS = ['listing.user:id,name,status', 'sourceListing', 'requester:id,name,status', 'campusLocation:id,name'];

    public function toArray(Request $request): array
    {
        /** @var ListingRequest $transaction */
        $transaction = $this->resource;
        $viewer = (int) $request->user()->id;
        $buyer = $transaction->buyerId();
        $provider = $transaction->providerId();

        return [
            'id' => $transaction->id,
            'intent' => $transaction->intent,
            'status' => $transaction->status,
            'state_version' => $transaction->state_version,
            'source_listing' => $transaction->sourceListing === null ? null
                : $this->listingSummary($transaction->sourceListing, $transaction->terms_snapshot['source'] ?? []),
            'target_listing' => $this->listingSummary($transaction->listing, $transaction->terms_snapshot['target'] ?? []),
            'initiator' => $this->party((int) $transaction->requester_id, $transaction->requester),
            'recipient' => $this->party((int) $transaction->listing->user_id, $transaction->listing->user),
            'buyer_id' => $buyer,
            'provider_id' => $provider,
            'viewer_side' => $viewer === (int) $transaction->requester_id ? 'outgoing' : 'incoming',
            'viewer_role' => $viewer === $provider ? 'provider' : 'buyer',
            'confirmation' => $transaction->confirmation,
            'pending_stage' => $transaction->status === 'pending'
                ? ($transaction->confirmation ? 'awaiting_schedule' : 'awaiting_buyer_confirmation')
                : null,
            'allowed_actions' => $this->actions($transaction, $viewer),
            'message' => $transaction->message,
            'reason' => $transaction->rejection_reason,
            'schedule' => in_array($transaction->status, ['accepted', 'completed'], true) ? [
                'meeting_at' => $transaction->meeting_at?->toISOString(),
                'seller_phone' => $transaction->status === 'accepted' ? $transaction->seller_phone : null,
                'seller_message' => $transaction->status === 'accepted' ? $transaction->seller_message : null,
                'campus_location' => $transaction->campusLocation?->only(['id', 'name']),
            ] : null,
            'completed_at' => $transaction->completed_at?->toISOString(),
            'created_at' => $transaction->created_at?->toISOString(),
            'updated_at' => $transaction->updated_at?->toISOString(),
        ];
    }

    private function listingSummary(MarketplaceListing $listing, array $snapshot): array
    {
        return array_intersect_key($snapshot, array_flip(['id', 'title', 'listing_type', 'price']))
            + $listing->only(['id', 'title', 'listing_type', 'price', 'status']) + [
                'terms_version' => $snapshot['version'] ?? $listing->terms_version,
            ];
    }

    private function party(int $id, ?User $user): array
    {
        return ['id' => $id, 'name' => $user?->name];
    }

    private function actions(ListingRequest $transaction, int $viewer): array
    {
        $initiator = (int) $transaction->requester_id;
        $targetOwner = (int) $transaction->listing->user_id;
        $provider = $transaction->providerId();
        $bothActive = $transaction->listing->user?->status === 'active' && $transaction->requester?->status === 'active';
        $providerActive = $transaction->intent === ListingRequest::MATCHED_OFFER
            ? $transaction->requester?->status === 'active'
            : $transaction->listing->user?->status === 'active';

        $actions = [];
        if ($transaction->status === 'pending') {
            if ($viewer === $initiator) {
                $actions[] = 'cancel';
            }
            if ($viewer === $targetOwner) {
                $actions[] = 'reject';
            }
            $available = in_array($transaction->listing->status, MarketplaceListing::AVAILABLE_STATUSES, true)
                && (! $transaction->isMatched() || in_array($transaction->sourceListing?->status, MarketplaceListing::AVAILABLE_STATUSES, true));

            if ($bothActive && $available) {
                if ($viewer === $transaction->buyerId() && ! $transaction->confirmation) {
                    $actions[] = 'confirm';
                }
                if ($viewer === $provider && $transaction->confirmation) {
                    $actions[] = 'accept';
                }
            }
        }
        if ($transaction->status === 'accepted') {
            if ($transaction->isMatched() || (! $providerActive && $viewer === $transaction->buyerId())) {
                $actions[] = 'cancel';
            } elseif ($viewer === $provider) {
                $actions[] = 'release';
            }
            if ($viewer === $provider && $bothActive && $transaction->meeting_at !== null && ! $transaction->meeting_at->isFuture()) {
                $actions[] = 'complete';
            }
        }

        return $actions;
    }
}
