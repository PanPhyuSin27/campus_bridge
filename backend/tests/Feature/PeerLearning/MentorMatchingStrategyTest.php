<?php

namespace Tests\Feature\PeerLearning;

use App\Models\Availability;
use App\Models\MentoringBooking;
use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Models\User;
use App\Services\Matching\MatchingService;
use App\Services\Matching\Strategies\MentorMatchingStrategy;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MentorMatchingStrategyTest extends TestCase
{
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

    public function test_it_groups_compatible_posts_by_mentor_and_excludes_ineligible_candidates(): void
    {
        $learner = $this->student();
        // The assertions below expect an exact online mode match and the
        // in_person-only post to be excluded, so the request must prefer online.
        $request = $this->learningRequest($learner, ['preferred_mode' => 'online']);

        [$mentorA, $profileA] = $this->mentor();
        $postA1 = $this->mentorPost($profileA, ['title' => 'Algebra']);
        $postA2 = $this->mentorPost($profileA, ['title' => 'Calculus']);
        $this->slot($postA1, 10, '10:00:00', '11:00:00');
        $this->slot($postA2, 11, '10:00:00', '11:00:00');

        [$mentorB, $profileB] = $this->mentor();
        $postB = $this->mentorPost($profileB, ['title' => 'Geometry']);
        $this->slot($postB, 12, '10:00:00', '11:00:00');

        [$mentorC, $profileC] = $this->mentor();
        $postC = $this->mentorPost($profileC, ['teaching_mode' => 'in_person']);
        $this->slot($postC, 9, '10:00:00', '11:00:00');

        [$mentorD, $profileD] = $this->mentor();
        $otherOfferingId = $this->createSubjectOffering('Physics');
        $postD = $this->mentorPost($profileD, ['subject_offering_id' => $otherOfferingId]);
        $this->slot($postD, 9, '10:00:00', '11:00:00');

        [$mentorE, $profileE] = $this->mentor(profileActive: false);
        $postE = $this->mentorPost($profileE);
        $this->slot($postE, 9, '10:00:00', '11:00:00');

        [$mentorF, $profileF] = $this->mentor();
        $postF = $this->mentorPost($profileF, ['status' => 'draft']);
        $this->slot($postF, 9, '10:00:00', '11:00:00');

        $selfProfile = MentorProfile::query()->create([
            'user_id' => $learner->id,
            'is_active' => true,
        ]);
        $selfPost = $this->mentorPost($selfProfile, ['title' => 'Self post']);
        $this->slot($selfPost, 9, '10:00:00', '11:00:00');

        $matchCount = PeerLearningMatch::query()->count();
        $bookingCount = MentoringBooking::query()->count();

        $result = $this->match($learner, $request, 10);

        $this->assertSame('mentor', $result->strategy);
        $this->assertSame(2, $result->count());
        $this->assertSame(
            [(string) $profileA->id, (string) $profileB->id],
            array_map(
                fn ($match): string => $match->candidate->groupKey,
                $result->matches
            )
        );

        $first = $result->matches[0];
        $this->assertCount(2, $first->candidate->payload['posts']);
        $this->assertSame([$postA1->id, $postA2->id], array_map(
            fn (MentorPost $post): int => (int) $post->id,
            $first->candidate->payload['posts']
        ));
        $this->assertContains('official_subject_match', $first->reasons);
        $this->assertContains('mode_exact', $first->reasons);
        $this->assertContains('multiple_compatible_posts', $first->reasons);

        $this->assertSame($matchCount, PeerLearningMatch::query()->count());
        $this->assertSame($bookingCount, MentoringBooking::query()->count());
    }

    public function test_it_excludes_duplicate_availability_and_booking_conflicts(): void
    {
        $learner = $this->student();
        $request = $this->learningRequest($learner);

        [$duplicateMentor, $duplicateProfile] = $this->mentor();
        $duplicatePost = $this->mentorPost($duplicateProfile);
        $this->slot($duplicatePost, 10, '10:00:00', '11:00:00');
        $this->matchModel($request, $duplicatePost, 'pending');

        [$availabilityMentor, $availabilityProfile] = $this->mentor();
        $availabilityPost = $this->mentorPost($availabilityProfile);
        $this->slot($availabilityPost, 11, '10:00:00', '11:00:00');

        $otherRequest = $this->learningRequest($learner, ['title' => 'Another request']);
        [$otherMentor, $otherProfile] = $this->mentor();
        $otherPost = $this->mentorPost($otherProfile);
        $this->slot($otherPost, 11, '10:00:00', '11:00:00');
        $otherMatch = $this->matchModel($otherRequest, $otherPost, 'pending');

        [$bookingMentor, $bookingProfile] = $this->mentor();
        $bookingPost = $this->mentorPost($bookingProfile);
        $this->slot($bookingPost, 15, '10:00:00', '11:00:00');

        $bookingRequest = $this->learningRequest($learner, ['title' => 'Booking request']);
        [$bookingMentor2, $bookingProfile2] = $this->mentor();
        $bookingSourcePost = $this->mentorPost($bookingProfile2);
        $this->slot($bookingSourcePost, 14, '10:00:00', '11:00:00');
        $bookingMatch = $this->matchModel($bookingRequest, $bookingSourcePost, 'pending');
        $this->booking($bookingMatch, '2026-12-12 10:30:00');

        [$availableMentor, $availableProfile] = $this->mentor();
        $availablePost = $this->mentorPost($availableProfile);
        $this->slot($availablePost, 20, '10:00:00', '11:00:00');

        $result = $this->match($learner, $request, 10);

        $this->assertSame(1, $result->count());
        $this->assertSame(
            (string) $availableProfile->id,
            $result->matches[0]->candidate->groupKey
        );
        $this->assertSame(
            [$availablePost->id],
            array_map(
                fn (MentorPost $post): int => (int) $post->id,
                $result->matches[0]->candidate->payload['posts']
            )
        );
    }

    public function test_it_ranks_preferred_time_and_exact_mode_first(): void
    {
        $learner = $this->student();
        $request = $this->learningRequest($learner, [
            'preferred_start_date' => '2026-12-17',
            'preferred_end_date' => '2026-12-17',
            'preferred_start_time' => '10:00:00',
            'preferred_end_time' => '11:00:00',
            'preferred_mode' => 'online',
        ]);

        [$exactMentor, $exactProfile] = $this->mentor();
        $exactPost = $this->mentorPost($exactProfile, ['teaching_mode' => 'online']);
        $this->slot($exactPost, 20, '10:00:00', '11:00:00');

        [$flexibleMentor, $flexibleProfile] = $this->mentor();
        $flexiblePost = $this->mentorPost($flexibleProfile, ['teaching_mode' => 'both']);
        $this->slot($flexiblePost, 20, '10:00:00', '11:00:00');

        [$earlyMentor, $earlyProfile] = $this->mentor();
        $earlyPost = $this->mentorPost($earlyProfile, ['teaching_mode' => 'online']);
        $this->slot($earlyPost, 5, '10:00:00', '11:00:00');

        $result = $this->match($learner, $request, 10);

        $this->assertSame(
            [
                (string) $exactProfile->id,
                (string) $flexibleProfile->id,
                (string) $earlyProfile->id,
            ],
            array_map(
                fn ($match): string => $match->candidate->groupKey,
                $result->matches
            )
        );

        $this->assertContains('preferred_time_match', $result->matches[0]->reasons);
        $this->assertContains('mode_exact', $result->matches[0]->reasons);
        $this->assertContains('preferred_time_match', $result->matches[1]->reasons);
        $this->assertContains('mode_compatible', $result->matches[1]->reasons);
        $this->assertNotContains('preferred_time_match', $result->matches[2]->reasons);
    }

    public function test_it_limits_the_number_of_mentor_cards(): void
    {
        $learner = $this->student();
        $request = $this->learningRequest($learner);

        for ($index = 0; $index < 3; $index++) {
            [, $profile] = $this->mentor();
            $post = $this->mentorPost($profile);
            $this->slot($post, 10 + $index, '10:00:00', '11:00:00');
        }

        $result = $this->match($learner, $request, 2);

        $this->assertSame(2, $result->count());
        $this->assertSame(2, $result->limit);
    }

    public function test_recommendation_payload_never_exposes_private_meeting_url(): void
    {
        $learner = $this->student();
        $request = $this->learningRequest($learner);

        [, $profile] = $this->mentor();
        $post = $this->mentorPost($profile, [
            'meeting_url' => 'https://meet.google.com/private-link',
        ]);
        $this->slot($post, 10, '10:00:00', '11:00:00');

        $result = $this->match($learner, $request, 10);

        $this->assertSame(1, $result->count());

        foreach ($result->matches[0]->candidate->payload['posts'] as $payloadPost) {
            $this->assertArrayNotHasKey('meeting_url', $payloadPost->toArray());
            $this->assertSame(
                'https://meet.google.com/private-link',
                $payloadPost->meeting_url
            );
        }

        $serialized = json_encode($result->matches[0]->candidate->payload);
        $this->assertIsString($serialized);
        $this->assertStringNotContainsString('private-link', $serialized);
    }

    public function test_reasons_are_consistent_with_the_rank_key(): void
    {
        $learner = $this->student();
        $request = $this->learningRequest($learner, [
            'preferred_start_date' => '2026-12-17',
            'preferred_end_date' => '2026-12-17',
            'preferred_start_time' => '10:00:00',
            'preferred_end_time' => '11:00:00',
            'preferred_mode' => 'online',
        ]);

        [, $exactProfile] = $this->mentor();
        $exactPost = $this->mentorPost($exactProfile, ['teaching_mode' => 'online']);
        $this->slot($exactPost, 20, '10:00:00', '11:00:00');

        [, $flexibleProfile] = $this->mentor();
        $flexiblePost = $this->mentorPost($flexibleProfile, ['teaching_mode' => 'both']);
        $this->slot($flexiblePost, 20, '10:00:00', '11:00:00');

        $result = $this->match($learner, $request, 10);

        $this->assertSame(2, $result->count());

        foreach ($result->matches as $ranked) {
            $reasons = $ranked->reasons;
            $preferredRank = $ranked->rank[0];
            $modeRank = $ranked->rank[1];

            // Preferred-window reason must agree with rank slot 0.
            $this->assertSame(
                $preferredRank === 0,
                in_array('preferred_time_match', $reasons, true)
            );

            // Mode reason must agree with rank slot 1 and the request preference.
            $this->assertSame(
                $modeRank === 0,
                in_array('mode_exact', $reasons, true)
            );
            $this->assertSame(
                $modeRank === 0,
                ! in_array('mode_compatible', $reasons, true)
            );
        }

        // The exact-mode mentor must rank first and show the exact-mode reason.
        $this->assertSame([0, 0], array_slice($result->matches[0]->rank, 0, 2));
        $this->assertContains('preferred_time_match', $result->matches[0]->reasons);
        $this->assertContains('mode_exact', $result->matches[0]->reasons);
    }

    private function match(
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
    private function mentor(
        array $userAttributes = [],
        bool $profileActive = true
    ): array {
        $user = $this->student($userAttributes);
        $profile = MentorProfile::query()->create([
            'user_id' => $user->id,
            'introduction' => 'Mentor introduction',
            'experience' => 'Mentor experience',
            'is_active' => $profileActive,
        ]);

        return [$user, $profile];
    }

    private function mentorPost(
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
            'max_participants' => 5,
        ], $overrides));
    }

    private function slot(
        MentorPost $post,
        int $daysFromNow,
        string $startTime = '10:00:00',
        string $endTime = '11:00:00'
    ): Availability {
        $date = CarbonImmutable::now('Asia/Yangon')
            ->addDays($daysFromNow)
            ->toDateString();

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
            // Recommendation contexts are public learning requests.
            'source' => 'feed',
        ], $overrides));
    }

    private function matchModel(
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

    private function booking(
        PeerLearningMatch $match,
        string $scheduledAt
    ): MentoringBooking {
        $scheduledAtUtc = CarbonImmutable::parse($scheduledAt, 'Asia/Yangon')
            ->utc()
            ->format('Y-m-d H:i:s');

        $id = DB::table('mentoring_bookings')->insertGetId([
            'peer_learning_match_id' => $match->id,
            'scheduled_at' => $scheduledAtUtc,
            'duration_minutes' => 60,
            'mode' => 'online',
            'location_or_link' => 'https://meet.google.com/example',
            'notes' => null,
            'status' => 'confirmed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return MentoringBooking::query()->findOrFail($id);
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
