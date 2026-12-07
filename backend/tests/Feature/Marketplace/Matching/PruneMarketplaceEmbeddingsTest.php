<?php

namespace Tests\Feature\Marketplace\Matching;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PruneMarketplaceEmbeddingsTest extends TestCase
{
    public function test_it_prunes_only_expired_embedding_rows_for_the_configured_prefix(): void
    {
        $this->freezeTime();
        config(['cache.default' => 'database', 'cache.prefix' => 'app_!%', 'cache.stores.database.table' => 'cache']);
        (require database_path('migrations/0001_01_01_000001_create_cache_table.php'))->up();
        $expired = [
            'app_!%marketplace-embedding:old:same',
            'app_!%marketplace-embedding:previous-model:older',
        ];
        $retained = [
            'app_!%marketplace-embedding:current:fresh' => now()->getTimestamp() + 1,
            'app_!%marketplace-embedding-service:cooldown' => now()->getTimestamp(),
            'app_!%other-feature' => now()->getTimestamp(),
            'appx!Xmarketplace-embedding:another-prefix' => now()->getTimestamp(),
            'APP_!%marketplace-embedding:case-different-prefix' => now()->getTimestamp(),
        ];
        foreach (array_fill_keys($expired, now()->getTimestamp()) + $retained as $key => $expiration) {
            DB::table('cache')->insert(['key' => $key, 'value' => 'value', 'expiration' => $expiration]);
        }

        $this->artisan('marketplace:prune-expired-embeddings')
            ->expectsOutput('Removed 2 expired Marketplace embedding(s).')
            ->assertSuccessful();

        foreach ($expired as $key) {
            $this->assertDatabaseMissing('cache', ['key' => $key]);
        }
        foreach ($retained as $key => $expiration) {
            $this->assertDatabaseHas('cache', ['key' => $key, 'expiration' => $expiration]);
        }
    }

    public function test_it_skips_non_database_stores(): void
    {
        config(['cache.default' => 'array']);

        $this->artisan('marketplace:prune-expired-embeddings')
            ->expectsOutput('The configured cache is not a database store.')
            ->assertSuccessful();
    }
}
