<?php

namespace Tests\Feature\PeerLearning;

use App\Models\Availability;
use App\Models\CampusLocation;
use App\Models\CustomTopic;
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

class MentoringBookingTest extends TestCase
{
    private int $subjectOfferingId;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-27 09:00:00', 'Asia/Yangon'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-27 09:00:00', 'Asia/Yangon'));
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

    public function test_mentor_can_propose_individual_session(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $match = $this->acceptedMatch($post, $this->student());

        $response = $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('mentoring_bookings', ['peer_learning_match_id' => $match->id, 'status' => 'pending']);
    }

    public function test_mentor_can_propose_group_session(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $m1 = $this->acceptedMatch($post, $this->student());
        $m2 = $this->acceptedMatch($post, $this->student());

        $response = $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m1->id}/bookings/propose", [
            'match_ids' => [$m1->id, $m2->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseCount('mentoring_bookings', 2);
    }

    public function test_other_mentor_cannot_propose(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $match = $this->acceptedMatch($post, $this->student());

        $other = $this->student();
        $response = $this->actingAs($other)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ]);
        $response->assertStatus(403);
    }

    public function test_pending_match_cannot_receive_booking(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $match = $this->pendingMatch($post, $this->student());

        $response = $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ]);
        $response->assertStatus(409);
    }

    public function test_duplicate_active_booking_rejected(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $match = $this->acceptedMatch($post, $this->student());

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        $response = $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(11).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ]);
        $response->assertStatus(409);
    }

    public function test_learner_can_confirm_pending_booking(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
        $booking = MentoringBooking::first();
        $response = $this->actingAs($learner)->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm");
        $response->assertStatus(200);
        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'confirmed']);
    }

    public function test_learner_can_decline_pending_booking(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
        $booking = MentoringBooking::first();
        $response = $this->actingAs($learner)->postJson("/api/v1/peer-learning/bookings/{$booking->id}/reject");
        $response->assertStatus(200);
        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'rejected']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'accepted']);
    }

    public function test_unrelated_learner_cannot_access_booking(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
        $booking = MentoringBooking::first();
        $other = $this->student();
        $this->actingAs($other)->getJson("/api/v1/peer-learning/bookings/{$booking->id}")->assertStatus(403);
        $this->actingAs($other)->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")->assertStatus(403);
        $this->actingAs($other)->postJson("/api/v1/peer-learning/bookings/{$booking->id}/reject")->assertStatus(403);
        $this->actingAs($other)->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")->assertStatus(403);
        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'pending']);
    }

    public function test_meeting_link_privacy(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
        $booking = MentoringBooking::first();
        $pending = $this->actingAs($learner)->getJson("/api/v1/peer-learning/bookings/{$booking->id}");
        $pending->assertStatus(200);
        $pending->assertJsonMissing(['location_or_link' => 'https://meet.google.com/example']);
        $this->actingAs($learner)->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")->assertStatus(200);
        $confirmed = $this->actingAs($learner)->getJson("/api/v1/peer-learning/bookings/{$booking->id}");
        $confirmed->assertJson(['data' => ['location_or_link' => 'https://meet.google.com/example']]);
        $other = $this->student();
        $this->actingAs($other)->getJson("/api/v1/peer-learning/bookings/{$booking->id}")->assertStatus(403);
        $owner = $this->actingAs($mentor)->getJson("/api/v1/peer-learning/bookings/{$booking->id}");
        $owner->assertJson(['data' => ['location_or_link' => 'https://meet.google.com/example']]);
    }

    public function test_independent_group_confirmation(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $l1 = $this->student();
        $l2 = $this->student();
        $m1 = $this->acceptedMatch($post, $l1);
        $m2 = $this->acceptedMatch($post, $l2);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m1->id}/bookings/propose", [
            'match_ids' => [$m1->id, $m2->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
        $b1 = MentoringBooking::where('peer_learning_match_id', $m1->id)->first();
        $b2 = MentoringBooking::where('peer_learning_match_id', $m2->id)->first();
        $this->actingAs($l1)->postJson("/api/v1/peer-learning/bookings/{$b1->id}/confirm")->assertStatus(200);
        $this->assertDatabaseHas('mentoring_bookings', ['id' => $b2->id, 'status' => 'pending']);
        $this->actingAs($l2)->getJson("/api/v1/peer-learning/bookings/{$b2->id}")->assertJsonMissing(['location_or_link' => 'https://meet.google.com/example']);
    }

    public function test_session_outside_availability_rejected(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $match = $this->acceptedMatch($post, $this->student());
        $response = $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(30).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ]);
        $response->assertStatus(409);
        $this->assertDatabaseCount('mentoring_bookings', 0);
    }

    public function test_session_ending_after_availability_rejected(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $match = $this->acceptedMatch($post, $this->student());
        $response = $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(20).'T10:30:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ]);
        $response->assertStatus(409);
        $this->assertDatabaseCount('mentoring_bookings', 0);
    }

    public function test_learner_scheduling_conflict_rejected(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $m1 = $this->acceptedMatch($post, $learner);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m1->id}/bookings/propose", [
            'match_ids' => [$m1->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
        [$mentor2, $profile2] = $this->mentor();
        $post2 = $this->publishedPost($profile2);
        $this->addSlot($post2, $this->date(10), $this->date(20));
        $m2 = $this->acceptedMatch($post2, $learner);
        $response = $this->actingAs($mentor2)->postJson("/api/v1/peer-learning/matches/{$m2->id}/bookings/propose", [
            'match_ids' => [$m2->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ]);
        $response->assertStatus(409)
            ->assertJsonPath('code', 'learner_booking_conflict')
            ->assertJsonPath('conflict_review.learners.0.learner_name', $learner->name)
            ->assertJsonPath('conflict_review.learners.0.bookings.0.title', $post->title);
        $this->assertDatabaseCount('mentoring_bookings', 1);
    }

    public function test_mentor_scheduling_conflict_rejected(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post1 = $this->publishedPost($profile);
        $this->addSlot($post1, $this->date(10), $this->date(20));
        $l1 = $this->student();
        $m1 = $this->acceptedMatch($post1, $l1);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m1->id}/bookings/propose", [
            'match_ids' => [$m1->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
        $post2 = $this->publishedPost($profile);
        $this->addSlot($post2, $this->date(10), $this->date(20));
        $l2 = $this->student();
        $m2 = $this->acceptedMatch($post2, $l2);
        $response = $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m2->id}/bookings/propose", [
            'match_ids' => [$m2->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ]);
        $response->assertStatus(409)
            ->assertJsonPath('code', 'mentor_booking_conflict')
            ->assertJsonPath('conflict_review.mentor_conflicts.0.title', $post1->title);
        $this->assertDatabaseCount('mentoring_bookings', 1);
    }

    public function test_group_conflict_review_allows_only_eligible_learners(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 3]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $conflictedLearner = $this->student();
        $eligibleLearner = $this->student();
        $first = $this->acceptedMatch($post, $conflictedLearner);
        $second = $this->acceptedMatch($post, $eligibleLearner);
        $this->addExistingLearnerBooking($conflictedLearner, 'pending', $this->date(10).' 03:30:00');

        $payload = [
            'match_ids' => [$first->id, $second->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ];
        $route = "/api/v1/peer-learning/matches/{$first->id}/bookings/review-conflicts";
        $review = $this->actingAs($mentor)->postJson($route, $payload)
            ->assertOk()
            ->assertJsonPath('data.total_learners', 2)
            ->assertJsonPath('data.eligible_learners', 1)
            ->assertJsonPath('data.conflicting_learners', 1)
            ->assertJsonPath('data.learners.0.learner_name', $conflictedLearner->name)
            ->assertJsonPath('data.learners.0.bookings.0.title', 'Existing learner booking');

        $response = $this->postJson("/api/v1/peer-learning/matches/{$first->id}/bookings/propose", [
            ...$payload,
            'conflict_review_token' => $review->json('data.review_token'),
        ])->assertCreated();

        $this->assertDatabaseHas('mentoring_bookings', [
            'peer_learning_match_id' => $first->id,
            'status' => 'rejected',
        ]);
        $this->assertDatabaseHas('mentoring_bookings', [
            'peer_learning_match_id' => $second->id,
            'status' => 'pending',
        ]);
        $this->assertSame(2, count($response->json('data')));
        $this->assertSame(1, $response->json('summary.scheduled_learners'));
        $this->assertSame(1, $response->json('summary.rejected_learners'));
    }

    public function test_group_where_all_learners_conflict_records_only_rejections(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $firstLearner = $this->student();
        $secondLearner = $this->student();
        $first = $this->acceptedMatch($post, $firstLearner);
        $second = $this->acceptedMatch($post, $secondLearner);
        $this->addExistingLearnerBooking($firstLearner, 'confirmed', $this->date(10).' 03:30:00');
        $this->addExistingLearnerBooking($secondLearner, 'pending', $this->date(10).' 03:45:00');

        $payload = [
            'match_ids' => [$first->id, $second->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ];
        $review = $this->actingAs($mentor)->postJson(
            "/api/v1/peer-learning/matches/{$first->id}/bookings/review-conflicts",
            $payload
        )->assertOk()->assertJsonPath('data.eligible_learners', 0);

        $this->postJson("/api/v1/peer-learning/matches/{$first->id}/bookings/propose", [
            ...$payload,
            'conflict_review_token' => $review->json('data.review_token'),
        ])->assertCreated()->assertJsonPath('summary.scheduled_learners', 0)
            ->assertJsonPath('summary.rejected_learners', 2);

        $this->assertSame(2, MentoringBooking::query()->where('status', 'rejected')->count());
        $this->assertSame(1, MentoringBooking::query()->where('status', 'pending')->count());
        $this->assertSame(1, MentoringBooking::query()->where('status', 'confirmed')->count());
    }

    public function test_mentor_conflict_blocks_the_entire_group_review_and_proposal(): void
    {
        [$mentor, $profile] = $this->mentor();
        $firstPost = $this->publishedPost($profile);
        $this->addSlot($firstPost, $this->date(10), $this->date(20));
        $existingMatch = $this->acceptedMatch($firstPost, $this->student());
        MentoringBooking::query()->create([
            'peer_learning_match_id' => $existingMatch->id,
            'scheduled_at' => $this->date(10).' 03:30:00',
            'duration_minutes' => 60,
            'mode' => 'online',
            'location_or_link' => 'https://meet.google.com/example',
            'status' => 'confirmed',
        ]);

        $secondPost = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($secondPost, $this->date(10), $this->date(20));
        $first = $this->acceptedMatch($secondPost, $this->student());
        $second = $this->acceptedMatch($secondPost, $this->student());
        $payload = [
            'match_ids' => [$first->id, $second->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ];

        $this->actingAs($mentor)->postJson(
            "/api/v1/peer-learning/matches/{$first->id}/bookings/review-conflicts",
            $payload
        )->assertOk()->assertJsonCount(1, 'data.mentor_conflicts');

        $this->postJson("/api/v1/peer-learning/matches/{$first->id}/bookings/propose", $payload)
            ->assertStatus(409)->assertJsonPath('code', 'mentor_booking_conflict');
        $this->assertSame(1, MentoringBooking::query()->count());
    }

    public function test_conflict_review_token_is_rechecked_when_confirming_group_schedule(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $conflictedLearner = $this->student();
        $eligibleLearner = $this->student();
        $first = $this->acceptedMatch($post, $conflictedLearner);
        $second = $this->acceptedMatch($post, $eligibleLearner);
        $payload = [
            'match_ids' => [$first->id, $second->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ];
        $review = $this->actingAs($mentor)->postJson(
            "/api/v1/peer-learning/matches/{$first->id}/bookings/review-conflicts",
            $payload
        )->assertOk();

        $this->addExistingLearnerBooking($conflictedLearner, 'pending', $this->date(10).' 03:30:00');

        $this->postJson("/api/v1/peer-learning/matches/{$first->id}/bookings/propose", [
            ...$payload,
            'conflict_review_token' => $review->json('data.review_token'),
        ])->assertStatus(409)->assertJsonPath('code', 'conflict_review_changed')
            ->assertJsonPath('conflict_review.conflicting_learners', 1);

        $this->assertSame(1, MentoringBooking::query()->count());
    }

    public function test_cancelled_and_completed_bookings_do_not_block_scheduling(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $this->addExistingLearnerBooking($learner, 'cancelled', $this->date(10).' 03:30:00');
        $this->addExistingLearnerBooking($learner, 'completed', $this->date(10).' 03:45:00');
        $match = $this->acceptedMatch($post, $learner);

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertCreated();

        $this->assertDatabaseHas('mentoring_bookings', [
            'peer_learning_match_id' => $match->id,
            'status' => 'pending',
        ]);
    }

    public function test_identical_group_session_overlap_allowed(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $l1 = $this->student();
        $l2 = $this->student();
        $m1 = $this->acceptedMatch($post, $l1);
        $m2 = $this->acceptedMatch($post, $l2);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m1->id}/bookings/propose", [
            'match_ids' => [$m1->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
        $response = $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m2->id}/bookings/propose", [
            'match_ids' => [$m2->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ]);
        $response->assertStatus(201);
        $this->assertDatabaseCount('mentoring_bookings', 2);
    }

    public function test_capacity_preserved_after_confirmation(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $l1 = $this->student();
        $l2 = $this->student();
        $m1 = $this->acceptedMatch($post, $l1);
        $m2 = $this->acceptedMatch($post, $l2);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m1->id}/bookings/propose", [
            'match_ids' => [$m1->id, $m2->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
        $b1 = MentoringBooking::where('peer_learning_match_id', $m1->id)->first();
        $b2 = MentoringBooking::where('peer_learning_match_id', $m2->id)->first();
        $this->actingAs($l1)->postJson("/api/v1/peer-learning/bookings/{$b1->id}/confirm")->assertStatus(200);
        $this->actingAs($l2)->postJson("/api/v1/peer-learning/bookings/{$b2->id}/confirm")->assertStatus(200);
        $this->assertDatabaseHas('mentoring_bookings', ['id' => $b1->id, 'status' => 'confirmed']);
        $this->assertDatabaseHas('mentoring_bookings', ['id' => $b2->id, 'status' => 'confirmed']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $m1->id, 'status' => 'accepted']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $m2->id, 'status' => 'accepted']);
    }

    public function test_same_mentor_different_posts_identical_time_rejected(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post1 = $this->publishedPost($profile);
        $this->addSlot($post1, $this->date(10), $this->date(20));
        $l1 = $this->student();
        $m1 = $this->acceptedMatch($post1, $l1);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m1->id}/bookings/propose", [
            'match_ids' => [$m1->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
        $post2 = $this->publishedPost($profile);
        $this->addSlot($post2, $this->date(10), $this->date(20));
        $l2 = $this->student();
        $m2 = $this->acceptedMatch($post2, $l2);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m2->id}/bookings/propose", [
            'match_ids' => [$m2->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(409)->assertJson(['code' => 'mentor_booking_conflict']);
    }

    public function test_same_learner_different_mentors_identical_time_rejected(): void
    {
        [$m1u, $p1] = $this->mentor();
        $post1 = $this->publishedPost($p1);
        $this->addSlot($post1, $this->date(10), $this->date(20));
        $learner = $this->student();
        $m1 = $this->acceptedMatch($post1, $learner);
        $this->actingAs($m1u)->postJson("/api/v1/peer-learning/matches/{$m1->id}/bookings/propose", [
            'match_ids' => [$m1->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
        [$m2u, $p2] = $this->mentor();
        $post2 = $this->publishedPost($p2);
        $this->addSlot($post2, $this->date(10), $this->date(20));
        $m2 = $this->acceptedMatch($post2, $learner);
        $this->actingAs($m2u)->postJson("/api/v1/peer-learning/matches/{$m2->id}/bookings/propose", [
            'match_ids' => [$m2->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(409)->assertJson(['code' => 'learner_booking_conflict']);
    }

    public function test_same_post_time_different_mode_rejected(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $l1 = $this->student();
        $m1 = $this->acceptedMatch($post, $l1);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m1->id}/bookings/propose", [
            'match_ids' => [$m1->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
        $l2 = $this->student();
        $m2 = $this->acceptedMatch($post, $l2);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m2->id}/bookings/propose", [
            'match_ids' => [$m2->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'in_person',
        ])->assertStatus(409);
    }

    public function test_adjacent_non_overlapping_sessions_allowed(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        Availability::query()->create([
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'start_date' => $this->date(10),
            'end_date' => $this->date(20),
            'start_time' => '11:00:00',
            'end_time' => '18:00:00',
            'is_default' => false,
            'day_of_week' => null,
        ]);
        $l1 = $this->student();
        $m1 = $this->acceptedMatch($post, $l1);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m1->id}/bookings/propose", [
            'match_ids' => [$m1->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
        $l2 = $this->student();
        $m2 = $this->acceptedMatch($post, $l2);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m2->id}/bookings/propose", [
            'match_ids' => [$m2->id],
            'scheduled_at' => $this->date(10).'T11:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
    }

    public function test_genuine_group_session_different_learners_allowed(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $l1 = $this->student();
        $l2 = $this->student();
        $m1 = $this->acceptedMatch($post, $l1);
        $m2 = $this->acceptedMatch($post, $l2);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m1->id}/bookings/propose", [
            'match_ids' => [$m1->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$m2->id}/bookings/propose", [
            'match_ids' => [$m2->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
    }

    public function test_cancelling_one_group_booking_keeps_other_confirmed(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $firstLearner = $this->student();
        $secondLearner = $this->student();
        $firstMatch = $this->acceptedMatch($post, $firstLearner);
        $secondMatch = $this->acceptedMatch($post, $secondLearner);

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$firstMatch->id}/bookings/propose", [
            'match_ids' => [$firstMatch->id, $secondMatch->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        $firstBooking = MentoringBooking::query()
            ->where('peer_learning_match_id', $firstMatch->id)
            ->firstOrFail();
        $secondBooking = MentoringBooking::query()
            ->where('peer_learning_match_id', $secondMatch->id)
            ->firstOrFail();

        $this->actingAs($firstLearner)
            ->postJson("/api/v1/peer-learning/bookings/{$firstBooking->id}/confirm")
            ->assertOk();
        $this->actingAs($secondLearner)
            ->postJson("/api/v1/peer-learning/bookings/{$secondBooking->id}/confirm")
            ->assertOk();

        $this->actingAs($firstLearner)
            ->postJson("/api/v1/peer-learning/bookings/{$firstBooking->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('mentoring_bookings', [
            'id' => $firstBooking->id,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('mentoring_bookings', [
            'id' => $secondBooking->id,
            'status' => 'confirmed',
        ]);

        // Cancelling ends this participant's commitment: the match is cancelled
        // too, so its seat is released. The other participant is untouched.
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $firstMatch->id,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $secondMatch->id,
            'status' => 'accepted',
        ]);

        $this->actingAs($firstLearner)
            ->getJson("/api/v1/peer-learning/bookings/{$firstBooking->id}")
            ->assertOk()
            ->assertJsonPath('data.location_or_link', null);

        // The cancelled match can no longer be scheduled: a new mentoring request
        // is required to continue.
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$firstMatch->id}/bookings/propose", [
            'match_ids' => [$firstMatch->id],
            'scheduled_at' => $this->date(11).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(409)
            ->assertJsonPath('code', 'invalid_match_selection');

        $this->assertSame(
            0,
            MentoringBooking::query()
                ->where('peer_learning_match_id', $firstMatch->id)
                ->where('status', 'pending')
                ->count()
        );
    }

    public function test_mentor_can_complete_booking_only_after_session_ends(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $sessionDate = $this->date(10);
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $sessionDate.'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        $booking = MentoringBooking::query()->firstOrFail();
        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")
            ->assertOk();

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/complete")
            ->assertStatus(409)
            ->assertJsonPath('code', 'session_not_ended');

        $this->assertDatabaseHas('mentoring_bookings', [
            'id' => $booking->id,
            'status' => 'confirmed',
        ]);
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $match->id,
            'status' => 'accepted',
        ]);

        $occupiedBefore = PeerLearningMatch::query()
            ->where('mentor_post_id', $post->id)
            ->whereIn('status', PeerLearningMatch::OCCUPYING_STATUSES)
            ->count();

        $this->travelToYangon($sessionDate.' 11:01:00');

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->assertDatabaseHas('mentoring_bookings', [
            'id' => $booking->id,
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $match->id,
            'status' => 'completed',
        ]);

        $occupiedAfter = PeerLearningMatch::query()
            ->where('mentor_post_id', $post->id)
            ->whereIn('status', PeerLearningMatch::OCCUPYING_STATUSES)
            ->count();

        $this->assertSame(1, $occupiedBefore);
        $this->assertSame($occupiedBefore, $occupiedAfter);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")
            ->assertStatus(409)
            ->assertJsonPath('code', 'booking_not_pending');

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('code', 'booking_not_cancellable');
    }

    public function test_batch_proposal_rolls_back_when_any_match_is_ineligible(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $eligibleMatch = $this->acceptedMatch($post, $this->student());
        $invalidMatch = $this->pendingMatch($post, $this->student());

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$eligibleMatch->id}/bookings/propose", [
            'match_ids' => [$eligibleMatch->id, $invalidMatch->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(409)
            ->assertJsonPath('code', 'invalid_match_selection');

        $this->assertDatabaseCount('mentoring_bookings', 0);
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $eligibleMatch->id,
            'status' => 'accepted',
        ]);
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $invalidMatch->id,
            'status' => 'pending',
        ]);
    }

    public function test_booking_lists_return_scoped_data_envelope(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $firstLearner = $this->student();
        $secondLearner = $this->student();
        $firstMatch = $this->acceptedMatch($post, $firstLearner);
        $secondMatch = $this->acceptedMatch($post, $secondLearner);

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$firstMatch->id}/bookings/propose", [
            'match_ids' => [$firstMatch->id, $secondMatch->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        $firstBooking = MentoringBooking::query()
            ->where('peer_learning_match_id', $firstMatch->id)
            ->firstOrFail();
        $secondBooking = MentoringBooking::query()
            ->where('peer_learning_match_id', $secondMatch->id)
            ->firstOrFail();

        $this->actingAs($firstLearner)
            ->postJson("/api/v1/peer-learning/bookings/{$firstBooking->id}/confirm")
            ->assertOk();
        $this->actingAs($secondLearner)
            ->postJson("/api/v1/peer-learning/bookings/{$secondBooking->id}/confirm")
            ->assertOk();

        $learnerResponse = $this->actingAs($firstLearner)
            ->getJson('/api/v1/peer-learning/my-bookings');

        $learnerResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $firstBooking->id)
            ->assertJsonPath('data.0.peer_learning_match_id', $firstMatch->id)
            ->assertJsonPath('data.0.status', 'confirmed')
            ->assertJsonPath('data.0.location_or_link', 'https://meet.google.com/example')
            ->assertJsonPath('data.0.learner', null)
            ->assertJsonPath('data.0.mentor.id', $mentor->id);

        $mentorResponse = $this->actingAs($mentor)
            ->getJson('/api/v1/peer-learning/mentor-bookings');

        $mentorResponse->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.location_or_link', 'https://meet.google.com/example');

        $returnedIds = collect($mentorResponse->json('data'))
            ->pluck('id')
            ->sort()
            ->values()
            ->all();
        $expectedIds = collect([$firstBooking->id, $secondBooking->id])
            ->sort()
            ->values()
            ->all();

        $this->assertSame($expectedIds, $returnedIds);
    }

    public function test_available_matches_only_returns_eligible_accepted_matches(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 3]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $eligibleMatch = $this->acceptedMatch($post, $this->student());
        $pendingMatch = $this->pendingMatch($post, $this->student());
        $bookedMatch = $this->acceptedMatch($post, $this->student());

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$bookedMatch->id}/bookings/propose", [
            'match_ids' => [$bookedMatch->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        $response = $this->actingAs($mentor)
            ->getJson("/api/v1/peer-learning/posts/{$post->id}/available-matches");

        $response->assertOk()->assertJsonCount(1, 'data');

        $returnedIds = collect($response->json('data'))->pluck('id')->all();

        $this->assertSame([$eligibleMatch->id], $returnedIds);
        $this->assertNotContains($pendingMatch->id, $returnedIds);
        $this->assertNotContains($bookedMatch->id, $returnedIds);
    }

    public function test_accepted_learners_surface_returns_a_single_data_wrapper(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 3]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student(['name' => 'Accepted Learner']);
        $match = $this->acceptedMatch($post, $learner);

        $response = $this->actingAs($mentor)
            ->getJson('/api/v1/peer-learning/mentor/accepted-matches')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $match->id)
            ->assertJsonPath('data.0.mentor_post_id', $post->id)
            ->assertJsonPath('data.0.mentor_post.title', $post->title)
            ->assertJsonPath('data.0.peer_learning_request.learner.name', 'Accepted Learner');

        // A resource collection would produce data.data and break the client.
        $this->assertArrayNotHasKey('data', $response->json('data.0'));
    }

    public function test_available_matches_exposes_the_post_availability_windows(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 3]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $this->acceptedMatch($post, $this->student());

        $this->actingAs($mentor)
            ->getJson("/api/v1/peer-learning/posts/{$post->id}/available-matches")
            ->assertOk()
            ->assertJsonPath('meta.mentor_post_id', $post->id)
            ->assertJsonCount(1, 'meta.availability_slots')
            ->assertJsonPath('meta.availability_slots.0.start_date', $this->date(10));
    }

    public function test_closed_learner_bookings_remain_visible_as_history(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        $booking = MentoringBooking::query()->firstOrFail();
        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/reject")
            ->assertOk();

        // A declined proposal must not silently disappear from the learner's page.
        $this->actingAs($learner)
            ->getJson('/api/v1/peer-learning/my-bookings')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'rejected');

        // The match is free again, so the mentor can see it as schedulable.
        $this->actingAs($mentor)
            ->getJson("/api/v1/peer-learning/posts/{$post->id}/available-matches")
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_closed_bookings_and_open_bookings_are_both_returned(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 3]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();

        foreach ([['status' => 'cancelled'], ['status' => 'pending']] as $state) {
            $match = $this->acceptedMatch($post, $learner);
            MentoringBooking::query()->create([
                'peer_learning_match_id' => $match->id,
                'scheduled_at' => $this->date(10).' 04:10:00',
                'duration_minutes' => 45,
                'mode' => 'online',
                'location_or_link' => 'https://meet.google.com/example',
                'status' => $state['status'],
            ]);
        }

        // A closed booking must not swallow the open one (or vice versa) through
        // a key collision when the two lists are combined.
        $this->actingAs($learner)
            ->getJson('/api/v1/peer-learning/my-bookings')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_pending_learner_booking_list_hides_meeting_link(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        $this->actingAs($learner)
            ->getJson('/api/v1/peer-learning/my-bookings')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.location_or_link', null)
            ->assertJsonPath('data.0.notes', null)
            ->assertJsonMissing(['location_or_link' => 'https://meet.google.com/example']);
    }

    public function test_users_cannot_access_other_users_booking_records(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        $booking = MentoringBooking::query()->firstOrFail();
        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")
            ->assertOk();

        $otherLearner = $this->student();
        $this->actingAs($otherLearner)
            ->getJson('/api/v1/peer-learning/my-bookings')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->actingAs($otherLearner)
            ->getJson("/api/v1/peer-learning/bookings/{$booking->id}")
            ->assertStatus(403);

        [$otherMentor] = $this->mentor();
        $this->actingAs($otherMentor)
            ->getJson('/api/v1/peer-learning/mentor-bookings')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->actingAs($otherMentor)
            ->getJson("/api/v1/peer-learning/bookings/{$booking->id}")
            ->assertStatus(403);
    }

    public function test_route_bound_match_cannot_conflict_with_submitted_match_ids(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $routeMatch = $this->acceptedMatch($post, $this->student());
        $samePostMatch = $this->acceptedMatch($post, $this->student());

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$routeMatch->id}/bookings/propose", [
            'match_ids' => [$samePostMatch->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(422)
            ->assertJsonPath('code', 'route_match_mismatch');

        $otherPost = $this->publishedPost($profile);
        $this->addSlot($otherPost, $this->date(10), $this->date(20));
        $otherPostMatch = $this->acceptedMatch($otherPost, $this->student());

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$routeMatch->id}/bookings/propose", [
            'match_ids' => [$routeMatch->id, $otherPostMatch->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(409)
            ->assertJsonPath('code', 'invalid_match_selection');

        $this->assertDatabaseCount('mentoring_bookings', 0);
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $routeMatch->id,
            'status' => 'accepted',
        ]);
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $samePostMatch->id,
            'status' => 'accepted',
        ]);
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $otherPostMatch->id,
            'status' => 'accepted',
        ]);
    }

    public function test_learner_cannot_propose_session(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        $this->actingAs($learner)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(403)
            ->assertJsonPath('code', 'forbidden');

        $this->assertDatabaseCount('mentoring_bookings', 0);
    }

    public function test_unsupported_teaching_mode_is_rejected(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['teaching_mode' => 'online']);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $match = $this->acceptedMatch($post, $this->student());

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'in_person',
        ])->assertStatus(409)
            ->assertJsonPath('code', 'mode_not_supported');

        $this->assertDatabaseCount('mentoring_bookings', 0);
    }

    public function test_unknown_teaching_mode_value_is_rejected(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $match = $this->acceptedMatch($post, $this->student());

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'hybrid',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('mode');

        $this->assertDatabaseCount('mentoring_bookings', 0);
    }

    public function test_invalid_duration_is_rejected(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $match = $this->acceptedMatch($post, $this->student());

        foreach ([0, 481] as $duration) {
            $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
                'match_ids' => [$match->id],
                'scheduled_at' => $this->date(10).'T10:00:00+06:30',
                'duration_minutes' => $duration,
                'mode' => 'online',
            ])->assertStatus(422)
                ->assertJsonValidationErrors('duration_minutes');
        }

        $this->assertDatabaseCount('mentoring_bookings', 0);
    }

    public function test_frontend_iso_timestamps_are_accepted_and_stored_in_utc(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $firstMatch = $this->acceptedMatch($post, $this->student());
        $secondMatch = $this->acceptedMatch($post, $this->student());
        $sessionDate = $this->date(10);
        $nextSessionDate = $this->date(11);

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$firstMatch->id}/bookings/propose", [
            'match_ids' => [$firstMatch->id],
            'scheduled_at' => $sessionDate.'T03:30:00.000Z',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        $this->assertDatabaseHas('mentoring_bookings', [
            'peer_learning_match_id' => $firstMatch->id,
            'scheduled_at' => $sessionDate.' 03:30:00',
        ]);

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$secondMatch->id}/bookings/propose", [
            'match_ids' => [$secondMatch->id],
            'scheduled_at' => $nextSessionDate.'T10:00:00.000+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        $this->assertDatabaseHas('mentoring_bookings', [
            'peer_learning_match_id' => $secondMatch->id,
            'scheduled_at' => $nextSessionDate.' 03:30:00',
        ]);
    }

    public function test_expired_pending_booking_cannot_be_confirmed_after_session_starts(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $sessionDate = $this->date(10);
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $sessionDate.'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        $booking = MentoringBooking::query()->firstOrFail();

        $this->travelToYangon($sessionDate.' 10:01:00');

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")
            ->assertStatus(409)
            ->assertJsonPath('code', 'booking_expired');

        $this->assertDatabaseHas('mentoring_bookings', [
            'id' => $booking->id,
            'status' => 'pending',
        ]);
    }

    // --- Integration: search/filter + lifecycle compatibility ----------------

    /**
     * The mentor booking list accepts filter parameters. Filtering must narrow
     * the result, and an unfiltered call must still return everything: the
     * filter is additive and never replaces the default list.
     */
    public function test_mentor_booking_list_supports_filtering_without_losing_the_default_list(): void
    {
        [$mentor, $profile] = $this->mentor();
        $onlinePost = $this->publishedPost($profile, ['title' => 'Online post']);
        $inPersonLocation = CampusLocation::query()->create([
            'name' => 'Main Library',
            'building' => 'Block A',
            'is_active' => true,
        ]);
        $campusPost = $this->publishedPost($profile, [
            'title' => 'Campus post',
            'teaching_mode' => 'both',
            'campus_location_id' => $inPersonLocation->id,
        ]);
        $this->addWideSlot($onlinePost, $this->date(10), $this->date(20));
        $this->addWideSlot($campusPost, $this->date(10), $this->date(20));

        $first = $this->student(['name' => 'Alice Filter']);
        $second = $this->student(['name' => 'Bob Filter']);
        $this->proposeOn($mentor, $this->acceptedMatch($onlinePost, $first), $this->date(11).'T10:00:00+06:30', 'online');
        $this->proposeOn($mentor, $this->acceptedMatch($campusPost, $second), $this->date(12).'T10:00:00+06:30', 'in_person');

        // Unfiltered: both bookings remain visible.
        $this->actingAs($mentor)
            ->getJson('/api/v1/peer-learning/mentor-bookings')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Filter by mode narrows to the matching booking only.
        $filtered = $this->actingAs($mentor)
            ->getJson('/api/v1/peer-learning/mentor-bookings?mode=online')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertSame('online', $filtered->json('data.0.mode'));

        // Filter by learner name narrows to the matching booking only.
        $this->actingAs($mentor)
            ->getJson('/api/v1/peer-learning/mentor-bookings?search=alice')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.learner.name', 'Alice Filter');
    }

    /**
     * A learner's filtered booking list must never leak another learner's
     * bookings. Ownership is applied server-side before filtering, so a filter
     * can only narrow what the caller already owns.
     */
    public function test_learner_booking_filters_respect_ownership(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addWideSlot($post, $this->date(10), $this->date(20));

        $owner = $this->student();
        $stranger = $this->student();
        $this->proposeOn($mentor, $this->acceptedMatch($post, $owner), $this->date(11).'T10:00:00+06:30');
        $this->proposeOn($mentor, $this->acceptedMatch($post, $stranger), $this->date(12).'T10:00:00+06:30');

        $this->actingAs($owner)
            ->getJson('/api/v1/peer-learning/my-bookings')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // A filter the caller has no data for yields an empty list, not
        // somebody else's booking.
        $this->actingAs($owner)
            ->getJson('/api/v1/peer-learning/my-bookings?status=confirmed')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    /**
     * The booking resource exposes both the teammate's topic titles and the
     * lifecycle status of the mentor post, so the UI can distinguish a paused
     * or archived post from a cancelled booking.
     */
    public function test_booking_resource_exposes_topic_titles_and_post_status(): void
    {
        [$mentor, $profile] = $this->mentor();
        $topic = CustomTopic::query()->create(['user_id' => $mentor->id, 'title' => 'Linear Algebra']);
        $post = $this->publishedPost($profile, [
            'subject_offering_id' => null,
            'custom_topic_id' => $topic->id,
        ]);
        $post->customTopics()->attach($topic->id);
        $this->addWideSlot($post, $this->date(10), $this->date(20));

        $match = $this->acceptedMatch($post, $this->student());
        $booking = $this->proposeOn($mentor, $match, $this->date(11).'T10:00:00+06:30');

        $this->actingAs($mentor)
            ->getJson("/api/v1/peer-learning/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('data.mentor_post.status', 'published')
            ->assertJsonPath('data.mentor_post.topic_titles', ['Linear Algebra']);

        // Pausing the post does not invalidate the booking, but the lifecycle
        // state is now visible on it.
        DB::table('mentor_posts')->where('id', $post->id)->update(['status' => 'paused']);

        $this->actingAs($mentor)
            ->getJson("/api/v1/peer-learning/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('data.mentor_post.status', 'paused')
            ->assertJsonPath('data.status', 'pending');
    }

    private function addWideSlot(MentorPost $post, string $startDate, string $endDate): Availability
    {
        return Availability::query()->create([
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'start_time' => '00:00:00',
            'end_time' => '23:59:00',
            'is_default' => false,
            'day_of_week' => null,
        ]);
    }

    private function proposeOn(
        User $mentor,
        PeerLearningMatch $match,
        string $scheduledAt,
        string $mode = 'online',
        int $durationMinutes = 60
    ): MentoringBooking {
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $scheduledAt,
            'duration_minutes' => $durationMinutes,
            'mode' => $mode,
        ])->assertStatus(201);

        return MentoringBooking::query()
            ->where('peer_learning_match_id', $match->id)
            ->firstOrFail();
    }

    private function travelToYangon(string $dateTime): void
    {
        Carbon::setTestNow(Carbon::parse($dateTime, 'Asia/Yangon'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse($dateTime, 'Asia/Yangon'));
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
        Schema::create('campus_locations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('building')->nullable();
            $table->boolean('is_active')->default(true);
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

        // The booking resource resolves a post's topic titles through the
        // custom-topic pivot as well as the legacy single-topic column, so both
        // tables must exist for the resource to render under test. This fixture
        // previously omitted them because nothing read those relations.
        Schema::create('mentor_post_topics', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('mentor_post_id');
            $table->unsignedBigInteger('custom_topic_id');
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
            $table->unique(['peer_learning_request_id', 'mentor_post_id'], 'uq_peer_learning_matches_request_post');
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

    private function student(array $attributes = []): User
    {
        return User::factory()->create(array_merge(['role' => 'student', 'status' => 'active'], $attributes));
    }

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
            'max_participants' => 1,
        ], $overrides));
    }

    private function addSlot(MentorPost $post, string $startDate, string $endDate): Availability
    {
        return Availability::query()->create([
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'is_default' => false,
            'day_of_week' => null,
        ]);
    }

    private function addExistingLearnerBooking(User $learner, string $status, string $scheduledAt): MentoringBooking
    {
        [, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['title' => 'Existing learner booking']);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $match = $this->acceptedMatch($post, $learner);

        return MentoringBooking::query()->create([
            'peer_learning_match_id' => $match->id,
            'scheduled_at' => $scheduledAt,
            'duration_minutes' => 60,
            'mode' => 'online',
            'location_or_link' => 'https://meet.google.com/example',
            'status' => $status,
        ]);
    }

    private function date(int $daysFromNow): string
    {
        return now('Asia/Yangon')->addDays($daysFromNow)->toDateString();
    }

    private function createSubjectOffering(string $name): int
    {
        $subjectId = DB::table('subjects')->insertGetId(['subject_name' => $name, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('subject_offerings')->insertGetId(['subject_id' => $subjectId, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function acceptedMatch(MentorPost $post, User $learner): PeerLearningMatch
    {
        $req = PeerLearningRequest::query()->create([
            'learner_id' => $learner->id,
            'subject_offering_id' => $post->subject_offering_id,
            'title' => 'Need help',
            'description' => 'Help needed',
            'preferred_mode' => 'either',
            'status' => 'open',
            'source' => 'feed',
        ]);

        return PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $req->id,
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'status' => 'accepted',
        ]);
    }

    private function pendingMatch(MentorPost $post, User $learner): PeerLearningMatch
    {
        $req = PeerLearningRequest::query()->create([
            'learner_id' => $learner->id,
            'subject_offering_id' => $post->subject_offering_id,
            'title' => 'Need help',
            'description' => 'Help needed',
            'preferred_mode' => 'either',
            'status' => 'open',
            'source' => 'feed',
        ]);

        return PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $req->id,
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'status' => 'pending',
        ]);
    }
}
