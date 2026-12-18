<?php

namespace Tests\Feature\PeerLearning;

use App\Models\Availability;
use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Models\User;
use App\Notifications\PeerLearning\LearnerMentorPostMatched;
use App\Services\PeerLearning\PeerLearningRequestService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

/**
 * Automatic mentor matching, learner notifications and the recommendation
 * eligibility flag used by the "For you" action on My Learning Needs.
 */
class MentorAutoMatchingTest extends TestCase
{
    private const REQUESTS_ENDPOINT = '/api/v1/peer-learning/requests';

    private const MENTOR_POSTS_ENDPOINT = '/api/v1/mentor/posts';

    private int $subjectOfferingId;

    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_owned_learning_needs_expose_current_recommendation_eligibility(): void
    {
        $learner = $this->student();
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, 10);

        $mathRequest = $this->feedRequest($learner, ['title' => 'Math need']);
        $physicsRequest = $this->feedRequest($learner, [
            'title' => 'Physics need',
            'subject_offering_id' => $this->createSubjectOffering('Physics'),
        ]);
        $closedRequest = $this->feedRequest($learner, [
            'title' => 'Closed need',
            'status' => 'closed',
        ]);
        $directRequest = $this->feedRequest($learner, [
            'title' => 'Direct need',
            'source' => 'direct',
        ]);

        $items = $this->ownedNeeds($learner);
        $this->assertTrue($items[$mathRequest->id]['has_recommendations']);
        $this->assertFalse($items[$physicsRequest->id]['has_recommendations']);
        $this->assertFalse($items[$closedRequest->id]['has_recommendations']);
        $this->assertFalse($items[$directRequest->id]['has_recommendations']);

        // Inactive mentor profile: no eligible recommendation.
        $profile->update(['is_active' => false]);
        $this->assertFalse($this->ownedNeeds($learner)[$mathRequest->id]['has_recommendations']);

        // Published post made unavailable: no eligible recommendation.
        $profile->update(['is_active' => true]);
        $post->update(['status' => 'paused']);
        $this->assertFalse($this->ownedNeeds($learner)[$mathRequest->id]['has_recommendations']);

        // Full post: excluded; increasing capacity makes it eligible again.
        $post->update(['status' => 'published', 'max_participants' => 1]);
        $this->occupySeat($post, 'accepted');
        $this->assertFalse($this->ownedNeeds($learner)[$mathRequest->id]['has_recommendations']);
        $post->update(['max_participants' => 2]);
        $this->assertTrue($this->ownedNeeds($learner)[$mathRequest->id]['has_recommendations']);

