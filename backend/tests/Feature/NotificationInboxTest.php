<?php

namespace Tests\Feature;

use App\Models\MarketplaceCategory;
use App\Models\User;
use App\Services\Marketplace\MarketplaceTransactionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PDO;
use Tests\Support\MarketplaceTransactionSchema;
use Tests\TestCase;

class NotificationInboxTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME));
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertSame('', $connection->selectOne('PRAGMA database_list')->file);
        $this->assertSame('array', config('cache.default'));

        MarketplaceTransactionSchema::legacy();
        MarketplaceTransactionSchema::expandAndBackfill();
    }

    public function test_inbox_preserves_recipient_scope_and_action_until_the_notification_is_read(): void
    {
        [$owner, $buyer] = User::factory()->count(2)->create(['role' => 'student', 'status' => 'active']);
        $category = MarketplaceCategory::create(['name' => 'Books']);
        $listing = $owner->marketplaceListings()->create([
            'category_id' => $category->id,
            'title' => 'Calculus book',
            'listing_type' => 'donation',
            'status' => 'active',
        ]);
        $request = app(MarketplaceTransactionService::class)->createBrowse($buyer, $listing->id, 'Calculus request');
        $notification = $owner->notifications()->firstOrFail();
        $inbox = '/api/v1/notifications';
        $read = $inbox.'/'.$notification->id.'/read';

        $this->getJson($inbox)->assertUnauthorized();

        Sanctum::actingAs($buyer);
        $this->getJson($inbox)->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson($read)->assertNotFound();

        Sanctum::actingAs($owner);
        $this->getJson($inbox)->assertOk()
            ->assertJsonPath('data.0.id', $notification->id)
            ->assertJsonPath('data.0.data.action_url', "/seller/requests?tab=requests&item={$listing->id}&request={$request->id}")
            ->assertJsonPath('data.0.read_at', null);
        $this->assertSame("/seller/requests?tab=requests&item={$listing->id}&request={$request->id}", $notification->data['action_url']);
        $this->getJson($inbox.'/unread-count')->assertJsonPath('data.unread_count', 1);
        $this->patchJson($read)->assertOk();
        $this->getJson($inbox.'/unread-count')->assertJsonPath('data.unread_count', 0);
        $this->assertNotNull($notification->refresh()->read_at);

        $owner->update(['status' => 'suspended']);
        $this->getJson($inbox)->assertForbidden();
    }

    public function test_unread_count_covers_all_unread_inbox_pages_and_only_the_current_account(): void
    {
        [$owner, $other] = User::factory()->count(2)->create(['role' => 'student', 'status' => 'active']);
        for ($i = 0; $i < 41; $i++) {
            $owner->notifications()->create([
                'id' => Str::uuid()->toString(),
                'type' => 'fixture',
                'data' => [],
                'created_at' => now()->subMinutes($i + 1),
            ]);
        }
        $owner->notifications()->create([
            'id' => Str::uuid()->toString(),
            'type' => 'fixture',
            'data' => [],
            'created_at' => now(),
            'read_at' => now(),
        ]);

        $endpoint = '/api/v1/notifications/unread-count';
        Sanctum::actingAs($owner);
        $this->getJson($endpoint)->assertExactJson(['data' => ['unread_count' => 41]]);
        $this->getJson($endpoint.'?include_recent=1')->assertExactJson(['data' => ['unread_count' => 41]]);

        Sanctum::actingAs($other);
        $this->getJson($endpoint)->assertExactJson(['data' => ['unread_count' => 0]]);
    }
}
