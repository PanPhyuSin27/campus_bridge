<?php

namespace App\Services\Matching\Support;

/**
 * Explicit, curated product conflicts that must veto either relevance signal.
 */
final class MarketplaceProductCompatibility
{
    private const BILINGUAL_TITLES = [
        'ဂဏန်းတွက်စက်' => 'calculator',
        'ကုလားထိုင်' => 'chair',
        'စာအုပ်' => 'book',
        'ခဲဖျက်' => 'eraser',
        'ပေတံ' => 'ruler',
        'အားကစားဖိနပ်' => 'sports shoes',
    ];

    private const HOSTS = [
        'camera' => '\bcamera\b|ကင်မရာ',
        'laptop' => '\b(?:laptop|macbook|notebook computer)\b|လက်ပ်တော့|လက်တော့',
        'phone' => '\b(?:phone|smartphone|iphone)\b|ဖုန်း',
        'calculator' => '\bcalculator\b|ဂဏန်းတွက်စက်',
        'book' => '\bbook\b|စာအုပ်',
    ];

    private const ACCESSORY_TYPES = [
        'charger' => '\b(?:charger|power adapter)\b|အားသွင်းစက်|အားသွင်းခေါင်း',
        'cable' => '\b(?:cable|cord)\b|အားသွင်းကြိုး',
        'case' => '\b(?:case|cover|sleeve)\b',
        'bag' => '\b(?:bag|pouch)\b',
        'stand' => '\b(?:stand|mount)\b',
        'strap' => '\bstrap\b',
        'dock' => '\b(?:docking station|dock)\b',
    ];

    private const BURMESE_ATTACHMENTS = [
        'အိတ်' => 'bag',
        'ကာဗာ' => 'case',
        'အဖုံး' => 'case',
    ];

    private const STATIONERY_TYPES = [
        'eraser' => '\beraser\b|ခဲဖျက်',
        'ruler' => '\bruler\b|ပေတံ',
    ];

    public function __construct(private readonly ListingTextNormalizer $normalizer) {}

    /** @return array{conflict: ?string, confirmed_same_accessory: bool} */
    public function assess(
        string $wantedTitle,
        ?string $wantedDescription,
        string $offeredTitle,
        ?string $offeredDescription,
    ): array {
        $wanted = $this->normalizer->normalize($wantedTitle);
        $offered = $this->normalizer->normalize($offeredTitle);
        $wantedAccessory = $this->accessory($wanted);
        $offeredAccessory = $this->accessory($offered);

        $accessoryOnly = $this->accessoryOnly($offeredDescription);
        if ($accessoryOnly !== null && $accessoryOnly !== $wantedAccessory) {
            return ['conflict' => 'accessory_only_offer', 'confirmed_same_accessory' => false];
        }

        if ($wantedAccessory !== $offeredAccessory && ($wantedAccessory !== null || $offeredAccessory !== null)) {
            return ['conflict' => 'accessory_type_mismatch', 'confirmed_same_accessory' => false];
        }

        $sameAccessory = false;
        if ($wantedAccessory !== null && $offeredAccessory !== null) {
            $wantedHost = $this->identify($wanted, self::HOSTS);
            $offeredHost = $this->identify($offered, self::HOSTS);
            if ($wantedHost !== null && $offeredHost !== null && $wantedHost !== $offeredHost) {
                return ['conflict' => 'accessory_host_mismatch', 'confirmed_same_accessory' => false];
            }
            $sameAccessory = $wantedHost !== null && $wantedHost === $offeredHost;
        }

        if ($this->stationeryConflict($wanted, $offered)) {
            return ['conflict' => 'product_type_mismatch', 'confirmed_same_accessory' => false];
        }

        if ($this->variantConflict($wanted, $offered)) {
            return ['conflict' => 'model_variant_mismatch', 'confirmed_same_accessory' => false];
        }

        $wantedModels = $this->calculatorModels($wanted, $wantedDescription);
        $offeredModels = $this->calculatorModels($offered, $offeredDescription);
        if ($wantedModels !== [] && $offeredModels !== [] && array_intersect($wantedModels, $offeredModels) === []) {
            return ['conflict' => 'model_mismatch', 'confirmed_same_accessory' => false];
        }

        return ['conflict' => null, 'confirmed_same_accessory' => $sameAccessory];
    }

    private function stationeryConflict(string $wanted, string $offered): bool
    {
        $types = static fn (string $title): array => array_keys(array_filter(
            self::STATIONERY_TYPES,
            static fn (string $pattern): bool => preg_match('/'.$pattern.'/u', $title) === 1,
        ));
        $requested = $types($wanted);
        $available = $types($offered);

        return count($requested) === 1 && count($available) === 1 && $requested !== $available;
    }

