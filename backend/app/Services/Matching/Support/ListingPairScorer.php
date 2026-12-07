<?php

namespace App\Services\Matching\Support;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

/**
 * Full weighted listing-pair scorer.
 *
 * This is the single production implementation of the Marketplace matching
 * formula. The evaluation harness loads this exact class so measurements can
 * never diverge from behaviour.
 *
 * Formula:
 *
 *   raw  = (T*Wt + C*Wc + D*Wd) / 100
 *
 *   T : title similarity (0..1)          — ListingTitleSimilarity
 *   C : 1 when categories match, else 0  — hard gate for this MVP
 *   D : description Jaccard (0..1)       — support only
 *
 * Adjustments:
 *   - Missing description on either side: the description weight is dropped and
 *     redistributed over title + category, so a missing description never
 *     lowers a score.
 *   - Description is removed from the sum when T is below the configured
 *     "description_requires_title" level, so prose alone cannot qualify a pair.
 *
 * Relevance gates (any of these excludes the pair regardless of score):
 *   - title evidence at or below min_title_score
 *   - category mismatch (when require_same_category is enabled)
 *   - the only shared tokens are generic nouns
 *   - an accessory / model incompatibility was detected
 */
final class ListingPairScorer
{
    public const BAND_STRONG = 'strong';

    public const BAND_GOOD = 'good';

    public const BAND_EXCLUDED = 'excluded';

    public function __construct(
        private readonly ListingTextNormalizer $normalizer,
        private readonly ListingTitleSimilarity $titleSimilarity,
        private readonly MarketplaceMatchLexicons $lexicons,
        private readonly ConfigRepository $config,
    ) {}

    /**
     * Score a source/candidate pair.
     *
     * @return array{
     *     score: int,
     *     band: string,
     *     eligible: bool,
     *     reasons: array<int, string>,
     *     title_score: float,
     *     category_score: float,
     *     description_score: float,
     *     incompatibility: ?string
     * }
     */
    public function score(
        ?string $sourceTitle,
        ?string $sourceDescription,
        int $sourceCategoryId,
        ?string $candidateTitle,
        ?string $candidateDescription,
        int $candidateCategoryId,
        bool $confirmedSameAccessory = false,
    ): array {
        $sourceNormalized = $this->normalizer->normalize($sourceTitle);
        $candidateNormalized = $this->normalizer->normalize($candidateTitle);

        $sourceTokens = $this->normalizer->tokenize($sourceNormalized);
        $candidateTokens = $this->normalizer->tokenize($candidateNormalized);

        return $this->scoreTokens(
            $sourceTokens,
            $sourceNormalized,
            $sourceDescription,
            $sourceCategoryId,
            $candidateTokens,
            $candidateNormalized,
            $candidateDescription,
            $candidateCategoryId,
            $confirmedSameAccessory,
        );
    }

