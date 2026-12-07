<?php

/**
 * Marketplace matching evaluation runner — rule-based baseline.
 *
 * Boots the Laravel container (read-only) and scores every labelled pair in
 * eval/marketplace_matching/dataset.json through the EXACT production
 * ListingPairScorer, so the baseline can never diverge from real behaviour.
 *
 * Output: machine-readable JSON on stdout. Nothing is written to any database.
 *
 * Usage:
 *   php eval/marketplace_matching/run_rule_based.php [--json] [--direction=B] [--threshold=60]
 */

declare(strict_types=1);

use App\Services\Matching\Support\ListingPairScorer;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$datasetPath = __DIR__.'/dataset.json';
$dataset = json_decode((string) file_get_contents($datasetPath), true, 512, JSON_THROW_ON_ERROR);

$threshold = 60;
$reverse = in_array('--direction=B', $argv, true);
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--threshold=')) {
        $threshold = (int) substr($arg, strlen('--threshold='));
    }
}

/** @var ListingPairScorer $scorer */
$scorer = $app->make(ListingPairScorer::class);

$categories = $dataset['categories'];

/**
 * @return array<string, mixed>
 */
function emptyBucket(): array
{
    return [
        'tp' => 0, 'fp' => 0, 'tn' => 0, 'fn' => 0, 'total' => 0,
        'examples_fp' => [], 'examples_fn' => [],
    ];
}

$results = [
    'runner' => 'rule_based',
    'threshold' => $threshold,
    'direction' => $reverse ? 'B' : 'A',
    'dataset_pairs' => count($dataset['pairs']),
    'splits' => [],
];

foreach (['calibration', 'heldout', 'diagnostic'] as $split) {
    $aggregate = emptyBucket();
    $bySubgroup = [];
    $byLanguage = [];
    $rows = [];

    foreach ($dataset['pairs'] as $pair) {
        if ($pair['split'] !== $split) {
            continue;
        }

        $src = $pair[$reverse ? 'candidate' : 'source'];
        $cand = $pair[$reverse ? 'source' : 'candidate'];
        $sameCategory = $categories[$src['category']] === $categories[$cand['category']];
        $score = $scorer->score(
            $src['title'],
            $src['description'] ?? null,
            $categories[$src['category']],
            $cand['title'],
            $cand['description'] ?? null,
            $categories[$cand['category']],
        );

        $predicted = $score['score'] >= $threshold && $score['band'] !== 'excluded';
        $actual = $pair['label'] && $sameCategory;

        $key = match (true) {
            $predicted && $actual => 'tp',
            $predicted && ! $actual => 'fp',
            ! $predicted && ! $actual => 'tn',
            default => 'fn',
        };

        $subgroup = $pair['subgroup'];
        $language = pairLanguage($pair);

        foreach ([&$aggregate, &$bySubgroup[$subgroup], &$byLanguage[$language]] as &$bucket) {
            $bucket ??= emptyBucket();
            $bucket[$key]++;
            $bucket['total']++;

            if ($key === 'fp') {
                $bucket['examples_fp'][] = example($pair, $score, $actual, $reverse);
            }
            if ($key === 'fn') {
                $bucket['examples_fn'][] = example($pair, $score, $actual, $reverse);
            }
        }
        unset($bucket);

        $rows[] = [
            'id' => $pair['id'],
            'subgroup' => $subgroup,
            'language' => $language,
            'label' => $actual,
            'relevance' => $pair['label'],
            'predicted' => $predicted,
            'outcome' => $key,
            'score' => $score['score'],
            'band' => $score['band'],
            'title_score' => $score['title_score'],
            'category_score' => $score['category_score'],
            'description_score' => $score['description_score'],
            'incompatibility' => $score['incompatibility'],
            'same_category' => $sameCategory,
        ];
    }

    $results['splits'][$split] = [
        'aggregate' => withMetrics($aggregate),
        'by_subgroup' => array_map('withMetrics', $bySubgroup),
        'by_language' => array_map('withMetrics', $byLanguage),
        'rows' => $rows,
    ];
}

/**
 * @param  array<string, mixed>  $bucket
 * @return array<string, mixed>
 */
