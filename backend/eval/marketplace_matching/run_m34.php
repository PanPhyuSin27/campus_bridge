<?php

declare(strict_types=1);

use App\Models\MarketplaceListing;
use App\Services\Matching\Data\MatchCandidate;
use App\Services\Matching\Strategies\MarketplaceMatchingStrategy;
use App\Services\Matching\Support\CosineSimilarity;
use App\Services\Matching\Support\HybridListingPairScorer;
use App\Services\Matching\Support\ListingPairScorer;
use App\Services\Matching\Support\SemanticSimilarityService;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$mode = $argv[1] ?? '';
if (! in_array($mode, ['calibrate', 'evaluate'], true)
    || ($mode === 'evaluate' && (! isset($argv[2]) || ! is_numeric($argv[2])))) {
    fwrite(STDERR, "Usage: php run_m34.php calibrate | evaluate <frozen-threshold> [--m35|--m35-confirm]\n");
    exit(64);
}

/** @var list<array<string, mixed>> $dataset */
$fixture = match (true) {
    in_array('--m35-confirm', $argv, true) => 'm35_confirmation_pairs.json',
    in_array('--m35', $argv, true) => 'm35_pairs.json',
    default => 'm34_pairs.json',
};
$dataset = json_decode((string) file_get_contents(__DIR__.'/'.$fixture), true, flags: JSON_THROW_ON_ERROR);
$pairs = array_values(array_filter($dataset, static fn (array $pair): bool => $pair['split']
    === ($mode === 'calibrate' ? 'calibration' : 'heldout')));
$audit = [];
foreach ($dataset as $pair) {
    $normalized = array_map(static fn (string $title): string => mb_strtolower(trim($title)), [$pair['wanted'], $pair['offered']]);
    sort($normalized);
    $key = implode("\0", $normalized);
    if (isset($audit[$key])) {
        throw new RuntimeException('Duplicate unordered title pair: '.$pair['id']);
    }
    $audit[$key] = true;
}

// This command only uses the synthetic JSON and inference endpoint. It never reads listing records.
config([
    'cache.default' => 'array',
    'marketplace_matching.ai.enabled' => true,
    'marketplace_matching.ai.budget' => 10.0,
    'marketplace_matching.ai.borderline_margin' => 0.04,
]);
$rawScorer = $app->make(ListingPairScorer::class);
$hybrid = $app->make(HybridListingPairScorer::class);
$strategy = $app->make(MarketplaceMatchingStrategy::class);
$semantic = $app->make(SemanticSimilarityService::class);
$titles = array_merge(array_column($pairs, 'wanted'), array_column($pairs, 'offered'));
$vectors = $semantic->embeddings($titles);
if (count($vectors) !== count(array_unique($titles))) {
    fwrite(STDERR, "The pinned inference service did not return all evaluation vectors.\n");
    exit(69);
}

$rows = [];
foreach ($pairs as $index => $pair) {
    $category = crc32($pair['category']);
    foreach (['A' => ['wanted', 'offered'], 'B' => ['offered', 'wanted']] as $direction => [$source, $candidate]) {
        $sourceTitle = $pair[$source];
        $candidateTitle = $pair[$candidate];
        $sourceDescription = $pair[$source.'_description'];
        $candidateDescription = $pair[$candidate.'_description'];
        $pair['index'] = $index + 1;
        $rows[] = [
            ...$pair,
            'direction' => $direction,
            'source' => $sourceTitle,
            'candidate' => $candidateTitle,
            'original' => $rawScorer->score($sourceTitle, $sourceDescription, $category, $candidateTitle, $candidateDescription, $category),
            'improved' => $hybrid->prepare(
                $sourceTitle, $sourceDescription, $category, $candidateTitle, $candidateDescription, $category,
                $direction === 'A',
            ),
            'cosine' => CosineSimilarity::between(
                $vectors[SemanticSimilarityService::titleKey($sourceTitle)],
                $vectors[SemanticSimilarityService::titleKey($candidateTitle)],
            ),
        ];
    }
}

/** @return array<string, mixed> */
function metrics(array $rows): array
{
    $tp = $fp = $tn = $fn = 0;
    foreach ($rows as $row) {
        match ([$row['predicted'], $row['label']]) {
            [true, true] => $tp++,
            [true, false] => $fp++,
            [false, false] => $tn++,
            [false, true] => $fn++,
        };
    }

    return [
        'n' => count($rows), 'tp' => $tp, 'fp' => $fp, 'tn' => $tn, 'fn' => $fn,
        'precision' => $tp + $fp > 0 ? $tp / ($tp + $fp) : null,
        'recall' => $tp + $fn > 0 ? $tp / ($tp + $fn) : null,
        'f1' => 2 * $tp + $fp + $fn > 0 ? 2 * $tp / (2 * $tp + $fp + $fn) : null,
    ];
}

