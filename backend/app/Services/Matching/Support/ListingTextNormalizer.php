<?php

namespace App\Services\Matching\Support;

/**
 * Unicode-safe text normalization and tokenization for Marketplace listings.
 *
 * Pipeline:
 *   1. NFKC normalization (canonical composition).
 *   2. UTF-8 lowercasing (locale independent).
 *   3. Model-identifier protection: internal separators inside alphanumeric
 *      identifiers are removed atomically ("FX-991ES" -> "fx991es",
 *      "USB-C" -> "usbc", "T480" -> "t480").
 *   4. Remaining separators/punctuation become whitespace.
 *   5. Everything outside letters, numbers, whitespace and Myanmar script is
 *      dropped.
 *   6. Whitespace is collapsed and the string trimmed.
 *   7. Tokens are split, unique-ified and English stop-words removed — unless
 *      the token is a product attribute (contains a digit or looks like a
 *      model identifier), which is always preserved.
 *
 * Design notes:
 *   - "8GB RAM" keeps "8gb" and "ram": numbers are meaningful attributes.
 *   - "iPhone 17" keeps "iphone" and "17".
 *   - Burmese is preserved verbatim; word segmentation is NOT attempted.
 *   - No translation, Zawgyi conversion, stemming or semantic inference.
 */
final class ListingTextNormalizer
{
    /**
     * Two alphanumeric runs joined by a real punctuation separator, e.g.
     * "FX-991ES", "USB-C", "T/480". The separator is REMOVED so the identifier
     * stays a single token. Whitespace is deliberately excluded: "desk lamp"
     * must never collapse into "desklamp".
     */
    private const IDENTIFIER_WITH_SEPARATOR = '/(?<![\p{L}\p{N}])'
        .'(\p{L}{1,8})[\-_\/\\|.](\p{N}+[\p{L}\p{N}]*|\p{L}{1,4})'
        .'(?![\p{L}\p{N}])/u';

    private readonly string $myanmarClass;

    private readonly MarketplaceMatchLexicons $lexicons;

    public function __construct(MarketplaceMatchLexicons $lexicons)
    {
        $this->lexicons = $lexicons;
        $this->myanmarClass = $lexicons->myanmarRanges();
    }

    /**
     * Normalize raw text into a canonical lowercase string.
     */
    public function normalize(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        $text = trim($text);

        if ($text === '') {
            return '';
        }

        // 1. Canonical Unicode decomposition/composition.
        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($text, \Normalizer::FORM_KC);
            if ($normalized !== false) {
                $text = $normalized;
            }
        }

        // 2. Locale-independent lowercasing.
        $text = mb_strtolower($text, 'UTF-8');

        // 3. Join identifiers that contain an internal separator, preserving
        //    characters before and after the match.
        $text = (string) preg_replace_callback(
            self::IDENTIFIER_WITH_SEPARATOR,
            static fn (array $m): string => $m[1].$m[2],
            $text
        );

        // 4. Remaining separators become spaces.
        $text = (string) preg_replace('/[\s_\-\/\\\\|,;:.+()\[\]{}"\'`~@#$%^&*=<>?!]+/u', ' ', $text);

        // 5. Keep letters, digits, whitespace and Myanmar script only.
        $text = (string) preg_replace(
            '/[^\p{L}\p{N}\s'.$this->myanmarClass.']/u',
            ' ',
            $text
        );

        // 6. Collapse whitespace.
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        return trim($text);
    }

    /**
     * Produce the unique token set used for Jaccard similarity.
     *
     * @return array<int, string>
     */
    public function tokens(?string $text): array
    {
        return $this->tokenize($this->normalize($text));
    }

    /**
     * Tokenize an already-normalized string.
     *
     * @return array<int, string>
     */
    public function tokenize(string $normalized): array
    {
        if ($normalized === '') {
            return [];
        }

        $tokens = [];

        foreach (explode(' ', $normalized) as $word) {
            if ($word === '') {
                continue;
            }

            // Product attributes are never removed even if they collide with a
            // stop-word (e.g. a model literally named "new").
            if ($this->lexicons->isStopWord($word) && ! $this->looksLikeProductAttribute($word)) {
                continue;
            }

            $tokens[] = $word;
        }

        // array_keys() would cast numeric-looking tokens ("17", "480") to ints,
        // which silently breaks downstream string comparisons. De-duplicate
        // explicitly and keep every token a string.
        return array_values(array_unique($tokens, SORT_STRING));
    }

    /**
     * Character trigram set over the space-stripped string.
     *
     * This is the best-effort fallback for Burmese, which has no word spaces.
     * It is a lexical approximation only.
     *
     * @return array<int, string>
     */
    public function trigrams(?string $text): array
    {
        $normalized = str_replace(' ', '', $this->normalize($text));

        if ($normalized === '') {
            return [];
        }

        $chars = preg_split('//u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $count = count($chars);

        if ($count === 0) {
            return [];
        }

        if ($count < 3) {
            return [implode('', $chars)];
        }

        $trigrams = [];

        for ($i = 0; $i <= $count - 3; $i++) {
            $trigrams[$chars[$i].$chars[$i + 1].$chars[$i + 2]] = true;
        }

        return array_keys($trigrams);
    }

    /**
     * True when the text contains any Myanmar-script character.
     */
    public function containsBurmese(?string $text): bool
    {
        if ($text === null || $text === '') {
            return false;
        }

        return preg_match('/['.$this->myanmarClass.']/u', $text) === 1;
    }

    /**
     * A token is treated as a product attribute when it carries a digit, e.g.
     * "17", "991es", "8gb", "ddr4", "t480". Such tokens are never stop-worded.
     */
    public function looksLikeProductAttribute(string $token): bool
    {
        return preg_match('/\p{N}/u', $token) === 1;
    }
}
