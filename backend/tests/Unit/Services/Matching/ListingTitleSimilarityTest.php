<?php

namespace Tests\Unit\Services\Matching;

use App\Services\Matching\Support\ListingPairScorer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ListingTitleSimilarityTest extends TestCase
{
    private ListingPairScorer $scorer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scorer = $this->app->make(ListingPairScorer::class);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function relevanceCases(): array
    {
        return [
            'Laptop vs Dell Laptop' => ['Laptop', 'Dell Laptop', true],
            'Laptop vs Laptop Charger' => ['Laptop', 'Laptop Charger', false],
            'Laptop Charger vs Dell Laptop Charger' => ['Laptop Charger', 'Dell Laptop Charger', true],
            'Calculator vs Casio Calculator' => ['Calculator', 'Casio Calculator', true],
            'Calculator vs Calculator Case' => ['Calculator', 'Calculator Case', false],
            'Scientific Calculator vs Casio Scientific Calculator' => [
                'Scientific Calculator', 'Casio Scientific Calculator', true,
            ],
            'iPhone 17 vs iPhone 16' => ['iPhone 17', 'iPhone 16', false],
            'iPhone 17 vs iPhone 17 Case' => ['iPhone 17', 'iPhone 17 Case', false],
            'iPhone 17 vs iPhone 17 Pro Max' => ['iPhone 17', 'iPhone 17 Pro Max', true],
            'Programming Handbook vs Networking Handbook' => [
                'Programming Handbook', 'Networking Handbook', false,
            ],
            'Physics Textbook vs Chemistry Textbook' => [
                'Physics Textbook', 'Chemistry Textbook', false,
            ],
            'Exact title' => ['Dell Inspiron 15 Laptop', 'Dell Inspiron 15 Laptop', true],
            'Word order' => ['DDR4 RAM 8GB', '8GB DDR4 RAM', true],
            'Brand prefix' => ['ThinkPad T480', 'Lenovo ThinkPad T480', true],
            'Different categories of item' => ['Laptop', 'Physics Textbook', false],
        ];
    }

    #[DataProvider('relevanceCases')]
    public function test_relevance_cases(string $source, string $candidate, bool $shouldMatch): void
    {
        // Same category keeps the category gate satisfied so the assertion is
        // genuinely about title evidence.
        $result = $this->scorer->score($source, null, 1, $candidate, null, 1);

        $matched = in_array($result['band'], ['strong', 'good'], true);

        $this->assertSame(
            $shouldMatch,
            $matched,
            sprintf(
                '"%s" vs "%s" scored %d (%s), title=%.2f',
                $source,
                $candidate,
                $result['score'],
                $result['band'],
                $result['title_score'],
            ),
        );
    }

    public function test_documented_precision_first_limitation(): void
    {
        // "Wooden Chair" vs "Study Desk Chair" is lexically indistinguishable
        // from "Programming Handbook" vs "Networking Handbook": same generic
        // head noun, disjoint qualifiers. Precision-first means this may not
        // qualify. The test documents the behaviour rather than asserting a
        // match, so it fails loudly if the trade-off changes.
        $result = $this->scorer->score('Wooden Chair', null, 1, 'Study Desk Chair', null, 1);

        $this->assertContains(
            $result['band'],
            ['excluded'],
            'Precision-first trade-off changed: review the generic-head rule.',
        );
    }

    public function test_accessory_to_accessory_is_not_penalised(): void
    {
        $result = $this->scorer->score('Laptop Charger', null, 4, 'Dell Laptop Charger', null, 4);

        $this->assertNull($result['incompatibility']);
        $this->assertContains($result['band'], ['strong', 'good']);
    }

    public function test_accessory_mismatch_is_an_explicit_incompatibility(): void
    {
        $result = $this->scorer->score('Laptop', null, 1, 'Laptop Charger', null, 1);

        $this->assertSame('accessory_mismatch', $result['incompatibility']);
        $this->assertFalse($result['eligible']);
    }

    public function test_model_mismatch_is_an_explicit_incompatibility(): void
    {
        $result = $this->scorer->score('iPhone 17', null, 1, 'iPhone 16', null, 1);

        $this->assertSame('model_mismatch', $result['incompatibility']);
        $this->assertFalse($result['eligible']);
    }

    public function test_measurement_differences_are_not_model_conflicts(): void
    {
        // "1m" vs "2m" is a quantity, not a model number.
        $result = $this->scorer->score('USB-C Cable', '1m', 4, 'USB-C Cable', '2m', 4);

        $this->assertNull($result['incompatibility']);
        $this->assertContains($result['band'], ['strong', 'good']);
    }

    public function test_category_only_never_qualifies(): void
    {
        $result = $this->scorer->score('Laptop', null, 1, 'Physics Textbook', null, 1);

        $this->assertSame('excluded', $result['band']);
        $this->assertFalse($result['eligible']);
    }

    public function test_missing_description_does_not_lower_the_score(): void
    {
        $withDescription = $this->scorer->score(
            'Laptop',
            'Dell Inspiron 15 with 8GB RAM',
            1,
            'Dell Laptop',
            'Dell Inspiron 15 with 8GB RAM',
            1,
        );

        $withoutDescription = $this->scorer->score('Laptop', null, 1, 'Dell Laptop', null, 1);

        $this->assertGreaterThanOrEqual(
            $withDescription['score'] - 1,
            $withoutDescription['score'],
            'A missing description must not materially lower the score.',
        );
    }

    public function test_description_cannot_create_a_match_on_its_own(): void
    {
        $result = $this->scorer->score(
            'Physics Textbook',
            'Also useful for chemistry revision',
            2,
            'Chemistry Textbook',
            'Covers physics basics too',
            2,
        );

        $this->assertSame('excluded', $result['band']);
    }

    public function test_empty_titles_are_excluded(): void
    {
        $this->assertSame('excluded', $this->scorer->score('', null, 1, 'Laptop', null, 1)['band']);
        $this->assertSame('excluded', $this->scorer->score('!!!', null, 1, '???', null, 1)['band']);
    }

    public function test_symmetric_scoring(): void
    {
        $pairs = [
            ['Laptop', 'Dell Laptop'],
            ['iPhone 17', 'iPhone 16'],
            ['Scientific Calculator', 'Casio Scientific Calculator'],
            ['Laptop', 'Laptop Charger'],
        ];

        foreach ($pairs as [$a, $b]) {
            $forward = $this->scorer->score($a, null, 1, $b, null, 1);
            $reverse = $this->scorer->score($b, null, 1, $a, null, 1);

            $this->assertSame(
                $forward['band'],
                $reverse['band'],
                "Asymmetric band for \"{$a}\" / \"{$b}\"",
            );
        }
    }

    public function test_burmese_titles_match(): void
    {
        $result = $this->scorer->score(
            'ပလတ်စတစ် ကုတ်အင်္ကျီ',
            'အရောင်အမျိုးမျိုး',
            4,
            'ကုတ်အင်္ကျီ',
            'ပလတ်စတစ် ကုတ်အင်္ကျီ အရောင် အမျိုးမျိုး',
            4,
        );

        $this->assertContains($result['band'], ['strong', 'good']);
    }

    public function test_mixed_language_titles_match(): void
    {
        // Documented limitation: cross-SCRIPT translation is not attempted, so
        // Burmese "အိတ်" does not equal English "bag". Mixed titles match only
        // on the tokens that are literally shared.
        $result = $this->scorer->score(
            'Laptop အိတ်',
            '15 inch အတွက်',
            4,
            'Laptop အိတ်',
            '15 inch အတွက်',
            4,
        );

        $this->assertContains($result['band'], ['strong', 'good']);
    }

    public function test_cross_script_titles_are_a_documented_limitation(): void
    {
        // "အိတ်" (bag) and "bag" are the same concept but there is no translation
        // dictionary, so this pair is below threshold. Asserted explicitly so the
        // limitation is visible if the behaviour ever changes.
        $result = $this->scorer->score('Laptop အိတ်', null, 4, 'Laptop Bag', null, 4);

        $this->assertSame('excluded', $result['band']);
    }
}
