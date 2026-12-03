<?php

namespace Tests\Feature\PeerLearning;

use App\Models\Availability;
use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * GET /peer-learning/requests/{id}/mentor-recommendations
 *
 * Read-only mentor-centric recommendations for one owned, open, public request.
 */
class MentorRecommendationApiTest extends TestCase
{
    private const ENDPOINT = '/api/v1/peer-learning/requests';

    private int $subjectOfferingId;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-27 09:00:00', 'Asia/Yangon'));
        CarbonImmutable::setTestNow(
            CarbonImmutable::parse('2026-11-27 09:00:00', 'Asia/Yangon')
        );

        $this->createTestSchema();
        $this->subjectOfferingId = $this->createSubjectOffering('Mathematics');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_returns_recommendations_for_an_owned_open_request(): void
    {
        $learner = $this->student();
        $request = $this->feedRequest($learner);

        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, 10);

        $response = $this->recommend($learner, $request)->assertOk();

        $response->assertJsonPath('data.0.mentor.mentor_profile_id', $profile->id)
            ->assertJsonPath('data.0.mentor.name', $mentor->name)
            ->assertJsonPath('data.0.compatible_posts_count', 1)
            ->assertJsonPath('data.0.compatible_posts.0.id', $post->id)
            ->assertJsonPath('meta.peer_learning_request_id', $request->id)
            ->assertJsonPath('meta.requested_limit', 6)
            ->assertJsonPath('meta.returned_count', 1);
    }

    public function test_unauthorized_users_are_rejected(): void
    {
        $learner = $this->student();
        $request = $this->feedRequest($learner);

        $this->getJson(self::ENDPOINT.'/'.$request->id.'/mentor-recommendations')
            ->assertUnauthorized();

        $stranger = $this->student();
        $this->recommend($stranger, $request)->assertForbidden();

        $admin = $this->student(['role' => 'admin']);
        $this->recommend($admin, $request)->assertForbidden();
    }

    public function test_internal_direct_request_is_rejected_as_a_recommendation_context(): void
    {
        $learner = $this->student();
        $request = $this->feedRequest($learner, ['source' => 'direct']);

        $this->recommend($learner, $request)
            ->assertForbidden()
            ->assertJsonPath('code', 'request_not_public');
    }

    public function test_non_open_request_is_rejected(): void
    {
        $learner = $this->student();

        foreach (['matched', 'closed', 'cancelled'] as $status) {
            $request = $this->feedRequest($learner, ['status' => $status]);

            $this->recommend($learner, $request)
                ->assertStatus(409)
                ->assertJsonPath('code', 'request_not_open');
        }
    }

    public function test_default_limit_and_invalid_limits(): void
    {
        $learner = $this->student();
        $request = $this->feedRequest($learner);

        for ($index = 0; $index < 8; $index++) {
            [, $profile] = $this->mentor();
            $post = $this->publishedPost($profile);
            $this->addSlot($post, 10 + $index);
        }

        // Default is 6.
        $this->recommend($learner, $request)
            ->assertOk()
            ->assertJsonPath('meta.requested_limit', 6)
            ->assertJsonPath('meta.returned_count', 6);

        // Explicit valid limits are honoured.
        $this->recommend($learner, $request, 3)
            ->assertOk()
            ->assertJsonPath('meta.requested_limit', 3)
            ->assertJsonPath('meta.returned_count', 3);

        $this->recommend($learner, $request, 12)
            ->assertOk()
            ->assertJsonPath('meta.requested_limit', 12)
            ->assertJsonPath('meta.returned_count', 8);

        // Out-of-range and non-integer limits are rejected.
        foreach ([0, 13, -1, 'abc'] as $invalid) {
            $this->getJson(
                self::ENDPOINT.'/'.$request->id.'/mentor-recommendations?limit='.$invalid
            )->assertUnprocessable();
        }
    }

    public function test_empty_result_when_nothing_matches(): void
    {
        $learner = $this->student();
        $request = $this->feedRequest($learner, [
            'subject_offering_id' => $this->createSubjectOffering('Physics'),
        ]);

        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, 10);

        $this->recommend($learner, $request)
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.returned_count', 0);
    }

    public function test_ranking_is_deterministic_across_repeated_calls(): void
    {
        $learner = $this->student();
        $request = $this->feedRequest($learner);

        for ($index = 0; $index < 4; $index++) {
            [, $profile] = $this->mentor();
            $post = $this->publishedPost($profile);
            $this->addSlot($post, 10 + $index);
        }

        $first = $this->recommend($learner, $request)->json('data');
        $second = $this->recommend($learner, $request)->json('data');

        $this->assertSame(
            array_column(array_column($first, 'mentor'), 'mentor_profile_id'),
            array_column(array_column($second, 'mentor'), 'mentor_profile_id')
        );
    }

    public function test_multiple_compatible_posts_are_grouped_under_one_mentor(): void
    {
        $learner = $this->student();
        $request = $this->feedRequest($learner);

        [, $profile] = $this->mentor();
        $first = $this->publishedPost($profile, ['title' => 'Algebra']);
        $second = $this->publishedPost($profile, ['title' => 'Calculus']);
        $this->addSlot($first, 10);
        $this->addSlot($second, 11);

        $response = $this->recommend($learner, $request)->assertOk();

        $response->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.compatible_posts_count', 2);

        $ids = array_column($response->json('data.0.compatible_posts'), 'id');
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $ids);
    }

    public function test_full_posts_are_excluded(): void
    {
        $learner = $this->student();
        $request = $this->feedRequest($learner);

        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, 10);

        $this->occupySeat($post, $profile, 'accepted');

        $this->recommend($learner, $request)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_mentor_with_one_full_post_and_another_available_post_is_recommended(): void
    {
        $learner = $this->student();
        $request = $this->feedRequest($learner);

        [, $profile] = $this->mentor();

        $full = $this->publishedPost($profile, [
            'title' => 'Full post',
            'max_participants' => 1,
        ]);
        $this->addSlot($full, 10);
        $this->occupySeat($full, $profile, 'accepted');

        $free = $this->publishedPost($profile, [
            'title' => 'Free post',
            'max_participants' => 2,
        ]);
        $this->addSlot($free, 11);

        $response = $this->recommend($learner, $request)->assertOk();

        $response->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.compatible_posts_count', 1)
            ->assertJsonPath('data.0.compatible_posts.0.id', $free->id);
    }

    public function test_capacity_fields_are_correct_for_each_compatible_post(): void
    {
        $learner = $this->student();
        $request = $this->feedRequest($learner);

        [, $profile] = $this->mentor();

        $post = $this->publishedPost($profile, ['max_participants' => 3]);
        $this->addSlot($post, 10);

        // Two accepted seats, one pending that must not consume capacity.
        $this->occupySeat($post, $profile, 'accepted');
        $this->occupySeat($post, $profile, 'accepted');
        $this->occupySeat($post, $profile, 'pending');

        $this->recommend($learner, $request)
            ->assertOk()
            ->assertJsonPath('data.0.compatible_posts.0.max_participants', 3)
            ->assertJsonPath('data.0.compatible_posts.0.occupied_participants_count', 2)
            ->assertJsonPath('data.0.compatible_posts.0.remaining_capacity', 1)
            ->assertJsonPath('data.0.compatible_posts.0.is_full', false);
    }

    public function test_already_matched_posts_and_conflicting_schedules_are_excluded(): void
    {
        $learner = $this->student();
        $request = $this->feedRequest($learner);

        // Already requested post.
        [, $profileA] = $this->mentor();
        $postA = $this->publishedPost($profileA);
        $this->addSlot($postA, 10);
        PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $profileA->id,
            'mentor_post_id' => $postA->id,
            'status' => 'pending',
        ]);

        // Conflicting availability through another request.
        [, $profileB] = $this->mentor();
        $postB = $this->publishedPost($profileB);
        $this->addSlot($postB, 12);

        $otherRequest = $this->feedRequest($learner, ['title' => 'Other']);
        PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $otherRequest->id,
            'mentor_profile_id' => $profileB->id,
            'mentor_post_id' => $postB->id,
            'status' => 'pending',
        ]);

        // A genuinely available mentor remains.
        [, $profileC] = $this->mentor();
        $postC = $this->publishedPost($profileC);
        $this->addSlot($postC, 20);

        $this->recommend($learner, $request)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.compatible_posts.0.id', $postC->id);
    }

    public function test_own_posts_and_inactive_mentors_are_excluded(): void
    {
        $learner = $this->student();

        // Learner's own mentor profile and post.
        $selfProfile = MentorProfile::query()->create([
            'user_id' => $learner->id,
            'is_active' => true,
        ]);
        $selfPost = $this->publishedPost($selfProfile);
        $this->addSlot($selfPost, 10);

        // Inactive mentor.
        [, $inactive] = $this->mentor(active: false);
        $inactivePost = $this->publishedPost($inactive);
        $this->addSlot($inactivePost, 11);

        $request = $this->feedRequest($learner);

        $this->recommend($learner, $request)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_response_never_exposes_sensitive_data_recursively(): void
    {
        $learner = $this->student();
        $request = $this->feedRequest($learner);

        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, [
            'meeting_url' => 'https://meet.google.com/private-rec-link',
        ]);
        $this->addSlot($post, 10);

        // A confirmed booking with private details must not surface either.
        $this->occupySeat($post, $profile, 'accepted', withBooking: true);

        $response = $this->recommend($learner, $request)->assertOk();
        $content = $response->getContent();

        $forbidden = [
            'meeting_url',
            'private-rec-link',
            'private-booking-link',
            'email',
            'student_number',
            'password',
            'remember_token',
            'avatar_cloudinary_public_id',
            'avatar_cloudinary_asset_id',
            'location_or_link',
            'notes',
        ];

        foreach ($forbidden as $needle) {
            $this->assertStringNotContainsString($needle, $content);
        }

        $this->assertPrivateKeysAbsent($response->json());
    }

    public function test_retrieval_writes_nothing_to_the_database(): void
    {
        $learner = $this->student();
        $request = $this->feedRequest($learner);

        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, 10);

        $counts = $this->tableCounts();

        $this->recommend($learner, $request)->assertOk();

        $this->assertSame($counts, $this->tableCounts());
    }

    /**
     * @return array<string, int>
     */
    private function tableCounts(): array
    {
        return [
            'peer_learning_requests' => PeerLearningRequest::query()->count(),
            'peer_learning_matches' => PeerLearningMatch::query()->count(),
            'mentoring_bookings' => DB::table('mentoring_bookings')->count(),
            'mentor_posts' => MentorPost::query()->count(),
        ];
    }

    private function assertPrivateKeysAbsent(array $payload): void
    {
        foreach ($payload as $key => $value) {
            if (is_string($key)) {
                $this->assertNotContains($key, [
                    'meeting_url',
                    'email',
                    'student_number',
                    'password',
                    'remember_token',
                    'location_or_link',
                    'notes',
                ]);
            }

            if (is_array($value)) {
                $this->assertPrivateKeysAbsent($value);
            }
        }
    }

    private function recommend(User $learner, PeerLearningRequest $request, ?int $limit = null)
    {
        $url = self::ENDPOINT.'/'.$request->id.'/mentor-recommendations';

        if ($limit !== null) {
            $url .= '?limit='.$limit;
        }

        return $this->actingAs($learner, 'sanctum')->getJson($url);
    }

    /**
     * @return array{0: User, 1: MentorProfile}
     */
    private function mentor(bool $active = true): array
    {
        $user = $this->student();
        $profile = MentorProfile::query()->create([
            'user_id' => $user->id,
            'introduction' => 'Mentor introduction',
            'is_active' => $active,
        ]);

        return [$user, $profile];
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

    private function addSlot(MentorPost $post, int $daysFromNow): Availability
    {
        $date = CarbonImmutable::now('Asia/Yangon')->addDays($daysFromNow)->toDateString();

        return Availability::query()->create([
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'start_date' => $date,
            'end_date' => $date,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'is_default' => false,
            'day_of_week' => null,
        ]);
    }

    private function occupySeat(
        MentorPost $post,
        MentorProfile $profile,
        string $status,
        bool $withBooking = false
    ): PeerLearningMatch {
        $other = $this->student();
        $request = $this->feedRequest($other, ['title' => 'Occupying request']);

        $match = PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $profile->id,
            'mentor_post_id' => $post->id,
            'status' => $status,
        ]);

        if ($withBooking) {
            DB::table('mentoring_bookings')->insert([
                'peer_learning_match_id' => $match->id,
                'scheduled_at' => '2026-12-12 10:30:00',
                'duration_minutes' => 60,
                'mode' => 'online',
                'location_or_link' => 'https://meet.google.com/private-booking-link',
                'notes' => 'Private booking note',
                'status' => 'confirmed',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $match;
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