    public function bilingualSynonym(string $left, string $right): bool
    {
        $left = $this->normalizer->normalize($left);
        $right = $this->normalizer->normalize($right);

        return (self::BILINGUAL_TITLES[$left] ?? null) === $right
            || (self::BILINGUAL_TITLES[$right] ?? null) === $left;
    }

    private function accessory(string $title): ?string
    {
        // A use-case phrase or bundle does not make the title name an accessory.
        if (preg_match('/\b(?:with|including|includes|bundled with)\b/u', $title, $match, PREG_OFFSET_CAPTURE) === 1) {
            $title = substr($title, 0, $match[0][1]);
        }

        $type = $this->identify($title, self::ACCESSORY_TYPES);
        if ($type !== null) {
            return $type;
        }

        $host = $this->identify($title, self::HOSTS);
        if ($host === null) {
            return null;
        }

        // Burmese accessory words can attach directly to a product name. A
        // matching suffix inside another noun (e.g. socks, ခြေအိတ်) is not evidence.
        $terms = implode('|', array_keys(self::BURMESE_ATTACHMENTS));
        $pattern = '/(?:'.self::HOSTS[$host].')\s*('.$terms.')|(?:^|\s)('.$terms.')(?=\s|$)/u';
        if (preg_match($pattern, $title, $match) !== 1) {
            return null;
        }

        return self::BURMESE_ATTACHMENTS[$match[1] !== '' ? $match[1] : $match[2]];
    }

    private function accessoryOnly(?string $description): ?string
    {
        $text = mb_strtolower($description ?? '', 'UTF-8');
        foreach (self::ACCESSORY_TYPES as $type => $terms) {
            $item = '(?:'.$terms.')';
            $end = '(?:\s*(?:[.!?;]|\R|$)|\s+(?:is included|included|is available|available|for sale)\b)';
            if (preg_match('/(?:\bonly\s+(?:the\s+)?'.$item.'|'.$item.'\s+only\b)'.$end.'/u', $text) === 1) {
                return $type;
            }
        }

        return $this->identifyBurmeseAccessoryOnly($text);
    }

    private function identifyBurmeseAccessoryOnly(string $text): ?string
    {
        if (preg_match('/(အားသွင်းကြိုး|အားသွင်းခေါင်း|အားသွင်းစက်|အိတ်|ကာဗာ)\s*(?:ပဲ|သာ)\s*(?:ပါ(?:တယ်|သည်)?|ရ(?:ပါတယ်|မယ်))/u', $text, $match) !== 1) {
            return null;
        }

        return self::BURMESE_ATTACHMENTS[$match[1]] ?? $this->identify($match[1], self::ACCESSORY_TYPES);
    }

    private function variantConflict(string $wanted, string $offered): bool
    {
        if (
            preg_match('/\bmacbook\s+(air|pro)\b/u', $wanted, $requested) === 1
            && preg_match('/\bmacbook\b/u', $offered) === 1
        ) {
            preg_match('/\bmacbook\s+(air|pro)\b/u', $offered, $available);

            return ($available[1] ?? null) !== $requested[1];
        }

        $iphone = '/\biphone\s+\d{1,2}\s+(pro max|pro|plus|mini|base|standard)\b/u';
        if (preg_match($iphone, $wanted, $requested) !== 1 || preg_match('/\biphone\b/u', $offered) !== 1) {
            return false;
        }

        preg_match($iphone, $offered, $available);
        $wantedVariant = $requested[1] === 'standard' ? 'base' : $requested[1];
        $offeredVariant = ($available[1] ?? 'base') === 'standard' ? 'base' : ($available[1] ?? 'base');

        return $wantedVariant !== $offeredVariant;
    }

    /** @return list<string> */
    private function calculatorModels(string $title, ?string $description): array
    {
        $pattern = '/\bfx\s*-?\s*(\d{2,4}[a-z]{0,5})\b/u';
        preg_match_all($pattern, $title, $matches);
        if ($matches[1] === []) {
            preg_match_all($pattern, mb_strtolower($description ?? '', 'UTF-8'), $matches);
        }

        return $matches[1];
    }

    /** @param array<string, string> $patterns */
    private function identify(string $text, array $patterns): ?string
    {
        foreach ($patterns as $label => $pattern) {
            if (preg_match('/'.$pattern.'/u', $text) === 1) {
                return $label;
            }
        }

        return null;
    }
}
