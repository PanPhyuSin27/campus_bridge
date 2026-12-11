<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\Matching\Data\MatchResult;
use App\Services\Matching\MatchingService;
use App\Services\Matching\Strategies\MarketplaceMatchingStrategy;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Read-only Marketplace recommendation runner.
 *
 * Thin orchestration over the shared MatchingService:
 *
 *   - recommendations for my Wanted listings        (direction A)
 *   - recommendations for my Sale / Donation        (direction B)
 *   - recommendations for one owned source listing
 *   - grouping by source listing
 *
 * Nothing here writes. Recommendations never create requests, offers,
 * reservations or transactions.
 */
final class MarketplaceRecommendationService
{
    private const SOURCES_PER_PAGE = 12;

    public function __construct(
        private readonly MatchingService $matching,
        private readonly MarketplaceMatchingStrategy $strategy,
        private readonly ConfigRepository $config,
    ) {}

    /**
     * Direction A: my Wanted listings -> other users' Sale / Donation listings.
     */
    public function forWantedListings(int $userId, ?int $limit = null): MatchResult
    {
        return $this->recommend(
            $userId,
            MarketplaceMatchingStrategy::DIRECTION_REQUEST_ITEM,
            null,
            $limit,
        );
    }

    /**
     * Direction B: my Sale / Donation listings -> other users' Wanted listings.
     */
    public function forSaleAndDonationListings(int $userId, ?int $limit = null): MatchResult
    {
        return $this->recommend(
            $userId,
            MarketplaceMatchingStrategy::DIRECTION_OFFER_ITEM,
            null,
            $limit,
        );
    }

    /**
     * Both directions at once.
     */
    public function forAll(int $userId, ?int $limit = null): MatchResult
    {
        return $this->recommend(
            $userId,
            MarketplaceMatchingStrategy::DIRECTION_BOTH,
            null,
            $limit,
        );
    }

    /**
     * Recommendations for one owned source listing.
     *
     * The caller supplies the authenticated user's ID. The strategy checks
     * source ownership and applies the Marketplace listing policy.
     */
    public function forSourceListing(
        int $userId,
        int $sourceListingId,
        ?int $limit = null,
    ): MatchResult {
        return $this->recommend(
            $userId,
            MarketplaceMatchingStrategy::DIRECTION_BOTH,
            $sourceListingId,
            $limit,
        );
    }

    /**
     * Retain every match in the strategy's bounded candidate window.
     */
    public function forMatchDiscovery(MarketplaceListing $source): MatchResult
    {
        return $this->matching->match($this->strategy, [
            'user_id' => (int) $source->user_id,
            'sources' => [$source],
            'per_source_limit' => PHP_INT_MAX,
        ], PHP_INT_MAX);
    }

    /**
     * @return Paginator<int, array{source_listing: MarketplaceListing, matches: list<array<string, mixed>>}>
     */
    public function sourcePage(User $viewer, string $direction, int $page, int $limit): Paginator
    {
        $sources = $this->strategy->eligibleSources((int) $viewer->id, $direction)
            ->simplePaginate(self::SOURCES_PER_PAGE, page: $page);
        $visible = $sources->getCollection()->filter(
            fn (MarketplaceListing $source): bool => Gate::forUser($viewer)->allows('view', $source),
        );

        return $sources->setCollection($this->matchSources($viewer, $visible, $limit));
    }

    /**
     * @return Collection<int, array{source_listing: MarketplaceListing, matches: list<array<string, mixed>>}>|null
     */
    public function sourceGroup(User $viewer, int $listingId, int $limit): ?Collection
    {
        $source = $this->strategy->eligibleSources((int) $viewer->id, MarketplaceMatchingStrategy::DIRECTION_BOTH)
            ->find($listingId);

        if ($source === null || Gate::forUser($viewer)->denies('view', $source)) {
            return null;
        }

        return $this->matchSources($viewer, new EloquentCollection([$source]), $limit);
    }

