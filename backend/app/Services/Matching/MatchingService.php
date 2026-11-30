<?php

namespace App\Services\Matching;

use App\Services\Matching\Contracts\MatchingStrategyInterface;
use App\Services\Matching\Data\MatchResult;
use App\Services\Matching\Data\RankedMatch;

/**
 * Global, domain-neutral matching orchestrator.
 *
 * Domain strategies own retrieval, eligibility and ranking. This service
 * applies the deterministic ordering and the result limit so every consumer
 * gets the same behaviour without duplicating orchestration code.
 */
final class MatchingService
{
    /**
     * @param  array<string, mixed>  $criteria
     */
    public function match(
        MatchingStrategyInterface $strategy,
        array $criteria = [],
        int $limit = 6
    ): MatchResult {
        $limit = max(0, $limit);

        $ranked = [];

        foreach ($strategy->candidates($criteria) as $candidate) {
            $ranked[] = new RankedMatch(
                $candidate,
                $strategy->rank($candidate, $criteria),
                $strategy->reasons($candidate, $criteria)
            );
        }

        usort($ranked, [$this, 'compare']);

        return new MatchResult(
            $strategy->key(),
            array_slice($ranked, 0, $limit),
            $limit
        );
    }

    private function compare(RankedMatch $left, RankedMatch $right): int
    {
        $length = max(count($left->rank), count($right->rank));

        for ($index = 0; $index < $length; $index++) {
            $leftValue = $left->rank[$index] ?? null;
            $rightValue = $right->rank[$index] ?? null;

            if ($leftValue == $rightValue) {
                continue;
            }

            return $leftValue <=> $rightValue;
        }

        // The strategy rank should already be unique, but this keeps the
        // result stable if two candidates deliberately share a rank key.
        return strcmp($left->candidate->groupKey, $right->candidate->groupKey);
    }
}
