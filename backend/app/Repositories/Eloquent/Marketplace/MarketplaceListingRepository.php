<?php

namespace App\Repositories\Eloquent\Marketplace;

use App\Models\MarketplaceListing;
use App\Repositories\Contracts\Marketplace\MarketplaceListingRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class MarketplaceListingRepository implements MarketplaceListingRepositoryInterface
{
    public function paginate(
        array $filters = [],
        int $perPage = 12
    ): LengthAwarePaginator {
        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : $perPage;
        $perPage = max(1, min(100, $perPage));

        $query = MarketplaceListing::query()
            ->with([
                'user:id,name',
                'category:id,name',
                'images',
            ])
            ->latest();

        if (!empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        if (!empty($filters['listing_type'])) {
            $query->where('listing_type', $filters['listing_type']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['user_id']) && $filters['user_id'] !== '') {
            $query->where('user_id', (int) $filters['user_id']);
        }

        if (!empty($filters['exclude_closed'])) {
            $query->where('status', '!=', 'closed');
        }

        if (!empty($filters['search'])) {
            $search = trim($filters['search']);

            $query->where(function ($query) use ($search) {
                $query->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('category', function ($categoryQuery) use ($search) {
                        $categoryQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if (!empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (!empty($filters['exclude_user_id'])) {
            $query->where('user_id', '!=', $filters['exclude_user_id']);
        }

        return $query->paginate($perPage);
    }

    public function findById(int $id): ?MarketplaceListing
    {
        return MarketplaceListing::with([
            'user:id,name',
            'category:id,name',
            'images',
        ])->find($id);
    }

    public function create(array $data): MarketplaceListing
    {
        return MarketplaceListing::create($data);
    }

    public function update(
        MarketplaceListing $listing,
        array $data
    ): MarketplaceListing {
        $listing->update($data);

        return $listing->fresh([
            'user:id,name',
            'category:id,name',
            'images',
        ]);
    }

    public function delete(MarketplaceListing $listing): bool
    {
        return (bool) $listing->delete();
    }
}
