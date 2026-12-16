<?php

/**
 * Historical reconciliation of the held-out split.
 *
 * Fixes two classes of defect found by audit_dataset.php:
 *   - split leakage: ho-05..08 duplicated calibration pairs verbatim;
 *   - label error: ho-45 ("Laptop" vs "Laptop Bag") was labelled relevant,
 *     but a laptop and a laptop bag are different products. The pair is a
 *     main-versus-accessory negative across categories.
 *
 * Run once: php eval/marketplace_matching/fix_dataset_heldout.php
 * It writes only the original JSON dataset. Later revisions with diagnostic
 * cases already include these corrections.
 */

declare(strict_types=1);

$path = __DIR__.'/dataset.json';
$text = (string) file_get_contents($path);
$dataset = json_decode($text, true, 512, JSON_THROW_ON_ERROR);

if (array_any($dataset['pairs'], static fn (array $pair): bool => $pair['split'] === 'diagnostic')) {
    echo "The dataset already contains the reconciled held-out split and diagnostics.\n";
    exit(0);
}

$replacements = [
    // Leaked calibration duplicates -> fresh held-out negatives.
    'ho-05' => [
        'subgroup' => 'main_vs_accessory',
        'label' => false,
        'source' => ['title' => 'Monitor', 'description' => null, 'category' => 'electronics'],
        'candidate' => ['title' => 'Monitor Stand', 'description' => null, 'category' => 'accessories'],
    ],
    'ho-06' => [
        'subgroup' => 'different_model',
        'label' => false,
        'source' => ['title' => 'iPad Air 5', 'description' => null, 'category' => 'electronics'],
        'candidate' => ['title' => 'iPad Air 4', 'description' => null, 'category' => 'electronics'],
    ],
    'ho-07' => [
        'subgroup' => 'main_vs_accessory',
        'label' => false,
        'source' => ['title' => 'Dell Laptop', 'description' => null, 'category' => 'electronics'],
        'candidate' => ['title' => 'Dell Laptop Charger', 'description' => null, 'category' => 'accessories'],
    ],
    'ho-08' => [
        'subgroup' => 'same_category_unrelated',
        'label' => false,
        'source' => ['title' => 'Chemistry Lab Manual', 'description' => null, 'category' => 'books'],
        'candidate' => ['title' => 'Calculus Workbook', 'description' => null, 'category' => 'books'],
    ],
    // Cross-category pairs: a laptop bag is not a laptop.
    'ho-45' => [
        'subgroup' => 'main_vs_accessory',
        'label' => false,
        'source' => ['title' => 'Laptop', 'description' => null, 'category' => 'electronics'],
        'candidate' => ['title' => 'Laptop Bag', 'description' => null, 'category' => 'accessories'],
    ],
];

$applied = [];

foreach ($dataset['pairs'] as &$pair) {
    if (! isset($replacements[$pair['id']])) {
        continue;
    }

    $replacement = $replacements[$pair['id']];
    $pair['subgroup'] = $replacement['subgroup'];
    $pair['label'] = $replacement['label'];
    $pair['source'] = $replacement['source'];
    $pair['candidate'] = $replacement['candidate'];
    $applied[] = $pair['id'];
}
unset($pair);

// The cross-category subgroup is no longer referenced by any pair.
$dataset['subgroups'] = array_values(array_filter(
    $dataset['subgroups'],
    static fn (string $name): bool => $name !== 'cross_category_relevant',
));

$json = json_encode($dataset, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
file_put_contents($path, $json.PHP_EOL);

echo 'Reconciled pairs: '.implode(', ', $applied)."\n";
