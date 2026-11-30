<?php

namespace App\Services\Matching\Data;

/**
 * A domain-neutral candidate returned by a matching strategy.
 *
 * The payload is intentionally untyped so the global service can orchestrate
 * matching without importing Mentor or Marketplace Eloquent models.
 */
final class MatchCandidate
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $groupKey,
        public readonly array $payload = []
    ) {}
}
