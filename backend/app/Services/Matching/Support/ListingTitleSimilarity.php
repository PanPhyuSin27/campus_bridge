<?php

namespace App\Services\Matching\Support;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

/**
 * Rule-based title similarity for Marketplace listings.
 *
 * A title is modelled as [qualifiers...] + [head noun]; English noun phrases are
 * head-final. Every title signal is computed once and reduced with max() so the
 * same evidence is never counted twice.
 *
 * Incompatibilities (accessory mismatch, model mismatch, qualifier divergence)
 * are applied as explicit multiplicative penalties, and are reported separately
 * so callers can turn them into hard relevance exclusions.
 *
 * This class performs lexical matching only. It makes no claim of semantic
 * understanding.
 */
final class ListingTitleSimilarity
{
    public function __construct(
        private readonly ListingTextNormalizer $normalizer,
        private readonly MarketplaceMatchLexicons $lexicons,
        private readonly ConfigRepository $config,
    ) {}

    /**
     * Compare two titles.
     *
     * @return array<string, mixed>
     */
    public function compare(?string $titleA, ?string $titleB): array
    {
        $normalizedA = $this->normalizer->normalize($titleA);
        $normalizedB = $this->normalizer->normalize($titleB);

        $tokensA = $this->normalizer->tokenize($normalizedA);
        $tokensB = $this->normalizer->tokenize($normalizedB);

        return $this->compareTokens($tokensA, $tokensB, $normalizedA, $normalizedB);
    }

    /**
     * Compare pre-tokenized titles. Used to avoid re-normalizing the same
     * listing title once per candidate pair.
     *
     * @param  array<int, string>  $tokensA
     * @param  array<int, string>  $tokensB
     * @return array<string, mixed>
     */
    public function compareTokens(
        array $tokensA,
        array $tokensB,
        string $normalizedA,
        string $normalizedB,
        bool $confirmedSameAccessory = false,
    ): array {
        $evidence = $this->config->get('marketplace_matching.title_evidence', []);
        $penalties = $this->config->get('marketplace_matching.penalties', []);

        $burmese = $this->normalizer->containsBurmese($normalizedA)
            || $this->normalizer->containsBurmese($normalizedB);

        $exact = $normalizedA !== '' && $normalizedA === $normalizedB;
        $phrase = $this->isPhraseMatch($normalizedA, $normalizedB, $tokensA, $tokensB);

        $headA = $tokensA === [] ? '' : end($tokensA);
        $headB = $tokensB === [] ? '' : end($tokensB);
        $headAligned = $headA !== '' && $headA === $headB;

        $containment = max(
            $this->containment($tokensA, $tokensB),
            $this->containment($tokensB, $tokensA),
        );

        $jaccardTokens = $this->jaccard($tokensA, $tokensB);
        $jaccard = $burmese
            ? max(
                $jaccardTokens,
                $this->jaccard(
                    $this->normalizer->trigrams($normalizedA),
                    $this->normalizer->trigrams($normalizedB),
                )
            )
            : $jaccardTokens;

        $accessoryMismatch = ! $confirmedSameAccessory && $this->accessoryMismatch($tokensA, $tokensB);
        $modelMismatch = $this->modelMismatch($tokensA, $tokensB);
        $qualifierDivergence = $this->qualifierDivergence($tokensA, $tokensB, $headAligned, $headA);

        $score = $this->rawTitleScore(
            $tokensA,
            $tokensB,
            $evidence,
            $exact,
            $phrase,
            $headAligned,
            $containment,
            $jaccard,
        );

        if ($accessoryMismatch) {
            $score *= (float) ($penalties['accessory_mismatch'] ?? 0.30);
        }

        if ($modelMismatch) {
            $score *= (float) ($penalties['model_mismatch'] ?? 0.30);
        }

        if ($qualifierDivergence) {
            $score *= (float) ($penalties['qualifier_divergence'] ?? 0.45);
        }

        $score = max(0.0, min(1.0, $score));

        return [
            'score' => $score,
            'exact' => $exact,
            'phrase' => $phrase,
            'containment' => $containment,
            'jaccard' => $jaccard,
            'head_aligned' => $headAligned,
            'accessory_mismatch' => $accessoryMismatch,
            'model_mismatch' => $modelMismatch,
            'qualifier_divergence' => $qualifierDivergence,
            // A physical incompatibility is never a valid recommendation.
            'incompatible' => $accessoryMismatch || $modelMismatch,
        ];
    }