    /**
     * @param  EloquentCollection<int, MarketplaceListing>  $sources
     * @return Collection<int, array{source_listing: MarketplaceListing, matches: list<array<string, mixed>>}>
     */
    private function matchSources(User $viewer, EloquentCollection $sources, int $limit): Collection
    {
        if ($sources->isEmpty()) {
            return collect();
        }

        $result = $this->matching->match($this->strategy, [
            'user_id' => (int) $viewer->id,
            'viewer' => $viewer,
            'sources' => $sources->all(),
            'per_source_limit' => $this->clampLimit($limit),
        ], PHP_INT_MAX);
        $matchesBySource = $this->groupedBySource($result)->keyBy('source_listing.id');

        // A listing may be recommended for several sources on the same page.
        $sources->merge($matchesBySource->pluck('matches')->collapse()->pluck('candidate_listing')->all())
            ->load([
                'user:id,name',
                'category:id,name',
                'images' => fn (HasMany $query) => $query
                    ->select(['id', 'listing_id', 'url', 'sort_order'])
                    ->where('cloudinary_delivery_type', 'upload')
                    ->orderBy('sort_order')->orderBy('id'),
            ]);

        return $sources->toBase()->map(fn (MarketplaceListing $source): array => [
            'source_listing' => $source,
            'matches' => $matchesBySource->get($source->id)['matches'] ?? [],
        ])->values();
    }

    /**
     * Group matches by their source listing.
     *
     * @return Collection<int, array{source_listing: MarketplaceListing, matches: array<int, array<string, mixed>>}>
     */
    public function groupedBySource(MatchResult $result): Collection
    {
        return collect($result->matches)
            ->groupBy(fn ($match): int => (int) $match->candidate->payload['source']->id)
            ->map(function ($matches): array {
                $first = $matches->first();

                return [
                    'source_listing' => $first->candidate->payload['source'],
                    'matches' => $matches->map(fn ($match): array => [
                        'source_listing_id' => (int) $match->candidate->payload['source']->id,
                        'candidate_listing_id' => (int) $match->candidate->payload['listing']->id,
                        'candidate_listing' => $match->candidate->payload['listing'],
                        'score' => (int) $match->candidate->payload['score'],
                        'evidence' => (string) $match->candidate->payload['evidence'],
                        'semantic_status' => (string) $match->candidate->payload['semantic_status'],
                        'level' => (string) $match->candidate->payload['band'],
                        'direction' => (string) $match->candidate->payload['direction'],
                        'reasons' => array_values((array) $match->reasons),
                    ])->values()->all(),
                ];
            })
            ->values();
    }

    /**
     * Flatten a result into the flat shape an API resource would consume.
     *
     * @return array<int, array<string, mixed>>
     */
    public function flatten(MatchResult $result): array
    {
        return array_map(fn ($match): array => [
            'source_listing_id' => (int) $match->candidate->payload['source']->id,
            'candidate_listing_id' => (int) $match->candidate->payload['listing']->id,
            'candidate_listing' => $match->candidate->payload['listing'],
            'score' => (int) $match->candidate->payload['score'],
            'evidence' => (string) $match->candidate->payload['evidence'],
            'semantic_status' => (string) $match->candidate->payload['semantic_status'],
            'level' => (string) $match->candidate->payload['band'],
            'direction' => (string) $match->candidate->payload['direction'],
            'reasons' => array_values((array) $match->reasons),
        ], $result->matches);
    }

    /**
     * Apply per-source limits.
     *
     * The shared MatchingService applies its own global limit; this method is
     * exposed for callers that need to cap each group separately.
     *
     * @param  array<int, array{source_listing: MarketplaceListing, matches: array<int, array<string, mixed>>}>  $groups
     * @return array<int, array<string, mixed>>
     */
    public function limitPerSource(array $groups, ?int $perSource = null): array
    {
        $perSource = $perSource ?? $this->resultLimit();

        return array_map(static function (array $group) use ($perSource): array {
            $group['matches'] = array_slice($group['matches'], 0, max(1, $perSource));

            return $group;
        }, $groups);
    }

    public function clampLimit(?int $limit): int
    {
        $min = max(1, (int) $this->config->get('marketplace_matching.min_result_limit', 1));
        $max = max($min, (int) $this->config->get('marketplace_matching.max_result_limit', 50));

        if ($limit === null) {
            return max($min, min($max, $this->resultLimit()));
        }

        return max($min, min($max, $limit));
    }

    private function resultLimit(): int
    {
        return max(1, (int) $this->config->get('marketplace_matching.result_limit', 12));
    }

    private function recommend(
        int $userId,
        string $direction,
        ?int $sourceListingId,
        ?int $limit,
    ): MatchResult {
        if ($userId <= 0) {
            return new MatchResult($this->strategy->key(), [], 0);
        }

        $criteria = [
            'user_id' => $userId,
            'direction' => $direction,
            'per_source_limit' => $this->clampLimit($limit),
        ];

        if ($sourceListingId !== null) {
            $criteria['source_listing_id'] = $sourceListingId;
        }

        // The strategy already caps matches for each source before the shared sort.
        return $this->matching->match($this->strategy, $criteria, PHP_INT_MAX);
    }
}