    /**
     * Score using already-normalized titles (avoids re-normalizing titles that
     * are compared against many candidates).
     *
     * @param  array<int, string>  $sourceTokens
     * @param  array<int, string>  $candidateTokens
     * @return array<string, mixed>
     */
    public function scoreTokens(
        array $sourceTokens,
        string $sourceNormalized,
        ?string $sourceDescription,
        int $sourceCategoryId,
        array $candidateTokens,
        string $candidateNormalized,
        ?string $candidateDescription,
        int $candidateCategoryId,
        bool $confirmedSameAccessory = false,
    ): array {
        $title = $this->titleSimilarity->compareTokens(
            $sourceTokens,
            $candidateTokens,
            $sourceNormalized,
            $candidateNormalized,
            $confirmedSameAccessory,
        );

        $titleScore = (float) $title['score'];
        $categoryScore = $sourceCategoryId === $candidateCategoryId ? 1.0 : 0.0;

        $descriptionPresent = $this->hasDescription($sourceDescription)
            && $this->hasDescription($candidateDescription);

        $descriptionScore = $descriptionPresent
            ? $this->descriptionSimilarity($sourceDescription, $candidateDescription)
            : 0.0;

        [$titleWeight, $categoryWeight, $descriptionWeight] = $this->weights();

        if (! $descriptionPresent) {
            $sum = $titleWeight + $categoryWeight;
            $titleWeight = $sum > 0 ? $titleWeight / $sum * 100 : 0.0;
            $categoryWeight = $sum > 0 ? $categoryWeight / $sum * 100 : 0.0;
            $descriptionWeight = 0.0;
        }

        $raw = ($titleScore * $titleWeight
            + $categoryScore * $categoryWeight
            + $descriptionScore * $descriptionWeight) / 100.0;

        // Description may support an existing title match, never create one.
        if ($descriptionPresent && $titleScore < $this->descriptionTitleRequirement()) {
            $sum = $titleWeight + $categoryWeight;
            $raw = $sum > 0
                ? ($titleScore * $titleWeight + $categoryScore * $categoryWeight) / $sum
                : 0.0;
        }

        $points = (int) round($raw * 100);

        $reasons = $this->buildReasons($title, $categoryScore, $descriptionScore);

        $incompatibility = $this->incompatibility($title);

        // Conflicting model identifiers that appear only in the descriptions
        // still describe two different products ("Casio FX-991ES" vs
        // "Casio FX-82MS"). Titles alone cannot see this.
        if ($incompatibility === null && $descriptionPresent) {
            if ($this->descriptionModelConflict(
                $sourceDescription,
                $candidateDescription,
                $sourceTokens,
                $candidateTokens,
            )) {
                $incompatibility = 'model_mismatch';
            }
        }

        $genericOnly = $this->isGenericNonsense($sourceTokens, $candidateTokens, $title);

        $eligible = $incompatibility === null
            && ! $genericOnly
            && $titleScore > $this->minTitleScore()
            && (! $this->requiresSameCategory() || $categoryScore > 0);

        $band = $this->bandFor($points, $eligible);

        return [
            'score' => $points,
            'band' => $band,
            'eligible' => $eligible,
            'reasons' => $reasons,
            'title_score' => round($titleScore, 4),
            'category_score' => $categoryScore,
            'description_score' => round($descriptionScore, 4),
            'incompatibility' => $incompatibility,
        ];
    }

    public function bandFor(int $points, bool $eligible): string
    {
        if (! $eligible) {
            return self::BAND_EXCLUDED;
        }

        if ($points >= $this->strongThreshold()) {
            return self::BAND_STRONG;
        }

        if ($points >= $this->goodThreshold()) {
            return self::BAND_GOOD;
        }

        return self::BAND_EXCLUDED;
    }

    /**
     * @return array<int, string>
     */
    public function reasonsFor(?string $sourceTitle, ?string $candidateTitle): array
    {
        $title = $this->titleSimilarity->compare($sourceTitle, $candidateTitle);

        return $this->buildReasons($title, 1.0, 0.0);
    }

    /**
     * @param  array<string, mixed>  $title
     * @return array<int, string>
     */
    private function buildReasons(array $title, float $categoryScore, float $descriptionScore): array
    {
        $reasons = [];

        if ($title['exact'] === true) {
            $reasons[] = 'exact_title';
        } elseif ($title['phrase'] === true) {
            $reasons[] = 'phrase_match';
        } elseif ($title['head_aligned'] === true) {
            $reasons[] = 'same_head_noun';
        }

        if ($title['jaccard'] > 0.0 || $title['containment'] > 0.0) {
            $reasons[] = 'shared_terms';
        }

        if ($categoryScore > 0) {
            $reasons[] = 'same_category';
        }

        if ($descriptionScore > 0.0) {
            $reasons[] = 'similar_description';
        }

        return array_values(array_unique($reasons));
    }

    /**
     * @param  array<string, mixed>  $title
     */
    private function incompatibility(array $title): ?string
    {
        if ($title['accessory_mismatch'] === true) {
            return 'accessory_mismatch';
        }

        if ($title['model_mismatch'] === true) {
            return 'model_mismatch';
        }

        return null;
    }

