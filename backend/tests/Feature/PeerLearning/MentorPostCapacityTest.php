<?php

namespace Tests\Feature\PeerLearning;

use App\Models\Availability;
use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Models\User;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use App\Services\Matching\MatchingService;
use App\Services\Matching\Strategies\MentorMatchingStrategy;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Option B capacity policy: max_participants is occupied by accepted and
 * completed matches only. Pending, rejected and cancelled matches do not
 * occupy capacity.
 */
class MentorPostCapacityTest extends TestCase
{
    private const REQUESTS_ENDPOINT = '/api/v1/peer-learning/requests';

    private const POSTS_ENDPOINT = '/api/v1/mentor/posts';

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

    public function test_capacity_one_accepts_exactly_one_participant(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $first = $this->pendingMatchFor($post);
        $second = $this->pendingMatchFor($post);

        $this->accept($mentor, $first)->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $this->accept($mentor, $second)
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_full');

        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $second->id,
            'status' => 'pending',
        ]);
    }

    public function test_capacity_two_accepts_two_participants_then_blocks(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $matches = [
            $this->pendingMatchFor($post),
            $this->pendingMatchFor($post),
            $this->pendingMatchFor($post),
        ];

        $this->accept($mentor, $matches[0])->assertOk();
        $this->accept($mentor, $matches[1])->assertOk();

        // Accepting the final available participant succeeded above; the next
        // acceptance must be blocked.
        $this->accept($mentor, $matches[2])
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_full');

        $this->assertSame(
            2,
            PeerLearningMatch::query()
                ->where('mentor_post_id', $post->id)
                ->where('status', 'accepted')
                ->count()
        );
    }

    public function test_pending_matches_do_not_occupy_capacity(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        // Five pending requests on a one-seat post.
        $matches = [];
        for ($index = 0; $index < 5; $index++) {
            $matches[] = $this->pendingMatchFor($post);
        }

        $this->assertSame(
            5,
            PeerLearningMatch::query()
                ->where('mentor_post_id', $post->id)
                ->where('status', 'pending')
                ->count()
        );

        // The single seat is still free, so one acceptance succeeds.
        $this->accept($mentor, $matches[0])->assertOk();

        // Now the seat is occupied and the rest are blocked.
        $this->accept($mentor, $matches[1])
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_full');
    }

    public function test_full_post_blocks_new_requests(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $this->accept($mentor, $this->pendingMatchFor($post))->assertOk();

        $learner = $this->student();
        $request = $this->learningRequest($learner);

        $this->sendRequest($learner, $request, $post)
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_full');

        $this->assertDatabaseMissing('peer_learning_matches', [
            'peer_learning_request_id' => $request->id,
            'mentor_post_id' => $post->id,
        ]);
    }

    public function test_full_post_preserves_existing_pending_requests_and_allows_rejection(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $accepted = $this->pendingMatchFor($post);
        $pending = $this->pendingMatchFor($post);

        $this->accept($mentor, $accepted)->assertOk();

        // Pending requests are not auto-cancelled when capacity becomes full.
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $pending->id,
            'status' => 'pending',
        ]);

        // Rejecting a pending match is still allowed on a full post.
        $this->reject($mentor, $pending)->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        // The accepted participant is untouched.
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $accepted->id,
            'status' => 'accepted',
        ]);
    }

    public function test_full_posts_are_excluded_from_recommendations(): void
    {
        $learner = $this->student();
        $request = $this->learningRequest($learner);

        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        // Fill the only seat with another learner.
        $this->accept($mentor, $this->pendingMatchFor($post))->assertOk();

        $result = $this->recommend($learner, $request, 10);

        $this->assertSame(0, $result->count());
    }

    public function test_mentor_with_a_free_post_remains_recommendable_when_another_post_is_full(): void
    {
        $learner = $this->student();
        $request = $this->learningRequest($learner);

        [$mentor, $profile] = $this->mentor();

        $fullPost = $this->publishedPost($profile, [
            'title' => 'Full post',
            'max_participants' => 1,
        ]);
        $this->addSlot($fullPost, $this->date(10), $this->date(20));
        $this->accept($mentor, $this->pendingMatchFor($fullPost))->assertOk();

        $freePost = $this->publishedPost($profile, [
            'title' => 'Free post',
            'max_participants' => 2,
        ]);
        $this->addSlot($freePost, $this->date(11), $this->date(20));

        $result = $this->recommend($learner, $request, 10);

        $this->assertSame(1, $result->count());

        $posts = array_map(
            fn (MentorPost $candidate): int => (int) $candidate->id,
            $result->matches[0]->candidate->payload['posts']
        );
        $this->assertSame([$freePost->id], $posts);
    }

    public function test_capacity_can_be_increased(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $this->accept($mentor, $this->pendingMatchFor($post))->assertOk();

        $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::POSTS_ENDPOINT.'/'.$post->id, [
                'max_participants' => 3,
            ])->assertOk()
            ->assertJsonPath('data.max_participants', 3);

        $this->assertDatabaseHas('mentor_posts', [
            'id' => $post->id,
            'max_participants' => 3,
        ]);
    }

    public function test_capacity_cannot_be_reduced_below_occupied_participants(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $this->accept($mentor, $this->pendingMatchFor($post))->assertOk();
        $this->accept($mentor, $this->pendingMatchFor($post))->assertOk();

        $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::POSTS_ENDPOINT.'/'.$post->id, [
                'max_participants' => 1,
            ])->assertUnprocessable()
            ->assertJsonValidationErrors(['max_participants']);

        $this->assertDatabaseHas('mentor_posts', [
            'id' => $post->id,
            'max_participants' => 2,
        ]);

        // Reducing down to exactly the occupied count is allowed.
        $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::POSTS_ENDPOINT.'/'.$post->id, [
                'max_participants' => 2,
            ])->assertOk();

        // The accepted participants are never silently removed.
        $this->assertSame(
            2,
            PeerLearningMatch::query()
                ->where('mentor_post_id', $post->id)
                ->where('status', 'accepted')
                ->count()
        );
    }

    public function test_cancelling_an_accepted_match_releases_capacity(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $first = $this->pendingMatchFor($post);
        $second = $this->pendingMatchFor($post);

        $this->accept($mentor, $first)->assertOk();
        $this->accept($mentor, $second)
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_full');

        // Supported cancellation of the occupying match frees the seat.
        PeerLearningMatch::query()
            ->whereKey($first->id)
            ->update(['status' => 'cancelled']);

        $this->accept($mentor, $second)->assertOk()
            ->assertJsonPath('data.status', 'accepted');
    }

    public function test_completed_matches_retain_occupied_capacity(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $completed = $this->pendingMatchFor($post);
        $this->accept($mentor, $completed)->assertOk();

        PeerLearningMatch::query()
            ->whereKey($completed->id)
            ->update(['status' => 'completed']);

        $this->accept($mentor, $this->pendingMatchFor($post))
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_full');
    }

    public function test_rejected_and_cancelled_matches_do_not_occupy_capacity(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $this->pendingMatchFor($post, 'rejected');
        $this->pendingMatchFor($post, 'cancelled');

        $learner = $this->student();
        $request = $this->learningRequest($learner);

        $this->sendRequest($learner, $request, $post)->assertCreated();
    }

    public function test_capacity_is_independent_across_multiple_posts(): void
    {
        [$mentor, $profile] = $this->mentor();

        $postOne = $this->publishedPost($profile, [
            'title' => 'Post one',
            'max_participants' => 1,
        ]);
        $postTwo = $this->publishedPost($profile, [
            'title' => 'Post two',
            'max_participants' => 1,
        ]);
        $this->addSlot($postOne, $this->date(10), $this->date(20));
        $this->addSlot($postTwo, $this->date(12), $this->date(20));

        // Fill post one only.
        $this->accept($mentor, $this->pendingMatchFor($postOne))->assertOk();

        // Post two still has its own free seat.
        $this->accept($mentor, $this->pendingMatchFor($postTwo))->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $this->assertSame(
            1,
            PeerLearningMatch::query()
                ->where('mentor_post_id', $postOne->id)
                ->where('status', 'accepted')
                ->count()
        );
        $this->assertSame(
            1,
            PeerLearningMatch::query()
                ->where('mentor_post_id', $postTwo->id)
                ->where('status', 'accepted')
                ->count()
        );
    }

    public function test_one_learner_never_occupies_two_seats_on_the_same_post(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();

        // Two accepted requests from the same learner on one post.
        foreach ([0, 1] as $index) {
            $request = $this->learningRequest($learner, [
                'title' => 'Request '.$index,
            ]);
            PeerLearningMatch::query()->create([
                'peer_learning_request_id' => $request->id,
                'mentor_profile_id' => $profile->id,
                'mentor_post_id' => $post->id,
                'status' => 'accepted',
            ]);
        }

        // Counted once, so one seat of two is still free.
        $this->assertSame(
            1,
            app(PeerLearningMatchRepositoryInterface::class)
                ->occupiedParticipantCount((int) $post->id)
        );
    }

    public function test_one_learner_cannot_hold_two_accepted_matches_on_the_same_post(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();
        $firstRequest = $this->learningRequest($learner, ['title' => 'First']);
        $secondRequest = $this->learningRequest($learner, ['title' => 'Second']);

        $firstMatch = $this->matchOn($firstRequest, $post, 'pending');
        $secondMatch = $this->matchOn($secondRequest, $post, 'pending');

        $this->accept($mentor, $firstMatch)->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        // The post still has a free seat, but this learner already holds one.
        $this->accept($mentor, $secondMatch)
            ->assertStatus(409)
            ->assertJsonPath('code', 'learner_already_accepted');

        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $secondMatch->id,
            'status' => 'pending',
        ]);

        // The post is NOT reported full: it has a free seat for a different learner.
        $other = $this->student();
        $otherRequest = $this->learningRequest($other, ['title' => 'Other learner']);
        $this->sendRequest($other, $otherRequest, $post)->assertCreated();
    }

    private function matchOn(
        PeerLearningRequest $request,
        MentorPost $post,
        string $status
    ): PeerLearningMatch {
        return PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'status' => $status,
        ]);
    }

    private function accept(User $mentor, PeerLearningMatch $match)
    {
        return $this->actingAs($mentor, 'sanctum')
            ->postJson('/api/v1/peer-learning/matches/'.$match->id.'/accept');
    }

    private function reject(User $mentor, PeerLearningMatch $match)
    {
        return $this->actingAs($mentor, 'sanctum')
            ->postJson('/api/v1/peer-learning/matches/'.$match->id.'/reject');
    }

    private function sendRequest(
        User $learner,
        PeerLearningRequest $request,
        MentorPost $post
    ) {
        return $this->actingAs($learner, 'sanctum')->postJson(
            self::REQUESTS_ENDPOINT.'/'.$request->id.'/matches',
            ['mentor_post_id' => $post->id]
        );
    }

    private function recommend(
        User $learner,
        PeerLearningRequest $request,
        int $limit
    ) {
        return app(MatchingService::class)->match(
            app(MentorMatchingStrategy::class),
            [
                'learner_id' => $learner->id,
                'request_id' => $request->id,
                'now' => CarbonImmutable::now('Asia/Yangon'),
            ],
            $limit
        );
    }

    /**
     * Create a pending match from a fresh learner so availability-conflict
     * rules never interfere with the capacity assertions under test.
     */
    private function pendingMatchFor(
        MentorPost $post,
        string $status = 'pending'
    ): PeerLearningMatch {
        $learner = $this->student();
        $request = $this->learningRequest($learner);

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

    private function learningRequest(
        User $learner,
        array $overrides = []
    ): PeerLearningRequest {
        return PeerLearningRequest::query()->create(array_merge([
            'learner_id' => $learner->id,
            'subject_offering_id' => $this->subjectOfferingId,
            'custom_topic_id' => null,
            'title' => 'Help with mathematics',
            'description' => 'I need help preparing for an exam.',
            'learning_goal' => 'Understand the topic.',
            'preferred_mode' => 'either',
            'status' => 'open',
        ], $overrides));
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