function withMetrics(array $bucket): array
{
    $tp = $bucket['tp'];
    $fp = $bucket['fp'];
    $tn = $bucket['tn'];
    $fn = $bucket['fn'];

    $precision = ($tp + $fp) > 0 ? round($tp / ($tp + $fp), 4) : null;
    $recall = ($tp + $fn) > 0 ? round($tp / ($tp + $fn), 4) : null;
    $f1 = ($tp + $fp + $fn) > 0 ? round(2 * $tp / (2 * $tp + $fp + $fn), 4) : null;
    $accuracy = $bucket['total'] > 0 ? round(($tp + $tn) / $bucket['total'], 4) : null;

    return [
        'tp' => $tp, 'fp' => $fp, 'tn' => $tn, 'fn' => $fn,
        'total' => $bucket['total'],
        'precision' => $precision,
        'recall' => $recall,
        'f1' => $f1,
        'accuracy' => $accuracy,
        'examples_fp' => $bucket['examples_fp'],
        'examples_fn' => $bucket['examples_fn'],
    ];
}

/**
 * @param  array<string, mixed>  $pair
 * @return array<string, mixed>
 */
function example(array $pair, array $score, bool $label, bool $reverse): array
{
    return [
        'id' => $pair['id'],
        'subgroup' => $pair['subgroup'],
        'source' => $pair[$reverse ? 'candidate' : 'source']['title'],
        'candidate' => $pair[$reverse ? 'source' : 'candidate']['title'],
        'label' => $label,
        'score' => $score['score'],
        'band' => $score['band'],
        'incompatibility' => $score['incompatibility'],
    ];
}

/**
 * Coarse language bucket for subgroup reporting.
 *
 * Each side is classified on its own so an English title paired with a Burmese
 * title is reported as `cross_language`, not lumped into `mixed`. `mixed` is
 * reserved for a side that itself contains both scripts. This mirrors the
 * Python benchmark's bucketing so the two harnesses stay comparable.
 *
 * @param  array<string, mixed>  $pair
 */
function pairLanguage(array $pair): string
{
    $sideLanguage = static function (array $side): string {
        $text = ($side['title'] ?? '').' '.($side['description'] ?? '');
        $hasBurmese = preg_match('/[\x{1000}-\x{109F}\x{AA60}-\x{AA7F}\x{A9E0}-\x{A9FF}]/u', $text) === 1;
        $hasLatin = preg_match('/[A-Za-z]/', $text) === 1;

        return match (true) {
            $hasBurmese && $hasLatin => 'mixed',
            $hasBurmese => 'burmese',
            $hasLatin => 'english',
            default => 'other',
        };
    };

    $source = $sideLanguage($pair['source']);
    $candidate = $sideLanguage($pair['candidate']);

    return match (true) {
        $source === 'mixed' || $candidate === 'mixed' => 'mixed',
        $source !== $candidate && $source !== 'other' && $candidate !== 'other' => 'cross_language',
        $source === 'burmese' || $candidate === 'burmese' => 'burmese',
        $source === 'english' || $candidate === 'english' => 'english',
        default => 'other',
    };
}

$json = json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

if (in_array('--json', $argv, true)) {
    echo $json, PHP_EOL;
    exit(0);
}

// Human summary.
foreach ($results['splits'] as $split => $data) {
    $a = $data['aggregate'];
    echo "== {$split} (n={$a['total']}) ==\n";
    printf(
        "  TP=%d FP=%d TN=%d FN=%d | P=%s R=%s F1=%s Acc=%s\n",
        $a['tp'], $a['fp'], $a['tn'], $a['fn'],
        $a['precision'] ?? 'n/a', $a['recall'] ?? 'n/a', $a['f1'] ?? 'n/a', $a['accuracy'] ?? 'n/a',
    );
    foreach ($data['by_subgroup'] as $name => $m) {
        printf(
            "    %-24s n=%-3d TP=%d FP=%d TN=%d FN=%d F1=%s\n",
            $name, $m['total'], $m['tp'], $m['fp'], $m['tn'], $m['fn'], $m['f1'] ?? 'n/a',
        );
    }
}
