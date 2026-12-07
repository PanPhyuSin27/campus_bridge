<?php

namespace Tests\Unit\Services\Matching;

use App\Services\Matching\Support\ListingTextNormalizer;
use Tests\TestCase;

class ListingTextNormalizerTest extends TestCase
{
    private ListingTextNormalizer $normalizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->normalizer = $this->app->make(ListingTextNormalizer::class);
    }

    public function test_it_lowercases_and_collapses_whitespace(): void
    {
        $this->assertSame('laptop dell', $this->normalizer->normalize("  LAPTOP   \t Dell \n "));
    }

    public function test_it_preserves_product_model_identifiers(): void
    {
        $cases = [
            'iPhone 17' => ['iphone', '17'],
            'FX-991ES' => ['fx991es'],
            'USB-C' => ['usbc'],
            'DDR4' => ['ddr4'],
            'ThinkPad T480' => ['thinkpad', 't480'],
            '8GB RAM' => ['8gb', 'ram'],
        ];

        foreach ($cases as $title => $expected) {
            $this->assertSame($expected, $this->normalizer->tokens($title), "Title: {$title}");
        }
    }

    public function test_it_does_not_join_words_across_whitespace(): void
    {
        $this->assertSame(['desk', 'lamp'], $this->normalizer->tokens('Desk Lamp'));
        $this->assertSame(['usb', 'c'], $this->normalizer->tokens('USB C'));
    }

    public function test_it_removes_english_stop_words(): void
    {
        $this->assertSame(['laptop', 'dell'], $this->normalizer->tokens('A laptop for the dell'));
    }

    public function test_it_keeps_numbers_that_look_like_stop_words(): void
    {
        $this->assertContains('17', $this->normalizer->tokens('new iPhone 17'));
    }

    public function test_it_handles_empty_and_null_input(): void
    {
        $this->assertSame('', $this->normalizer->normalize(null));
        $this->assertSame('', $this->normalizer->normalize(''));
        $this->assertSame('', $this->normalizer->normalize('   '));
        $this->assertSame([], $this->normalizer->tokens(null));
    }

    public function test_it_handles_punctuation_only_input(): void
    {
        $this->assertSame('', $this->normalizer->normalize('!!!???***'));
        $this->assertSame([], $this->normalizer->tokens('---___...'));
    }

    public function test_it_preserves_myanmar_script(): void
    {
        $tokens = $this->normalizer->tokens('ကျောင်းသုံး စာအုပ်');

        $this->assertSame(['ကျောင်းသုံး', 'စာအုပ်'], $tokens);
        $this->assertTrue($this->normalizer->containsBurmese('စာအုပ်'));
    }

    public function test_it_detects_mixed_language_titles(): void
    {
        $this->assertTrue($this->normalizer->containsBurmese('Laptop အိတ်'));
        $this->assertFalse($this->normalizer->containsBurmese('Laptop Bag'));
    }

    public function test_trigrams_are_best_effort_for_unsegmented_burmese(): void
    {
        $trigrams = $this->normalizer->trigrams('စာအုပ်');

        $this->assertNotEmpty($trigrams);
        $this->assertSame($trigrams, array_values(array_unique($trigrams)));
    }

    public function test_it_returns_unique_token_sets(): void
    {
        $this->assertSame(['laptop'], $this->normalizer->tokens('laptop laptop laptop'));
    }
}
