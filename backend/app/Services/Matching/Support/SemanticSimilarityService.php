<?php

namespace App\Services\Matching\Support;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class SemanticSimilarityService
{
    public const EMBEDDING_KEY_PREFIX = 'marketplace-embedding:';

    public function __construct(private readonly MarketplaceEmbeddingClient $client) {}

    public function enabled(): bool
    {
        return (bool) config('marketplace_matching.ai.enabled');
    }

    public static function titleKey(string $title): ?string
    {
        $canonical = self::canonicalTitle($title);

        return $canonical === null ? null : hash('sha256', $canonical);
    }

    /**
     * @param  iterable<string>  $titles
     * @return array<string, list<float|int>> Vectors indexed by the canonical title hash.
     */
    public function embeddings(iterable $titles): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $settings = config('marketplace_matching.ai');
        $budget = max(0.0, min(10.0, (float) $settings['budget']));
        $deadline = hrtime(true) + (int) ($budget * 1_000_000_000);
        $limit = max(1, min(1024, (int) $settings['max_titles']));
        $ttl = max(0, (int) $settings['cache_seconds']);
        $prefix = self::EMBEDDING_KEY_PREFIX.hash('sha256', serialize($settings['identity']));
        $serviceKey = 'marketplace-embedding-service:'.hash('sha256', rtrim($settings['url'], '/'));

        $unique = [];
        foreach ($titles as $title) {
            $title = self::canonicalTitle($title);
            if ($title !== null) {
                $unique[hash('sha256', $title)] = $title;
            }
            if (count($unique) >= $limit) {
                break;
            }
        }

        if ($unique === []) {
            return [];
        }

        $vectors = [];
        $keys = array_map(static fn (string $hash): string => $prefix.':'.$hash, array_keys($unique));
        $lock = null;
        try {
            if ($ttl > 0) {
                foreach (Cache::many($keys) as $key => $value) {
                    if (CosineSimilarity::isUnitVector($value, $settings['identity']['dimensions'])) {
                        $vectors[substr($key, -64)] = $value;
                    }
                }
            }

            $missing = array_diff_key($unique, $vectors);
            if ($missing === [] || $budget <= 0.0 || Cache::has($serviceKey.':cooldown')) {
                return $vectors;
            }

            $store = Cache::getStore();
            if ($store instanceof LockProvider) {
                $claim = $store->lock($serviceKey.':inference', (int) ceil($budget) + 2);
                if (! $claim->get()) {
                    return $vectors;
                }
                $lock = $claim;
                if (Cache::has($serviceKey.':cooldown')) {
                    return $vectors;
                }
                // Another operation could have filled these entries before we got the lock.
                if ($ttl > 0) {
                    $missingKeys = array_map(static fn (string $hash): string => $prefix.':'.$hash, array_keys($missing));
                    foreach (Cache::many($missingKeys) as $key => $value) {
                        if (CosineSimilarity::isUnitVector($value, $settings['identity']['dimensions'])) {
                            $vectors[substr($key, -64)] = $value;
                        }
                    }
                    $missing = array_diff_key($missing, $vectors);
                }
            }

            foreach (array_chunk($missing, max(1, min(32, (int) $settings['batch_size'])), true) as $batch) {
                $remaining = ($deadline - hrtime(true)) / 1_000_000_000;
                if ($remaining < 0.002) {
                    break;
                }

                $embeddings = $this->client->fetch(array_values($batch), $settings, $remaining);
                if ($embeddings === null) {
                    if ((int) $settings['cooldown_seconds'] > 0) {
                        Cache::put($serviceKey.':cooldown', true, (int) $settings['cooldown_seconds']);
                    }
                    break;
                }

                $write = [];
                foreach (array_keys($batch) as $index => $hash) {
                    $vectors[$hash] = $embeddings[$index];
                    $write[$prefix.':'.$hash] = $embeddings[$index];
                }
                if ($ttl > 0) {
                    Cache::putMany($write, $ttl);
                }
            }
        } catch (Throwable) {
            // A cache or transport failure must leave the rule engine available.
        } finally {
            $this->release($lock);
        }

        return $vectors;
    }

    private function release(?Lock $lock): void
    {
        try {
            $lock?->release();
        } catch (Throwable) {
            // The lock expires independently if the cache is temporarily unavailable.
        }
    }

    private static function canonicalTitle(string $title): ?string
    {
        // Match Python str.strip() for Unicode whitespace and keep case and punctuation.
        $whitespace = '[\p{Z}\x{0009}-\x{000D}\x{001C}-\x{001F}\x{0085}]';
        $title = preg_replace('/^'.$whitespace.'+|'.$whitespace.'+$/uD', '', $title);

        return $title !== null && $title !== '' && mb_strlen($title, 'UTF-8') <= 180 ? $title : null;
    }
}
