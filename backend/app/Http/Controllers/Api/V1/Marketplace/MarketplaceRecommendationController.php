<?php

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketplace\MarketplaceRecommendationRequest;
use App\Http\Resources\Marketplace\MarketplaceMatchGroupResource;
use App\Services\Marketplace\MarketplaceRecommendationService;
use App\Services\Matching\Strategies\MarketplaceMatchingStrategy;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

class MarketplaceRecommendationController extends Controller
{
    public function __construct(private readonly MarketplaceRecommendationService $recommendations) {}

    public function items(MarketplaceRecommendationRequest $request): AnonymousResourceCollection
    {
        return $this->page($request, MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM);
    }

    public function wanted(MarketplaceRecommendationRequest $request): AnonymousResourceCollection
    {
        return $this->page($request, MarketplaceMatchingStrategy::DIRECTION_OFFER_ITEM);
    }

    public function listing(MarketplaceRecommendationRequest $request, string $listing): AnonymousResourceCollection
    {
        $listingId = filter_var($listing, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($listingId === false, 404, 'Listing not found.');

        $limit = $this->recommendations->clampLimit($request->limit());
        $groups = $this->recommendations->sourceGroup($request->user(), $listingId, $limit);
        abort_if($groups === null, 404, 'Listing not found.');

        return $this->groups($groups, $limit);
    }

    private function page(MarketplaceRecommendationRequest $request, string $direction): AnonymousResourceCollection
    {
        $limit = $this->recommendations->clampLimit($request->limit());
        $page = $this->recommendations->sourcePage($request->user(), $direction, $request->page(), $limit);

        return $this->groups($page->getCollection(), $limit, $page);
    }

    private function groups(Collection $groups, int $limit, ?Paginator $page = null): AnonymousResourceCollection
    {
        return MarketplaceMatchGroupResource::collection($groups)->additional([
            'meta' => [
                'source_count' => $groups->count(),
                'returned_match_count' => $groups->sum(fn (array $group): int => count($group['matches'])),
                'limit' => $limit,
                'matched_creation_enabled' => (bool) config('marketplace_transactions.matched_creation_enabled'),
                'pagination' => $page === null ? null : [
                    'current_page' => $page->currentPage(),
                    'per_page' => $page->perPage(),
                    'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
                ],
            ],
        ]);
    }
}
