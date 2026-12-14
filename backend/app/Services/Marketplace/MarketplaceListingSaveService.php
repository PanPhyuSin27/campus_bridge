<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceListing;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class MarketplaceListingSaveService
{
    /**
     * Save a marketplace listing as a private bookmark for the authenticated user.
     */
    public function save(User $user, MarketplaceListing $listing): bool
    {
        $alreadySaved = $user->savedMarketplaceListings()
            ->whereKey($listing->id)
            ->exists();

        if ($alreadySaved) {
            return false;
        }

        $user->savedMarketplaceListings()->attach($listing->id);

        return true;
    }

    /**
     * Remove a saved marketplace listing.
     */
    public function unsave(User $user, MarketplaceListing $listing): bool
    {
        $deleted = $user->savedMarketplaceListings()
            ->detach($listing->id);

        return $deleted > 0;
    }

    /**
     * Get listings saved by the authenticated user with search and filters.
     */
    public function getSavedListings(
        User $user,
        array $filters = []
    ): LengthAwarePaginator {
        $query = $user->savedMarketplaceListings()
            ->with([
                'user',
                'category',
                'images',
            ]);

        // Search by listing title, description, or seller name.
        if (! empty($filters['search'])) {
            $keyword = trim($filters['search']);

            $query->where(function ($q) use ($keyword) {
                $q->where('marketplace_listings.title', 'like', "%{$keyword}%")
                    ->orWhere('marketplace_listings.description', 'like', "%{$keyword}%")
                    ->orWhereHas('user', function ($userQuery) use ($keyword) {
                        $userQuery->where('name', 'like', "%{$keyword}%");
                    });
            });
        }

        // Filter by category.
        if (! empty($filters['category_id'])) {
            $query->where(
                'marketplace_listings.category_id',
                $filters['category_id']
            );
        }

        // Filter by listing type.
        if (! empty($filters['listing_type'])) {
            $query->where(
                'marketplace_listings.listing_type',
                $filters['listing_type']
            );
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 12;
        $perPage = max(1, min(100, $perPage));

        return $query
            ->orderByPivot('created_at', 'desc')
            ->paginate($perPage);
    }
}