    /**
     * @param  array<int, string>  $tokensA
     * @param  array<int, string>  $tokensB
     * @param  array<string, float>  $evidence
     */
    private function rawTitleScore(
        array $tokensA,
        array $tokensB,
        array $evidence,
        bool $exact,
        bool $phrase,
        bool $headAligned,
        float $containment,
        float $jaccard,
    ): float {
        $score = 0.0;

        if ($exact) {
            $score = max($score, (float) ($evidence['exact'] ?? 1.0));
        }

        if ($phrase) {
            $score = max($score, (float) ($evidence['phrase'] ?? 0.95));
        }

        if ($headAligned) {
            $score = max($score, (float) ($evidence['head_noun'] ?? 0.90));
        }

        // "Laptop" ~ "Dell Inspiron 15 Laptop": the shorter generic title is
        // fully absorbed and its noun is the head of the longer title.
        if (! $exact && $containment >= 1.0) {
            $smaller = count($tokensA) <= count($tokensB) ? $tokensA : $tokensB;
            $larger = count($tokensA) <= count($tokensB) ? $tokensB : $tokensA;
            $absorbed = $smaller[0] ?? '';

            if (
                $absorbed !== ''
                && $this->lexicons->isGenericNoun($absorbed)
                && $larger !== []
                && end($larger) === $absorbed
            ) {
                $score = max($score, (float) ($evidence['generic_head_absorbed'] ?? 0.85));
            }
        }

        // Containment where the shared run reaches the head noun.
        if ($containment > 0) {
            $small = min(count($tokensA), count($tokensB));
            $large = max(count($tokensA), count($tokensB));

            if ($containment >= 1.0) {
                $smaller = count($tokensA) <= count($tokensB) ? $tokensA : $tokensB;
                $larger = count($tokensA) <= count($tokensB) ? $tokensB : $tokensA;
                $headAlignedContainment = $smaller !== []
                    && $larger !== []
                    && end($smaller) === end($larger);

                if ($headAlignedContainment) {
                    $leading = count($larger) - count($smaller);
                    $key = $leading <= 1
                        ? 'containment_head_aligned_single_prefix'
                        : 'containment_head_aligned_multi_prefix';

                    $score = max($score, (float) ($evidence[$key] ?? 0.80));
                }
            } else {
                $score = max($score, $containment * ($small / max(1, $large)));
            }
        }

        // Jaccard is only ever a floor for partial overlap.
        $score = max($score, $jaccard);

        return $score;
    }

