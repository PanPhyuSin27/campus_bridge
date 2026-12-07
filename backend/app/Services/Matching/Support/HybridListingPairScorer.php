<?php

namespace App\Services\Matching\Support;

final class HybridListingPairScorer
{
    public function __construct(
        private readonly ListingPairScorer $rules,
        private readonly MarketplaceProductCompatibility $compatibility,
    ) {}

    /**
     * The caller checks database eligibility before preparing the pair.
     *
     * @return array{score: int, band: string, reasons: list<string>, incompatibility: ?string}
     */
    public function prepare(
        string $sourceTitle,
        ?string $sourceDescription,
        int $sourceCategory,
        string $candidateTitle,
        ?string $candidateDescription,
        int $candidateCategory,
        bool $sourceIsWanted,
    ): array {
        $compatibility = $sourceIsWanted
            ? $this->compatibility->assess($sourceTitle, $sourceDescription, $candidateTitle, $candidateDescription)
            : $this->compatibility->assess($candidateTitle, $candidateDescription, $sourceTitle, $sourceDescription);
        $rule = $this->rules->score(
            $sourceTitle, $sourceDescription, $sourceCategory,
            $candidateTitle, $candidateDescription, $candidateCategory,
            $compatibility['confirmed_same_accessory'],
        );
        $conflict = $compatibility['conflict'] ?? $rule['incompatibility'];
        if ($sourceCategory !== $candidateCategory) {
            $conflict = 'category_mismatch';
        }
        if ($conflict !== null) {
            $rule['band'] = ListingPairScorer::BAND_EXCLUDED;
        } elseif ($this->compatibility->bilingualSynonym($sourceTitle, $candidateTitle)) {
            $rule['score'] = max($rule['score'], (int) config('marketplace_matching.thresholds.good', 60));
            $rule['band'] = $this->rules->bandFor($rule['score'], true);
            $rule['reasons'][] = 'bilingual_synonym';
        }

        return [
            'score' => $rule['score'], 'band' => $rule['band'],
            'reasons' => $rule['reasons'], 'incompatibility' => $conflict,
        ];
    }

    /**
     * @param  array{score: int, band: string, reasons: list<string>, incompatibility: ?string}  $rule
     * @return ?array{score: int, band: string, reasons: list<string>, evidence: string, semantic_similarity: ?float}
     */
    public function decide(array $rule, ?float $similarity): ?array
    {
        if ($rule['incompatibility'] !== null) {
            return null;
        }

        $lexical = $rule['band'] !== ListingPairScorer::BAND_EXCLUDED;
        $threshold = (float) config('marketplace_matching.ai.threshold')
            + max(0.0, (float) config('marketplace_matching.ai.borderline_margin'));
        $semantic = $similarity !== null && is_finite($similarity) && $similarity >= $threshold;
        if (! $lexical && ! $semantic) {
            return null;
        }

        return [
            'score' => $rule['score'],
            'band' => $lexical ? $rule['band'] : ListingPairScorer::BAND_GOOD,
            'reasons' => $semantic ? [...$rule['reasons'], 'semantic_similarity'] : $rule['reasons'],
            'evidence' => $lexical ? ($semantic ? 'both' : 'lexical') : 'semantic',
            'semantic_similarity' => $semantic ? $similarity : null,
        ];
    }
}