$improved = array_map(static fn (array $row): array => [
    'predicted' => $row['improved']['band'] !== ListingPairScorer::BAND_EXCLUDED, 'label' => $row['label'],
], $rows);
$previousMetrics = metrics($improved);

if ($mode === 'calibrate') {
    // Select the best recall without adding false positives on calibration.
    // The fixed 0.04 guard is applied after selection, using the earlier drift measurement.
    config(['marketplace_matching.ai.borderline_margin' => 0.0]);
    $best = [-1, -1.0, -1.0];
    for ($step = 50; $step <= 96; $step++) {
        $threshold = $step / 100;
        config(['marketplace_matching.ai.threshold' => $threshold]);
        $predictions = array_map(static fn (array $row): array => [
            'predicted' => $hybrid->decide($row['improved'], $row['cosine']) !== null,
            'label' => $row['label'],
        ], $rows);
        $current = metrics($predictions);
        $rescueFalsePositives = count(array_filter(array_keys($predictions), static fn (int $index): bool => $predictions[$index]['predicted'] && ! $improved[$index]['predicted'] && ! $predictions[$index]['label']));
        if ($rescueFalsePositives > 0) {
            continue;
        }
        $key = [$current['tp'], $current['f1'] ?? 0.0, $threshold];
        // Keep the lowest threshold among tied best options only if it actually rescues a pair.
        if ([$key[0], $key[1], -$key[2]] > [$best[0], $best[1], -$best[2]]) {
            $best = $key;
        }
    }
    if ($best[0] <= $previousMetrics['tp']) {
        $best[2] = 0.96;
    }
    $threshold = $best[2];
} else {
    $threshold = (float) $argv[2];
}
config(['marketplace_matching.ai.threshold' => $threshold]);
config(['marketplace_matching.ai.borderline_margin' => 0.04]);

$report = ['split' => $mode, 'unique_pairs' => count($pairs), 'threshold' => $threshold, 'margin' => 0.04, 'methods' => []];
foreach (['original', 'improved', 'hybrid'] as $method) {
    $scored = [];
    foreach ($rows as $row) {
        $pairScore = $method === 'hybrid' ? $hybrid->decide($row['improved'], $row['cosine']) : $row[$method];
        $accepted = $pairScore !== null && $pairScore['band'] !== ListingPairScorer::BAND_EXCLUDED;
        $candidate = new MarketplaceListing;
        $candidate->id = $row['index'];
        $rank = $accepted ? $strategy->rank(new MatchCandidate(
            $row['id'],
            [...$pairScore, 'listing' => $candidate],
        ), []) : null;
        $scored[] = [
            'id' => $row['id'], 'direction' => $row['direction'], 'language' => $row['language'],
            'source' => $row['source'], 'candidate' => $row['candidate'], 'label' => $row['label'],
            'predicted' => $accepted, 'cosine' => $row['cosine'],
            'incompatibility' => $row['improved']['incompatibility'],
            'evidence' => $pairScore['evidence'] ?? null, 'rank' => $rank,
        ];
    }
    $total = metrics($scored);
    $breakdown = [];
    foreach (['direction', 'language'] as $field) {
        $groups = [];
        foreach ($scored as $row) {
            $groups[$row[$field]][] = $row;
        }
        $breakdown[$field] = array_map(metrics(...), $groups);
        foreach (['n', 'tp', 'fp', 'tn', 'fn'] as $count) {
            if (array_sum(array_column($breakdown[$field], $count)) !== $total[$count]) {
                throw new RuntimeException('Confusion matrix failed to reconcile.');
            }
        }
    }

    // Groups with one wanted title and multiple actual candidate listings.
    $queries = [];
    foreach ($scored as $row) {
        if ($row['direction'] === 'A') {
            $queries[$row['source']][] = $row;
        }
    }
    $ranking = ['groups' => 0, 'correct_first' => 0, 'reciprocal_rank_sum' => 0.0];
    foreach ($queries as $group) {
        if (count($group) < 2 || ! in_array(true, array_column($group, 'label'), true)) {
            continue;
        }
        $ranking['groups']++;
        $ranked = array_values(array_filter($group, static fn (array $row): bool => $row['rank'] !== null));
        usort($ranked, static fn (array $a, array $b): int => $a['rank'] <=> $b['rank']);
        foreach ($ranked as $index => $row) {
            if ($row['label']) {
                $ranking['correct_first'] += (int) ($index === 0);
                $ranking['reciprocal_rank_sum'] += 1.0 / ($index + 1);
                break;
            }
        }
    }
    $report['methods'][$method] = ['aggregate' => $total, ...$breakdown, 'ranking' => $ranking, 'rows' => $scored];
}

echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