    /**
     * True when the only shared tokens are generic category nouns and no other
     * title evidence exists.
     *
     * Also true when one side is a single token that appears only as a MODIFIER
     * of the other title ("egg" inside "egg boiler"): a modifier is not the
     * subject the listing is about.
     *
     * @param  array<int, string>  $sourceTokens
     * @param  array<int, string>  $candidateTokens
     * @param  array<string, mixed>  $title
     */
    private function isGenericNonsense(array $sourceTokens, array $candidateTokens, array $title): bool
    {
        $shared = array_values(array_intersect($sourceTokens, $candidateTokens));

        if ($shared === []) {
            return true;
        }

        if ($title['exact'] === true || $title['phrase'] === true) {
            return false;
        }

        // A shared head-aligned containment is real evidence.
        if ($title['containment'] >= 1.0 && $title['head_aligned'] === true) {
            return false;
        }

        // Single-token title fully absorbed by the other: only a subject match
        // when the absorbed token is the HEAD noun of the longer title.
        if ($title['containment'] >= 1.0 && min(count($sourceTokens), count($candidateTokens)) === 1) {
            return $title['head_aligned'] !== true;
        }

        foreach ($shared as $token) {
            if (! $this->lexicons->isGenericNoun($token)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Conflicting model identifiers that appear only in descriptions.
     *
     * Example: "Casio FX-991ES" vs "Casio FX-82MS" where both titles are just
     * "Calculator". The comparison uses each side's description tokens MINUS the
     * title tokens, so a model already established in the titles never triggers
     * a false conflict.
     */
    private function descriptionModelConflict(
        ?string $descriptionA,
        ?string $descriptionB,
        array $sourceTokens,
        array $candidateTokens,
    ): bool {
        $descriptionOnlyA = array_values(array_diff($this->normalizer->tokens($descriptionA), $sourceTokens));
        $descriptionOnlyB = array_values(array_diff($this->normalizer->tokens($descriptionB), $candidateTokens));

        return $this->titleSimilarity->modelConflict($descriptionOnlyA, $descriptionOnlyB);
    }

    private function descriptionSimilarity(?string $descriptionA, ?string $descriptionB): float
    {
        $tokens = $this->jaccard(
            $this->normalizer->tokens($descriptionA),
            $this->normalizer->tokens($descriptionB),
        );

        if (
            $this->normalizer->containsBurmese($descriptionA)
            || $this->normalizer->containsBurmese($descriptionB)
        ) {
            $tokens = max($tokens, $this->jaccard(
                $this->normalizer->trigrams($descriptionA),
                $this->normalizer->trigrams($descriptionB),
            ));
        }

        return $tokens;
    }

    /**
     * @param  array<int, string>  $a
     * @param  array<int, string>  $b
     */
    private function jaccard(array $a, array $b): float
    {
        if ($a === [] || $b === []) {
            return 0.0;
        }

        $intersection = count(array_intersect($a, $b));
        $union = count(array_unique(array_merge($a, $b)));

        return $union === 0 ? 0.0 : $intersection / $union;
    }

    private function hasDescription(?string $description): bool
    {
        return $description !== null && trim($description) !== '';
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private function weights(): array
    {
        $weights = $this->config->get('marketplace_matching.weights', []);

        return [
            (float) ($weights['title'] ?? 50),
            (float) ($weights['category'] ?? 30),
            (float) ($weights['description'] ?? 20),
        ];
    }

    private function strongThreshold(): int
    {
        return (int) $this->config->get('marketplace_matching.thresholds.strong', 80);
    }

    private function goodThreshold(): int
    {
        return (int) $this->config->get('marketplace_matching.thresholds.good', 60);
    }

    private function minTitleScore(): float
    {
        return (float) $this->config->get('marketplace_matching.gates.min_title_score', 0.05);
    }

    private function descriptionTitleRequirement(): float
    {
        return (float) $this->config->get('marketplace_matching.gates.description_requires_title', 0.60);
    }

    private function requiresSameCategory(): bool
    {
        return (bool) $this->config->get('marketplace_matching.gates.require_same_category', true);
    }
}
