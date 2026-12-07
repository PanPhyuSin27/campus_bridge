<?php

namespace App\Policies;

use App\Exceptions\ApiException;
use App\Models\ListingRequest;
use App\Models\User;

final class MarketplaceTransactionPolicy
{
    public function view(User $user, ListingRequest $transaction): void
    {
        abort_unless(in_array((int) $user->id, [(int) $transaction->requester_id, (int) $transaction->listing->user_id], true), 404);
    }

    public function authorize(User $user, ListingRequest $transaction, string $action, bool $providerUnavailable): void
    {
        $this->view($user, $transaction);

        $allowed = match ($action) {
            'confirm' => (int) $user->id === $transaction->buyerId() && $transaction->intent !== ListingRequest::MATCHED_REQUEST,
            'accept', 'complete' => (int) $user->id === $transaction->providerId(),
            'reject' => (int) $user->id === (int) $transaction->listing->user_id,
            'release' => ! $transaction->isMatched() && (int) $user->id === $transaction->providerId(),
            'cancel' => $transaction->status === 'pending'
                ? (int) $user->id === (int) $transaction->requester_id
                : ($transaction->isMatched() || ($providerUnavailable && (int) $user->id === $transaction->buyerId())
                    || ($transaction->status === 'cancelled' && (int) $user->id === (int) $transaction->requester_id)),
            default => false,
        };

        if (! $allowed) {
            throw new ApiException('You are not authorized to perform this transaction action.', 'action_forbidden', 403);
        }
    }
}
