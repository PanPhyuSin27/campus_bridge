<?php

namespace Tests\Feature\Mentor;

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
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MentorDiscoveryTest extends TestCase
{
    private const ENDPOINT = '/api/v1/mentors';

    private int $subjectOfferingId;

    private int $academicYearId;

    private int $yearLevelId;

    private int $majorId;

    private int $semesterId;

    private int $subjectId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTestSchema();
        $this->createAcademicContext();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_unauthenticated_and_non_student_accounts_are_denied(): void
    {
        $this->getJson(self::ENDPOINT)->assertUnauthorized();

        $admin = $this->user(['role' => 'admin']);
        $this->actingAs($admin, 'sanctum')
            ->getJson(self::ENDPOINT)
            ->assertForbidden();

        $inactive = $this->user(['status' => 'inactive']);
        $this->actingAs($inactive, 'sanctum')
            ->getJson(self::ENDPOINT)
            ->assertForbidden();
    }

    public function test_published_post_collection_requires_an_active_student(): void
    {
        $endpoint = self::ENDPOINT.'/published-posts';
        $admin = $this->user(['role' => 'admin']);
        $inactive = $this->user(['status' => 'inactive']);
        $student = $this->user();

        $this->getJson($endpoint)->assertUnauthorized();
        $this->actingAs($admin, 'sanctum')->getJson($endpoint)->assertForbidden();
        $this->actingAs($inactive, 'sanctum')->getJson($endpoint)->assertForbidden();
        $this->actingAs($student, 'sanctum')->getJson($endpoint)->assertOk();
    }

    public function test_one_mentor_with_multiple_posts_appears_once_with_aggregated_data(): void
    {
        $learner = $this->user();

        [$mentorA] = $this->mentorWithProfile();
        $this->createPost($mentorA, [
            'title' => 'Learn MySQL',
            'teaching_mode' => 'online',
            'custom_topic_ids' => [$this->customTopic($mentorA, 'MySQL')],
            'subject_offering_id' => null,
        ]);
        $this->createPost($mentorA, [
            'title' => 'Flutter Development',
            'teaching_mode' => 'both',
            'custom_topic_ids' => [$this->customTopic($mentorA, 'Flutter')],
            'subject_offering_id' => null,
        ]);
        $this->createPost($mentorA, [
            'title' => 'Laravel REST API',
            'teaching_mode' => 'online',
            'custom_topic_ids' => [$this->customTopic($mentorA, 'Laravel')],
            'subject_offering_id' => null,
        ]);
        $this->createPost($mentorA, [
            'title' => 'Database Design',
            'teaching_mode' => 'in_person',
            'subject_offering_id' => $this->subjectOfferingId,
            'campus_location_id' => $this->campusLocation(),
        ]);

        [$mentorB] = $this->mentorWithProfile();
        $this->createPost($mentorB, [
            'title' => 'Python Basics',
            'custom_topic_ids' => [$this->customTopic($mentorB, 'Python')],
            'subject_offering_id' => null,
        ]);
        $this->createPost($mentorB, [
            'title' => 'Networking',
            'custom_topic_ids' => [$this->customTopic($mentorB, 'Networking')],
            'subject_offering_id' => null,
        ]);

        $response = $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $payload = $response->json('data');
        $cardA = collect($payload)->firstWhere('id', $mentorA->mentorProfile->id);
        $cardB = collect($payload)->firstWhere('id', $mentorB->mentorProfile->id);

        $this->assertNotNull($cardA);
        $this->assertNotNull($cardB);
        $this->assertSame(1, collect($payload)->where('id', $mentorA->mentorProfile->id)->count());
        $this->assertSame(4, $cardA['published_posts_count']);
        $this->assertSame(2, $cardB['published_posts_count']);
        $this->assertCount(4, $cardA['topics']);
        $this->assertEqualsCanonicalizing(
            ['MySQL', 'Flutter', 'Laravel', 'Mathematics'],
            array_column($cardA['topics'], 'title')
        );
        $this->assertEqualsCanonicalizing(
            ['online', 'in_person', 'both'],
            $cardA['teaching_modes']
        );
    }

    public function test_only_published_posts_make_a_mentor_eligible(): void
    {
        $learner = $this->user();

        [$eligible] = $this->mentorWithProfile();
        $this->createPost($eligible, ['title' => 'Published post']);
        $this->createPost($eligible, ['title' => 'Draft post', 'status' => 'draft']);
        $this->createPost($eligible, ['title' => 'Paused post', 'status' => 'paused']);
        $this->createPost($eligible, ['title' => 'Archived post', 'status' => 'archived']);

        [$draftOnly] = $this->mentorWithProfile();
        $this->createPost($draftOnly, ['status' => 'draft']);
        $this->createPost($draftOnly, ['status' => 'paused']);
        $this->createPost($draftOnly, ['status' => 'archived']);

        $response = $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertSame($eligible->mentorProfile->id, $response->json('data.0.id'));
        $this->assertSame(1, $response->json('data.0.published_posts_count'));
    }

    public function test_expired_posts_are_excluded_from_all_public_discovery_surfaces(): void
    {
        $now = CarbonImmutable::parse('2026-03-10 12:00:00', 'Asia/Yangon');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);

        $learner = $this->user();
        [$mentor] = $this->mentorWithProfile();
        $expiredTopic = $this->customTopic($mentor, 'Expired-only topic');

        $expiredPost = $this->createPost($mentor, [
            'title' => 'Expired-only needle post',
            'subject_offering_id' => null,
            'custom_topic_ids' => [$expiredTopic],
        ]);
        DB::table('availability')
            ->where('mentor_post_id', $expiredPost->id)
            ->update([
                'start_date' => '2026-03-01',
                'end_date' => '2026-03-09',
                'start_time' => '13:00',
                'end_time' => '14:00',
            ]);

        $usablePost = $this->createPost($mentor, [
            'title' => 'Still available',
        ]);
        DB::table('availability')
            ->where('mentor_post_id', $usablePost->id)
            ->update([
                'start_date' => '2026-03-09',
                'end_date' => '2026-03-11',
                'start_time' => '08:00',
                'end_time' => '09:00',
            ]);

        $this->actingAs($learner, 'sanctum');
        $listing = $this->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.published_posts_count', 1)
            ->assertJsonCount(1, 'data.0.topics')
            ->assertJsonPath('data.0.topics.0.title', 'Mathematics');

        $this->getJson(self::ENDPOINT.'/'.$mentor->mentorProfile->id)
            ->assertOk()
            ->assertJsonPath('data.published_posts_count', 1)
            ->assertJsonCount(1, 'data.posts')
            ->assertJsonPath('data.posts.0.id', $usablePost->id);

        $this->getJson(self::ENDPOINT.'/posts/'.$expiredPost->id)
            ->assertNotFound();

        $this->getJson(self::ENDPOINT.'?search=Expired-only%20needle')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $filterOptions = $this->getJson(self::ENDPOINT.'/filters')->assertOk();
        $topicIds = array_column($filterOptions->json('data.custom_topics'), 'id');
        $this->assertNotContains($expiredTopic, $topicIds);
    }

    public function test_inactive_suspended_and_deleted_mentors_are_excluded(): void
    {
        $learner = $this->user();

        [$active] = $this->mentorWithProfile();
        $this->createPost($active);

        [$inactiveProfile] = $this->mentorWithProfile(profileActive: false);
        $this->createPost($inactiveProfile);

        [$suspended] = $this->mentorWithProfile(['status' => 'suspended']);
        $this->createPost($suspended);

        [$deleted] = $this->mentorWithProfile();
        $this->createPost($deleted);
        $deleted->delete();

        $response = $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertSame($active->mentorProfile->id, $response->json('data.0.id'));
    }

    public function test_search_matches_name_posts_official_subjects_and_topics_without_duplicates(): void
    {
        $learner = $this->user();

        [$mentorA] = $this->mentorWithProfile(['name' => 'Aung Mentor']);
        $this->createPost($mentorA, [
            'title' => 'Learn MySQL',
            'custom_topic_ids' => [$this->customTopic($mentorA, 'MySQL')],
            'subject_offering_id' => null,
        ]);
        $this->createPost($mentorA, [
            'title' => 'Flutter Development',
            'custom_topic_ids' => [$this->customTopic($mentorA, 'Flutter')],
            'subject_offering_id' => null,
        ]);
        $this->createPost($mentorA, [
            'title' => 'Official Mathematics',
            'subject_offering_id' => $this->subjectOfferingId,
        ]);

        [$mentorB] = $this->mentorWithProfile(['name' => 'B Tutor']);
        $this->createPost($mentorB, [
            'title' => 'Python Basics',
            'custom_topic_ids' => [$this->customTopic($mentorB, 'Python')],
            'subject_offering_id' => null,
        ]);

        $mysql = $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT.'?search=mysql')
            ->assertOk()
            ->assertJsonCount(1, 'data');
        $this->assertSame($mentorA->mentorProfile->id, $mysql->json('data.0.id'));

        $name = $this->getJson(self::ENDPOINT.'?search=Aung')
            ->assertOk()
            ->assertJsonCount(1, 'data');
        $this->assertSame($mentorA->mentorProfile->id, $name->json('data.0.id'));

        $subject = $this->getJson(self::ENDPOINT.'?search=Mathematics')
            ->assertOk()
            ->assertJsonCount(1, 'data');
        $this->assertSame($mentorA->mentorProfile->id, $subject->json('data.0.id'));

        $title = $this->getJson(self::ENDPOINT.'?search=Flutter')
            ->assertOk()
            ->assertJsonCount(1, 'data');
        $this->assertSame($mentorA->mentorProfile->id, $title->json('data.0.id'));
    }

    public function test_filters_are_applied_to_published_posts_and_deduplicate_mentors(): void
    {
        $learner = $this->user();
        $campusId = $this->campusLocation();

        [$official] = $this->mentorWithProfile();
        $this->createPost($official, [
            'title' => 'Official in person',
            'teaching_mode' => 'in_person',
            'subject_offering_id' => $this->subjectOfferingId,
            'campus_location_id' => $campusId,
        ]);

        [$custom] = $this->mentorWithProfile();
        $customTopicId = $this->customTopic($custom, 'MySQL');
        $this->createPost($custom, [
            'title' => 'Custom online one',
            'teaching_mode' => 'online',
            'subject_offering_id' => null,
            'custom_topic_ids' => [$customTopicId],
        ]);
        $this->createPost($custom, [
            'title' => 'Custom online two',
            'teaching_mode' => 'online',
            'subject_offering_id' => null,
            'custom_topic_ids' => [$customTopicId],
        ]);

        $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT.'?subject_offering_id='.$this->subjectOfferingId)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $official->mentorProfile->id);

        $this->getJson(self::ENDPOINT.'?custom_topic_id='.$customTopicId)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $custom->mentorProfile->id);

        $this->getJson(self::ENDPOINT.'?teaching_mode=in_person')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $official->mentorProfile->id);

        $this->getJson(self::ENDPOINT.'?campus_location_id='.$campusId)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $official->mentorProfile->id);

        $availableDate = now('Asia/Yangon')->addDays(10)->toDateString();
        $this->getJson(self::ENDPOINT.'?availability_date='.$availableDate)
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_pagination_counts_mentors_not_posts(): void
    {
        $learner = $this->user();

        for ($index = 0; $index < 13; $index++) {
            [$mentor] = $this->mentorWithProfile();
            $this->createPost($mentor, ['title' => "Published {$index}"]);
            $this->createPost($mentor, ['title' => "Draft {$index}", 'status' => 'draft']);
        }

        $firstPage = $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT.'?per_page=12&page=1')
            ->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonPath('meta.total', 13)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.current_page', 1);

        $secondPage = $this->getJson(self::ENDPOINT.'?per_page=12&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2);

        $firstIds = collect($firstPage->json('data'))->pluck('id');
        $secondIds = collect($secondPage->json('data'))->pluck('id');

        $this->assertCount(13, $firstIds->merge($secondIds)->unique());
    }

    public function test_mentor_profile_returns_all_published_posts_but_never_private_data(): void
    {
        $learner = $this->user();
        [$mentor] = $this->mentorWithProfile(
            ['name' => 'Daw Mentor'],
            profileAttrs: [
                'introduction' => 'I help students learn programming.',
                'experience' => 'Laravel, Flutter, MySQL',
            ],
            academic: true,
            avatarUrl: 'https://cdn.example.test/avatar.jpg'
        );

        $titles = [
            'Learn MySQL',
            'Flutter Development',
            'Laravel REST API',
            'Database Design',
        ];

        foreach ($titles as $title) {
            $this->createPost($mentor, [
                'title' => $title,
                'custom_topic_ids' => [$this->customTopic($mentor, $title)],
                'subject_offering_id' => null,
            ]);
        }

        $this->createPost($mentor, [
            'title' => 'Draft must stay hidden',
            'status' => 'draft',
        ]);

        $response = $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT.'/'.$mentor->mentorProfile->id)
            ->assertOk()
            ->assertJsonPath('data.name', 'Daw Mentor')
            ->assertJsonPath('data.avatar_url', 'https://cdn.example.test/avatar.jpg')
            ->assertJsonPath('data.published_posts_count', 4)
            ->assertJsonCount(4, 'data.posts');

        $this->assertEqualsCanonicalizing(
            $titles,
            array_column($response->json('data.posts'), 'title')
        );
        $this->assertSame('Year 2', $response->json('data.academic_summary.year_level'));
        $this->assertSame('Computer Science', $response->json('data.academic_summary.major'));
        $this->assertPrivateKeysAbsent($response->json('data'));
    }

    public function test_ineligible_or_missing_mentor_profiles_return_404(): void
    {
        $learner = $this->user();

        [$inactive] = $this->mentorWithProfile(profileActive: false);
        $this->createPost($inactive);

        [$noPublishedPosts] = $this->mentorWithProfile();
        $this->createPost($noPublishedPosts, ['status' => 'draft']);

        $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT.'/'.$inactive->mentorProfile->id)
            ->assertNotFound();

        $this->getJson(self::ENDPOINT.'/'.$noPublishedPosts->mentorProfile->id)
            ->assertNotFound();

        $this->getJson(self::ENDPOINT.'/999999')
            ->assertNotFound();
    }

    public function test_discovery_works_when_student_profiles_has_no_avatar_url_column(): void
    {
        $learner = $this->user();
        [$mentor] = $this->mentorWithProfile();
        $this->createPost($mentor);

        Schema::table('student_profiles', function (Blueprint $table): void {
            $table->dropColumn('avatar_url');
        });

        $response = $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.avatar_url', null);

        $this->assertPrivateKeysAbsent($response->json('data'));
    }

    public function test_public_post_details_report_remaining_capacity(): void
    {
        $learner = $this->user();
        [$mentor] = $this->mentorWithProfile(['name' => 'Capacity Mentor']);
        $slot = $this->slot(10);

        $post = $this->createPost($mentor, [
            'title' => 'Capacity post',
            'max_participants' => 5,
            'availability_slots' => [$slot],
        ]);

        // Empty post: every seat is free.
        $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT.'/posts/'.$post->id)
            ->assertOk()
            ->assertJsonPath('data.max_participants', 5)
            ->assertJsonPath('data.occupied_participants_count', 0)
            ->assertJsonPath('data.remaining_capacity', 5)
            ->assertJsonPath('data.is_full', false);

        // Two accepted learners occupy two seats.
        foreach ([1, 2] as $index) {
            $acceptedLearner = $this->user();
            $requestId = DB::table('peer_learning_requests')->insertGetId([
                'learner_id' => $acceptedLearner->id,
                'title' => 'Accepted '.$index,
                'status' => 'open',
                'source' => 'feed',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('peer_learning_matches')->insert([
                'peer_learning_request_id' => $requestId,
                'mentor_profile_id' => $mentor->mentorProfile->id,
                'mentor_post_id' => $post->id,
                'status' => 'accepted',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // A pending request must not consume a seat (Option B).
        $pendingLearner = $this->user();
        $pendingRequestId = DB::table('peer_learning_requests')->insertGetId([
            'learner_id' => $pendingLearner->id,
            'title' => 'Pending',
            'status' => 'open',
            'source' => 'feed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('peer_learning_matches')->insert([
            'peer_learning_request_id' => $pendingRequestId,
            'mentor_profile_id' => $mentor->mentorProfile->id,
            'mentor_post_id' => $post->id,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->getJson(self::ENDPOINT.'/posts/'.$post->id)
            ->assertOk()
            ->assertJsonPath('data.occupied_participants_count', 2)
            ->assertJsonPath('data.remaining_capacity', 3)
            ->assertJsonPath('data.is_full', false);

        // Participant identities are never exposed.
        $this->assertPrivateKeysAbsent($response->json('data'));
    }

    public function test_public_post_details_mark_a_full_post(): void
    {
        $learner = $this->user();
        [$mentor] = $this->mentorWithProfile();
        $slot = $this->slot(10);

        $post = $this->createPost($mentor, [
            'title' => 'Full post',
            'max_participants' => 1,
            'availability_slots' => [$slot],
        ]);

        $occupying = $this->user();
        $requestId = DB::table('peer_learning_requests')->insertGetId([
            'learner_id' => $occupying->id,
            'title' => 'Occupying',
            'status' => 'open',
            'source' => 'feed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('peer_learning_matches')->insert([
            'peer_learning_request_id' => $requestId,
            'mentor_profile_id' => $mentor->mentorProfile->id,
            'mentor_post_id' => $post->id,
            'status' => 'accepted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT.'/posts/'.$post->id)
            ->assertOk()
            ->assertJsonPath('data.occupied_participants_count', 1)
            ->assertJsonPath('data.remaining_capacity', 0)
            ->assertJsonPath('data.is_full', true);
    }

    #[TestWith(['pending', 'pending'])]
    #[TestWith(['accepted', 'accepted'])]
    #[TestWith(['completed', 'completed'])]
    #[TestWith(['rejected', null])]
    #[TestWith(['cancelled', null])]
    public function test_public_post_details_report_only_the_learners_blocking_match(string $status, ?string $directStatus): void
    {
        $learner = $this->user();
        [$mentor, $profile] = $this->mentorWithProfile();
        $post = $this->createPost($mentor);
        $request = PeerLearningRequest::query()->create([
            'learner_id' => $learner->id,
            'title' => 'Learning need',
            'source' => PeerLearningRequest::SOURCE_FEED,
        ]);
        PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $profile->id,
            'mentor_post_id' => $post->id,
            'status' => $status,
        ]);
        $endpoint = self::ENDPOINT.'/posts/'.$post->id;
        $recommendationEndpoint = $endpoint.'?peer_learning_request_id='.$request->id;

        $this->actingAs($learner, 'sanctum')->getJson($endpoint)
            ->assertOk()
            ->assertJsonStructure(['data' => ['viewer_request_status']])
            ->assertJsonPath('data.viewer_request_status', $directStatus);

        $this->getJson($recommendationEndpoint)
            ->assertOk()
            ->assertJsonPath('data.viewer_request_status', $status);

        $this->actingAs($this->user(), 'sanctum')->getJson($recommendationEndpoint)
            ->assertOk()
            ->assertJsonPath('data.viewer_request_status', null);
    }

    public function test_published_availability_summary_uses_the_earliest_upcoming_usable_slot(): void
    {
        $learner = $this->user();
        [$mentor] = $this->mentorWithProfile();

        $today = CarbonImmutable::now('Asia/Yangon')->toDateString();
        $yesterday = CarbonImmutable::now('Asia/Yangon')->subDay()->toDateString();
        $multiDayEnd = CarbonImmutable::now('Asia/Yangon')->addDays(3)->toDateString();
        $dayAfterTomorrow = CarbonImmutable::now('Asia/Yangon')->addDays(2)->toDateString();
        $later = CarbonImmutable::now('Asia/Yangon')->addDays(5)->toDateString();

        // Unsorted, mixed expired/upcoming, and a still-usable multi-day window
        // whose start date has already passed. Expired slots must not count and
        // the multi-day window must stay eligible.
        $slots = [
            [
                'start_date' => $yesterday,
                'end_date' => $yesterday,
                'start_time' => '09:00',
                'end_time' => '10:00',
            ],
            [
                'start_date' => $later,
                'end_date' => $later,
                'start_time' => '14:00',
                'end_time' => '15:00',
            ],
            [
                'start_date' => $dayAfterTomorrow,
                'end_date' => $dayAfterTomorrow,
                'start_time' => '11:00',
                'end_time' => '12:00',
            ],
            [
                'start_date' => $yesterday,
                'end_date' => $multiDayEnd,
                'start_time' => '08:00',
                'end_time' => '09:00',
            ],
        ];

        $post = $this->createPost($mentor, [
            'title' => 'Availability summary post',
            'availability_slots' => $slots,
        ]);

        $response = $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT.'/posts/'.$post->id)
            ->assertOk()
            ->assertJsonCount(4, 'data.availability_slots')
            ->assertJsonPath('data.next_available_at.start_date', $today)
            ->assertJsonPath('data.next_available_at.end_date', $multiDayEnd)
            ->assertJsonPath('data.next_available_at.start_time', '08:00');

        // Only the three usable slots are upcoming; the expired window is not.
        $slots = $response->json('data.availability_slots');
        $upcoming = array_values(array_filter(
            $slots,
            fn (array $slot): bool => $slot['is_upcoming'] === true
        ));
        $expired = array_values(array_filter(
            $slots,
            fn (array $slot): bool => $slot['is_upcoming'] === false
        ));
        $this->assertCount(3, $upcoming);
        $this->assertCount(1, $expired);
        $this->assertSame($yesterday, $expired[0]['start_date']);
        $this->assertSame($yesterday, $expired[0]['end_date']);

        // Slots stay in chronological order by their start date.
        $this->assertSame($yesterday, $slots[0]['start_date']);

        // The owner card sees the same summary for the same post.
        $this->actingAs($mentor, 'sanctum')
            ->getJson('/api/v1/mentor/posts/'.$post->id)
            ->assertOk()
            ->assertJsonPath('data.next_available_at.start_date', $today)
            ->assertJsonPath('data.next_available_at.end_date', $multiDayEnd)
            ->assertJsonPath('data.has_upcoming_availability', true);
    }

    public function test_published_posts_have_no_upcoming_slot_when_all_availability_is_expired(): void
    {
        $learner = $this->user();
        [$mentor] = $this->mentorWithProfile();
        $past = CarbonImmutable::now('Asia/Yangon')->subDays(2)->toDateString();

        $post = $this->createPost($mentor, [
            'title' => 'Expired post',
            'availability_slots' => [[
                'start_date' => $past,
                'end_date' => $past,
                'start_time' => '09:00',
                'end_time' => '10:00',
            ]],
        ]);

        // A post with only expired availability is not publicly visible.
        $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT.'/posts/'.$post->id)
            ->assertNotFound();

        // The owner still sees the post, with no upcoming summary.
        $this->actingAs($mentor, 'sanctum')
            ->getJson('/api/v1/mentor/posts/'.$post->id)
            ->assertOk()
            ->assertJsonPath('data.next_available_at', null)
            ->assertJsonPath('data.has_upcoming_availability', false);
    }

    public function test_public_post_details_are_safe_and_hidden_posts_return_404(): void
    {
        $learner = $this->user();
        [$mentor] = $this->mentorWithProfile(['name' => 'Safe Mentor']);
        $slot = $this->slot(10);

        $post = $this->createPost($mentor, [
            'title' => 'Safe published post',
            'description' => 'Public description',
            'teaching_mode' => 'both',
            'meeting_platform' => 'Google Meet',
            'meeting_url' => 'https://meet.google.com/private-link',
            'campus_location_id' => $this->campusLocation(),
            'max_participants' => 6,
            'custom_topic_ids' => [
                $this->customTopic($mentor, 'MySQL'),
                $this->customTopic($mentor, 'Database Design'),
            ],
            'subject_offering_id' => null,
            'availability_slots' => [$slot],
        ]);

        $response = $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT.'/posts/'.$post->id)
            ->assertOk()
            ->assertJsonPath('data.title', 'Safe published post')
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.max_participants', 6)
            ->assertJsonPath('data.mentor.name', 'Safe Mentor')
            ->assertJsonPath('data.mentor.user_id', $mentor->id)
            ->assertJsonCount(2, 'data.topics')
            ->assertJsonCount(1, 'data.availability_slots');

        $this->assertPrivateKeysAbsent($response->json('data'));
        $this->assertArrayNotHasKey('meeting_url', $response->json('data'));
        $this->assertSame(
            'https://meet.google.com/private-link',
            MentorPost::query()->findOrFail($post->id)->meeting_url
        );

        foreach (['draft', 'paused', 'archived'] as $status) {
            $hidden = $this->createPost($mentor, [
                'title' => "Hidden {$status}",
                'status' => $status,
            ]);

            $this->getJson(self::ENDPOINT.'/posts/'.$hidden->id)
                ->assertNotFound();
        }

        [$inactive] = $this->mentorWithProfile(profileActive: false);
        $inactivePost = $this->createPost($inactive);

        $this->getJson(self::ENDPOINT.'/posts/'.$inactivePost->id)
            ->assertNotFound();

        $this->getJson(self::ENDPOINT.'/posts/999999')
            ->assertNotFound();
    }

    public function test_published_post_list_keeps_meeting_urls_private_with_search_filters_and_pagination(): void
    {
        $learner = $this->user();
        [$mentor] = $this->mentorWithProfile();
        $meetingUrl = 'https://meet.google.com/private-session';
        $first = $this->createPost($mentor, [
            'title' => 'Algebra practice',
            'meeting_url' => $meetingUrl,
        ]);
        $second = $this->createPost($mentor, ['title' => 'Algebra review']);
        $this->createPost($mentor, ['title' => 'Statistics practice']);
        $this->createPost($mentor, [
            'title' => 'Algebra on campus',
            'teaching_mode' => 'in_person',
            'meeting_platform' => null,
            'meeting_url' => null,
            'campus_location_id' => $this->campusLocation(),
        ]);

        $path = self::ENDPOINT.'/published-posts?search=Algebra&teaching_mode=online&per_page=1';
        $this->actingAs($learner, 'sanctum');
        $pageOne = $this->getJson($path)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('meta.total', 2);
        $pageTwo = $this->getJson($path.'&page=2')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.0.mentor.user_id', $mentor->id)
            ->assertJsonPath('meta.current_page', 2);

        $this->assertPrivateKeysAbsent($pageOne->json('data.0'));
        $this->assertPrivateKeysAbsent($pageTwo->json('data.0'));
        $this->actingAs($mentor, 'sanctum')
            ->getJson('/api/v1/mentor/posts/'.$first->id)
            ->assertOk()
            ->assertJsonPath('data.meeting_url', $meetingUrl);
    }

    public function test_filter_options_only_include_eligible_published_content(): void
    {
        $learner = $this->user();
        $campusId = $this->campusLocation();

        [$mentor] = $this->mentorWithProfile();
        $visibleTopic = $this->customTopic($mentor, 'Visible topic');
        $this->createPost($mentor, [
            'title' => 'Visible official post',
        ]);
        $this->createPost($mentor, [
            'custom_topic_ids' => [$visibleTopic],
            'subject_offering_id' => null,
            'campus_location_id' => $campusId,
            'teaching_mode' => 'in_person',
        ]);

        [$inactive] = $this->mentorWithProfile(profileActive: false);
        $hiddenTopic = $this->customTopic($inactive, 'Hidden topic');
        $this->createPost($inactive, [
            'custom_topic_ids' => [$hiddenTopic],
            'subject_offering_id' => null,
        ]);

        $response = $this->actingAs($learner, 'sanctum')
            ->getJson(self::ENDPOINT.'/filters')
            ->assertOk();

        $topicIds = array_column($response->json('data.custom_topics'), 'id');
        $this->assertContains($visibleTopic, $topicIds);
        $this->assertNotContains($hiddenTopic, $topicIds);

        $offeringIds = array_column($response->json('data.subject_offerings'), 'id');
        $this->assertContains($this->subjectOfferingId, $offeringIds);

        $locationIds = array_column($response->json('data.campus_locations'), 'id');
        $this->assertContains($campusId, $locationIds);
    }

    public function test_existing_owner_mentor_apis_remain_protected(): void
    {
        [$owner] = $this->mentorWithProfile();
        $ownedPost = $this->createPost($owner, ['status' => 'draft']);
        [$intruder] = $this->mentorWithProfile();

        $this->patchJson('/api/v1/mentor/posts/'.$ownedPost->id, ['title' => 'Hijack'])
            ->assertUnauthorized();

        $this->actingAs($intruder, 'sanctum')
            ->patchJson('/api/v1/mentor/posts/'.$ownedPost->id, ['title' => 'Hijack'])
            ->assertForbidden();
    }

    private function createPost(User $mentor, array $overrides = []): MentorPost
    {
        $profile = $mentor->mentorProfile()
            ->firstOrFail();

        $customTopicIds = $overrides['custom_topic_ids'] ?? null;
        $slots = $overrides['availability_slots'] ?? [$this->slot(10)];
        unset($overrides['custom_topic_ids'], $overrides['availability_slots']);

        $subjectOfferingId = array_key_exists('subject_offering_id', $overrides)
            ? $overrides['subject_offering_id']
            : $this->subjectOfferingId;

        $post = MentorPost::query()->create(array_merge([
            'mentor_profile_id' => $profile->id,
            'subject_offering_id' => $subjectOfferingId,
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

        if (is_array($customTopicIds) && $customTopicIds !== []) {
            $post->customTopics()->sync($customTopicIds);
            $post->update(['custom_topic_id' => $customTopicIds[0]]);
        }

        if (is_array($slots)) {
            foreach ($slots as $slot) {
                $post->availabilities()->create(array_merge($slot, [
                    'mentor_profile_id' => $profile->id,
                    'is_default' => false,
                    'day_of_week' => null,
                ]));
            }
        }

        return $post->refresh();
    }

    private function mentorWithProfile(
        array $userAttributes = [],
        bool $profileActive = true,
        array $profileAttrs = [],
        bool $academic = false,
        ?string $avatarUrl = null
    ): array {
        $user = $this->user($userAttributes);

        $studentProfile = $user->studentProfile()->create([
            'student_number' => 'STU-'.str_pad(
                (string) User::query()->count(),
                6,
                '0',
                STR_PAD_LEFT
            ).'-'.uniqid(),
            'bio' => 'Student bio',
        ]);

        if ($avatarUrl !== null) {
            $studentProfile->avatar_url = $avatarUrl;
            $studentProfile->save();
        }

        if ($academic) {
            DB::table('student_academic_enrollments')->insert([
                'user_id' => $user->id,
                'academic_year_id' => $this->academicYearId,
                'year_level_id' => $this->yearLevelId,
                'major_id' => $this->majorId,
                'semester_id' => $this->semesterId,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $profile = MentorProfile::query()->create(array_merge([
            'user_id' => $user->id,
            'introduction' => 'Mentor introduction',
            'experience' => 'Mentor experience',
            'is_active' => $profileActive,
        ], $profileAttrs));

        return [$user->refresh(), $profile];
    }

    private function user(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'student',
            'status' => 'active',
        ], $attributes));
    }

    private function customTopic(User $owner, string $title): int
    {
        return DB::table('custom_topics')->insertGetId([
            'user_id' => $owner->id,
            'title' => $title,
            'subtitle' => 'Subtopic',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function campusLocation(): int
    {
        return DB::table('campus_locations')->insertGetId([
            'name' => 'Main Library',
            'building' => 'Block A',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function slot(int $startDays = 10): array
    {
        return [
            'start_date' => now('Asia/Yangon')->addDays($startDays)->toDateString(),
            'end_date' => now('Asia/Yangon')->addDays($startDays + 1)->toDateString(),
            'start_time' => '15:00',
            'end_time' => '16:00',
        ];
    }

    private function createAcademicContext(): void
    {
        $this->academicYearId = DB::table('academic_years')->insertGetId([
            'name' => '2026-2027',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->yearLevelId = DB::table('year_levels')->insertGetId([
            'name' => 'Year 2',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->majorId = DB::table('majors')->insertGetId([
            'name' => 'Computer Science',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->semesterId = DB::table('semesters')->insertGetId([
            'name' => 'First Semester',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->subjectId = DB::table('subjects')->insertGetId([
            'subject_name' => 'Mathematics',
            'subject_code' => 'MATH-101',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->subjectOfferingId = DB::table('subject_offerings')->insertGetId([
            'academic_year_id' => $this->academicYearId,
            'year_level_id' => $this->yearLevelId,
            'major_id' => $this->majorId,
            'semester_id' => $this->semesterId,
            'subject_id' => $this->subjectId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assertPrivateKeysAbsent(array $payload): void
    {
        $forbidden = [
            'meeting_url',
            'email',
            'student_number',
            'password',
            'remember_token',
            'avatar_cloudinary_public_id',
            'avatar_cloudinary_asset_id',
        ];

        foreach ($payload as $key => $value) {
            if (is_string($key)) {
                $this->assertNotContains($key, $forbidden);
            }

            if (is_array($value)) {
                $this->assertPrivateKeysAbsent($value);
            }
        }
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

        Schema::create('student_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('student_number')->unique();
            $table->string('avatar_url')->nullable();
            $table->string('avatar_cloudinary_public_id')->nullable();
            $table->string('avatar_cloudinary_asset_id')->nullable();
            $table->text('bio')->nullable();
            $table->timestamps();
        });

        Schema::create('academic_years', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('year_levels', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('majors', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('semesters', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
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
            $table->foreignId('academic_year_id')->constrained('academic_years');
            $table->foreignId('year_level_id')->constrained('year_levels');
            $table->foreignId('major_id')->constrained('majors');
            $table->foreignId('semester_id')->constrained('semesters');
            $table->foreignId('subject_id')->constrained('subjects');
            $table->timestamps();
        });

        Schema::create('student_academic_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('academic_year_id')->constrained('academic_years');
            $table->foreignId('year_level_id')->constrained('year_levels');
            $table->foreignId('major_id')->constrained('majors');
            $table->foreignId('semester_id')->constrained('semesters');
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('campus_locations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('building')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('mentor_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->text('introduction')->nullable();
            $table->text('experience')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('custom_topics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('availability', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mentor_profile_id')
                ->constrained('mentor_profiles')
                ->cascadeOnDelete();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->boolean('is_default')->default(false);
            $table->string('day_of_week')->nullable();
            $table->timestamps();
        });

        $createMentorPosts = require database_path(
            'migrations/2026_11_17_000001_create_mentor_posts_table.php'
        );
        $createMentorPosts->up();
        $addMentorPostReference = require database_path(
            'migrations/2026_11_17_000002_add_mentor_post_id_to_availability_table.php'
        );
        $addMentorPostReference->up();
        $addMaxParticipants = require database_path(
            'migrations/2026_11_18_000001_add_max_participants_to_mentor_posts_table.php'
        );
        $addArrangementVersion = require database_path('migrations/2026_12_01_000001_add_arrangement_version_to_mentor_posts_table.php');
        $addArrangementVersion->up();
        $addMaxParticipants->up();

        $createMentorPostTopics = require database_path(
            'migrations/2026_11_18_000002_create_mentor_post_topics_table.php'
        );
        $createMentorPostTopics->up();

        // The public post payload reports remaining capacity, so the fixture
        // must model the peer learning tables it aggregates over.
        Schema::create('peer_learning_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('learner_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('subject_offering_id')->nullable();
            $table->unsignedBigInteger('custom_topic_id')->nullable();
            $table->string('title', 180);
            $table->string('status')->default('open');
            $table->string('source')->default('feed');
            $table->unsignedBigInteger('availability_id')->nullable();
            $table->timestamps();
        });

        Schema::create('peer_learning_matches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('peer_learning_request_id')
                ->constrained('peer_learning_requests')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('mentor_profile_id');
            $table->unsignedBigInteger('mentor_post_id')->nullable();
            $table->text('message')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });
    }
}
