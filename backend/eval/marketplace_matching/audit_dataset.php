<?php

/**
 * Read-only audit of the Marketplace evaluation dataset.
 *
 * Purpose: reconcile the evaluation labels and the confusion matrix with the
 * actual semantics of two-way Marketplace matching, and flag anything that is
 * internally inconsistent. Nothing is written.
 *
 * Checks:
 *   1. structural: unique ids, known subgroup, known category, valid split;
 *   2. duplicate title pairs are rejected even if listed in reverse order;
 *   3. positive cross-category labels belong to the relevance diagnostic.
 *
 * Usage: php eval/marketplace_matching/audit_dataset.php
 */

declare(strict_types=1);

$dataset = json_decode((string) file_get_contents(__DIR__.'/dataset.json'), true, 512, JSON_THROW_ON_ERROR);

$errors = [];
$seenIds = [];
$seenPairs = [];
$counts = ['calibration' => 0, 'heldout' => 0, 'diagnostic' => 0];
$labels = array_fill_keys(array_keys($counts), [true => 0, false => 0]);
$subgroups = array_flip($dataset['subgroups']);
$categories = $dataset['categories'];

foreach ($dataset['pairs'] as $pair) {
    $id = $pair['id'] ?? '(no id)';

    if (isset($seenIds[$id])) {
        $errors[] = "Duplicate pair id: {$id}";
    }
    $seenIds[$id] = true;

    if (! isset($counts[$pair['split']])) {
        $errors[] = "{$id}: unknown split {$pair['split']}";

        continue;
    }
    $counts[$pair['split']]++;

    if (! isset($subgroups[$pair['subgroup']])) {
        $errors[] = "{$id}: unknown subgroup {$pair['subgroup']}";
    }

    foreach (['source', 'candidate'] as $side) {
        if (! isset($categories[$pair[$side]['category']])) {
            $errors[] = "{$id}: unknown {$side} category {$pair[$side]['category']}";
        }
    }

    if (! is_bool($pair['label'])) {
        $errors[] = "{$id}: label is not a boolean";
    } else {
        $labels[$pair['split']][$pair['label']]++;
    }

    $titles = array_map(static fn (array $side): string => trim(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower($side['title']))), [$pair['source'], $pair['candidate']]);
    sort($titles, SORT_STRING);
    $key = implode("\u{241F}", $titles);
    if (isset($seenPairs[$key])) {
        $errors[] = "{$id}: duplicate title pair {$seenPairs[$key]}";
    }
    $seenPairs[$key] = $id;

    // Cross-category policy consistency.
    $sameCategory = $pair['source']['category'] === $pair['candidate']['category'];
    if (! $sameCategory && $pair['label'] === true && $pair['split'] !== 'diagnostic') {
        $errors[] = "{$id}: cross-category positive must be in the diagnostic split";
    }
}

foreach ($counts as $split => $count) {
    printf("%s: %d pairs, +%d/-%d relevance labels\n", $split, $count, $labels[$split][true], $labels[$split][false]);
}

if ($errors !== []) {
    echo "\nERRORS (".count($errors)."):\n";
    foreach ($errors as $error) {
        echo "  - {$error}\n";
    }
}

if ($errors === []) {
    echo "\nDataset is structurally consistent.\n";
}

exit($errors === [] ? 0 : 1);
