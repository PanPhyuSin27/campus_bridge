<?php

namespace App\Services\Matching\Strategies;

use App\Models\ListingRequest;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\Matching\Contracts\MatchingStrategyInterface;
use App\Services\Matching\Data\MatchCandidate;
use App\Services\Matching\Support\CosineSimilarity;
use App\Services\Matching\Support\HybridListingPairScorer;
use App\Services\Matching\Support\SemanticSimilarityService;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\Eloquent\Builder;

/**
 * Marketplace two-way recommendation strategy.
 *
 * Direction A: my Wanted listings   -> other users' Sale / Donation listings.
 * Direction B: my Sale / Donation   -> other users' Wanted listings.
 *
 * Eligibility is applied twice:
 *   - source listings must belong to the caller and be requestable;
 *   - candidate listings must belong to someone else, be of the opposite
 *     listing type and share the source category.
 *
 * The strategy is strictly READ-ONLY. It never creates requests, offers,
 * reservations or transactions.
 *
 * Bounded retrieval: candidates are filtered and ordered in SQL before a hard
 * limit is applied. A bounded window can therefore miss very old eligible
 * listings — this is intentional and documented.
 */
final class MarketplaceMatchingStrategy implements MatchingStrategyInterface
{
    public const DIRECTION_REQUEST_ITEM = 'request_item';

    public const DIRECTION_OFFER_ITEM = 'offer_item';

    public const DIRECTION_BOTH = 'both';

    /** Statuses that may still be acted on. */
    private const ELIGIBLE_STATUSES = ['pending', 'active'];

    /** Request statuses that block re-requesting the same listing. */
    private const BLOCKING_REQUEST_STATUSES = ['pending', 'accepted'];

    public function __construct(
        private readonly HybridListingPairScorer $scorer,
        private readonly SemanticSimilarityService $semantic,
        private readonly ConfigRepository $config,
        private readonly Gate $gate,
    ) {}

