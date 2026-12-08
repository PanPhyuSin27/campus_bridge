<?php

namespace App\Services\AI\Tools;

use App\Services\Marketplace\MarketplaceListingService;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class PublicMarketplaceSearchTool
{
    public function __construct(
        private readonly MarketplaceListingService $listingService
    ) {}

    /**
     * Search publicly visible Marketplace listings.
     *
     * Students can only browse pending listings
     * according to the existing Marketplace rules.
     */
    public function search(
        string $keyword,
        ?string $listingType = null
    ): array {
        $keyword = trim($keyword);

        if ($keyword === '') {
            throw new InvalidArgumentException(
                'Search keyword cannot be empty.'
            );
        }

        if (
            $listingType !== null &&
            ! in_array($listingType, ['sale', 'donation', 'wanted'], true)
        ) {
            throw new InvalidArgumentException(
                'Invalid listing type.'
            );
        }

        $filters = [
            'search' => $keyword,
            'status' => 'pending',
        ];

        if ($listingType !== null) {
            $filters['listing_type'] = $listingType;
        }

        // Reuse the existing Marketplace service.
        $paginator = $this->listingService->getAll($filters);

        return collect($paginator->items())
            ->take(5)
            ->map(function ($listing): array {
                return [
                    'id' => $listing->id,
                    'title' => $listing->title,
                    'description' => $listing->description,
                    'listing_type' => $listing->listing_type,
                    'price' => $listing->price,
                    'condition' => $listing->condition,
                    'status' => $listing->status,

                    'seller_name' => $listing->user?->name,

                    'category' => $listing->category?->name,

                    'images' => $listing->images
                        ->pluck('url')
                        ->values()
                        ->all(),

                    'created_at' => $listing->created_at?->toDateTimeString(),
                ];
            })
            ->values()
            ->all();
    }
}
