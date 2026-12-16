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

    public function test_inbox_paginates_only_the_current_users_notifications_newest_first(): void
    {
        $this->freezeSecond();
        [$owner, $other] = User::factory()->count(2)->create(['role' => 'student', 'status' => 'active']);
        $ownedIds = [];
        foreach (range(23, 1) as $minutesAgo) {
            $ownedIds[] = $this->createInboxNotification($owner, $minutesAgo, read: $minutesAgo === 1);
        }
        $this->createInboxNotification($other, 0);
        $newestFirst = array_reverse($ownedIds);
        $endpoint = '/api/v1/notifications?filter=all&user_id='.$other->id;

        Sanctum::actingAs($owner);
        $first = $this->getJson($endpoint)->assertOk()
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 12)
            ->assertJsonPath('meta.total', 23)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.from', 1)
            ->assertJsonPath('meta.to', 12);
        $this->assertSame(array_slice($newestFirst, 0, 12), array_column($first->json('data'), 'id'));

        $last = $this->getJson($endpoint.'&page=2')->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.from', 13)
            ->assertJsonPath('meta.to', 23)
            ->assertJsonPath('links.next', null);
        $this->assertSame(array_slice($newestFirst, 12), array_column($last->json('data'), 'id'));
    }

    public function test_unread_filter_runs_before_pagination_and_reports_when_the_last_page_empties(): void
    {
        $this->freezeSecond();
        [$owner, $other] = User::factory()->count(2)->create(['role' => 'student', 'status' => 'active']);
        foreach (range(1, 12) as $minutesAgo) {
            $this->createInboxNotification($owner, $minutesAgo, read: true);
        }
        $unreadIds = [];
        foreach (range(13, 23) as $minutesAgo) {
            $unreadIds[] = $this->createInboxNotification($owner, $minutesAgo);
        }
        $this->createInboxNotification($other, 0);

        Sanctum::actingAs($owner);
        $inbox = '/api/v1/notifications';
        $first = $this->getJson($inbox.'?filter=unread&per_page=10')->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 11)
            ->assertJsonPath('meta.last_page', 2);
        $this->assertSame(array_slice($unreadIds, 0, 10), array_column($first->json('data'), 'id'));
        $this->assertSame(array_fill(0, 10, null), array_column($first->json('data'), 'read_at'));

        $nextPage = $first->json('links.next');
        parse_str(parse_url($nextPage, PHP_URL_QUERY) ?? '', $query);
        $this->assertSame(['per_page' => '10', 'filter' => 'unread', 'page' => '2'], $query);
        $this->getJson($nextPage)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $unreadIds[10])
            ->assertJsonPath('meta.current_page', 2);
        $this->patchJson($inbox.'/'.$unreadIds[10].'/read')->assertOk();
        $this->getJson($nextPage)->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 10)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 1);
        $this->getJson($inbox.'/unread-count')->assertJsonPath('data.unread_count', 10);
    }

    public function test_mark_all_as_read_updates_unread_notifications_across_pages_for_the_current_user(): void
    {
        $this->freezeSecond();
        [$owner, $other] = User::factory()->count(2)->create(['role' => 'student', 'status' => 'active']);
        foreach (range(1, 21) as $minutesAgo) {
            $this->createInboxNotification($owner, $minutesAgo);
        }
        $readId = $this->createInboxNotification($owner, 30, read: true);
        $otherId = $this->createInboxNotification($other, 0);
        $inbox = '/api/v1/notifications';

        Sanctum::actingAs($owner);
        $this->patchJson($inbox.'/read-all?filter=unread&page=2&per_page=10')->assertOk()
            ->assertJsonPath('updated_count', 21);
        $this->assertSame(0, $owner->unreadNotifications()->count());
        $this->assertSame(22, $owner->notifications()->count());
        $this->assertSame(now()->subMinute()->toDateTimeString(), $owner->notifications()->findOrFail($readId)->read_at->toDateTimeString());
        $this->assertNull($other->notifications()->findOrFail($otherId)->read_at);

        $this->getJson($inbox.'?filter=unread&page=2')->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonCount(0, 'data');
        $this->getJson($inbox.'/unread-count')->assertJsonPath('data.unread_count', 0);
        $this->patchJson($inbox.'/read-all')->assertJsonPath('updated_count', 0);
    }

    private function createInboxNotification(User $user, int $minutesAgo, bool $read = false): string
    {
        return $user->notifications()->create([
            'id' => Str::uuid()->toString(),
            'type' => 'fixture',
            'data' => [],
            'created_at' => now()->subMinutes($minutesAgo),
            'read_at' => $read ? now()->subMinute() : null,
        ])->id;
    }
}
