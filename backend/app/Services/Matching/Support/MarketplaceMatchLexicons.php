<?php

namespace App\Services\Matching\Support;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

/**
 * Read-only access to the curated matching lexicons.
 *
 * The words themselves live in config/marketplace_matching.php so they can be
 * extended without code changes. Everything here is a fixed lookup set — this
 * class deliberately performs no semantic inference, translation or stemming.
 */
final class MarketplaceMatchLexicons
{
    /** @var array<string, true> */
    private readonly array $stopWords;

    /** @var array<string, true> */
    private readonly array $accessoryTerms;

    /** @var array<string, true> */
    private readonly array $genericNouns;

    /** @var array<string, true> */
    private readonly array $brandTokens;

    private readonly string $myanmarRanges;

    public function __construct(private readonly ConfigRepository $config)
    {
        $this->stopWords = $this->toSet($this->config->get('marketplace_matching.stop_words', []));
        $this->accessoryTerms = $this->toSet($this->config->get('marketplace_matching.accessory_terms', []));
        $this->genericNouns = $this->toSet($this->config->get('marketplace_matching.generic_nouns', []));
        $this->brandTokens = $this->toSet($this->config->get('marketplace_matching.brand_tokens', []));
        $this->myanmarRanges = (string) $this->config->get(
            'marketplace_matching.myanmar_ranges',
            '\x{1000}-\x{109F}'
        );
    }

    public function isStopWord(string $token): bool
    {
        return isset($this->stopWords[$token]);
    }

    public function isAccessory(string $token): bool
    {
        return isset($this->accessoryTerms[$token]);
    }

    public function isGenericNoun(string $token): bool
    {
        return isset($this->genericNouns[$token]);
    }

    public function isBrand(string $token): bool
    {
        return isset($this->brandTokens[$token]);
    }

    /**
     * Unicode regex character class body for the Myanmar script ranges.
     */
    public function myanmarRanges(): string
    {
        return $this->myanmarRanges;
    }

    /**
     * @param  array<int, string>  $words
     * @return array<string, true>
     */
    private function toSet(array $words): array
    {
        $set = [];

        foreach ($words as $word) {
            $word = mb_strtolower((string) $word, 'UTF-8');

            if ($word !== '') {
                $set[$word] = true;
            }
        }

        return $set;
    }
}
