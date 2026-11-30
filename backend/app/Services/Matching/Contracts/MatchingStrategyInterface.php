<?php

namespace App\Services\Matching\Contracts;

use App\Services\Matching\Data\MatchCandidate;

/**
 * A matching strategy owns all domain-specific retrieval, eligibility and
 * ranking decisions. The global MatchingService only orchestrates the run.
 */
interface MatchingStrategyInterface
{
    /**
     * Stable strategy identifier, for example "mentor" or "marketplace".
     */
    public function key(): string;

    /**
     * Retrieve candidates and apply all domain eligibility rules.
     *
     * Implementations must be read-only.
     *
     * @param  array<string, mixed>  $criteria
     * @return array<int, MatchCandidate>
     */
    public function candidates(array $criteria): array;

    /**
     * Return a lexicographic rank key. Lower keys sort first.
     *
     * @param  array<string, mixed>  $criteria
     * @return array<int, int|float|string>
     */
    public function rank(MatchCandidate $candidate, array $criteria): array;

    /**
     * Return machine-readable reasons explaining why the candidate matched.
     *
     * @param  array<string, mixed>  $criteria
     * @return array<int, string>
     */
    public function reasons(MatchCandidate $candidate, array $criteria): array;
}
