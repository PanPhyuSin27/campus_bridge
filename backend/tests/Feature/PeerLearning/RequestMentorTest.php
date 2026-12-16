<?php

namespace Tests\Feature\PeerLearning;

use App\Models\Availability;
use App\Models\MentoringBooking;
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

class RequestMentorTest extends TestCase
{
    private const REQUESTS_ENDPOINT = '/api/v1/peer-learning/requests';

    private const POSTS_ENDPOINT = '/api/v1/mentor/posts';

    private int $subjectOfferingId;

    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_creates_a_valid_pending_mentor_match(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $request = $this->learningRequest($learner);

        $response = $this->sendRequest($learner, $request, $post, [
            'message' => 'I would like help with calculus.',
        ]);

        $response->assertCreated()
            ->assertJsonPath('message', 'Mentor request sent successfully!')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.mentor_profile_id', $profile->id)
            ->assertJsonPath('data.mentor_post_id', $post->id)
            ->assertJsonPath('data.message', 'I would like help with calculus.')
            ->assertJsonPath('data.mentor_post.id', $post->id);

        $this->assertDatabaseHas('peer_learning_matches', [
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $profile->id,
            'mentor_post_id' => $post->id,
            'status' => 'pending',
        ]);

        $this->actingAs($mentor, 'sanctum')
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.data.event', 'peer_learning.mentor_request_received')
            ->assertJsonPath('data.0.data.action_url', '/peer-learning/mentor?section=incoming&request='.$response->json('data.id'));
    }

    public function test_rejects_a_learning_request_owned_by_another_learner(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $owner = $this->student();
        $intruder = $this->student();
        $request = $this->learningRequest($owner);

        $this->sendRequest($intruder, $request, $post)
            ->assertForbidden();

        $this->assertDatabaseCount('peer_learning_matches', 0);
    }

    public function test_rejects_a_self_request(): void
    {
        $learner = $this->student();
        $this->profileFor($this->student());
        $profile = $this->profileFor($learner);
        $this->assertNotSame((int) $learner->id, (int) $profile->id);
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $request = $this->learningRequest($learner);

        $this->sendRequest($learner, $request, $post)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'You cannot request mentoring from yourself.')
            ->assertJsonPath('code', 'self_request')
            ->assertJsonValidationErrors(['mentor_post_id']);

