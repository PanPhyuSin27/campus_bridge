<?php

namespace Tests\Unit\Services\Matching;

use App\Services\Matching\Contracts\MatchingStrategyInterface;
use App\Services\Matching\Data\MatchCandidate;
use App\Services\Matching\MatchingService;
use PHPUnit\Framework\TestCase;

class MatchingServiceTest extends TestCase
{
    public function test_it_orchestrates_multiple_independent_strategies(): void
    {
        $service = new MatchingService();

        $mentorStrategy = new FakeMatchingStrategy(
            'mentor',
            [
                new MatchCandidate('mentor-2', ['score' => 2]),
                new MatchCandidate('mentor-1', ['score' => 1]),
            ],
            ['mentor-2' => [2], 'mentor-1' => [1]],
            ['mentor-2' => ['second'], 'mentor-1' => ['first']]
        );

        $marketplaceStrategy = new FakeMatchingStrategy(
            'marketplace',
            [
                new MatchCandidate('listing-1', ['priority' => 1]),
                new MatchCandidate('listing-2', ['priority' => 2]),
            ],
            ['listing-1' => [1], 'listing-2' => [2]],
            ['listing-1' => ['category_match'], 'listing-2' => ['recent']]
        );

        $mentorResult = $service->match($mentorStrategy, ['learner_id' => 7], 10);
        $marketplaceResult = $service->match($marketplaceStrategy, ['requester_id' => 7], 10);

        $this->assertSame('mentor', $mentorResult->strategy);
        $this->assertSame(['mentor-1', 'mentor-2'], $this->groupKeys($mentorResult->matches));
        $this->assertSame(['first'], $mentorResult->matches[0]->reasons);

        $this->assertSame('marketplace', $marketplaceResult->strategy);
        $this->assertSame(
            ['listing-1', 'listing-2'],
            $this->groupKeys($marketplaceResult->matches)
        );
        $this->assertSame(['category_match'], $marketplaceResult->matches[0]->reasons);
    }

    public function test_it_applies_the_limit_after_ranking(): void
    {
        $service = new MatchingService();

        $strategy = new FakeMatchingStrategy(
            'mentor',
            [
                new MatchCandidate('d'),
                new MatchCandidate('b'),
                new MatchCandidate('a'),
                new MatchCandidate('c'),
            ],
            ['a' => [3], 'b' => [1], 'c' => [4], 'd' => [2]],
            []
        );

        $result = $service->match($strategy, [], 2);

        $this->assertSame(2, $result->count());
        $this->assertSame(['b', 'd'], $this->groupKeys($result->matches));
        $this->assertSame(2, $result->limit);
    }

    public function test_it_breaks_rank_ties_by_group_key(): void
    {
        $service = new MatchingService();

        $strategy = new FakeMatchingStrategy(
            'mentor',
            [new MatchCandidate('b'), new MatchCandidate('a')],
            ['a' => [1], 'b' => [1]],
            []
        );

        $result = $service->match($strategy);

        $this->assertSame(['a', 'b'], $this->groupKeys($result->matches));
    }

    public function test_it_returns_no_matches_when_the_limit_is_zero(): void
    {
        $service = new MatchingService();

        $strategy = new FakeMatchingStrategy(
            'mentor',
            [new MatchCandidate('a')],
            ['a' => [1]],
            []
        );

        $result = $service->match($strategy, [], 0);

        $this->assertSame(0, $result->count());
    }

    /**
     * @param  array<int, \App\Services\Matching\Data\RankedMatch>  $matches
     * @return array<int, string>
     */
    private function groupKeys(array $matches): array
    {
        return array_map(
            fn ($match): string => $match->candidate->groupKey,
            $matches
        );
    }
}

final class FakeMatchingStrategy implements MatchingStrategyInterface
{
    /**
     * @param  array<int, MatchCandidate>  $candidates
     * @param  array<string, array<int, int|float|string>>  $ranks
     * @param  array<string, array<int, string>>  $reasons
     */
    public function __construct(
        private readonly string $key,
        private readonly array $candidates,
        private readonly array $ranks,
        private readonly array $reasons
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function candidates(array $criteria): array
    {
        return $this->candidates;
    }

    public function rank(MatchCandidate $candidate, array $criteria): array
    {
        return $this->ranks[$candidate->groupKey];
    }

    public function reasons(MatchCandidate $candidate, array $criteria): array
    {
        return $this->reasons[$candidate->groupKey] ?? [];
    }
}
