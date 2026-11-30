<?php

namespace App\Services\Matching\Data;

/**
 * A candidate paired with its deterministic rank key and recommendation
 * reasons. Lower rank keys sort first.
 */
final class RankedMatch
{
    /**
     * @param  array<int, int|float|string>  $rank
     * @param  array<int, string>  $reasons
     */
    public function __construct(
        public readonly MatchCandidate $candidate,
        public readonly array $rank,
        public readonly array $reasons
    ) {}
}
