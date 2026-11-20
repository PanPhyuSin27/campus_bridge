<?php

namespace App\Policies;

use App\Models\MarketplaceListing;
use App\Models\User;

class MarketplaceListingPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }


    public function view(User $user, MarketplaceListing $listing): bool
    {
        // Only active users can view listings.
        if ($user->status !== 'active') {
            return false;
        }

        // Admin and all active students can view listings.
        return in_array($user->role, ['admin', 'student'], true);
    }


    public function create(User $user): bool
    {
        return in_array($user->role, ['admin', 'student'], true)
            && $user->status === 'active';
    }

    public function update(User $user, MarketplaceListing $listing): bool
    {
        return $user->role === 'admin'
            || $listing->user_id === $user->id;
    }

    public function delete(User $user, MarketplaceListing $listing): bool
    {
        return $user->role === 'admin'
            || $listing->user_id === $user->id;
    }
}
