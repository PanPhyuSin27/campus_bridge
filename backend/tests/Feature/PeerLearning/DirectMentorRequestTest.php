<?php

namespace Tests\Feature\PeerLearning;

use App\Models\Availability;
use App\Models\CustomTopic;
use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Models\User;
use App\Notifications\PeerLearning\MentorRequestReceived;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Direct Mentor Request: a learner requests a mentor post without creating a
 * Learning Request first. The service still creates an internal, private
 * request so the existing match/acceptance machinery is reused unchanged.
 */
class DirectMentorRequestTest extends TestCase
{
    private const ENDPOINT = '/api/v1/mentors/posts';

    private const FEED_ENDPOINT = '/api/v1/peer-learning/feed';

    private int $subjectOfferingId;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME));
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertSame('', $connection->selectOne('PRAGMA database_list')->file);
        $this->assertSame('array', config('cache.default'));

        Carbon::setTestNow(Carbon::parse('2026-11-27 09:00:00', 'Asia/Yangon'));
        CarbonImmutable::setTestNow(
            CarbonImmutable::parse('2026-11-27 09:00:00', 'Asia/Yangon')
        );

        $this->createTestSchema();
        (require database_path('migrations/2026_11_05_000022_create_notifications_table.php'))->up();
        $this->subjectOfferingId = $this->createSubjectOffering('Mathematics');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_a_learner_can_request_a_post_without_an_existing_learning_request(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();

        // No PeerLearningRequest exists yet.
        $this->assertSame(0, PeerLearningRequest::query()->count());

        $this->send($learner, $post, ['message' => 'I would like to join.'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.mentor_post_id', $post->id)
            ->assertJsonPath('data.mentor_profile_id', $profile->id)
            ->assertJsonPath('data.message', 'I would like to join.');

        $this->assertSame(1, PeerLearningRequest::query()->count());
        $this->assertSame(1, PeerLearningMatch::query()->count());
    }

    public static function notificationQueueDrivers(): array
    {
        return [
            'synchronous queue' => ['sync'],
            'database queue' => ['database'],
        ];
    }

    #[DataProvider('notificationQueueDrivers')]
    public function test_direct_request_broadcast_waits_for_outer_commit_and_matches_its_notification(string $driver): void
    {
        $frames = $this->captureNotificationBroadcasts($driver);
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        DB::beginTransaction();
        $matchId = $this->send($this->student(), $post)->assertCreated()->json('data.id');
        $notification = $mentor->notifications()->sole();
        $this->assertEmpty($frames);
        $this->assertDatabaseCount('jobs', 0);
        DB::commit();

        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame('/peer-learning/mentor?section=incoming&request='.$matchId, $notification->data['action_url']);
        if ($driver === 'database') {
            $this->assertEmpty($frames);
            $this->assertDatabaseCount('jobs', 1);
            $job = Queue::connection('database')->pop();
            $this->assertNotNull($job);
            $job->fire();
            $this->assertDatabaseCount('jobs', 0);
        }

        $this->assertSame([
            'channel' => 'private-App.Models.User.'.$mentor->id,
            'event' => BroadcastNotificationCreated::class,
            'payload' => [...$notification->data, 'id' => $notification->id, 'type' => MentorRequestReceived::class, 'socket' => null],
        ], $frames->sole());
    }

    #[DataProvider('notificationQueueDrivers')]
    public function test_outer_and_nested_rollbacks_discard_direct_request_broadcasts(string $driver): void
    {
        $frames = $this->captureNotificationBroadcasts($driver);
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();

        DB::beginTransaction();
        $this->send($learner, $post)->assertCreated();
        $this->assertDatabaseCount('notifications', 1);
        DB::rollBack();
        $this->assertEmpty($frames);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('notifications', 0);

        DB::beginTransaction();
        DB::beginTransaction();
        $this->send($learner, $post)->assertCreated();
        $rolledBackId = $mentor->notifications()->sole()->id;
        DB::rollBack();
        $this->assertEmpty($frames);
        $this->assertDatabaseCount('jobs', 0);

        $this->send($learner, $post)->assertCreated();
        $survivingId = $mentor->notifications()->sole()->id;
        $this->assertNotSame($rolledBackId, $survivingId);
        DB::commit();

        if ($driver === 'database') {
            $this->assertDatabaseCount('jobs', 1);
            $job = Queue::connection('database')->pop();
            $this->assertNotNull($job);
            $job->fire();
        }

        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame($survivingId, $frames->sole()['payload']['id']);
    }

    private function captureNotificationBroadcasts(string $driver): Collection
    {
        (require database_path('migrations/0001_01_01_000002_create_jobs_table.php'))->up();
        config([
            'queue.default' => $driver,
            'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.after_commit' => false,
            'broadcasting.default' => 'recording',
            'broadcasting.connections.recording.driver' => 'recording',
        ]);

        $frames = collect();
        $broadcaster = Mockery::mock(Broadcaster::class);
        $broadcaster->shouldReceive('broadcast')->andReturnUsing(
            function (array $channels, string $event, array $payload) use ($frames): void {
                $frames->push(['channel' => (string) $channels[0], 'event' => $event, 'payload' => $payload]);
            }
        );
        app(BroadcastManager::class)->extend('recording', fn () => $broadcaster);

        return $frames;
    }

    public function test_message_is_optional_and_may_be_empty(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();

        $this->send($learner, $post)->assertCreated()
            ->assertJsonPath('data.message', null);

        $this->actingAs($learner, 'sanctum');
    }

    public function test_an_empty_string_message_is_accepted(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();

        $this->send($learner, $post, ['message' => ''])->assertCreated();
    }

    public function test_source_is_server_controlled_and_always_direct(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();

        // A client attempting to force a public source is rejected outright.
        $this->send($learner, $post, ['source' => 'feed'])->assertUnprocessable();

        $this->send($learner, $post)->assertCreated();

        $this->assertDatabaseHas('peer_learning_requests', [
            'learner_id' => $learner->id,
            'source' => 'direct',
            'status' => 'open',
        ]);
    }

    public function test_client_cannot_control_server_owned_fields(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();
        $other = $this->student();

        foreach ([
            ['learner_id' => $other->id],
            ['mentor_profile_id' => 999999],
            ['status' => 'accepted'],
            ['custom_topic_id' => 1],
            ['learning_goal' => 'Invented goal'],
        ] as $payload) {
            $this->send($learner, $post, $payload)->assertUnprocessable();
        }

        $this->assertSame(0, PeerLearningMatch::query()->count());
    }

    public function test_normal_learning_request_creation_is_always_feed(): void
    {
        $learner = $this->student();

        $this->actingAs($learner, 'sanctum')->postJson(
            '/api/v1/peer-learning/requests',
            [
                'subject_offering_id' => $this->subjectOfferingId,
                'title' => 'Help with algebra',
                'description' => 'Please help me.',
            ]
        )->assertCreated()->assertJsonPath('data.source', 'feed');

        $this->assertDatabaseHas('peer_learning_requests', [
            'learner_id' => $learner->id,
            'source' => 'feed',
        ]);
    }

    public function test_existing_rows_default_to_feed(): void
    {
        $learner = $this->student();

        // Insert without touching source, mimicking a pre-migration row.
        $id = DB::table('peer_learning_requests')->insertGetId([
            'learner_id' => $learner->id,
            'subject_offering_id' => $this->subjectOfferingId,
            'title' => 'Legacy request',
            'preferred_mode' => 'either',
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(
            'feed',
            DB::table('peer_learning_requests')->where('id', $id)->value('source')
        );
    }

    public function test_direct_request_against_an_official_subject_post(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();
        $this->send($learner, $post)->assertCreated();

        $internal = PeerLearningRequest::query()->firstOrFail();

        $this->assertSame($this->subjectOfferingId, (int) $internal->subject_offering_id);
        $this->assertNull($internal->custom_topic_id);
        $this->assertSame($post->title, $internal->title);
        $this->assertSame('direct', $internal->source);
    }

    public function test_direct_request_against_a_multi_topic_custom_post_selects_no_topic(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, [
            'subject_offering_id' => null,
            'custom_topic_id' => null,
        ]);
        $this->attachTopics($post, ['How to dance', 'How to sing', 'How to paint']);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();
        $this->send($learner, $post)->assertCreated();

        $internal = PeerLearningRequest::query()->firstOrFail();

        // No arbitrary topic is chosen, and no official offering is invented.
        $this->assertNull($internal->custom_topic_id);
        $this->assertNull($internal->subject_offering_id);
        $this->assertSame('direct', $internal->source);
    }

    public function test_direct_requests_are_excluded_from_another_mentors_feed(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $requester = $this->student();
        $this->send($requester, $post)->assertCreated();

        // A public feed request must still be visible, proving the filter works.
        $publicLearner = $this->student();
        $this->createFeedRequest($publicLearner, 'Public need');

        [$viewer] = $this->mentor();
        $feed = $this->actingAs($viewer, 'sanctum')
            ->getJson(self::FEED_ENDPOINT)
            ->assertOk();

        $ids = collect($feed->json('data'))->pluck('id')->all();
        $internalId = PeerLearningRequest::query()
            ->where('source', 'direct')
            ->value('id');

        $this->assertNotContains($internalId, $ids);
        $this->assertCount(1, $ids);
        $this->assertSame('feed', $feed->json('data.0.source'));
    }

    public function test_a_learner_does_not_see_their_own_learning_needs_in_the_feed(): void
    {
        [$viewer] = $this->mentor();
        $ownNeed = $this->createFeedRequest($viewer, 'My own need');
        $otherNeed = $this->createFeedRequest($this->student(), 'Another learner need');

        $feed = $this->actingAs($viewer, 'sanctum')
            ->getJson(self::FEED_ENDPOINT)
            ->assertOk();

        $ids = collect($feed->json('data'))->pluck('id')->all();
        $this->assertNotContains($ownNeed->id, $ids);
        $this->assertContains($otherNeed->id, $ids);
    }

    public function test_learning_needs_feed_requires_authentication(): void
    {
        $this->getJson(self::FEED_ENDPOINT)->assertUnauthorized();
    }

    public function test_an_administrator_with_an_active_mentor_profile_cannot_access_the_feed(): void
    {
        [$viewer] = $this->mentor();
        $viewer->update(['role' => 'admin']);

        $this->actingAs($viewer, 'sanctum')
            ->getJson(self::FEED_ENDPOINT)
            ->assertForbidden();
    }

    public function test_learning_needs_feed_and_other_learners_details_are_forbidden_without_a_mentor_profile(): void
    {
        $viewer = $this->student();
        $request = $this->createFeedRequest($this->student(), 'Another learner’s need');

        $this->actingAs($viewer, 'sanctum')->getJson(self::FEED_ENDPOINT)->assertForbidden();
        $this->getJson('/api/v1/peer-learning/requests/'.$request->id)->assertForbidden();
    }

    public function test_mentor_registration_and_activation_control_feed_access_without_a_sharing_post(): void
    {
        $viewer = $this->student();
        $request = $this->createFeedRequest($this->student(), 'Calculus practice');

        $this->actingAs($viewer, 'sanctum');
        $this->postJson('/api/v1/mentor/profile', ['introduction' => 'Happy to help.'])
            ->assertCreated()->assertJsonPath('data.is_active', true);
        $this->assertDatabaseCount('mentor_posts', 0);
        $this->getJson(self::FEED_ENDPOINT)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $request->id);
        $this->getJson('/api/v1/peer-learning/requests/'.$request->id)->assertForbidden();

        $this->postJson('/api/v1/mentor/profile/deactivate')->assertOk()
            ->assertJsonPath('data.is_active', false);
        $this->getJson(self::FEED_ENDPOINT)->assertForbidden();
        $this->postJson('/api/v1/mentor/profile/reactivate')->assertOk();
        $this->getJson(self::FEED_ENDPOINT)->assertOk();
    }

    public function test_a_suspended_student_with_an_active_mentor_profile_cannot_access_the_feed(): void
    {
        [$viewer] = $this->mentor();
        $viewer->update(['status' => 'suspended']);

        $this->actingAs($viewer, 'sanctum')->getJson(self::FEED_ENDPOINT)
            ->assertForbidden()->assertJsonPath('message', 'Your account is not active.');
    }

    public function test_profile_deactivation_stops_new_requests_and_preserves_existing_requests(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $need = $this->createFeedRequest($learner, 'Calculus practice');

        $matchId = $this->send($learner, $post)->assertCreated()->json('data.id');
        $this->actingAs($mentor, 'sanctum')->getJson(self::FEED_ENDPOINT)
            ->assertOk()->assertJsonPath('data.0.id', $need->id);

        $this->postJson('/api/v1/mentor/profile/deactivate')->assertOk();
        $this->getJson(self::FEED_ENDPOINT)->assertForbidden();
        $this->getJson('/api/v1/peer-learning/incoming-requests')
            ->assertOk()->assertJsonPath('data.0.id', $matchId);
        $this->send($this->student(), $post)->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_unavailable');

        $this->actingAs($mentor, 'sanctum')
            ->postJson('/api/v1/peer-learning/matches/'.$matchId.'/accept')
            ->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->getJson('/api/v1/peer-learning/mentor/accepted-matches')
            ->assertOk()->assertJsonPath('data.0.id', $matchId);
        $bookingId = $this->postJson('/api/v1/peer-learning/matches/'.$matchId.'/bookings/propose', [
            'match_ids' => [$matchId],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertCreated()->json('data.0.id');

        $this->actingAs($learner, 'sanctum')
            ->postJson('/api/v1/peer-learning/bookings/'.$bookingId.'/confirm')
            ->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->actingAs($mentor, 'sanctum')->getJson('/api/v1/peer-learning/mentor-bookings')
            ->assertOk()->assertJsonPath('data.0.id', $bookingId);
        $this->assertSame('published', $post->refresh()->status);
    }

    public function test_a_student_without_a_mentor_profile_can_manage_their_own_learning_need(): void
    {
        $this->actingAs($this->student(), 'sanctum');
        $endpoint = '/api/v1/peer-learning/requests';
        $id = $this->postJson($endpoint, [
            'subject_offering_id' => $this->subjectOfferingId,
            'title' => 'My study plan',
            'description' => 'I would like help studying.',
        ])->assertCreated()->json('data.id');

        $this->getJson($endpoint)->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson($endpoint.'/'.$id)->assertOk()->assertJsonPath('data.id', $id);
        $this->patchJson($endpoint.'/'.$id, ['title' => 'My updated study plan'])
            ->assertOk()->assertJsonPath('data.title', 'My updated study plan');
        $this->deleteJson($endpoint.'/'.$id)->assertOk();
        $this->assertDatabaseMissing('peer_learning_requests', ['id' => $id]);
    }

    public function test_private_direct_request_detail_is_not_accessible_to_unrelated_users(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $requester = $this->student();
        $this->send($requester, $post)->assertCreated();
        $internalId = PeerLearningRequest::query()->value('id');

        // Unrelated student may not view it.
        $stranger = $this->student();
        $this->actingAs($stranger, 'sanctum')
            ->getJson('/api/v1/peer-learning/requests/'.$internalId)
            ->assertForbidden();

        // The owner may.
        $this->actingAs($requester, 'sanctum')
            ->getJson('/api/v1/peer-learning/requests/'.$internalId)
            ->assertOk()
            ->assertJsonPath('data.source', 'direct');
    }

    public function test_direct_request_appears_in_learner_history(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();
        $this->send($learner, $post)->assertCreated();

        $history = $this->actingAs($learner, 'sanctum')
            ->getJson('/api/v1/peer-learning/requests')
            ->assertOk();

        $this->assertCount(1, $history->json('data'));
        $this->assertSame('direct', $history->json('data.0.source'));
        $this->assertSame(1, $history->json('data.0.matches_count'));
    }

    public function test_direct_request_appears_in_the_correct_mentors_incoming_requests(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        [, $otherProfile] = $this->mentor();

        $learner = $this->student();
        $this->send($learner, $post)->assertCreated();

        $incoming = $this->actingAs($mentor, 'sanctum')
            ->getJson('/api/v1/peer-learning/incoming-requests')
            ->assertOk();

        $this->assertCount(1, $incoming->json('data'));
        $this->assertSame($post->id, $incoming->json('data.0.mentor_post_id'));
        $this->assertNotSame($otherProfile->id, $incoming->json('data.0.mentor_profile_id'));
    }

    public function test_a_duplicate_direct_request_is_prevented(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();

        $this->send($learner, $post)->assertCreated();

        $this->send($learner, $post)
            ->assertStatus(409)
            ->assertJsonPath('code', 'duplicate_request');

        $this->assertSame(1, PeerLearningRequest::query()->count());
        $this->assertSame(1, PeerLearningMatch::query()->count());
    }

    public function test_duplicate_prevention_spans_direct_and_request_based_paths(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();
        $feedRequest = $this->createFeedRequest($learner, 'Public need');

        // Request-based submission first.
        $this->actingAs($learner, 'sanctum')->postJson(
            '/api/v1/peer-learning/requests/'.$feedRequest->id.'/matches',
            ['mentor_post_id' => $post->id]
        )->assertCreated();

        // A direct submission for the same post must also be refused.
        $this->send($learner, $post)
            ->assertStatus(409)
            ->assertJsonPath('code', 'duplicate_request');
    }

    public function test_duplicate_prevention_spans_request_based_then_direct_paths(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 3]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();

        // Direct request first, then attempt the same post through a feed request.
        $this->send($learner, $post)->assertCreated();

        $feedRequest = $this->createFeedRequest($learner, 'Public need');

        $this->actingAs($learner, 'sanctum')->postJson(
            '/api/v1/peer-learning/requests/'.$feedRequest->id.'/matches',
            ['mentor_post_id' => $post->id]
        )->assertStatus(409)->assertJsonPath('code', 'duplicate_request');

        $this->assertSame(1, PeerLearningMatch::query()->count());
    }

    public function test_rejected_direct_request_can_be_retried(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();
        $this->send($learner, $post)->assertCreated();

        $match = PeerLearningMatch::query()->firstOrFail();
        $this->actingAs($mentor, 'sanctum')
            ->postJson('/api/v1/peer-learning/matches/'.$match->id.'/reject')
            ->assertOk();

        // Historical record is preserved, and no longer blocks a retry.
        $this->send($learner, $post)->assertCreated();
        $this->assertSame(2, PeerLearningRequest::query()->count());
        $this->assertSame(1, PeerLearningMatch::query()->where('status', 'rejected')->count());
    }

    public function test_cancelled_direct_request_can_be_retried(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();
        $this->send($learner, $post)->assertCreated();

        PeerLearningMatch::query()->update(['status' => 'cancelled']);

        $this->send($learner, $post)->assertCreated();
    }

    public function test_self_request_is_prevented(): void
    {
        $user = $this->student();
        $profile = MentorProfile::query()->create([
            'user_id' => $user->id,
            'is_active' => true,
        ]);
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $this->send($user, $post)
            ->assertStatus(422)
            ->assertJsonPath('code', 'self_request');

        $this->assertSame(0, PeerLearningMatch::query()->count());
    }

    public function test_unpublished_post_is_rejected(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['status' => 'draft']);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();

        $this->send($learner, $post)
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_unavailable');
    }

    public function test_post_without_usable_availability_is_rejected(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(-5), $this->date(-1));

        $learner = $this->student();

        $this->send($learner, $post)
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_unavailable');
    }

    public function test_full_post_is_rejected(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $other = $this->student();
        $otherRequest = $this->createFeedRequest($other, 'Occupying seat');
        $occupying = PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $otherRequest->id,
            'mentor_profile_id' => $profile->id,
            'mentor_post_id' => $post->id,
            'status' => 'accepted',
        ]);
        $this->assertNotNull($occupying);

        $learner = $this->student();

        $this->send($learner, $post)
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_full');
    }

    public function test_pending_requests_are_preserved_when_a_direct_request_is_made(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $pendingLearner = $this->student();
        $pendingRequest = $this->createFeedRequest($pendingLearner, 'Existing pending');
        $pendingMatch = PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $pendingRequest->id,
            'mentor_profile_id' => $profile->id,
            'mentor_post_id' => $post->id,
            'status' => 'pending',
        ]);

        $learner = $this->student();
        $this->send($learner, $post)->assertCreated();

        // Option B: the other learner's pending request is untouched.
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $pendingMatch->id,
            'status' => 'pending',
        ]);
    }

    public function test_availability_conflict_prevents_a_direct_request(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();

        // The learner already has a pending match over the same window via
        // a different mentor post.
        [, $otherProfile] = $this->mentor();
        $otherPost = $this->publishedPost($otherProfile, ['max_participants' => 2]);
        $this->addSlot($otherPost, $this->date(10), $this->date(20));

        $existingRequest = $this->createFeedRequest($learner, 'Existing');
        PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $existingRequest->id,
            'mentor_profile_id' => $otherProfile->id,
            'mentor_post_id' => $otherPost->id,
            'status' => 'pending',
        ]);

        $this->send($learner, $post)
            ->assertStatus(409)
            ->assertJsonPath('code', 'pending_request_conflict');
    }

    public function test_internal_request_is_rolled_back_when_match_creation_fails(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();

        // Force the match insert to fail through a duplicate primary key.
        $database = DB::connection();
        $database->statement(
            'CREATE TRIGGER fail_direct_match BEFORE INSERT ON peer_learning_matches '
            ."BEGIN SELECT RAISE(ABORT, 'forced failure'); END"
        );

        $this->send($learner, $post)->assertStatus(500);

        $database->statement('DROP TRIGGER IF EXISTS fail_direct_match');

        // No orphan internal request survives the failed transaction.
        $this->assertSame(0, PeerLearningRequest::query()->count());
        $this->assertSame(0, PeerLearningMatch::query()->count());
    }

    public function test_a_direct_request_can_be_accepted_by_its_mentor(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();
        $this->send($learner, $post)->assertCreated();

        $match = PeerLearningMatch::query()->firstOrFail();

        $this->actingAs($mentor, 'sanctum')
            ->postJson('/api/v1/peer-learning/matches/'.$match->id.'/accept')
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $match->id,
            'status' => 'accepted',
        ]);
        // The internal request follows the existing matched lifecycle.
        $this->assertSame(
            'matched',
            PeerLearningRequest::query()->value('status')
        );
    }

    public function test_direct_request_responses_never_expose_the_private_meeting_link(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, [
            'meeting_url' => 'https://meet.google.com/private-direct-link',
        ]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();
        $response = $this->send($learner, $post)->assertCreated();

        $this->assertStringNotContainsString(
            'private-direct-link',
            $response->getContent()
        );
    }

    public function test_a_direct_request_record_cannot_be_reused_for_request_based_matching(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 3]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        [, $otherProfile] = $this->mentor();
        $otherPost = $this->publishedPost($otherProfile, ['max_participants' => 3]);
        $this->addSlot($otherPost, $this->date(12), $this->date(20));

        $learner = $this->student();
        $this->send($learner, $post)->assertCreated();

        $directRequestId = PeerLearningRequest::query()->value('id');

        // The internal anchor must not become a matching context for another post.
        $this->actingAs($learner, 'sanctum')->postJson(
            '/api/v1/peer-learning/requests/'.$directRequestId.'/matches',
            ['mentor_post_id' => $otherPost->id]
        )->assertForbidden()->assertJsonPath('code', 'request_not_public');

        $this->assertSame(1, PeerLearningMatch::query()->count());
    }

    /**
     * Regression: the learner history must expose the fields the frontend uses
     * to hide actions (source + matches_count), otherwise the UI cannot mirror
     * the backend permission rules.
     */
    public function test_learner_history_exposes_source_and_matches_count_for_every_request(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();
        $this->createFeedRequest($learner, 'A public need');
        $this->send($learner, $post)->assertCreated();

        $history = $this->actingAs($learner, 'sanctum')
            ->getJson('/api/v1/peer-learning/requests')
            ->assertOk();

        $data = $history->json('data');
        $this->assertCount(2, $data);

        foreach ($data as $item) {
            $this->assertArrayHasKey('source', $item);
            $this->assertContains($item['source'], ['feed', 'direct']);
            $this->assertArrayHasKey('matches_count', $item);
            $this->assertIsInt($item['matches_count']);
        }
    }

    /**
     * Regression: a feed request stays editable, which is the legitimate case
     * the frontend must keep offering.
     */
    public function test_an_owner_can_edit_a_feed_learning_request(): void
    {
        $learner = $this->student();
        $feedRequest = $this->createFeedRequest($learner, 'Editable need');

        $this->actingAs($learner, 'sanctum')
            ->patchJson('/api/v1/peer-learning/requests/'.$feedRequest->id, [
                'title' => 'Updated need',
            ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated need');

        $this->assertDatabaseHas('peer_learning_requests', [
            'id' => $feedRequest->id,
            'title' => 'Updated need',
            'source' => 'feed',
        ]);
    }

    /**
     * Regression: another learner can never edit someone else's feed request.
     */
    public function test_a_learner_cannot_edit_another_learners_feed_request(): void
    {
        $owner = $this->student();
        $feedRequest = $this->createFeedRequest($owner, 'Someone else need');

        $stranger = $this->student();

        $this->actingAs($stranger, 'sanctum')
            ->patchJson('/api/v1/peer-learning/requests/'.$feedRequest->id, [
                'title' => 'Hijacked',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('peer_learning_requests', [
            'id' => $feedRequest->id,
            'title' => 'Someone else need',
        ]);
    }

    /**
     * Regression: a request that already has matches cannot be deleted (409).
     * The frontend mirrors this by hiding Delete when matches_count > 0.
     */
    public function test_a_learning_request_with_matches_cannot_be_deleted(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();
        $this->send($learner, $post)->assertCreated();

        $directRequestId = PeerLearningRequest::query()->value('id');

        $this->actingAs($learner, 'sanctum')
            ->deleteJson('/api/v1/peer-learning/requests/'.$directRequestId)
            ->assertStatus(409)
            ->assertJsonPath('message', 'This request has matches and cannot be deleted.');

        $this->assertDatabaseHas('peer_learning_requests', [
            'id' => $directRequestId,
        ]);
    }

    /**
     * Regression: a feed request with no matches is still deletable by its owner.
     */
    public function test_an_owner_can_delete_a_feed_request_without_matches(): void
    {
        $learner = $this->student();
        $feedRequest = $this->createFeedRequest($learner, 'Deletable need');

        $this->actingAs($learner, 'sanctum')
            ->deleteJson('/api/v1/peer-learning/requests/'.$feedRequest->id)
            ->assertOk();

        $this->assertDatabaseMissing('peer_learning_requests', [
            'id' => $feedRequest->id,
        ]);
    }

    public function test_a_direct_request_record_cannot_edit_into_a_public_request(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();
        $this->send($learner, $post)->assertCreated();

        $directRequestId = PeerLearningRequest::query()->value('id');

        $this->actingAs($learner, 'sanctum')
            ->patchJson('/api/v1/peer-learning/requests/'.$directRequestId, [
                'title' => 'Now a public need',
                'description' => 'Exposed.',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('peer_learning_requests', [
            'id' => $directRequestId,
            'source' => 'direct',
        ]);
    }

    public function test_a_direct_request_never_appears_in_the_public_feed(): void
    {
        // A direct request must also not be pushed into the public feed by
        // flipping its source through an ordinary update payload.
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $requester = $this->student();
        $this->send($requester, $post)->assertCreated();

        $directRequestId = PeerLearningRequest::query()->value('id');
        [$viewer] = $this->mentor();

        $feed = $this->actingAs($viewer, 'sanctum')
            ->getJson(self::FEED_ENDPOINT)
            ->assertOk();

        $this->assertNotContains($directRequestId, collect($feed->json('data'))->pluck('id')->all());
    }

    public function test_unauthenticated_and_non_student_callers_are_denied(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $this->postJson(self::ENDPOINT.'/'.$post->id.'/requests')
            ->assertUnauthorized();

        $admin = $this->student(['role' => 'admin']);
        $this->send($admin, $post)->assertForbidden();

        $inactive = $this->student(['status' => 'inactive']);
        $this->send($inactive, $post)->assertForbidden();

        $this->assertSame(0, PeerLearningMatch::query()->count());
    }

    private function send(User $learner, MentorPost $post, array $payload = [])
    {
        return $this->actingAs($learner, 'sanctum')->postJson(
            self::ENDPOINT.'/'.$post->id.'/requests',
            $payload
        );
    }

    private function createFeedRequest(User $learner, string $title): PeerLearningRequest
    {
        return PeerLearningRequest::query()->create([
            'learner_id' => $learner->id,
            'subject_offering_id' => $this->subjectOfferingId,
            'custom_topic_id' => null,
            'title' => $title,
            'description' => 'A public learning need.',
            'learning_goal' => 'Learn.',
            'preferred_mode' => 'either',
            'status' => 'open',
            'source' => 'feed',
        ]);
    }

    private function student(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'student',
            'status' => 'active',
        ], $attributes));
    }

    /**
     * @return array{0: User, 1: MentorProfile}
     */
    private function mentor(): array
    {
        $user = $this->student();
        $profile = MentorProfile::query()->create([
            'user_id' => $user->id,
            'introduction' => 'Mentor introduction',
            'experience' => 'Mentor experience',
            'is_active' => true,
        ]);

        return [$user, $profile];
    }

    private function publishedPost(
        MentorProfile $profile,
        array $overrides = []
    ): MentorPost {
        return MentorPost::query()->create(array_merge([
            'mentor_profile_id' => $profile->id,
            'subject_offering_id' => $this->subjectOfferingId,
            'custom_topic_id' => null,
            'title' => 'Mentor session',
            'description' => 'A practical learning session.',
            'teaching_mode' => 'online',
            'meeting_platform' => 'Google Meet',
            'meeting_url' => 'https://meet.google.com/example',
            'campus_location_id' => null,
            'status' => 'published',
            'max_participants' => 1,
        ], $overrides));
    }

    /**
     * @param  array<int, string>  $titles
     */
    private function attachTopics(MentorPost $post, array $titles): void
    {
        foreach ($titles as $title) {
            $topic = CustomTopic::query()->create([
                'user_id' => $post->mentor_profile_id,
                'title' => $title,
            ]);

            DB::table('mentor_post_topics')->insert([
                'mentor_post_id' => $post->id,
                'custom_topic_id' => $topic->id,
            ]);
        }
    }

    private function addSlot(
        MentorPost $post,
        string $startDate,
        string $endDate,
        string $startTime = '10:00:00',
        string $endTime = '11:00:00'
    ): Availability {
        return Availability::query()->create([
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'is_default' => false,
            'day_of_week' => null,
        ]);
    }

    private function date(int $daysFromNow): string
    {
        return now('Asia/Yangon')->addDays($daysFromNow)->toDateString();
    }

    private function createSubjectOffering(string $name): int
    {
        $subjectId = DB::table('subjects')->insertGetId([
            'subject_name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('subject_offerings')->insertGetId([
            'subject_id' => $subjectId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createTestSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('student');
            $table->string('status')->default('active');
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('student_profiles', function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('student_number')->unique();
            $table->string('avatar_url')->nullable();
            $table->string('avatar_cloudinary_public_id')->nullable();
            $table->string('avatar_cloudinary_asset_id')->nullable();
            $table->text('bio')->nullable();
            $table->timestamps();
        });

        Schema::create('academic_years', function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('year_levels', function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('majors', function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->timestamps();
        });

        Schema::create('semesters', function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('student_academic_enrollments', function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('academic_year_id')->constrained('academic_years');
            $table->foreignId('year_level_id')->constrained('year_levels');
            $table->foreignId('major_id')->constrained('majors');
            $table->foreignId('semester_id')->constrained('semesters');
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('tokenable_type');
            $table->unsignedBigInteger('tokenable_id');
            $table->index(['tokenable_type', 'tokenable_id']);
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('mentor_profiles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->text('introduction')->nullable();
            $table->text('experience')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subjects', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_name');
            $table->string('subject_code')->nullable();
            $table->timestamps();
        });

        Schema::create('subject_offerings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->timestamps();
        });

        Schema::create('custom_topics', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('campus_locations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('building')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('mentor_posts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('mentor_profile_id');
            $table->unsignedBigInteger('subject_offering_id')->nullable();
            $table->unsignedBigInteger('custom_topic_id')->nullable();
            $table->string('title', 200);
            $table->text('description');
            $table->string('teaching_mode');
            $table->string('meeting_platform')->nullable();
            $table->text('meeting_url')->nullable();
            $table->unsignedBigInteger('campus_location_id')->nullable();
            $table->string('status')->default('draft');
            $table->unsignedSmallInteger('max_participants')->default(1);
            $table->unsignedInteger('arrangement_version')->default(1);
            $table->timestamps();
        });

        Schema::create('mentor_post_topics', function (Blueprint $table): void {
            $table->unsignedBigInteger('mentor_post_id');
            $table->unsignedBigInteger('custom_topic_id');
            $table->primary(['mentor_post_id', 'custom_topic_id']);
        });

        Schema::create('availability', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('mentor_profile_id');
            $table->unsignedBigInteger('mentor_post_id')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->boolean('is_default')->default(false);
            $table->string('day_of_week')->nullable();
            $table->timestamps();
        });

        Schema::create('peer_learning_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('learner_id');
            $table->unsignedBigInteger('subject_offering_id')->nullable();
            $table->unsignedBigInteger('custom_topic_id')->nullable();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->text('learning_goal')->nullable();
            $table->string('preferred_mode')->default('either');
            $table->text('preferred_availability')->nullable();
            $table->date('preferred_start_date')->nullable();
            $table->date('preferred_end_date')->nullable();
            $table->time('preferred_start_time')->nullable();
            $table->time('preferred_end_time')->nullable();
            $table->string('status')->default('open');
            $table->string('source')->default('feed');
            $table->unsignedBigInteger('availability_id')->nullable();
            $table->timestamps();
        });

        Schema::create('peer_learning_matches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('peer_learning_request_id');
            $table->unsignedBigInteger('mentor_profile_id');
            $table->unsignedBigInteger('mentor_post_id')->nullable();
            $table->text('message')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedInteger('confirmed_arrangement_version')->default(1);
            $table->json('confirmed_arrangement_snapshot')->nullable();
            $table->timestamp('arrangement_confirmed_at')->nullable();
            $table->timestamps();
            $table->unique(
                ['peer_learning_request_id', 'mentor_post_id'],
                'uq_peer_learning_matches_request_post'
            );
        });

        Schema::create('mentoring_bookings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('peer_learning_match_id');
            $table->dateTime('scheduled_at');
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('mode')->default('online');
            $table->string('location_or_link', 500)->nullable();
            $table->text('notes')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });
    }
}
