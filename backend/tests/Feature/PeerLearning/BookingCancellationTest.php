<?php

namespace Tests\Feature\PeerLearning;

use App\Models\Availability;
use App\Models\MentoringBooking;
use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Models\User;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Checkpoint B: cancellation semantics, group participant independence and
 * automatic completion.
 */
class BookingCancellationTest extends TestCase
{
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

    // --- Basic cancellation semantics -------------------------------------

    public function test_learner_cancellation_cancels_booking_and_match(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $booking = $this->proposeAndConfirm($mentor, $match, $learner);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'cancelled']);
        $this->assertSame(0, $this->occupiedCount($post));
    }

    public function test_mentor_cancellation_produces_identical_results(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $booking = $this->proposeAndConfirm($mentor, $match, $learner);

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertOk();

        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'cancelled']);
        $this->assertSame(0, $this->occupiedCount($post));
    }

    public function test_declining_a_proposal_preserves_the_accepted_match(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $booking = $this->propose($mentor, [$match->id]);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/reject")
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'accepted']);
        // Declining does not release the seat.
        $this->assertSame(1, $this->occupiedCount($post));
    }

    public function test_a_declined_session_can_be_rescheduled(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $booking = $this->propose($mentor, [$match->id]);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/reject")
            ->assertOk();

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(11).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        $replacement = MentoringBooking::query()
            ->where('peer_learning_match_id', $match->id)
            ->where('status', 'pending')
            ->latest('id')
            ->firstOrFail();
        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$replacement->id}/reject")
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(12).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
    }

    public function test_rejected_history_is_not_reschedulable_again_while_a_replacement_is_confirmed(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        $first = $this->propose($mentor, [$match->id]);
        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$first->id}/reject")
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(12).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        $replacement = MentoringBooking::query()
            ->where('peer_learning_match_id', $match->id)
            ->where('status', 'pending')
            ->firstOrFail();
        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$replacement->id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed');

        // The rejected attempt remains visible as history, while the backend
        // remains authoritative if a stale client tries to propose again.
        $this->assertDatabaseHas('mentoring_bookings', ['id' => $first->id, 'status' => 'rejected']);
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(13).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(409)->assertJsonPath('code', 'duplicate_booking');
    }

    public function test_a_cancelled_match_cannot_be_rescheduled(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $booking = $this->proposeAndConfirm($mentor, $match, $learner);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertOk();

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(12).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(409)->assertJsonPath('code', 'invalid_match_selection');

        // The cancelled match is no longer offered as a scheduling candidate.
        $this->actingAs($mentor)
            ->getJson("/api/v1/peer-learning/posts/{$post->id}/available-matches")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_repeated_cancellation_cannot_release_capacity_twice(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $other = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $otherMatch = $this->acceptedMatch($post, $other);
        $booking = $this->proposeAndConfirm($mentor, $match, $learner);
        $this->proposeAndConfirm($mentor, $otherMatch, $other);

        $this->assertSame(2, $this->occupiedCount($post));

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertOk();
        $this->assertSame(1, $this->occupiedCount($post));

        // Second attempt must fail and must not free the other participant's seat.
        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertStatus(409);

        $this->assertSame(1, $this->occupiedCount($post));
    }

    public function test_unauthorized_cancellation_is_forbidden(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $intruder = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $booking = $this->proposeAndConfirm($mentor, $match, $learner);

        $this->actingAs($intruder)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertForbidden();

        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'confirmed']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'accepted']);
    }

    // --- Group participant independence -----------------------------------

    public function test_five_participant_group_cancellation_is_independent(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 5]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learners = [];
        $matches = [];
        $bookings = [];
        foreach (range('A', 'E') as $key) {
            $learner = $this->student(['name' => "Learner {$key}"]);
            $match = $this->pendingMatch($post, $learner);
            $learners[$key] = $learner;
            $matches[$key] = $match;
            $bookings[$key] = null;
        }

        $sessionAt = $this->date(10).'T10:00:00+06:30';

        // Each learner's request is accepted through the real acceptance API.
        foreach ($matches as $match) {
            $this->actingAs($mentor)
                ->postJson("/api/v1/peer-learning/matches/{$match->id}/accept")
                ->assertOk()
                ->assertJsonPath('data.status', 'accepted');
        }

        $this->assertSame(5, $this->occupiedCount($post));

        // All five are proposed the same group session and each confirms.
        $this->actingAs($mentor)->postJson(
            "/api/v1/peer-learning/matches/{$matches['A']->id}/bookings/propose",
            [
                'match_ids' => array_map(fn (PeerLearningMatch $m) => $m->id, array_values($matches)),
                'scheduled_at' => $sessionAt,
                'duration_minutes' => 60,
                'mode' => 'online',
            ]
        )->assertStatus(201);

        foreach ($matches as $key => $match) {
            $bookings[$key] = MentoringBooking::query()
                ->where('peer_learning_match_id', $match->id)
                ->firstOrFail();

            $this->actingAs($learners[$key])
                ->postJson("/api/v1/peer-learning/bookings/{$bookings[$key]->id}/confirm")
                ->assertOk();
        }

        // Full snapshot of every booking column that matters to the arrangement.
        $snapshots = [];
        foreach (['A', 'B', 'C', 'D'] as $key) {
            $row = $bookings[$key]->fresh();
            $snapshots[$key] = [
                'status' => $row->status,
                'scheduled_at' => $row->getRawOriginal('scheduled_at'),
                'duration_minutes' => (int) $row->duration_minutes,
                'mode' => $row->mode,
                'location_or_link' => $row->getRawOriginal('location_or_link'),
                'notes' => $row->getRawOriginal('notes'),
                'updated_at' => (string) $row->getRawOriginal('updated_at'),
            ];
        }

        // Learner E cancels.
        $this->actingAs($learners['E'])
            ->postJson("/api/v1/peer-learning/bookings/{$bookings['E']->id}/cancel")
            ->assertOk();

        $this->assertDatabaseHas('mentoring_bookings', ['id' => $bookings['E']->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $matches['E']->id, 'status' => 'cancelled']);

        // Capacity drops by exactly one.
        $this->assertSame(4, $this->occupiedCount($post));

        // A, B, C and D keep match status, booking status, time, duration, mode,
        // location and their existing confirmation, untouched.
        foreach (['A', 'B', 'C', 'D'] as $key) {
            $this->assertDatabaseHas('peer_learning_matches', [
                'id' => $matches[$key]->id,
                'status' => 'accepted',
            ]);

            $after = $bookings[$key]->fresh();

            $this->assertSame('confirmed', $after->status);
            $this->assertSame($snapshots[$key]['scheduled_at'], $after->getRawOriginal('scheduled_at'));
            $this->assertSame($snapshots[$key]['duration_minutes'], (int) $after->duration_minutes);
            $this->assertSame($snapshots[$key]['mode'], $after->mode);
            $this->assertSame($snapshots[$key]['location_or_link'], $after->getRawOriginal('location_or_link'));
            $this->assertSame($snapshots[$key]['notes'], $after->getRawOriginal('notes'));

            // Not rescheduled: the row was not rewritten at all.
            $this->assertSame($snapshots[$key]['updated_at'], (string) $after->getRawOriginal('updated_at'));
        }
    }

    public function test_mentor_cancelling_one_participant_leaves_the_group_intact(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 5]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $rows = [];
        foreach (range(1, 5) as $index) {
            $learner = $this->student();
            $match = $this->acceptedMatch($post, $learner);
            $rows[$index] = ['learner' => $learner, 'match' => $match];
        }

        $this->actingAs($mentor)->postJson(
            "/api/v1/peer-learning/matches/{$rows[1]['match']->id}/bookings/propose",
            [
                'match_ids' => array_map(fn ($r) => $r['match']->id, array_values($rows)),
                'scheduled_at' => $this->date(10).'T10:00:00+06:30',
                'duration_minutes' => 60,
                'mode' => 'online',
            ]
        )->assertStatus(201);

        foreach ($rows as $index => $row) {
            $booking = MentoringBooking::query()
                ->where('peer_learning_match_id', $row['match']->id)
                ->firstOrFail();
            $rows[$index]['booking'] = $booking;

            $this->actingAs($row['learner'])
                ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")
                ->assertOk();
        }

        $this->assertSame(5, $this->occupiedCount($post));

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/bookings/{$rows[3]['booking']->id}/cancel")
            ->assertOk();

        $this->assertSame(4, $this->occupiedCount($post));

        foreach ([1, 2, 4, 5] as $index) {
            $this->assertDatabaseHas('mentoring_bookings', ['id' => $rows[$index]['booking']->id, 'status' => 'confirmed']);
            $this->assertDatabaseHas('peer_learning_matches', ['id' => $rows[$index]['match']->id, 'status' => 'accepted']);
        }
    }

    public function test_released_seat_can_be_refilled_through_the_real_acceptance_api(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 5]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        // Five accepted participants fill the post.
        $rows = [];
        foreach (range(1, 5) as $index) {
            $learner = $this->student();
            $rows[$index] = ['learner' => $learner, 'match' => $this->pendingMatch($post, $learner)];

            $this->actingAs($mentor)
                ->postJson("/api/v1/peer-learning/matches/{$rows[$index]['match']->id}/accept")
                ->assertOk();
        }

        $this->assertSame(5, $this->occupiedCount($post));

        $sessionAt = $this->date(10).'T10:00:00+06:30';
        $this->actingAs($mentor)->postJson(
            "/api/v1/peer-learning/matches/{$rows[1]['match']->id}/bookings/propose",
            [
                'match_ids' => array_map(fn ($r) => $r['match']->id, array_values($rows)),
                'scheduled_at' => $sessionAt,
                'duration_minutes' => 60,
                'mode' => 'online',
            ]
        )->assertStatus(201);

        foreach ($rows as $index => $row) {
            $booking = MentoringBooking::query()
                ->where('peer_learning_match_id', $row['match']->id)
                ->firstOrFail();
            $rows[$index]['booking'] = $booking;

            $this->actingAs($row['learner'])
                ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")
                ->assertOk();
        }

        // Participant 5 leaves.
        $this->actingAs($rows[5]['learner'])
            ->postJson("/api/v1/peer-learning/bookings/{$rows[5]['booking']->id}/cancel")
            ->assertOk();

        $this->assertSame(4, $this->occupiedCount($post));

        $keeperSnapshots = [];
        foreach ([1, 2, 3, 4] as $index) {
            $row = $rows[$index]['booking']->fresh();
            $keeperSnapshots[$index] = [
                'scheduled_at' => $row->getRawOriginal('scheduled_at'),
                'duration_minutes' => (int) $row->duration_minutes,
                'mode' => $row->mode,
                'location_or_link' => $row->getRawOriginal('location_or_link'),
                'updated_at' => (string) $row->getRawOriginal('updated_at'),
            ];
        }

        // A replacement learner is accepted through the real acceptance API.
        $replacement = $this->student();
        $replacementMatch = $this->pendingMatch($post, $replacement);

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/matches/{$replacementMatch->id}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        // Capacity is restored to 5/5.
        $this->assertSame(5, $this->occupiedCount($post));

        // The replacement is offered the SAME existing future group session and
        // is NOT auto-enrolled: the booking starts pending.
        $this->actingAs($mentor)->postJson(
            "/api/v1/peer-learning/matches/{$replacementMatch->id}/bookings/propose",
            [
                'match_ids' => [$replacementMatch->id],
                'scheduled_at' => $sessionAt,
                'duration_minutes' => 60,
                'mode' => 'online',
            ]
        )->assertStatus(201);

        $replacementBooking = MentoringBooking::query()
            ->where('peer_learning_match_id', $replacementMatch->id)
            ->firstOrFail();

        $this->assertSame('pending', $replacementBooking->status);

        // The replacement confirms independently.
        $this->actingAs($replacement)
            ->postJson("/api/v1/peer-learning/bookings/{$replacementBooking->id}/confirm")
            ->assertOk();

        $this->assertSame('confirmed', $replacementBooking->fresh()->status);

        // No existing participant was rescheduled or reconfirmed.
        foreach ([1, 2, 3, 4] as $index) {
            $after = $rows[$index]['booking']->fresh();

            $this->assertSame('confirmed', $after->status);
            $this->assertSame($keeperSnapshots[$index]['scheduled_at'], $after->getRawOriginal('scheduled_at'));
            $this->assertSame($keeperSnapshots[$index]['duration_minutes'], (int) $after->duration_minutes);
            $this->assertSame($keeperSnapshots[$index]['mode'], $after->mode);
            $this->assertSame($keeperSnapshots[$index]['location_or_link'], $after->getRawOriginal('location_or_link'));
            $this->assertSame($keeperSnapshots[$index]['updated_at'], (string) $after->getRawOriginal('updated_at'));
        }
    }

    public function test_unrelated_overlapping_session_is_still_forbidden(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 5]);
        $this->addWideSlot($post, $this->date(10), $this->date(20));

        $first = $this->student();
        $firstMatch = $this->acceptedMatch($post, $first);
        $this->proposeAndConfirm($mentor, $firstMatch, $first);

        // A different learner on the same post, at a different time on the same
        // day, must be rejected: the group-session exception only tolerates the
        // identical genuine session.
        $second = $this->student();
        $secondMatch = $this->acceptedMatch($post, $second);

        $this->actingAs($mentor)->postJson(
            "/api/v1/peer-learning/matches/{$secondMatch->id}/bookings/propose",
            [
                'match_ids' => [$secondMatch->id],
                'scheduled_at' => $this->date(10).'T10:20:00+06:30',
                'duration_minutes' => 60,
                'mode' => 'online',
            ]
        )->assertStatus(409)
            ->assertJsonPath('code', 'mentor_booking_conflict');
    }

    // --- Automatic completion ---------------------------------------------

    public function test_confirmed_group_bookings_complete_automatically_but_cancelled_stay_cancelled(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 5]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $rows = [];
        foreach (range(1, 5) as $index) {
            $learner = $this->student();
            $match = $this->acceptedMatch($post, $learner);
            $rows[$index] = ['learner' => $learner, 'match' => $match];
        }

        $this->actingAs($mentor)->postJson(
            "/api/v1/peer-learning/matches/{$rows[1]['match']->id}/bookings/propose",
            [
                'match_ids' => array_map(fn ($r) => $r['match']->id, array_values($rows)),
                'scheduled_at' => $this->date(10).'T10:00:00+06:30',
                'duration_minutes' => 60,
                'mode' => 'online',
            ]
        )->assertStatus(201);

        foreach ($rows as $index => $row) {
            $booking = MentoringBooking::query()
                ->where('peer_learning_match_id', $row['match']->id)
                ->firstOrFail();
            $rows[$index]['booking'] = $booking;

            $this->actingAs($row['learner'])
                ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")
                ->assertOk();
        }

        // One participant cancels before the session ends.
        $this->actingAs($rows[5]['learner'])
            ->postJson("/api/v1/peer-learning/bookings/{$rows[5]['booking']->id}/cancel")
            ->assertOk();

        // Move past the session end.
        $after = CarbonImmutable::parse($this->date(10).'T12:00:00+06:30');
        Carbon::setTestNow($after);
        CarbonImmutable::setTestNow($after);

        $this->artisan('mentoring-bookings:complete-elapsed')
            ->expectsOutput('Completed 4 mentoring bookings whose session time had passed.')
            ->assertExitCode(0);

        foreach ([1, 2, 3, 4] as $index) {
            $this->assertDatabaseHas('mentoring_bookings', [
                'id' => $rows[$index]['booking']->id,
                'status' => 'completed',
            ]);
            $this->assertDatabaseHas('peer_learning_matches', [
                'id' => $rows[$index]['match']->id,
                'status' => 'completed',
            ]);
        }

        // The cancelled participant remains cancelled, as does their match.
        $this->assertDatabaseHas('mentoring_bookings', [
            'id' => $rows[5]['booking']->id,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $rows[5]['match']->id,
            'status' => 'cancelled',
        ]);

        // Idempotent: a second run changes nothing.
        $this->artisan('mentoring-bookings:complete-elapsed')
            ->expectsOutput('Completed 0 mentoring bookings whose session time had passed.')
            ->assertExitCode(0);
    }

    public function test_pending_proposals_are_not_automatically_completed(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $booking = $this->propose($mentor, [$match->id]);

        $after = CarbonImmutable::parse($this->date(11).'T23:00:00+06:30');
        Carbon::setTestNow($after);
        CarbonImmutable::setTestNow($after);

        $this->artisan('mentoring-bookings:complete-elapsed')->assertExitCode(0);

        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'pending']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'accepted']);
    }

    public function test_cancellation_after_session_end_is_not_overwritten_by_completion(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $booking = $this->proposeAndConfirm($mentor, $match, $learner);

        $after = CarbonImmutable::parse($this->date(10).'T12:00:00+06:30');
        Carbon::setTestNow($after);
        CarbonImmutable::setTestNow($after);

        // Cancellation lands first.
        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertOk();

        // A late scheduler run must not resurrect it.
        $this->artisan('mentoring-bookings:complete-elapsed')
            ->expectsOutput('Completed 0 mentoring bookings whose session time had passed.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'cancelled']);
    }

    public function test_completed_booking_cannot_be_cancelled(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $booking = $this->proposeAndConfirm($mentor, $match, $learner);

        $after = CarbonImmutable::parse($this->date(10).'T12:00:00+06:30');
        Carbon::setTestNow($after);
        CarbonImmutable::setTestNow($after);

        $this->artisan('mentoring-bookings:complete-elapsed')->assertExitCode(0);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertStatus(409);

        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'completed']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'completed']);
    }

    public function test_parent_request_returns_to_open_when_its_only_accepted_match_is_cancelled(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $request = $match->peerLearningRequest;

        $request->status = 'matched';
        $request->save();

        $booking = $this->proposeAndConfirm($mentor, $match, $learner);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertOk();

        $this->assertDatabaseHas('peer_learning_requests', ['id' => $request->id, 'status' => 'open']);
    }

    public function test_completion_sweep_reaches_ended_bookings_behind_started_but_unfinished_ones(): void
    {
        $base = CarbonImmutable::parse($this->date(0).'T00:00:00+06:30');
        Carbon::setTestNow($base);
        CarbonImmutable::setTestNow($base);

        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 5]);
        $this->addWideSlot($post, $this->date(0), $this->date(30));

        // Four long sessions, each on its OWN mentor post (one mentor cannot hold
        // two overlapping sessions). They start at 08:00 and run the maximum 480
        // minutes, so at the sweep instant they have started but have NOT ended.
        $startedNotEnded = [];
        foreach (range(1, 4) as $index) {
            [$longMentor, $longProfile] = $this->mentor();
            $longPost = $this->publishedPost($longProfile, ['max_participants' => 1]);
            $this->addWideSlot($longPost, $this->date(0), $this->date(30));

            $learner = $this->student();
            $match = $this->acceptedMatch($longPost, $learner);
            $booking = $this->proposeOn(
                $longMentor,
                $match,
                $this->date(0).'T08:00:00+06:30',
                480
            );
            $this->actingAs($learner)
                ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")
                ->assertOk();
            $startedNotEnded[] = $booking;
        }

        // A genuinely ended session, scheduled after all of them so it sorts
        // last in the candidate window.
        [$endedMentor, $endedProfile] = $this->mentor();
        $endedPost = $this->publishedPost($endedProfile, ['max_participants' => 1]);
        $this->addWideSlot($endedPost, $this->date(0), $this->date(30));

        $endedLearner = $this->student();
        $endedMatch = $this->acceptedMatch($endedPost, $endedLearner);
        $ended = $this->proposeOn($endedMentor, $endedMatch, $this->date(0).'T14:00:00+06:30', 60);
        $this->actingAs($endedLearner)
            ->postJson("/api/v1/peer-learning/bookings/{$ended->id}/confirm")
            ->assertOk();

        // Sweep instant 15:30: the long sessions started at 08:00 and end at
        // 16:00 (started, not ended); the short one ran 14:00-15:00 (ended).
        $now = CarbonImmutable::parse($this->date(0).'T15:30:00+06:30');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);

        // Sanity: the long sessions really have started and really have not ended.
        foreach ($startedNotEnded as $booking) {
            $start = CarbonImmutable::parse(
                (string) $booking->fresh()->getRawOriginal('scheduled_at'),
                'UTC'
            );
            $this->assertLessThanOrEqual($now->utc(), $start, 'Long session should have started.');
            $this->assertGreaterThan($now->utc(), $start->addMinutes(480), 'Long session should not have ended.');
        }

        $endedStart = CarbonImmutable::parse(
            (string) $ended->fresh()->getRawOriginal('scheduled_at'),
            'UTC'
        );
        $this->assertLessThanOrEqual($now->utc(), $endedStart->addMinutes(60), 'Short session should have ended.');

        // A batch limit far smaller than the number of in-progress rows must
        // still reach the ended booking queued behind them.
        $this->artisan('mentoring-bookings:complete-elapsed', ['--limit' => 1])
            ->expectsOutput('Completed 1 mentoring bookings whose session time had passed.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('mentoring_bookings', ['id' => $ended->id, 'status' => 'completed']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $endedMatch->id, 'status' => 'completed']);

        // The in-progress sessions are untouched and still occupying their seats.
        foreach ($startedNotEnded as $booking) {
            $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'confirmed']);
        }

        // Later, when they end, subsequent runs complete the rest. The batch
        // limit is honoured per run, so drain the queue.
        $later = CarbonImmutable::parse($this->date(0).'T17:00:00+06:30');
        Carbon::setTestNow($later);
        CarbonImmutable::setTestNow($later);

        for ($run = 0; $run < 4; $run++) {
            $this->artisan('mentoring-bookings:complete-elapsed', ['--limit' => 1])
                ->assertExitCode(0);
        }

        // Idempotent once drained.
        $this->artisan('mentoring-bookings:complete-elapsed', ['--limit' => 1])
            ->expectsOutput('Completed 0 mentoring bookings whose session time had passed.')
            ->assertExitCode(0);

        foreach ($startedNotEnded as $booking) {
            $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'completed']);
        }
    }

    public function test_completion_sweep_is_not_starved_by_unfinished_bookings_ahead_of_it(): void
    {
        // Freeze the clock before creating fixtures so every proposed time is in
        // the future and the later advance is deterministic.
        $base = CarbonImmutable::parse($this->date(0).'T00:00:00+06:30');
        Carbon::setTestNow($base);
        CarbonImmutable::setTestNow($base);

        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 5]);
        $this->addWideSlot($post, $this->date(0), $this->date(30));

        // Four long-running sessions sit at the front of the id order and have
        // NOT finished yet. A naive "limit then filter" would forever return
        // these and never reach the eligible booking behind them.
        $unfinished = [];
        foreach (range(1, 4) as $index) {
            $learner = $this->student();
            $match = $this->acceptedMatch($post, $learner);
            $booking = $this->proposeOn($mentor, $match, $this->date(1).'T09:00:00+06:30', 240);
            $this->actingAs($learner)
                ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")
                ->assertOk();
            $unfinished[] = $booking->id;
        }

        // A short session later today that will have genuinely ended.
        $finishedLearner = $this->student();
        $finishedMatch = $this->acceptedMatch($post, $finishedLearner);
        $finished = $this->proposeOn($mentor, $finishedMatch, $this->date(0).'T01:00:00+06:30', 60);
        $this->actingAs($finishedLearner)
            ->postJson("/api/v1/peer-learning/bookings/{$finished->id}/confirm")
            ->assertOk();

        // Now: after the short session ended, before the long ones start.
        $now = CarbonImmutable::parse($this->date(0).'T03:00:00+06:30');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);

        // A limit smaller than the number of unfinished rows must still reach it.
        $this->artisan('mentoring-bookings:complete-elapsed', ['--limit' => 2])
            ->expectsOutput('Completed 1 mentoring bookings whose session time had passed.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('mentoring_bookings', ['id' => $finished->id, 'status' => 'completed']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $finishedMatch->id, 'status' => 'completed']);

        foreach ($unfinished as $id) {
            $this->assertDatabaseHas('mentoring_bookings', ['id' => $id, 'status' => 'confirmed']);
        }
    }

    public function test_a_pending_match_does_not_leave_the_parent_request_marked_as_matched(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));

        $learner = $this->student();
        $accepted = $this->acceptedMatch($post, $learner);
        $request = $accepted->peerLearningRequest;
        $request->status = 'matched';
        $request->save();

        // A second, still-pending match on the same request.
        $otherPost = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($otherPost, $this->date(25), $this->date(30));
        PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $otherPost->id,
            'status' => 'pending',
        ]);

        $booking = $this->proposeAndConfirm($mentor, $accepted, $learner);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertOk();

        // Only a pending match remains, so the request must not stay "matched".
        $this->assertDatabaseHas('peer_learning_requests', ['id' => $request->id, 'status' => 'open']);
    }

    public function test_explicitly_closed_feed_request_is_not_reopened_by_cancellation(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $request = $match->peerLearningRequest;
        $booking = $this->proposeAndConfirm($mentor, $match, $learner);

        // The learner deliberately closes the request.
        $request->status = 'closed';
        $request->save();

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertOk();

        // Intentional terminal state is preserved.
        $this->assertDatabaseHas('peer_learning_requests', ['id' => $request->id, 'status' => 'closed']);
    }

    public function test_direct_anchor_request_is_closed_and_stays_private_after_cancellation(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();

        $request = PeerLearningRequest::query()->create([
            'learner_id' => $learner->id,
            'subject_offering_id' => $post->subject_offering_id,
            'title' => 'Direct anchor',
            'description' => 'Direct request',
            'preferred_mode' => 'either',
            'status' => 'open',
            'source' => 'direct',
        ]);

        $match = PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'status' => 'accepted',
        ]);

        $booking = $this->proposeAndConfirm($mentor, $match, $learner);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertOk();

        $this->assertDatabaseHas('peer_learning_requests', [
            'id' => $request->id,
            'status' => 'closed',
            'source' => 'direct',
        ]);
    }

    public function test_cancelled_sibling_matches_are_not_reactivated(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $request = $match->peerLearningRequest;

        $sibling = PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => null,
            'status' => 'cancelled',
        ]);

        $booking = $this->proposeAndConfirm($mentor, $match, $learner);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertOk();

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $sibling->id, 'status' => 'cancelled']);
    }

    public function test_after_cancellation_the_learner_can_submit_a_new_request(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $booking = $this->proposeAndConfirm($mentor, $match, $learner);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertOk();

        // The match stays cancelled, so the mentor cannot simply re-propose.
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(11).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(409);

        // Continuing requires a new match: a fresh request on the same post is a
        // different (request, post) pair, so the unique constraint allows it.
        $freshRequest = PeerLearningRequest::query()->create([
            'learner_id' => $learner->id,
            'subject_offering_id' => $post->subject_offering_id,
            'title' => 'Need help again',
            'description' => 'Second attempt',
            'preferred_mode' => 'either',
            'status' => 'open',
            'source' => 'feed',
        ]);

        $freshMatch = PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $freshRequest->id,
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'status' => 'accepted',
        ]);

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$freshMatch->id}/bookings/propose", [
            'match_ids' => [$freshMatch->id],
            'scheduled_at' => $this->date(12).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);
    }

    public function test_inconsistent_confirmed_booking_with_inactive_match_does_not_block_eligible_candidates(): void
    {
        $base = CarbonImmutable::parse($this->date(0).'T00:00:00+06:30');
        Carbon::setTestNow($base);
        CarbonImmutable::setTestNow($base);

        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 5]);
        $this->addWideSlot($post, $this->date(0), $this->date(30));

        // Several legacy rows: the booking is still `confirmed` but its match is
        // already cancelled and its session has ended. They can never complete.
        $legacy = [];
        foreach (range(1, 4) as $index) {
            $learner = $this->student();
            $match = $this->acceptedMatch($post, $learner);
            $booking = $this->proposeOn($mentor, $match, $this->date(0).'T01:00:00+06:30', 30);
            $this->actingAs($learner)
                ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")
                ->assertOk();

            // Corrupt into the legacy shape deliberately: booking confirmed,
            // match no longer accepted.
            DB::table('peer_learning_matches')->where('id', $match->id)->update(['status' => 'cancelled']);
            $legacy[] = $booking->id;
        }

        // A genuinely eligible participant that must still be reached.
        $eligible = null;
        $eligibleLearner = $this->student();
        $eligibleMatch = $this->acceptedMatch($post, $eligibleLearner);
        $eligible = $this->proposeOn($mentor, $eligibleMatch, $this->date(0).'T02:00:00+06:30', 30);
        $this->actingAs($eligibleLearner)
            ->postJson("/api/v1/peer-learning/bookings/{$eligible->id}/confirm")
            ->assertOk();

        $now = CarbonImmutable::parse($this->date(0).'T05:00:00+06:30');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);

        // A limit smaller than the number of inconsistent rows must still reach
        // the eligible booking behind them.
        $this->artisan('mentoring-bookings:complete-elapsed', ['--limit' => 2])
            ->expectsOutput('Completed 1 mentoring bookings whose session time had passed.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('mentoring_bookings', ['id' => $eligible->id, 'status' => 'completed']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $eligibleMatch->id, 'status' => 'completed']);

        // The inconsistent rows are left untouched, never silently completed.
        foreach ($legacy as $id) {
            $this->assertDatabaseHas('mentoring_bookings', ['id' => $id, 'status' => 'confirmed']);
        }
    }

    public function test_cancelling_an_outdated_booking_cannot_invalidate_a_newer_active_booking(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        // An old proposal that the learner declined, superseded by a new one.
        $old = $this->proposeOn($mentor, $match, $this->date(10).'T10:00:00+06:30');
        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$old->id}/reject")
            ->assertOk();

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $this->date(11).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        $current = MentoringBooking::query()
            ->where('peer_learning_match_id', $match->id)
            ->orderByDesc('id')
            ->firstOrFail();
        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$current->id}/confirm")
            ->assertOk();

        // Cancelling the outdated row is refused, and must not touch the active one.
        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$old->id}/cancel")
            ->assertStatus(409);

        $this->assertDatabaseHas('mentoring_bookings', ['id' => $current->id, 'status' => 'confirmed']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'accepted']);
        $this->assertSame(1, $this->occupiedCount($post));
    }

    // --- Learner withdraws a mentor request --------------------------------

    public function test_learner_can_cancel_a_pending_match(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->pendingMatch($post, $learner);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'cancelled']);
        // A pending match never occupied a seat.
        $this->assertSame(0, $this->occupiedCount($post));
        // A feed request with no accepted match returns to open.
        $this->assertDatabaseHas('peer_learning_requests', [
            'id' => $match->peer_learning_request_id,
            'status' => 'open',
        ]);
    }

    public function test_cancelling_an_accepted_match_releases_capacity_and_ends_the_active_booking(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $booking = $this->proposeAndConfirm($mentor, $match, $learner);

        $this->assertSame(1, $this->occupiedCount($post));

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertOk();

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'cancelled']);
        $this->assertSame(0, $this->occupiedCount($post));
    }

    public function test_cancelling_the_same_match_twice_is_refused_without_releasing_again(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertOk();

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('code', 'match_not_cancellable');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'cancelled']);
        $this->assertSame(0, $this->occupiedCount($post));
    }

    public function test_an_unrelated_user_cannot_cancel_a_match(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        // Another learner cannot withdraw someone else's request.
        $this->actingAs($this->student())
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertStatus(403)
            ->assertJsonPath('code', 'forbidden');

        // A different mentor cannot end an acceptance on a post they do not own.
        [$otherMentor] = $this->mentor();
        $this->actingAs($otherMentor)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertStatus(403)
            ->assertJsonPath('code', 'forbidden');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'accepted']);
    }

    public function test_a_completed_match_cannot_be_cancelled(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        DB::table('peer_learning_matches')->where('id', $match->id)->update(['status' => 'completed']);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('code', 'match_not_cancellable');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'completed']);
    }

    public function test_cancelling_a_direct_request_match_closes_its_private_anchor(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();

        $request = PeerLearningRequest::query()->create([
            'learner_id' => $learner->id,
            'subject_offering_id' => $post->subject_offering_id,
            'title' => 'Private anchor',
            'preferred_mode' => 'either',
            'status' => 'matched',
            'source' => PeerLearningRequest::SOURCE_DIRECT,
        ]);
        $match = PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'status' => 'accepted',
        ]);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertOk();

        // Direct anchors are private and are closed, never reopened publicly.
        $this->assertDatabaseHas('peer_learning_requests', [
            'id' => $request->id,
            'status' => 'closed',
            'source' => PeerLearningRequest::SOURCE_DIRECT,
        ]);
    }

    // --- Mentor ends an accepted learner's commitment ----------------------

    public function test_owning_mentor_can_cancel_an_accepted_learner_awaiting_a_session(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->pendingMatch($post, $learner);

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/accept")
            ->assertOk();

        $this->assertSame(1, $this->occupiedCount($post));

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertOk()
            ->assertJsonPath('message', 'Acceptance cancelled.')
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'cancelled']);
        // The seat is released and the feed request is open again for the learner.
        $this->assertSame(0, $this->occupiedCount($post));
        $this->assertDatabaseHas('peer_learning_requests', [
            'id' => $match->peer_learning_request_id,
            'status' => 'open',
        ]);

        // Accepting already notified the learner; cancellation adds its own.
        $notifications = $learner->notifications()->get();
        $this->assertTrue($notifications->contains(
            fn ($notification) => ($notification->data['event'] ?? null) === 'peer_learning.mentor_request_accepted'
        ));
        $notification = $notifications->first(
            fn ($notification) => ($notification->data['event'] ?? null) === 'peer_learning.mentor_acceptance_cancelled'
        );
        $this->assertNotNull($notification);
        $this->assertSame('Mentor acceptance cancelled', $notification->data['title']);
        $this->assertSame(
            $mentor->name.' cancelled your accepted request for "Mentor session". You can send a new mentor request.',
            $notification->data['message']
        );
        $this->assertSame(
            '/peer-learning/requests?request='.$match->peer_learning_request_id,
            $notification->data['action_url']
        );
        $this->assertSame($match->id, $notification->data['peer_learning_match_id']);

        // The released seat can be refilled through the real acceptance API.
        $replacement = $this->pendingMatch($post, $this->student());

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/matches/{$replacement->id}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $this->assertSame(1, $this->occupiedCount($post));
    }

    public function test_mentor_acceptance_cancellation_never_bypasses_active_booking_rules(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 2]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();
        $match = $this->pendingMatch($post, $learner);

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/accept")
            ->assertOk();

        // Pending proposal: the booking endpoint owns ending this commitment.
        $booking = $this->propose($mentor, [$match->id]);

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('code', 'booking_active');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'accepted']);
        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'pending']);
        $this->assertSame(1, $this->occupiedCount($post));

        // Confirmed session: the same refusal.
        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")
            ->assertOk();

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('code', 'booking_active');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'accepted']);
        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'confirmed']);
        $this->assertSame(1, $this->occupiedCount($post));

        // The existing booking cancellation path still ends both rows.
        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertOk();

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'cancelled']);
        $this->assertSame(0, $this->occupiedCount($post));
    }

    public function test_mentor_cannot_cancel_a_pending_request_as_an_acceptance(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $match = $this->pendingMatch($post, $this->student());

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('code', 'match_not_cancellable');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'pending']);

        // A pending request is still resolved with the existing Reject path.
        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/reject")
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');
    }

    public function test_repeated_mentor_acceptance_cancellation_is_refused_without_releasing_again(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile, ['max_participants' => 1]);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $match = $this->acceptedMatch($post, $this->student());

        $this->assertSame(1, $this->occupiedCount($post));

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertOk();

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('code', 'match_not_cancellable');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'cancelled']);
        $this->assertSame(0, $this->occupiedCount($post));
        // Only the first cancellation notified the learner.
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $match->peerLearningRequest->learner_id,
            'notifiable_type' => User::class,
        ]);
    }

    public function test_mentor_cancelling_a_direct_request_acceptance_closes_its_private_anchor(): void
    {
        [$mentor, $profile] = $this->mentor();
        $post = $this->publishedPost($profile);
        $this->addSlot($post, $this->date(10), $this->date(20));
        $learner = $this->student();

        $request = PeerLearningRequest::query()->create([
            'learner_id' => $learner->id,
            'subject_offering_id' => $post->subject_offering_id,
            'title' => 'Private anchor',
            'preferred_mode' => 'either',
            'status' => 'matched',
            'source' => PeerLearningRequest::SOURCE_DIRECT,
        ]);
        $match = PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'status' => 'accepted',
        ]);

        $this->actingAs($mentor)
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('peer_learning_requests', [
            'id' => $request->id,
            'status' => 'closed',
            'source' => PeerLearningRequest::SOURCE_DIRECT,
        ]);

        $notification = $learner->notifications()->sole();
        $this->assertSame('peer_learning.mentor_acceptance_cancelled', $notification->data['event']);
        $this->assertSame('/peer-learning/mentors', $notification->data['action_url']);
    }

    // --- Fixtures ---------------------------------------------------------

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
        int $durationMinutes = 60
    ): MentoringBooking {
        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
            'match_ids' => [$match->id],
            'scheduled_at' => $scheduledAt,
            'duration_minutes' => $durationMinutes,
            'mode' => 'online',
        ])->assertStatus(201);

        return MentoringBooking::query()
            ->where('peer_learning_match_id', $match->id)
            ->firstOrFail();
    }

    private function occupiedCount(MentorPost $post): int
    {
        return app(PeerLearningMatchRepositoryInterface::class)
            ->occupiedParticipantCount((int) $post->id);
    }

    private function propose(User $mentor, array $matchIds): MentoringBooking
    {
        $first = $matchIds[0];

        $this->actingAs($mentor)->postJson("/api/v1/peer-learning/matches/{$first}/bookings/propose", [
            'match_ids' => $matchIds,
            'scheduled_at' => $this->date(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ])->assertStatus(201);

        return MentoringBooking::query()
            ->whereIn('peer_learning_match_id', $matchIds)
            ->orderBy('id')
            ->firstOrFail();
    }

    private function proposeAndConfirm(
        User $mentor,
        PeerLearningMatch $match,
        User $learner
    ): MentoringBooking {
        $booking = $this->propose($mentor, [$match->id]);

        $this->actingAs($learner)
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")
            ->assertOk();

        return $booking->fresh();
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

    private function date(int $daysFromNow): string
    {
        return now('Asia/Yangon')->addDays($daysFromNow)->toDateString();
    }

    private function createSubjectOffering(string $name): int
    {
        $subjectId = DB::table('subjects')->insertGetId(['subject_name' => $name, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('subject_offerings')->insertGetId(['subject_id' => $subjectId, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function pendingMatch(MentorPost $post, User $learner): PeerLearningMatch
    {
        $request = PeerLearningRequest::query()->create([
            'learner_id' => $learner->id,
            'subject_offering_id' => $post->subject_offering_id,
            'title' => 'Need help',
            'description' => 'Help needed',
            'preferred_mode' => 'either',
            'status' => 'open',
            'source' => 'feed',
        ]);

        return PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'status' => 'pending',
        ]);
    }

    private function acceptedMatch(MentorPost $post, User $learner): PeerLearningMatch
    {
        $request = PeerLearningRequest::query()->create([
            'learner_id' => $learner->id,
            'subject_offering_id' => $post->subject_offering_id,
            'title' => 'Need help',
            'description' => 'Help needed',
            'preferred_mode' => 'either',
            'status' => 'open',
            'source' => 'feed',
        ]);

        return PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $post->mentor_profile_id,
            'mentor_post_id' => $post->id,
            'status' => 'accepted',
        ]);
    }

    private function createTestSchema(): void
    {
        Schema::create('users', function ($table): void {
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

        Schema::create('student_profiles', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('avatar_url')->nullable();
            $table->timestamps();
        });

        Schema::create('mentor_profiles', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->text('introduction')->nullable();
            $table->text('experience')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subjects', function ($table): void {
            $table->id();
            $table->string('subject_name');
            $table->timestamps();
        });

        Schema::create('subject_offerings', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->timestamps();
        });

        Schema::create('custom_topics', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('campus_locations', function ($table): void {
            $table->id();
            $table->string('name');
            $table->string('building')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $createMentorPosts = require database_path('migrations/2026_11_17_000001_create_mentor_posts_table.php');
        $createMentorPosts->up();

        $addMaxParticipants = require database_path('migrations/2026_11_18_000001_add_max_participants_to_mentor_posts_table.php');
        $addArrangementVersion = require database_path('migrations/2026_12_01_000001_add_arrangement_version_to_mentor_posts_table.php');
        $addArrangementVersion->up();
        $addMaxParticipants->up();

        Schema::create('mentor_post_topics', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('mentor_post_id');
            $table->unsignedBigInteger('custom_topic_id');
        });

        Schema::create('availability', function ($table): void {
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

        Schema::create('peer_learning_requests', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('learner_id');
            $table->unsignedBigInteger('subject_offering_id')->nullable();
            $table->unsignedBigInteger('custom_topic_id')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('learning_goal')->nullable();
            $table->string('preferred_mode')->default('either');
            $table->text('preferred_availability')->nullable();
            $table->date('preferred_start_date')->nullable();
            $table->date('preferred_end_date')->nullable();
            $table->time('preferred_start_time')->nullable();
            $table->time('preferred_end_time')->nullable();
            $table->unsignedBigInteger('availability_id')->nullable();
            $table->string('status')->default('open');
            $table->string('source')->default('feed');
            $table->timestamps();
        });

        Schema::create('peer_learning_matches', function ($table): void {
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
        });

        Schema::create('mentoring_bookings', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('peer_learning_match_id');
            $table->dateTime('scheduled_at');
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('mode');
            $table->string('location_or_link', 500)->nullable();
            $table->text('notes')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });
    }
}