    public function key(): string
    {
        return 'marketplace';
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @return array<int, MatchCandidate>
     */
    public function candidates(array $criteria): array
    {
        $userId = (int) ($criteria['user_id'] ?? 0);

        if ($userId <= 0) {
            return [];
        }

        $viewer = $criteria['viewer'] ?? User::query()->find($userId);
        if (! $viewer instanceof User || (int) $viewer->id !== $userId || $viewer->role !== 'student') {
            return [];
        }

        $visibility = $this->gate->forUser($viewer);
        if ($visibility->denies('viewAny', MarketplaceListing::class)) {
            return [];
        }

        $direction = (string) ($criteria['direction'] ?? self::DIRECTION_BOTH);
        $sourceId = isset($criteria['source_listing_id']) ? (int) $criteria['source_listing_id'] : null;
        $limit = $this->candidateLimit();
        $perSource = $this->perSourceLimit($criteria);

        $selectedSources = $criteria['sources'] ?? null;
        $sources = $selectedSources ?? $this->eligibleSources($userId, $direction)
            ->when($sourceId !== null, fn (Builder $query) => $query->whereKey($sourceId))
            ->get()->all();

        if ($sources === []) {
            return [];
        }

        $blockedIds = $this->blockedListingIds($userId);
        [$blockedPairs, $browseBuyers] = $this->transactionExclusions(array_column($sources, 'id'));
        $candidatePools = [];
        $groups = [];

        foreach ($sources as $source) {
            if ((int) $source->user_id !== $userId
                || ! in_array($source->status, self::ELIGIBLE_STATUSES, true)
                || ! in_array($source->listing_type, $this->sourceTypes($direction), true)
                || ($sourceId !== null && (int) $source->id !== $sourceId)
                || $visibility->denies('view', $source)) {
                continue;
            }

            // Sale and Donation sources use the same Wanted candidate query.
            $poolKey = $source->category_id.':'.$this->directionFor($source);
            $pool = $candidatePools[$poolKey] ??= $this->candidatePool(
                $source, $userId, $blockedIds, $limit, $selectedSources === null,
            );
            $pairs = $this->compatibleCandidates(
                $source, $pool, $visibility, $blockedPairs[$source->id] ?? [], $browseBuyers[$source->id] ?? [],
            );
            if ($pairs !== []) {
                $groups[] = ['source' => $source, 'pairs' => $pairs];
            }
        }

        $aiEnabled = $this->semantic->enabled();
        $vectors = $aiEnabled ? $this->semantic->embeddings($this->titles($groups)) : [];
        $candidates = [];

        foreach ($groups as $group) {
            $source = $group['source'];
            $sourceVector = $vectors === [] ? null : ($vectors[SemanticSimilarityService::titleKey($source->title)] ?? null);
            $matches = [];

            foreach ($group['pairs'] as $pair) {
                $listing = $pair['listing'];
                $candidateVector = $sourceVector === null ? null : ($vectors[SemanticSimilarityService::titleKey($listing->title)] ?? null);
                $cosine = $sourceVector !== null && $candidateVector !== null
                    ? CosineSimilarity::between($sourceVector, $candidateVector)
                    : null;
                $score = $this->scorer->decide($pair['rule'], $cosine);
                if ($score === null) {
                    continue;
                }

                $matches[] = new MatchCandidate(
                    groupKey: $source->id.':'.$listing->id,
                    payload: [
                        ...$score,
                        'source' => $source,
                        'listing' => $listing,
                        'direction' => $this->directionFor($source),
                        'semantic_status' => ! $aiEnabled ? 'disabled' : ($cosine === null ? 'rule_fallback' : 'evaluated'),
                    ],
                );
            }

            usort($matches, fn (MatchCandidate $left, MatchCandidate $right): int => $this->rank($left, []) <=> $this->rank($right, []));
            array_push($candidates, ...array_slice($matches, 0, $perSource));
        }

        return $candidates;
    }

    /**
     * Lexicographic rank: highest score, newest candidate, then stable id.
     *
     * @param  array<string, mixed>  $criteria
     * @return array<int, int|string>
     */
    public function rank(MatchCandidate $candidate, array $criteria): array
    {
        $payload = $candidate->payload;

        $newest = -(int) ($payload['listing']->created_at?->getTimestamp() ?? 0);
        $stableId = -(int) $payload['listing']->id;

        if (($payload['evidence'] ?? null) === 'semantic') {
            // A separate tier keeps cosine and rule points on their own scales.
            return [1, -(int) round($payload['semantic_similarity'] * 1_000_000), $newest, $stableId];
        }

        return [-(int) $payload['score'], $newest, $stableId, 0];
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @return array<int, string>
     */
    public function reasons(MatchCandidate $candidate, array $criteria): array
    {
        $reasons = $candidate->payload['reasons'] ?? [];

        return is_array($reasons) ? array_values($reasons) : [];
    }

    /**
     * Eligible source listings owned by the caller.
     *
     * @return Builder<MarketplaceListing>
     */
    public function eligibleSources(int $userId, string $direction): Builder
    {
        return MarketplaceListing::query()
            ->where('user_id', $userId)
            ->whereIn('status', self::ELIGIBLE_STATUSES)
            ->whereHas('user', fn (Builder $owner): Builder => $owner->where('status', 'active')->where('role', 'student'))
            ->whereIn('listing_type', $this->sourceTypes($direction))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * @param  Builder<ListingRequest>  $blockedIds
     * @return list<MarketplaceListing>
     */
    private function candidatePool(
        MarketplaceListing $source,
        int $userId,
        Builder $blockedIds,
        int $limit,
        bool $loadRelations,
    ): array {
        $query = $this->eligibleCandidates($source, $userId, $blockedIds)
            ->when($loadRelations, fn (Builder $query) => $query->with(['user:id,name', 'category:id,name']));

        $this->applyCandidateOrdering($query);

        return $query->limit($limit)->get()->all();
    }

    public function pairIsEligible(MarketplaceListing $source, MarketplaceListing $candidate, User $viewer, User $candidateOwner): bool
    {
        $visibility = $this->gate->forUser($viewer);
        $reverseVisibility = $this->gate->forUser($candidateOwner);
        if ($visibility->denies('viewAny', MarketplaceListing::class)
            || $visibility->denies('view', $source)
            || $reverseVisibility->denies('viewAny', MarketplaceListing::class)
            || $reverseVisibility->denies('view', $candidate)
            || $reverseVisibility->denies('view', $source)
            || ! $this->eligibleSources((int) $viewer->id, self::DIRECTION_BOTH)->whereKey($source->id)->exists()
            || ! $this->eligibleCandidates($source, (int) $viewer->id, $this->blockedListingIds((int) $viewer->id))
                ->whereKey($candidate->id)->exists()) {
            return false;
        }

        [$blockedPairs, $browseBuyers] = $this->transactionExclusions([(int) $source->id]);

        return $this->allowsCandidate(
            $candidate, $visibility, $blockedPairs[$source->id] ?? [], $browseBuyers[$source->id] ?? [],
        );
    }

    /**
     * @param  Builder<ListingRequest>  $blockedIds
     * @return Builder<MarketplaceListing>
     */
    private function eligibleCandidates(MarketplaceListing $source, int $userId, Builder $blockedIds): Builder
    {
        return MarketplaceListing::query()
            ->where('user_id', '!=', $userId)
            ->whereHas('user', fn (Builder $owner): Builder => $owner->where('status', 'active')->where('role', 'student'))
            ->whereIn('status', self::ELIGIBLE_STATUSES)
            ->whereIn('listing_type', $this->candidateTypesForSource($source))
            ->where('category_id', $source->category_id)
            ->whereNotIn('id', $blockedIds);
    }

    /**
     * @param  list<MarketplaceListing>  $candidates
     * @return list<array{listing: MarketplaceListing, rule: array{score: int, band: string, reasons: list<string>, incompatibility: ?string}}>
     */
    private function compatibleCandidates(
        MarketplaceListing $source,
        array $candidates,
        Gate $visibility,
        array $blockedCandidates,
        array $browseBuyers,
    ): array {
        $results = [];

        foreach ($candidates as $candidate) {
            if (! $this->allowsCandidate($candidate, $visibility, $blockedCandidates, $browseBuyers)) {
                continue;
            }

            $rule = $this->scorer->prepare(
                $source->title,
                $source->description,
                (int) $source->category_id,
                $candidate->title,
                $candidate->description,
                (int) $candidate->category_id,
                $source->listing_type === 'wanted',
            );
            if ($rule['incompatibility'] === null) {
                $results[] = ['listing' => $candidate, 'rule' => $rule];
            }
        }

        return $results;
    }

    private function allowsCandidate(
        MarketplaceListing $candidate,
        Gate $visibility,
        array $blockedCandidates,
        array $browseBuyers,
    ): bool {
        return ! isset($blockedCandidates[$candidate->id])
            && ($candidate->listing_type !== 'wanted' || ! isset($browseBuyers[$candidate->user_id]))
            && $visibility->allows('view', $candidate);
    }

    /**
     * @return array<int, string>
     */
    private function sourceTypes(string $direction): array
    {
        return match ($direction) {
            self::DIRECTION_REQUEST_ITEM => ['wanted'],
            self::DIRECTION_OFFER_ITEM => ['sale', 'donation'],
            default => ['wanted', 'sale', 'donation'],
        };
    }

    /**
     * @return array<int, string>
     */
    private function candidateTypesForSource(MarketplaceListing $source): array
    {
        return match ($source->listing_type) {
            'wanted' => ['sale', 'donation'],
            'sale', 'donation' => ['wanted'],
            default => [],
        };
    }

    private function directionFor(MarketplaceListing $source): string
    {
        return $source->listing_type === 'wanted'
            ? self::DIRECTION_REQUEST_ITEM
            : self::DIRECTION_OFFER_ITEM;
    }

    /**
     * Browse requests block the same buyer across all their Wanted sources.
     *
     * @return Builder<ListingRequest>
     */
    private function blockedListingIds(int $userId): Builder
    {
        return ListingRequest::query()->browse()
            ->where('requester_id', $userId)
            ->whereIn('status', self::BLOCKING_REQUEST_STATUSES)
            ->select('listing_id');
    }

    /**
     * @param  list<int>  $sourceIds
     * @return array{array<int, array<int, true>>, array<int, array<int, true>>}
     */
    private function transactionExclusions(array $sourceIds): array
    {
        $pairs = [];
        $browseBuyers = [];
        $requests = ListingRequest::query()->touching($sourceIds)
            ->whereIn('status', self::BLOCKING_REQUEST_STATUSES)
            ->get(['intent', 'listing_id', 'source_listing_id', 'requester_id']);

        foreach ($requests as $request) {
            if ($request->isMatched()) {
                $pairs[$request->source_listing_id][$request->listing_id] = true;
                $pairs[$request->listing_id][$request->source_listing_id] = true;
            } else {
                $browseBuyers[$request->listing_id][$request->requester_id] = true;
            }
        }

        return [$pairs, $browseBuyers];
    }

    private function applyCandidateOrdering(Builder $query): void
    {
        // Deterministic ordering in SQL before the limit: newest first, then a
        // stable id tie-breaker.
        $query->orderByDesc('created_at')->orderByDesc('id');
    }

    private function candidateLimit(): int
    {
        return max(1, (int) $this->config->get('marketplace_matching.candidate_limit', 300));
    }

    /**
     * Maximum matches retained per source listing.
     *
     * @param  array<string, mixed>  $criteria
     */
    private function perSourceLimit(array $criteria): int
    {
        if (isset($criteria['per_source_limit'])) {
            return max(1, (int) $criteria['per_source_limit']);
        }

        return max(1, (int) $this->config->get('marketplace_matching.result_limit', 12));
    }

    /**
     * @param  list<array{source: MarketplaceListing, pairs: list<array{listing: MarketplaceListing, rule: array<string, mixed>}>}>  $groups
     * @return iterable<string>
     */
    private function titles(array $groups): iterable
    {
        foreach ($groups as $group) {
            yield $group['source']->title;
        }
        foreach ($groups as $group) {
            foreach ($group['pairs'] as $pair) {
                yield $pair['listing']->title;
            }
        }
    }
}