        $this->assertDatabaseCount('peer_learning_matches', 0);
    }

    public function test_a_mentor_can_request_another_mentors_post(): void
    {
        $learner = $this->student();
        $learnerProfile = $this->profileFor($learner);
        $this->publishedPost($learnerProfile);
        [, $otherMentorProfile] = $this->mentor();
        $otherPost = $this->publishedPost($otherMentorProfile);
        $this->addSlot($otherPost, $this->date(10), $this->date(20));
        $request = $this->learningRequest($learner);

        $this->sendRequest($learner, $request, $otherPost)
            ->assertCreated()
            ->assertJsonPath('data.mentor_post_id', $otherPost->id);

        $this->assertDatabaseHas('peer_learning_matches', [
            'peer_learning_request_id' => $request->id,
            'mentor_post_id' => $otherPost->id,
            'status' => 'pending',
        ]);
    }

    public function test_rejects_unpublished_mentor_posts(): void
    {
        [, $profile] = $this->mentor();
        $learner = $this->student();
        $request = $this->learningRequest($learner);

        foreach (['draft', 'paused', 'archived'] as $status) {
            $post = $this->publishedPost($profile, ['status' => $status]);
            $this->addSlot($post, $this->date(10), $this->date(20));

            $this->sendRequest($learner, $request, $post)
                ->assertStatus(409)
                ->assertJsonPath('code', 'mentor_post_unavailable');
        }

        $this->assertDatabaseCount('peer_learning_matches', 0);
    }

    public function test_rejects_a_learning_request_that_is_not_open(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();

        foreach (['matched', 'closed', 'cancelled'] as $status) {
            $request = $this->learningRequest($learner, ['status' => $status]);

            $this->sendRequest($learner, $request, $post)
                ->assertStatus(409)
                ->assertJsonPath('code', 'request_not_open');
        }

        $this->assertDatabaseCount('peer_learning_matches', 0);
    }

    public function test_rejects_an_inactive_mentor_profile(): void
    {
        $mentor = $this->student();
        $profile = $this->profileFor($mentor, false);
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $request = $this->learningRequest($learner);

        $this->sendRequest($learner, $request, $post)
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_unavailable');
    }

    public function test_rejects_client_supplied_session_fields_and_server_owned_ids(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $request = $this->learningRequest($learner);

        foreach ([
            'requested_session_date' => $this->date(10),
            'requested_start_time' => '10:00',
            'requested_end_time' => '11:00',
            'preferred_start_date' => $this->date(10),
            'preferred_end_date' => $this->date(20),
            'preferred_start_time' => '10:00',
            'preferred_end_time' => '11:00',
            'learner_id' => $learner->id,
            'mentor_profile_id' => $profile->id,
            'peer_learning_request_id' => $request->id,
            'status' => 'accepted',
        ] as $field => $value) {
            $this->sendRequest($learner, $request, $post, [$field => $value])
                ->assertUnprocessable()
                ->assertJsonValidationErrors([$field]);
        }

        $this->assertDatabaseCount('peer_learning_matches', 0);
    }

    public function test_rejects_a_post_without_a_usable_future_slot(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(-20), $this->date(-10));
        $learner = $this->student();
        $request = $this->learningRequest($learner);

        $this->sendRequest($learner, $request, $post)
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_unavailable');

        $this->assertDatabaseCount('peer_learning_matches', 0);
    }

    public function test_rejects_incompatible_official_and_custom_topics(): void
    {
        [, $profile] = $this->mentor();
        $learner = $this->student();
        $otherOfferingId = $this->createSubjectOffering('Physics');
        $post = $this->publishedPost($profile, [
            'subject_offering_id' => $otherOfferingId,
        ]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $request = $this->learningRequest($learner);

        $this->sendRequest($learner, $request, $post)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'topic_mismatch')
            ->assertJsonValidationErrors(['mentor_post_id']);

        $topicOne = $this->createCustomTopic($learner, 'Calculus');
        $topicTwo = $this->createCustomTopic($learner, 'Algebra');
        $customPost = $this->publishedPost($profile, [
            'subject_offering_id' => null,
            'custom_topic_id' => $topicTwo,
        ]);
        $this->addSlot($customPost, $this->date(10), $this->date(20));
        $customRequest = $this->learningRequest($learner, [
            'subject_offering_id' => null,
            'custom_topic_id' => $topicOne,
        ]);

        $this->sendRequest($learner, $customRequest, $customPost)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'topic_mismatch');

        $this->assertDatabaseCount('peer_learning_matches', 0);
    }

    public function test_accepts_a_custom_topic_covered_by_the_post_topic_set(): void
    {
        [, $profile] = $this->mentor();
        $learner = $this->student();
        $topic = $this->createCustomTopic($learner, 'Calculus');
        $post = $this->publishedPost($profile, [
            'subject_offering_id' => null,
            'custom_topic_id' => null,
        ]);
        DB::table('mentor_post_topics')->insert([
            'mentor_post_id' => $post->id,
            'custom_topic_id' => $topic,
        ]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $request = $this->learningRequest($learner, [
            'subject_offering_id' => null,
            'custom_topic_id' => $topic,
        ]);

        $this->sendRequest($learner, $request, $post)->assertCreated();
    }

    public function test_rejects_incompatible_learning_modes(): void
    {
        [, $profile] = $this->mentor();
        $learner = $this->student();
        $post = $this->publishedPost($profile, ['teaching_mode' => 'online']);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $request = $this->learningRequest($learner, [
            'preferred_mode' => 'in_person',
        ]);

        $this->sendRequest($learner, $request, $post)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'mode_mismatch')
            ->assertJsonValidationErrors(['mentor_post_id']);

        $inPersonPost = $this->publishedPost($profile, [
            'teaching_mode' => 'in_person',
        ]);
        $this->addSlot($inPersonPost, $this->date(30), $this->date(40));
        $onlineRequest = $this->learningRequest($learner, [
            'preferred_mode' => 'online',
        ]);

        $this->sendRequest($learner, $onlineRequest, $inPersonPost)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'mode_mismatch');

        $this->assertDatabaseCount('peer_learning_matches', 0);
    }

    public function test_allows_different_posts_from_the_same_mentor_when_dates_do_not_overlap(): void
    {
        [, $profile] = $this->mentor();
        $learner = $this->student();
        $firstPost = $this->publishedPost($profile);
        $this->addSlot($firstPost, $this->date(10), $this->date(20));
        $secondPost = $this->publishedPost($profile);
        $this->addSlot($secondPost, $this->date(30), $this->date(40));
        $request = $this->learningRequest($learner);

        $this->sendRequest($learner, $request, $firstPost)->assertCreated();
        $this->sendRequest($learner, $request, $secondPost)->assertCreated();

        $this->assertDatabaseCount('peer_learning_matches', 2);
    }

    public function test_rejects_a_duplicate_request_to_the_same_post(): void
    {
        [, $profile] = $this->mentor();
        $learner = $this->student();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $request = $this->learningRequest($learner);

        $this->sendRequest($learner, $request, $post)->assertCreated();

        $this->sendRequest($learner, $request, $post)
            ->assertStatus(409)
            ->assertJsonPath('code', 'duplicate_request');

        $this->assertDatabaseCount('peer_learning_matches', 1);
    }

    public function test_rejects_identical_overlapping_availability(): void
    {
        [, $firstProfile] = $this->mentor();
        [, $secondProfile] = $this->mentor();
        $learner = $this->student();
        $firstPost = $this->publishedPost($firstProfile);
        $this->addSlot($firstPost, $this->date(10), $this->date(20));
        $secondPost = $this->publishedPost($secondProfile);
        $this->addSlot($secondPost, $this->date(10), $this->date(20));
        $firstRequest = $this->learningRequest($learner);
        $secondRequest = $this->learningRequest($learner);

        $this->sendRequest($learner, $firstRequest, $firstPost)->assertCreated();

        $this->sendRequest($learner, $secondRequest, $secondPost)
            ->assertStatus(409)
            ->assertJsonPath('code', 'pending_request_conflict');

        $this->assertDatabaseCount('peer_learning_matches', 1);
    }

    public function test_rejects_partial_date_and_time_overlap(): void
    {
        [, $firstProfile] = $this->mentor();
        [, $secondProfile] = $this->mentor();
        $learner = $this->student();
        $firstPost = $this->publishedPost($firstProfile);
        $this->addSlot($firstPost, $this->date(10), $this->date(20), '10:00:00', '12:00:00');
        $secondPost = $this->publishedPost($secondProfile);
        $this->addSlot($secondPost, $this->date(15), $this->date(25), '11:00:00', '13:00:00');
        $firstRequest = $this->learningRequest($learner);
        $secondRequest = $this->learningRequest($learner);

        $this->sendRequest($learner, $firstRequest, $firstPost)->assertCreated();

        $this->sendRequest($learner, $secondRequest, $secondPost)
            ->assertStatus(409)
            ->assertJsonPath('code', 'pending_request_conflict');

        $this->assertDatabaseCount('peer_learning_matches', 1);
    }

    public function test_allows_adjacent_time_ranges_and_adjacent_dates(): void
    {
        [, $firstProfile] = $this->mentor();
        [, $secondProfile] = $this->mentor();
        [, $thirdProfile] = $this->mentor();
        $learner = $this->student();
        $firstPost = $this->publishedPost($firstProfile);
        $this->addSlot($firstPost, $this->date(10), $this->date(20), '10:00:00', '11:00:00');
        $adjacentTimePost = $this->publishedPost($secondProfile);
        $this->addSlot($adjacentTimePost, $this->date(10), $this->date(20), '11:00:00', '12:00:00');
        $adjacentDatePost = $this->publishedPost($thirdProfile);
        $this->addSlot($adjacentDatePost, $this->date(21), $this->date(30), '10:00:00', '11:00:00');
        $request = $this->learningRequest($learner);

        $this->sendRequest($learner, $request, $firstPost)->assertCreated();
        $this->sendRequest($learner, $request, $adjacentTimePost)->assertCreated();
        $this->sendRequest($learner, $request, $adjacentDatePost)->assertCreated();

        $this->assertDatabaseCount('peer_learning_matches', 3);
    }

    public function test_detects_conflicts_across_different_learning_requests(): void
    {
        [, $firstProfile] = $this->mentor();
        [, $secondProfile] = $this->mentor();
        $learner = $this->student();
        $firstPost = $this->publishedPost($firstProfile);
        $this->addSlot($firstPost, $this->date(10), $this->date(20));
        $secondPost = $this->publishedPost($secondProfile);
        $this->addSlot($secondPost, $this->date(12), $this->date(18));
        $firstRequest = $this->learningRequest($learner);
        $secondRequest = $this->learningRequest($learner);

        $this->sendRequest($learner, $firstRequest, $firstPost)->assertCreated();

        $this->sendRequest($learner, $secondRequest, $secondPost)
            ->assertStatus(409)
            ->assertJsonPath('code', 'pending_request_conflict');
    }

    public function test_checks_every_slot_on_the_candidate_post(): void
    {
        [, $firstProfile] = $this->mentor();
        [, $secondProfile] = $this->mentor();
        $learner = $this->student();
        $firstPost = $this->publishedPost($firstProfile);
        $this->addSlot($firstPost, $this->date(10), $this->date(20), '10:00:00', '11:00:00');
        $secondPost = $this->publishedPost($secondProfile);
        $this->addSlot($secondPost, $this->date(10), $this->date(20), '14:00:00', '15:00:00');
        $this->addSlot($secondPost, $this->date(10), $this->date(20), '10:30:00', '11:30:00');
        $firstRequest = $this->learningRequest($learner);
        $secondRequest = $this->learningRequest($learner);

        $this->sendRequest($learner, $firstRequest, $firstPost)->assertCreated();

        $this->sendRequest($learner, $secondRequest, $secondPost)
            ->assertStatus(409)
            ->assertJsonPath('code', 'pending_request_conflict');
    }

    public function test_ignores_cancelled_and_rejected_matches(): void
    {
        [, $profile] = $this->mentor();
        $learner = $this->student();
        $cancelledPost = $this->publishedPost($profile);
        $this->addSlot($cancelledPost, $this->date(10), $this->date(20));
        $rejectedPost = $this->publishedPost($profile);
        $this->addSlot($rejectedPost, $this->date(10), $this->date(20));
        $request = $this->learningRequest($learner);
        $this->createMatch($request, $cancelledPost, 'cancelled');
        $this->createMatch($request, $rejectedPost, 'rejected');

        $secondPost = $this->publishedPost($profile);
        $this->addSlot($secondPost, $this->date(10), $this->date(20));
        $secondRequest = $this->learningRequest($learner);

        $this->sendRequest($learner, $secondRequest, $secondPost)->assertCreated();
    }

    public function test_reports_an_accepted_request_conflict_with_its_own_code(): void
    {
        [, $firstProfile] = $this->mentor();
        [, $secondProfile] = $this->mentor();
        $learner = $this->student();
        $firstPost = $this->publishedPost($firstProfile);
        $this->addSlot($firstPost, $this->date(10), $this->date(20));
        $secondPost = $this->publishedPost($secondProfile);
        $this->addSlot($secondPost, $this->date(10), $this->date(20));
        $firstRequest = $this->learningRequest($learner);
        $secondRequest = $this->learningRequest($learner);
        $this->createMatch($firstRequest, $firstPost, 'accepted');

        $this->sendRequest($learner, $secondRequest, $secondPost)
            ->assertStatus(409)
            ->assertJsonPath('code', 'accepted_request_conflict');
    }

    public function test_rejects_a_confirmed_booking_that_overlaps_the_candidate_window(): void
    {
        [, $profile] = $this->mentor();
        $learner = $this->student();
        $existingPost = $this->publishedPost($profile);
        $this->addSlot($existingPost, $this->date(30), $this->date(40));
        $existingRequest = $this->learningRequest($learner);
        $existingMatch = $this->createMatch($existingRequest, $existingPost, 'accepted');
        $this->createBooking($existingMatch, $this->date(10).' 10:30:00');

        $candidatePost = $this->publishedPost($profile);
        $this->addSlot($candidatePost, $this->date(10), $this->date(20), '10:00:00', '11:00:00');
        $candidateRequest = $this->learningRequest($learner);

        $this->sendRequest($learner, $candidateRequest, $candidatePost)
            ->assertStatus(409)
            ->assertJsonPath('code', 'booking_conflict');
    }

    public function test_ignores_cancelled_bookings_and_bookings_outside_the_window(): void
    {
        [, $profile] = $this->mentor();
        $learner = $this->student();
        $existingPost = $this->publishedPost($profile);
        $this->addSlot($existingPost, $this->date(30), $this->date(40));
        $existingRequest = $this->learningRequest($learner);
        $existingMatch = $this->createMatch($existingRequest, $existingPost, 'accepted');
        $this->createBooking($existingMatch, $this->date(10).' 10:30:00', 60, 'cancelled');
        $this->createBooking($existingMatch, $this->date(10).' 18:00:00', 60, 'confirmed');

        $candidatePost = $this->publishedPost($profile);
        $this->addSlot($candidatePost, $this->date(10), $this->date(20), '10:00:00', '11:00:00');
        $candidateRequest = $this->learningRequest($learner);

        $this->sendRequest($learner, $candidateRequest, $candidatePost)->assertCreated();
    }

    public function test_detects_a_booking_that_crosses_the_utc_to_yangon_date_boundary(): void
    {
        [, $profile] = $this->mentor();
        $learner = $this->student();
        $existingPost = $this->publishedPost($profile);
        $this->addSlot($existingPost, $this->date(30), $this->date(40));
        $existingRequest = $this->learningRequest($learner);
        $existingMatch = $this->createMatch($existingRequest, $existingPost, 'accepted');

        $candidateDate = $this->date(10);
        $bookingUtc = CarbonImmutable::parse(
            $candidateDate.' 06:00:00',
            'Asia/Yangon'
        )->utc();

        // The UTC date is the day before the Yangon date of the slot.
        $this->assertSame(
            CarbonImmutable::parse($candidateDate, 'Asia/Yangon')
                ->subDay()
                ->toDateString(),
            $bookingUtc->toDateString()
        );

        $booking = $this->createBookingAtUtc(
            $existingMatch,
            $bookingUtc->format('Y-m-d H:i:s')
        );
        $this->assertSame(
            $bookingUtc->format('Y-m-d H:i:s'),
            $booking->getRawOriginal('scheduled_at')
        );

        $candidatePost = $this->publishedPost($profile);
        $this->addSlot($candidatePost, $candidateDate, $candidateDate, '05:00:00', '07:00:00');
        $candidateRequest = $this->learningRequest($learner);

        $this->sendRequest($learner, $candidateRequest, $candidatePost)
            ->assertStatus(409)
            ->assertJsonPath('code', 'booking_conflict');
    }

    public function test_ignores_a_booking_that_ends_before_the_yangon_morning_slot(): void
    {
        [, $profile] = $this->mentor();
        $learner = $this->student();
        $existingPost = $this->publishedPost($profile);
        $this->addSlot($existingPost, $this->date(30), $this->date(40));
        $existingRequest = $this->learningRequest($learner);
        $existingMatch = $this->createMatch($existingRequest, $existingPost, 'accepted');

        $candidateDate = $this->date(10);
        $bookingUtc = CarbonImmutable::parse(
            $candidateDate.' 01:00:00',
            'Asia/Yangon'
        )->utc();

        $this->createBookingAtUtc(
            $existingMatch,
            $bookingUtc->format('Y-m-d H:i:s'),
            60
        );

        $candidatePost = $this->publishedPost($profile);
        $this->addSlot($candidatePost, $candidateDate, $candidateDate, '05:00:00', '07:00:00');
        $candidateRequest = $this->learningRequest($learner);

        $this->sendRequest($learner, $candidateRequest, $candidatePost)->assertCreated();
    }

    public function test_availability_changes_are_allowed_with_active_matches_and_bump_the_version(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $slot = $this->addSlot($post, $this->date(10), $this->date(20), '10:00:00', '11:00:00');
        $learner = $this->student();
        $request = $this->learningRequest($learner);
        $this->sendRequest($learner, $request, $post)->assertCreated();

        // Checkpoint C: with a live pending match the mentor may still change the
        // window; the learner is asked to reconfirm instead of being locked out.
        $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::POSTS_ENDPOINT.'/'.$post->id, [
                'availability_slots' => [[
                    'id' => $slot->id,
                    'start_date' => $this->date(10),
                    'end_date' => $this->date(20),
                    'start_time' => '12:00',
                    'end_time' => '13:00',
                ]],
            ])
            ->assertOk();

        // A cosmetic edit never bumps the version.
        $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::POSTS_ENDPOINT.'/'.$post->id, [
                'title' => 'Updated title',
            ])
            ->assertOk();

        // Re-sending the same window is not a change either.
        $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::POSTS_ENDPOINT.'/'.$post->id, [
                'availability_slots' => [[
                    'id' => $slot->id,
                    'start_date' => $this->date(10),
                    'end_date' => $this->date(20),
                    'start_time' => '12:00',
                    'end_time' => '13:00',
                ]],
            ])
            ->assertOk();

        $this->assertSame(
            2,
            (int) DB::table('mentor_posts')
                ->where('id', $post->id)
                ->value('arrangement_version')
        );

        PeerLearningMatch::query()->update(['status' => 'cancelled']);

        $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::POSTS_ENDPOINT.'/'.$post->id, [
                'availability_slots' => [[
                    'id' => $slot->id,
                    'start_date' => $this->date(10),
                    'end_date' => $this->date(20),
                    'start_time' => '14:00',
                    'end_time' => '15:00',
                ]],
            ])
            ->assertOk();
    }

    public function test_peer_learning_match_model_exposes_the_post_relationship(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $learner = $this->student();
        $request = $this->learningRequest($learner);

        $match = new PeerLearningMatch;
        $match->fill([
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $profile->id,
            'mentor_post_id' => $post->id,
            'status' => 'pending',
        ]);

        $this->assertSame($post->id, $match->mentor_post_id);
        $this->assertTrue(method_exists($match, 'mentorPost'));
    }

    public function test_accepting_one_match_cancels_only_other_pending_matches_for_its_request(): void
    {
        [$firstMentor, $firstProfile] = $this->mentor();
        [, $secondProfile] = $this->mentor();
        [, $thirdProfile] = $this->mentor();
        $learner = $this->student();
        $request = $this->learningRequest($learner);
        $otherRequest = $this->learningRequest($learner);
        $firstPost = $this->publishedPost($firstProfile);
        $this->addSlot($firstPost, $this->date(10), $this->date(20));
        $accepted = $this->createMatch($request, $firstPost, 'pending');
        $cancelled = $this->createMatch($request, $this->publishedPost($secondProfile), 'pending');
        $unrelated = $this->createMatch($otherRequest, $this->publishedPost($thirdProfile), 'pending');

        $this->actingAs($firstMentor, 'sanctum')
            ->postJson('/api/v1/peer-learning/matches/'.$accepted->id.'/accept')
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $accepted->id,
            'status' => 'accepted',
        ]);
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $cancelled->id,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $unrelated->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('peer_learning_requests', [
            'id' => $request->id,
            'status' => 'matched',
        ]);
        $this->assertDatabaseCount('mentoring_bookings', 0);
    }

    public function test_rejecting_a_match_changes_only_the_selected_pending_match(): void
    {
        [$firstMentor, $firstProfile] = $this->mentor();
        [, $secondProfile] = $this->mentor();
        $request = $this->learningRequest($this->student());
        $rejected = $this->createMatch($request, $this->publishedPost($firstProfile), 'pending');
        $remaining = $this->createMatch($request, $this->publishedPost($secondProfile), 'pending');

        $this->actingAs($firstMentor, 'sanctum')
            ->postJson('/api/v1/peer-learning/matches/'.$rejected->id.'/reject')
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $rejected->id, 'status' => 'rejected']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $remaining->id, 'status' => 'pending']);
        $this->assertDatabaseHas('peer_learning_requests', ['id' => $request->id, 'status' => 'open']);
    }

    public function test_mentor_cannot_accept_or_reject_another_mentors_match(): void
    {
        [$owner, $ownerProfile] = $this->mentor();
        [$intruder] = $this->mentor();
        $request = $this->learningRequest($this->student());
        $match = $this->createMatch($request, $this->publishedPost($ownerProfile), 'pending');

        $this->actingAs($intruder, 'sanctum')
            ->postJson('/api/v1/peer-learning/matches/'.$match->id.'/accept')
            ->assertForbidden();

        $this->actingAs($intruder, 'sanctum')
            ->postJson('/api/v1/peer-learning/matches/'.$match->id.'/reject')
            ->assertForbidden();

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'pending']);
    }

    public function test_incoming_requests_are_scoped_to_the_mentors_own_posts(): void
    {
        [$mentor, $profile] = $this->mentor();
        [, $otherProfile] = $this->mentor();
        $request = $this->learningRequest($this->student());
        $ownedMatch = $this->createMatch($request, $this->publishedPost($profile), 'pending');
        $this->createMatch($request, $this->publishedPost($otherProfile), 'pending');

        $this->actingAs($mentor, 'sanctum')
            ->getJson('/api/v1/peer-learning/incoming-requests')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownedMatch->id)
            ->assertJsonPath('data.0.peer_learning_request.learner.id', $request->learner_id);
    }

    public function test_learner_facing_status_is_pending_until_a_mentor_accepts(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $request = $this->learningRequest($learner);

        $this->sendRequest($learner, $request, $post)->assertCreated();

        // My Learning Requests: the parent request is still open.
        $this->actingAs($learner, 'sanctum')
            ->getJson(self::REQUESTS_ENDPOINT.'/'.$request->id)
            ->assertOk()
            ->assertJsonPath('data.status', 'open');

        // My Matches shows the request while it waits for the mentor.
        $this->actingAs($learner, 'sanctum')
            ->getJson('/api/v1/peer-learning/my-matches')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'pending');

        // Mentor's own inbox reports the match as pending, not accepted.
        $this->actingAs($mentor, 'sanctum')
            ->getJson('/api/v1/peer-learning/incoming-requests')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'pending');
    }

    public function test_direct_request_also_starts_pending_and_is_listed_as_pending(): void
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();

        $response = $this->actingAs($learner, 'sanctum')
            ->postJson('/api/v1/mentors/posts/'.$post->id.'/requests', [
                'message' => 'Can you mentor me?',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.mentor_post_id', $post->id);

        $this->assertDatabaseHas('peer_learning_requests', [
            'learner_id' => $learner->id,
            'source' => 'direct',
            'status' => 'open',
        ]);

        // The direct request's internal anchor is surfaced with its real
        // pending status, not as an accepted match.
        $this->actingAs($learner, 'sanctum')
            ->getJson('/api/v1/peer-learning/my-matches')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'pending');
    }

    public function test_learner_status_becomes_accepted_only_after_the_mentor_accepts(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $request = $this->learningRequest($learner);

        $this->sendRequest($learner, $request, $post)->assertCreated();
        $match = PeerLearningMatch::query()->firstOrFail();

        $this->actingAs($mentor, 'sanctum')
            ->postJson('/api/v1/peer-learning/matches/'.$match->id.'/accept')
            ->assertOk();

        $this->actingAs($learner, 'sanctum')
            ->getJson('/api/v1/peer-learning/my-matches')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'accepted')
            ->assertJsonPath('data.0.awaiting_scheduling', true)
            ->assertJsonPath('data.0.booking', null);

        // Accepting a match is not the same as confirming a booking.
        $this->assertDatabaseCount('mentoring_bookings', 0);
    }

    private function sendRequest(
        User $learner,
        PeerLearningRequest $request,
        MentorPost $post,
        array $overrides = []
    ) {
        return $this->actingAs($learner, 'sanctum')->postJson(
            self::REQUESTS_ENDPOINT.'/'.$request->id.'/matches',
            array_merge(['mentor_post_id' => $post->id], $overrides)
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
    private function mentor(): array
    {
        $user = $this->student();
        $profile = $this->profileFor($user);

        return [$user, $profile];
    }

    private function profileFor(User $user, bool $isActive = true): MentorProfile
    {
        return MentorProfile::query()->create([
            'user_id' => $user->id,
            'is_active' => $isActive,
        ]);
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
            'title' => 'Help with calculus',
            'description' => 'I need help preparing for an exam.',
            'learning_goal' => 'Understand derivatives.',
            'preferred_mode' => 'either',
            'status' => 'open',
            // These fixtures model ordinary public learning requests.
            'source' => 'feed',
        ], $overrides));
    }

    private function createMatch(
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

    private function createBooking(
        PeerLearningMatch $match,
        string $scheduledAt,
        int $durationMinutes = 60,
        string $status = 'confirmed'
    ): MentoringBooking {
        // Booking instants are persisted in UTC; the fixture takes a Yangon
        // wall-clock time so tests read like the availability windows.
        $scheduledAtUtc = CarbonImmutable::parse(
            $scheduledAt,
            'Asia/Yangon'
        )->utc()->format('Y-m-d H:i:s');

        $id = DB::table('mentoring_bookings')->insertGetId([
            'peer_learning_match_id' => $match->id,
            'scheduled_at' => $scheduledAtUtc,
            'duration_minutes' => $durationMinutes,
            'mode' => 'online',
            'location_or_link' => 'https://meet.google.com/example',
            'notes' => null,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return MentoringBooking::query()->findOrFail($id);
    }

    private function createBookingAtUtc(
        PeerLearningMatch $match,
        string $scheduledAtUtc,
        int $durationMinutes = 60,
        string $status = 'confirmed'
    ): MentoringBooking {
        $id = DB::table('mentoring_bookings')->insertGetId([
            'peer_learning_match_id' => $match->id,
            'scheduled_at' => $scheduledAtUtc,
            'duration_minutes' => $durationMinutes,
            'mode' => 'online',
            'location_or_link' => 'https://meet.google.com/example',
            'notes' => null,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return MentoringBooking::query()->findOrFail($id);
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

    private function createCustomTopic(User $user, string $title): int
    {
        return DB::table('custom_topics')->insertGetId([
            'user_id' => $user->id,
            'title' => $title,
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

        Schema::create('student_profiles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('avatar_url')->nullable();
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

        Schema::create('mentor_post_topics', function (Blueprint $table): void {
            $table->unsignedBigInteger('mentor_post_id');
            $table->unsignedBigInteger('custom_topic_id');
            $table->primary(['mentor_post_id', 'custom_topic_id']);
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
            $table->unsignedBigInteger('campus_location_id')->nullable();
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
