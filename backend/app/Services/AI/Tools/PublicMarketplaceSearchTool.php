<?php

namespace App\Services\AI\Tools;

use App\Models\MarketplaceListing;

use App\Services\Marketplace\MarketplaceListingService;
use InvalidArgumentException;

class PublicMarketplaceSearchTool
{
    public function __construct(
        private readonly MarketplaceListingService $listingService
    ) {}


    /**
     * Browse publicly visible Marketplace listings.
     *
     * Students can only browse pending listings.
     */
    public function browse(?string $listingType = null): array
    {
        if (
            $listingType !== null &&
            ! in_array($listingType, ['sale', 'donation', 'wanted'], true)
        ) {
            throw new InvalidArgumentException(
                'Invalid listing type.'
            );
        }

        $filters = [
            'status' => 'pending',
        ];

        if ($listingType !== null) {
            $filters['listing_type'] = $listingType;
        }

        $paginator = $this->listingService->getAll($filters);

        $listings = collect($paginator->items())
            ->take(5)
            ->map(fn($listing): array => $this->formatListing($listing))
            ->values()
            ->all();

        return [
            'listing_type' => $listingType,
            'total_count' => $paginator->total(),
            'returned_count' => count($listings),
            'listings' => $listings,
            'message' => $paginator->total() > 0
                ? 'Public Marketplace listings found.'
                : 'No public Marketplace listings are currently available.',
        ];
    }


    /**
     * Search publicly visible Marketplace listings by keyword.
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

        $paginator = $this->listingService->getAll($filters);

        $listings = collect($paginator->items())
            ->take(5)
            ->map(fn($listing): array => $this->formatListing($listing))
            ->values()
            ->all();

        return [
            'keyword' => $keyword,
            'total_count' => $paginator->total(),
            'returned_count' => count($listings),
            'listings' => $listings,
        ];
    }

    /**
     * Format a Marketplace listing for the AI assistant.
     */
    private function formatListing(MarketplaceListing $listing): array
    {
        return [
            'title' => $listing->title,
            'description' => $listing->description,
            'listing_type' => $listing->listing_type,
            'listing_type_label' => match ($listing->listing_type) {
                'wanted' => 'Needed',
                'sale' => 'Sale',
                'donation' => 'Donation',
                default => $listing->listing_type,
            },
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
    }
}