    /**
     * @param  array<int, string>  $tokensA
     * @param  array<int, string>  $tokensB
     */
    private function isPhraseMatch(
        string $normalizedA,
        string $normalizedB,
        array $tokensA,
        array $tokensB,
    ): bool {
        if ($normalizedA === '' || $normalizedB === '') {
            return false;
        }

        foreach ([[$normalizedA, $normalizedB], [$normalizedB, $normalizedA]] as [$needle, $haystack]) {
            if ($needle === $haystack) {
                continue;
            }

            $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($needle, '/').'(?![\p{L}\p{N}])/u';

            if (preg_match($pattern, $haystack) !== 1) {
                continue;
            }

            // A single-token phrase only counts when it is the head noun of the
            // longer title; otherwise "egg" would phrase-match "egg boiler".
            if (count(explode(' ', $needle)) > 1) {
                return true;
            }

            $longer = count($tokensA) >= count($tokensB) ? $tokensA : $tokensB;

            if ($longer !== [] && end($longer) === $needle) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $needle
     * @param  array<int, string>  $haystack
     */
    private function containment(array $needle, array $haystack): float
    {
        if ($needle === []) {
            return 0.0;
        }

        return count(array_intersect($needle, $haystack)) / count(array_unique($needle));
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

    /**
     * Public wrapper around the model-mismatch rule so descriptions can be
     * checked with exactly the same logic as titles.
     *
     * @param  array<int, string>  $tokensA
     * @param  array<int, string>  $tokensB
     */
    public function modelConflict(array $tokensA, array $tokensB): bool
    {
        return $this->modelMismatch($tokensA, $tokensB);
    }

    /**
     * One title names an accessory and the other does not.
     *
     * Accessory-to-accessory pairs are NOT penalised.
     *
     * @param  array<int, string>  $tokensA
     * @param  array<int, string>  $tokensB
     */
    private function accessoryMismatch(array $tokensA, array $tokensB): bool
    {
        $hasAccessoryA = $this->containsAny($tokensA, fn (string $t): bool => $this->lexicons->isAccessory($t));
        $hasAccessoryB = $this->containsAny($tokensB, fn (string $t): bool => $this->lexicons->isAccessory($t));

        return $hasAccessoryA !== $hasAccessoryB;
    }

    /**
     * Both titles carry a numeric MODEL token, share none, but belong to the
     * same alphabetic family ("iphone 17" vs "iphone 16", "fx991es" vs "fx82ms").
     *
     * Plain measurement quantities are not models: "1m" vs "2m" cable lengths,
     * "16gb" vs "32gb" capacity. Those families are recognised and skipped.
     *
     * @param  array<int, string>  $tokensA
     * @param  array<int, string>  $tokensB
     */
    private function modelMismatch(array $tokensA, array $tokensB): bool
    {
        $modelsA = $this->modelTokens($tokensA);
        $modelsB = $this->modelTokens($tokensB);

        if ($modelsA === [] || $modelsB === [] || array_intersect($modelsA, $modelsB) !== []) {
            return false;
        }

        $familyA = array_values(array_filter(array_map($this->familyOf(...), $modelsA)));
        $familyB = array_values(array_filter(array_map($this->familyOf(...), $modelsB)));

        // Case 1: embedded model identifiers, e.g. "fx991es" vs "fx82ms" -> "fxes".
        if ($familyA !== [] && array_intersect($familyA, $familyB) !== []) {
            return true;
        }

        // Case 2: bare model numbers alongside an otherwise agreeing title,
        // e.g. "iphone 17" vs "iphone 16". If neither side carries an embedded
        // model identifier, the differing number IS the model.
        return $familyA === [] && $familyB === [];
    }

    /**
     * Numeric tokens that behave like a product model: they must carry a letter
     * ("17" is ambiguous, but "fx991es", "t480", "iphone" + "17" are not) OR
     * be a family-bearing numeric.
     *
     * Plain quantities (1m, 2m, 16gb, 500mb) are measurement values, not models.
     *
     * @param  array<int, string>  $tokens
     * @return array<int, string>
     */
    private function modelTokens(array $tokens): array
    {
        $models = [];

        foreach ($tokens as $token) {
            if (preg_match('/\d/', $token) !== 1) {
                continue;
            }

            if ($this->isMeasurementToken($token)) {
                continue;
            }

            $models[] = $token;
        }

        return $models;
    }

    /**
     * A measurement token is a number followed only by a recognised unit.
     */
    private function isMeasurementToken(string $token): bool
    {
        return preg_match(
            '/^\d+(?:\.\d+)?(?:gb|tb|mb|kb|mm|cm|km|m|kg|g|ml|l|w|v|mah|hz|khz|mhz|ghz|inch|in|ft|hr|h|min|pcs|pk)$/u',
            $token
        ) === 1;
    }

    /**
     * Alphabetic family of an embedded model token.
     *
     * The family is the LEADING letter run, so "fx991es" and "fx82ms" both map
     * to "fx", and "t480" / "t470" both map to "t". Empty for a bare number.
     */
    private function familyOf(string $token): string
    {
        return preg_match('/^([a-z]+)/', $token, $m) === 1 ? $m[1] : '';
    }

    /**
     * Same generic head noun, but neither title's qualifiers are shared.
     *
     * "programming handbook" vs "networking handbook" -> divergent.
     * "wooden chair" vs "study desk chair" is also flagged here; that is the
     * documented precision-first trade-off.
     *
     * @param  array<int, string>  $tokensA
     * @param  array<int, string>  $tokensB
     */
    private function qualifierDivergence(
        array $tokensA,
        array $tokensB,
        bool $headAligned,
        string $head,
    ): bool {
        if (! $headAligned || $head === '' || ! $this->lexicons->isGenericNoun($head)) {
            return false;
        }

        $modsA = array_values(array_diff($tokensA, [$head]));
        $modsB = array_values(array_diff($tokensB, [$head]));

        if ($modsA === [] || $modsB === []) {
            return false;
        }

        return array_intersect($modsA, $modsB) === [];
    }

    /**
     * @param  array<int, string>  $tokens
     */
    private function containsAny(array $tokens, callable $predicate): bool
    {
        foreach ($tokens as $token) {
            if ($predicate($token)) {
                return true;
            }
        }

        return false;
    }
}
