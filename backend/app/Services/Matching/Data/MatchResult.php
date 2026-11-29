<?php

namespace App\Services\Matching\Data;

/**
 * The bounded, deterministically ordered result of one matching run.
 */
final class MatchResult
{
    /**
     * @param  array<int, RankedMatch>  $matches
     */
    public function __construct(
        public readonly string $strategy,
        public readonly array $matches,
        public readonly int $limit
    ) {}

    public function count(): int
    {
        return count($this->matches);
    }
}
