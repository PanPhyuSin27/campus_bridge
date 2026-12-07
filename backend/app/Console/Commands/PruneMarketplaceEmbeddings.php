<?php

namespace App\Console\Commands;

use App\Services\Matching\Support\SemanticSimilarityService;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class PruneMarketplaceEmbeddings extends Command
{
    protected $signature = 'marketplace:prune-expired-embeddings';

    protected $description = 'Remove expired Marketplace title embeddings from the configured database cache';

    public function handle(): int
    {
        $name = config('cache.default');
        $store = Cache::store($name)->getStore();
        if (! $store instanceof DatabaseStore) {
            $this->line('The configured cache is not a database store.');

            return self::SUCCESS;
        }

        $cache = $store->getConnection()->table(config("cache.stores.{$name}.table"));
        $prefix = $store->getPrefix().SemanticSimilarityService::EMBEDDING_KEY_PREFIX;
        $pattern = strtr($prefix, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $column = $cache->getGrammar()->wrap('key');
        $now = now()->getTimestamp();
        $expired = $cache->where('expiration', '<=', $now);
        $removed = 0;

        (clone $expired)->whereRaw("{$column} LIKE ? ESCAPE '!'", [$pattern])
            ->select('key')
            ->chunkById(500, function (Collection $rows) use ($expired, $prefix, &$removed): void {
                // The SQL comparison can be case-insensitive on the configured connection.
                $keys = $rows->pluck('key')->filter(fn (string $key): bool => str_starts_with($key, $prefix));
                $removed += (clone $expired)->whereIn('key', $keys)->delete();
            }, 'key');

        $this->info("Removed {$removed} expired Marketplace embedding(s).");

        return self::SUCCESS;
    }
}
