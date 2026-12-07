<?php

/**
 * Read-only inspection helper for the Marketplace evaluation dataset.
 *
 * Prints every pair in the requested split with the exact production
 * ListingPairScorer output. Used to audit label / score reconciliation; it
 * writes nothing and touches no database.
 *
 * Usage: php eval/marketplace_matching/inspect_dataset.php [heldout|calibration|all]
 */

declare(strict_types=1);

use App\Services\Matching\Support\ListingPairScorer;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$dataset = json_decode((string) file_get_contents(__DIR__.'/dataset.json'), true, 512, JSON_THROW_ON_ERROR);
$split = $argv[1] ?? 'all';

/** @var ListingPairScorer $scorer */
$scorer = $app->make(ListingPairScorer::class);

$categories = $dataset['categories'];

foreach ($dataset['pairs'] as $pair) {
    if ($split !== 'all' && $pair['split'] !== $split) {
        continue;
    }

    $result = $scorer->score(
        $pair['source']['title'],
        $pair['source']['description'] ?? null,
        $categories[$pair['source']['category']],
        $pair['candidate']['title'],
        $pair['candidate']['description'] ?? null,
        $categories[$pair['candidate']['category']],
    );

    printf(
        "%-6s %-22s label=%-5s score=%-3d band=%-8s T=%.3f C=%.0f D=%.3f inc=%-16s | %s <=> %s\n",
        $pair['id'],
        $pair['subgroup'],
        $pair['label'] ? 'true' : 'false',
        $result['score'],
        $result['band'],
        $result['title_score'],
        $result['category_score'],
        $result['description_score'],
        $result['incompatibility'] ?? '-',
        $pair['source']['title'],
        $pair['candidate']['title'],
    );
}
