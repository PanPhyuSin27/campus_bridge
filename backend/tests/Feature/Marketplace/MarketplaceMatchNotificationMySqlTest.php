<?php

namespace Tests\Feature\Marketplace;

use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\Marketplace\MarketplaceMatchNotifier;
use Tests\Support\InteractsWithIsolatedMySql;
use Tests\Support\MarketplaceTransactionSchema;
use Tests\TestCase;

final class MarketplaceMatchNotificationMySqlTest extends TestCase
{
    use InteractsWithIsolatedMySql;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIsolatedMySql();
    }

    protected function tearDown(): void
    {
        $this->tearDownIsolatedMySql();
        parent::tearDown();
    }

    protected function createIsolatedSchema(): void
    {
        MarketplaceTransactionSchema::legacy();
        MarketplaceTransactionSchema::expandAndBackfill();
    }

    public function test_concurrent_deliveries_from_opposite_directions_insert_each_recipient_once(): void
    {
        [$seller, $buyer] = User::factory()->count(2)->create(['role' => 'student', 'status' => 'active']);
        $category = MarketplaceCategory::create(['name' => 'Electronics']);
        $supply = $this->listing($seller, $category, 'sale');
        $wanted = $this->listing($buyer, $category, 'wanted');
        $barrier = $this->isolatedWorkDir.'/start-delivery';
        $release = $this->isolatedWorkDir.'/insert-notifications';

        $supplyWorker = $this->startDelivery($supply, $wanted, $barrier, $release);
        $wantedWorker = $this->startDelivery($wanted, $supply, $barrier, $release);
        touch($barrier);
        $this->waitForFile($this->isolatedWorkDir.'/before-insert-'.$supply->id);
        $this->waitForFile($this->isolatedWorkDir.'/before-insert-'.$wanted->id);
        $this->assertDatabaseCount('notifications', 0);
        touch($release);

        $first = $this->waitForWorker($supplyWorker);
        $second = $this->waitForWorker($wantedWorker);
        $this->assertTrue($first['ok'], $first['message'] ?? 'Supply delivery failed.');
        $this->assertTrue($second['ok'], $second['message'] ?? 'Wanted delivery failed.');
        $this->assertNotSame($first['connection_id'], $second['connection_id']);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame('marketplace_matching_wanted_found', $seller->notifications()->sole()->type);
        $this->assertSame('marketplace_matching_item_found', $buyer->notifications()->sole()->type);
    }

    private function startDelivery(MarketplaceListing $source, MarketplaceListing $candidate, string $barrier, string $release): array
    {
        return $this->startHttpWorker([
            'barrier' => $barrier,
            'expected_server_uuid' => getenv('CAMPUSBRIDGE_MYSQL_SERVER_UUID'),
            'marketplace_match_delivery' => [
                (int) $source->id,
                MarketplaceMatchNotifier::fingerprint($source),
                [$candidate->id => MarketplaceMatchNotifier::fingerprint($candidate)],
            ],
            'gate' => [
                'repository' => 'marketplace_match_delivery',
                'before_signal' => $this->isolatedWorkDir.'/before-insert-'.$source->id,
                'release' => $release,
            ],
        ]);
    }

    private function listing(User $owner, MarketplaceCategory $category, string $type): MarketplaceListing
    {
        return MarketplaceListing::create([
            'user_id' => $owner->id,
            'category_id' => $category->id,
            'listing_type' => $type,
            'title' => 'Dell Laptop',
            'price' => $type === 'sale' ? '15.00' : null,
            'status' => 'pending',
        ]);
    }
}