        // Suspended mentor account: excluded.
        $mentor->update(['status' => 'suspended']);
        $this->assertFalse($this->ownedNeeds($learner)[$mathRequest->id]['has_recommendations']);
        $mentor->update(['status' => 'active']);
        $this->assertTrue($this->ownedNeeds($learner)[$mathRequest->id]['has_recommendations']);
    }

    public function test_creating_a_learning_need_notifies_learner_once_with_match_details_and_is_advisory(): void
    {
        $frames = $this->captureNotificationBroadcasts();
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, 10);

        $learner = $this->student();
        $created = $this->actingAs($learner, 'sanctum')
            ->postJson(self::REQUESTS_ENDPOINT, [
                'subject_offering_id' => $this->subjectOfferingId,
                'title' => 'Need calculus help',
                'description' => 'I need help preparing for an exam.',
                'preferred_mode' => 'either',
            ])
            ->assertCreated()
            ->assertJsonPath('data.has_recommendations', true);

        $requestId = (int) $created->json('data.id');
        $notification = $learner->notifications()->sole();

        $this->assertSame(LearnerMentorPostMatched::class, $notification->type);
        $this->assertSame('peer_learning.mentor_post_match_found', $notification->data['event']);
        $this->assertSame($mentor->name, $notification->data['mentor_name']);
        $this->assertSame($post->title, $notification->data['mentor_post_title']);
        $this->assertSame('Need calculus help', $notification->data['learning_request_title']);
        $this->assertSame('Mathematics', $notification->data['topic_title']);
        $this->assertSame($requestId, $notification->data['peer_learning_request_id']);
        $this->assertSame((int) $post->id, $notification->data['mentor_post_id']);
        $this->assertSame(
            '/peer-learning/mentors?learningRequest='.$requestId,
            $notification->data['action_url']
        );
        $this->assertStringContainsString($mentor->name, $notification->data['message']);
        $this->assertStringContainsString($post->title, $notification->data['message']);
        $this->assertStringContainsString('Mathematics', $notification->data['message']);

        $this->assertCount(1, $frames);
        $this->assertSame('private-App.Models.User.'.$learner->id, $frames[0]['channel']);
        $this->assertSame(BroadcastNotificationCreated::class, $frames[0]['event']);
        $this->assertSame($notification->id, $frames[0]['payload']['id']);
        $this->assertSame(LearnerMentorPostMatched::class, $frames[0]['payload']['type']);
        $this->assertSame('peer_learning.mentor_post_match_found', $frames[0]['payload']['event']);

        // Matching is advisory: only the learning need exists, no request/match/booking was created.
        $this->assertSame(1, PeerLearningRequest::query()->count());
        $this->assertSame(0, PeerLearningMatch::query()->count());
        $this->assertSame(0, DB::table('mentoring_bookings')->count());

        // Updating the same need re-evaluates eligibility but never duplicates the notification.
        $this->actingAs($learner, 'sanctum')
            ->patchJson(self::REQUESTS_ENDPOINT.'/'.$requestId, [
                'title' => 'Need calculus help updated',
            ])
            ->assertOk();

        $this->assertSame(1, $learner->notifications()->count());
        $this->assertCount(1, $frames);
    }

    public function test_publishing_a_mentor_post_notifies_matching_learner_once(): void
    {
        $frames = $this->captureNotificationBroadcasts();
        $learner = $this->student();

        $this->actingAs($learner, 'sanctum')
            ->postJson(self::REQUESTS_ENDPOINT, [
                'subject_offering_id' => $this->subjectOfferingId,
                'title' => 'Need mathematics help',
                'description' => 'Ready to learn.',
                'preferred_mode' => 'either',
            ])
            ->assertCreated()
            ->assertJsonPath('data.has_recommendations', false);

        $this->assertSame(0, $learner->notifications()->count());
        $this->assertCount(0, $frames);

        $mentor = $this->student();
        $this->mentorProfile($mentor);

        $createdPost = $this->actingAs($mentor, 'sanctum')
            ->postJson(self::MENTOR_POSTS_ENDPOINT, $this->mentorPostPayload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft');

        $postId = (int) $createdPost->json('data.id');

        // A draft is not eligible and must not notify anyone.
        $this->assertSame(0, $learner->notifications()->count());
        $this->assertCount(0, $frames);

        $this->actingAs($mentor, 'sanctum')
            ->postJson(self::MENTOR_POSTS_ENDPOINT.'/'.$postId.'/publish')
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->assertSame(1, $learner->notifications()->count());
        $this->assertSame(
            LearnerMentorPostMatched::class,
            $learner->notifications()->sole()->type
        );
        $this->assertCount(1, $frames);

        // Cosmetic update and re-evaluation must not duplicate the same match notification.
        $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::MENTOR_POSTS_ENDPOINT.'/'.$postId, [
                'title' => 'Updated mathematics mentoring',
                'max_participants' => 4,
            ])
            ->assertOk();

        $this->assertSame(1, $learner->notifications()->count());
        $this->assertCount(1, $frames);
        $this->assertSame(0, PeerLearningMatch::query()->count());
    }

    public function test_capacity_update_on_published_post_notifies_newly_eligible_learner(): void
    {
        $frames = $this->captureNotificationBroadcasts();
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, 10);
        $this->occupySeat($post, 'accepted');

        $learner = $this->student();
        $this->feedRequest($learner, ['title' => 'Waiting for space']);
        $this->assertSame(0, $learner->notifications()->count());

        $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::MENTOR_POSTS_ENDPOINT.'/'.$post->id, [
                'max_participants' => 2,
            ])
            ->assertOk()
            ->assertJsonPath('data.max_participants', 2);

        $this->assertSame(1, $learner->notifications()->count());
        $this->assertSame(
            LearnerMentorPostMatched::class,
            $learner->notifications()->sole()->type
        );
        $learnerFrames = $frames->where('channel', 'private-App.Models.User.'.$learner->id);
        $this->assertCount(1, $learnerFrames);
        $this->assertSame(
            'peer_learning.mentor_post_match_found',
            $learnerFrames->first()['payload']['event']
        );
    }

    public function test_updating_learning_need_to_new_topic_triggers_matching_notification(): void
    {
        $frames = $this->captureNotificationBroadcasts();
        $physicsOfferingId = $this->createSubjectOffering('Physics');
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, 10);

        $learner = $this->student();
        $created = $this->actingAs($learner, 'sanctum')
            ->postJson(self::REQUESTS_ENDPOINT, [
                'subject_offering_id' => $physicsOfferingId,
                'title' => 'Need physics help',
                'description' => 'I need help with physics.',
                'preferred_mode' => 'either',
            ])
            ->assertCreated()
            ->assertJsonPath('data.has_recommendations', false);

        $this->assertSame(0, $learner->notifications()->count());
        $this->assertCount(0, $frames);

        $this->actingAs($learner, 'sanctum')
            ->patchJson(self::REQUESTS_ENDPOINT.'/'.$created->json('data.id'), [
                'subject_offering_id' => $this->subjectOfferingId,
            ])
            ->assertOk()
            ->assertJsonPath('data.has_recommendations', true);

        $this->assertSame(1, $learner->notifications()->count());
        $this->assertCount(1, $frames);
    }

    public function test_availability_update_on_mentor_post_notifies_newly_eligible_learner(): void
    {
        $frames = $this->captureNotificationBroadcasts();
        $learner = $this->student();

        // The learner already has an active commitment on a conflicting slot.
        [, $otherProfile] = $this->mentor();
        $otherPost = $this->publishedPost($otherProfile);
        $this->addSlot($otherPost, 10, '10:00:00', '11:00:00');
        $otherRequest = $this->feedRequest($learner, ['title' => 'Existing request']);
        PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $otherRequest->id,
            'mentor_profile_id' => $otherProfile->id,
            'mentor_post_id' => $otherPost->id,
            'status' => 'pending',
        ]);

        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, 10, '10:00:00', '11:00:00');
        $request = $this->feedRequest($learner, ['title' => 'Wants a different time']);

        $this->assertSame(0, $learner->notifications()->count());

        $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::MENTOR_POSTS_ENDPOINT.'/'.$post->id, [
                'availability_slots' => [
                    $this->slotPayload(12, '10:00', '11:00'),
                ],
            ])
            ->assertOk();

        // Both of the learner's open public needs can now use the new slot,
        // each producing one notification for this mentor post.
        $this->assertSame(2, $learner->notifications()->count());
        $notifications = $learner->notifications()->get();
        $this->assertTrue($notifications->every(
            fn ($notification): bool => $notification->type === LearnerMentorPostMatched::class
                && (int) $notification->data['mentor_post_id'] === (int) $post->id
        ));
        $this->assertEqualsCanonicalizing(
            [(int) $otherRequest->id, (int) $request->id],
            $notifications
                ->map(fn ($notification): int => (int) $notification->data['peer_learning_request_id'])
                ->all()
        );
        $this->assertCount(2, $frames);
    }

    public function test_ineligible_posts_and_accounts_do_not_notify_until_they_become_eligible(): void
    {
        $frames = $this->captureNotificationBroadcasts();
        $learner = $this->student();

        [, $inactiveProfile] = $this->mentor(profileActive: false);
        $inactivePost = $this->publishedPost($inactiveProfile);
        $this->addSlot($inactivePost, 10);

        $suspendedMentor = $this->student(['status' => 'suspended']);
        $suspendedProfile = $this->mentorProfile($suspendedMentor);
        $suspendedPost = $this->publishedPost($suspendedProfile);
        $this->addSlot($suspendedPost, 10);

        [, $draftProfile] = $this->mentor();
        $draftPost = $this->publishedPost($draftProfile, ['status' => 'draft']);
        $this->addSlot($draftPost, 10);

        [, $fullProfile] = $this->mentor();
        $fullPost = $this->publishedPost($fullProfile, ['max_participants' => 1]);
        $this->addSlot($fullPost, 11);
        $this->occupySeat($fullPost, 'accepted');

        $selfProfile = $this->mentorProfile($learner);
        $selfPost = $this->publishedPost($selfProfile);
        $this->addSlot($selfPost, 10);

        [, $inPersonProfile] = $this->mentor();
        $inPersonPost = $this->publishedPost($inPersonProfile, ['teaching_mode' => 'in_person']);
        $this->addSlot($inPersonPost, 10);

        $created = $this->actingAs($learner, 'sanctum')
            ->postJson(self::REQUESTS_ENDPOINT, [
                'subject_offering_id' => $this->subjectOfferingId,
                'title' => 'Only wants online math',
                'description' => 'No eligible mentor yet.',
                'preferred_mode' => 'online',
            ])
            ->assertCreated()
            ->assertJsonPath('data.has_recommendations', false);

        $this->assertSame(0, $learner->notifications()->count());
        $this->assertCount(0, $frames);

        // Re-evaluation on a Learning Need update now finds only the activated mentor.
        $inactiveProfile->update(['is_active' => true]);

        $this->actingAs($learner, 'sanctum')
            ->patchJson(self::REQUESTS_ENDPOINT.'/'.$created->json('data.id'), [
                'title' => 'Still wants online math',
            ])
            ->assertOk()
            ->assertJsonPath('data.has_recommendations', true);

        $notification = $learner->notifications()->sole();
        $this->assertSame((int) $inactivePost->id, $notification->data['mentor_post_id']);
        $this->assertSame($inactiveProfile->user->name, $notification->data['mentor_name']);
        $this->assertCount(1, $frames);
        $this->assertSame(0, PeerLearningMatch::query()
            ->whereHas('peerLearningRequest', fn ($query) => $query->where('learner_id', $learner->id))
            ->count());
        $this->assertSame(0, DB::table('mentoring_bookings')->count());
    }

    public function test_notification_is_persisted_for_offline_inbox_and_broadcast_only_after_commit(): void
    {
        $frames = $this->captureNotificationBroadcasts();
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, 10);
        $learner = $this->student();

        DB::beginTransaction();
        $first = app(PeerLearningRequestService::class)->createForLearner(
            (int) $learner->id,
            [
                'subject_offering_id' => $this->subjectOfferingId,
                'title' => 'First need',
                'description' => 'Committed need.',
                'preferred_mode' => 'either',
            ]
        );
        $this->assertSame(1, $learner->notifications()->count());
        $this->assertCount(0, $frames);
        DB::commit();

        $this->assertSame($post->id, (int) $learner->notifications()->sole()->data['mentor_post_id']);
        $this->assertCount(1, $frames);
        $this->assertSame('private-App.Models.User.'.$learner->id, $frames[0]['channel']);
        $this->assertSame(
            (int) $first->id,
            $frames[0]['payload']['peer_learning_request_id']
        );

        DB::beginTransaction();
        app(PeerLearningRequestService::class)->createForLearner(
            (int) $learner->id,
            [
                'subject_offering_id' => $this->subjectOfferingId,
                'title' => 'Rolled back need',
                'description' => 'Uncommitted need.',
                'preferred_mode' => 'either',
            ]
        );
        $this->assertSame(2, $learner->notifications()->count());
        DB::rollBack();

        $this->assertSame(1, $learner->notifications()->count());
        $this->assertCount(1, $frames);
        $this->assertSame(1, PeerLearningRequest::query()->count());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function ownedNeeds(User $learner): array
    {
        $response = $this->actingAs($learner, 'sanctum')
            ->getJson(self::REQUESTS_ENDPOINT)
            ->assertOk();

        return collect($response->json('data'))->keyBy('id')->all();
    }

    private function captureNotificationBroadcasts(): Collection
    {
        config([
            'broadcasting.default' => 'recording',
            'broadcasting.connections.recording.driver' => 'recording',
        ]);

        $frames = collect();
        $broadcaster = Mockery::mock(Broadcaster::class);
        $broadcaster->shouldReceive('broadcast')->andReturnUsing(
            function (array $channels, string $event, array $payload) use ($frames): void {
                $frames->push([
                    'channel' => (string) $channels[0],
                    'event' => $event,
                    'payload' => $payload,
                ]);
            }
        );
        app(BroadcastManager::class)->extend('recording', fn () => $broadcaster);

        return $frames;
    }

    private function mentorPostPayload(int $daysFromNow = 10): array
    {
        return [
            'subject_offering_id' => $this->subjectOfferingId,
            'title' => 'Mathematics mentoring',
            'description' => 'A practical mathematics session.',
            'teaching_mode' => 'online',
            'meeting_platform' => 'Google Meet',
            'meeting_url' => 'https://meet.google.com/example',
            'max_participants' => 3,
            'availability_slots' => [$this->slotPayload($daysFromNow)],
        ];
    }

    private function slotPayload(
        int $daysFromNow,
        string $startTime = '10:00',
        string $endTime = '11:00'
    ): array {
        $date = CarbonImmutable::now('Asia/Yangon')->addDays($daysFromNow)->toDateString();

        return [
            'start_date' => $date,
            'end_date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
        ];
    }

    /**
     * @return array{0: User, 1: MentorProfile}
     */
    private function mentor(array $userAttributes = [], bool $profileActive = true): array
    {
        $user = $this->student($userAttributes);
        $profile = $this->mentorProfile($user, $profileActive);

        return [$user, $profile];
    }

    private function mentorProfile(User $user, bool $active = true): MentorProfile
    {
        return MentorProfile::query()->create([
            'user_id' => $user->id,
            'introduction' => 'Mentor introduction',
            'experience' => 'Mentor experience',
            'is_active' => $active,
        ]);
    }

    private function publishedPost(MentorProfile $profile, array $overrides = []): MentorPost
    {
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
            'max_participants' => 5,
        ], $overrides));
    }

    private function addSlot(
        MentorPost $post,
        int $daysFromNow,
        string $startTime = '10:00:00',
        string $endTime = '11:00:00'
    ): Availability {
        $date = CarbonImmutable::now('Asia/Yangon')->addDays($daysFromNow)->toDateString();

        return Availability::query()->create([
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'start_date' => $date,
            'end_date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'is_default' => false,
            'day_of_week' => null,
        ]);
    }

    private function occupySeat(MentorPost $post, string $status): PeerLearningMatch
    {
        $learner = $this->student();
        $request = $this->feedRequest($learner, ['title' => 'Occupying request']);

        return PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'status' => $status,
        ]);
    }

    private function student(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'student',
            'status' => 'active',
        ], $attributes));
    }

    private function feedRequest(User $learner, array $overrides = []): PeerLearningRequest
    {
        return PeerLearningRequest::query()->create(array_merge([
            'learner_id' => $learner->id,
            'subject_offering_id' => $this->subjectOfferingId,
            'custom_topic_id' => null,
            'title' => 'Help with mathematics',
            'description' => 'I need help preparing for an exam.',
            'learning_goal' => 'Understand the topic.',
            'preferred_mode' => 'either',
            'status' => 'open',
            'source' => 'feed',
        ], $overrides));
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
            $table->dateTime('availability_expired_at')->nullable();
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
