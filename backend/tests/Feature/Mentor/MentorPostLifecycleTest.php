<?php

namespace Tests\Feature\Mentor;

use App\Models\Availability;
use App\Models\MentoringBooking;
use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Models\User;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use App\Services\Mentor\MentorPostExpirationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Mentor Post lifecycle corrections.
 *
 * The policy under test is:
 *
 *   published -> visible, requestable, acceptable, editable, schedulable
 *   paused    -> hidden from discovery, no new requests or acceptance, but
 *                already-accepted learners keep their commitment and stay
 *                schedulable while the post can still be edited and resumed
 *   archived  -> permanent retirement: read-only, no requests, no acceptance,
 *                and archiving is refused while any commitment is unresolved
 *
 * Archive additionally has one narrow compatibility exception: an accepted
 * learner on an already archived post may still receive a session proposal so a
 * previously established commitment is not stranded.
 */
class MentorPostLifecycleTest extends TestCase
{
    private int $subjectOfferingId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTestSchema();
        (require database_path('migrations/2026_12_15_015844_add_availability_expired_at_to_mentor_posts_table.php'))->up();
        (require database_path('migrations/2026_11_05_000022_create_notifications_table.php'))->up();
        $this->subjectOfferingId = $this->createSubjectOffering();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    // --- Archive guard ------------------------------------------------------

    public function test_archive_is_blocked_by_a_pending_match(): void
    {
        [$mentor, $post] = $this->publishedPost();
        $learner = $this->student();
        $match = $this->match($post, $learner, 'pending');

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/mentor/posts/{$post->id}/archive")
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_has_active_commitments')
            ->assertJsonPath('errors.commitments.pending_matches', 1)
            ->assertJsonPath('errors.commitments.accepted_matches', 0);

        $this->assertPostStillArchivable($post);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'pending']);
    }

    public function test_archive_is_blocked_by_an_accepted_match_without_a_booking(): void
    {
        [$mentor, $post] = $this->publishedPost();
        $match = $this->match($post, $this->student(), 'accepted');

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/mentor/posts/{$post->id}/archive")
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_has_active_commitments')
            ->assertJsonPath('errors.commitments.accepted_matches', 1)
            ->assertJsonPath('errors.commitments.pending_bookings', 0);

        $this->assertPostStillArchivable($post);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'accepted']);
    }

    public function test_archive_is_blocked_by_a_pending_booking(): void
    {
        [$mentor, $post] = $this->publishedPost();
        $match = $this->match($post, $this->student(), 'accepted');
        $booking = $this->booking($post, $match, 'pending');

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/mentor/posts/{$post->id}/archive")
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_has_active_commitments')
            ->assertJsonPath('errors.commitments.pending_bookings', 1);

        $this->assertPostStillArchivable($post);
        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'pending']);
    }

    public function test_archive_is_blocked_by_a_confirmed_booking(): void
    {
        [$mentor, $post] = $this->publishedPost();
        $match = $this->match($post, $this->student(), 'accepted');
        $booking = $this->booking($post, $match, 'confirmed');

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/mentor/posts/{$post->id}/archive")
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_has_active_commitments')
            ->assertJsonPath('errors.commitments.confirmed_bookings', 1);

        $this->assertPostStillArchivable($post);
        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'confirmed']);
    }

    public function test_completed_history_alone_permits_archive(): void
    {
        [$mentor, $post] = $this->publishedPost();
        $match = $this->match($post, $this->student(), 'completed');
        $this->booking($post, $match, 'completed');

        // Occupied capacity is still 1 here: completed matches keep their seat.
        // The guard must therefore key off commitment state, not capacity.
        $this->assertSame(1, $this->occupiedCount($post));

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/mentor/posts/{$post->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.status', 'archived');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'completed']);
        $this->assertDatabaseHas('mentoring_bookings', ['peer_learning_match_id' => $match->id, 'status' => 'completed']);
    }

    public function test_rejected_and_cancelled_history_permits_archive(): void
    {
        [$mentor, $post] = $this->publishedPost();
        $rejected = $this->match($post, $this->student(), 'rejected');
        $cancelled = $this->match($post, $this->student(), 'cancelled');
        $this->booking($post, $cancelled, 'cancelled');

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/mentor/posts/{$post->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.status', 'archived');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $rejected->id, 'status' => 'rejected']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $cancelled->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('mentoring_bookings', ['peer_learning_match_id' => $cancelled->id, 'status' => 'cancelled']);
    }

    public function test_a_failed_archive_preserves_every_record_and_the_post_status(): void
    {
        [$mentor, $post] = $this->publishedPost(maxParticipants: 3);
        $pending = $this->match($post, $this->student(), 'pending');
        $accepted = $this->match($post, $this->student(), 'accepted');
        $booking = $this->booking($post, $accepted, 'confirmed');
        $availabilityIds = $post->availabilities()->pluck('id')->sort()->values()->all();

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/mentor/posts/{$post->id}/archive")
            ->assertStatus(409);

        // Nothing was cancelled, rejected, completed or deleted as a side effect.
        $this->assertPostStillArchivable($post);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $pending->id, 'status' => 'pending']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $accepted->id, 'status' => 'accepted']);
        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'confirmed']);
        $this->assertSame(
            $availabilityIds,
            $post->availabilities()->pluck('id')->sort()->values()->all()
        );
    }

    public function test_an_archived_post_cannot_be_edited_or_resumed(): void
    {
        [$mentor, $post] = $this->publishedPost();

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/mentor/posts/{$post->id}/archive")
            ->assertOk();

        $this->patchJson("/api/v1/mentor/posts/{$post->id}", ['title' => 'Retired'])
            ->assertStatus(409);

        $this->postJson("/api/v1/mentor/posts/{$post->id}/resume")
            ->assertStatus(409);

        $this->postJson("/api/v1/mentor/posts/{$post->id}/pause")
            ->assertStatus(409);

        $this->assertDatabaseHas('mentor_posts', [
            'id' => $post->id,
            'title' => 'Mentor session',
            'status' => 'archived',
        ]);
    }

    public function test_the_owner_resource_exposes_authoritative_archive_blockers(): void
    {
        [$mentor, $post] = $this->publishedPost(maxParticipants: 3);
        $this->match($post, $this->student(), 'pending');
        $accepted = $this->match($post, $this->student(), 'accepted');
        $this->booking($post, $accepted, 'confirmed');

        $this->actingAs($mentor, 'sanctum')
            ->getJson("/api/v1/mentor/posts/{$post->id}")
            ->assertOk()
            ->assertJsonPath('data.archive_blockers.pending_matches', 1)
            ->assertJsonPath('data.archive_blockers.accepted_matches', 0)
            ->assertJsonPath('data.archive_blockers.confirmed_bookings', 1)
            ->assertJsonPath('data.archive_blockers.total', 2);

        $clean = $this->secondPostFor($mentor);

        $this->actingAs($mentor, 'sanctum')
            ->getJson("/api/v1/mentor/posts/{$clean->id}")
            ->assertOk()
            ->assertJsonPath('data.archive_blockers.total', 0);
    }

    // --- Pause --------------------------------------------------------------

    public function test_pausing_blocks_direct_requests_and_request_based_matches(): void
    {
        [$mentor, $post] = $this->publishedPost();
        $post = $this->pause($post, $mentor);
        $learner = $this->student();

        $this->actingAs($learner, 'sanctum')
            ->postJson("/api/v1/mentors/posts/{$post->id}/requests", ['message' => 'Direct'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_unavailable');

        $request = $this->learningRequest($learner, 'open');

        $this->actingAs($learner, 'sanctum')
            ->postJson("/api/v1/peer-learning/requests/{$request}/matches", ['mentor_post_id' => $post->id])
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_unavailable');

        $this->assertSame(0, PeerLearningMatch::query()->where('mentor_post_id', $post->id)->count());
    }

    public function test_discovery_and_direct_requests_exclude_a_paused_post(): void
    {
        // The public catalogue is already covered by the existing discovery
        // suite and needs a much larger schema. This pins the rule that matters
        // for pausing: a paused post is not reachable, and resuming restores it.
        [$mentor, $post] = $this->publishedPost();
        $learner = $this->student();

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/mentor/posts/{$post->id}/pause")
            ->assertOk();

        $this->actingAs($learner, 'sanctum')
            ->getJson("/api/v1/mentors/posts/{$post->id}")
            ->assertNotFound();

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/mentor/posts/{$post->id}/resume")
            ->assertOk();

        $this->actingAs($learner, 'sanctum')
            ->getJson("/api/v1/mentors/posts/{$post->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $post->id);
    }

    public function test_pausing_preserves_pending_and_accepted_matches(): void
    {
        [$mentor, $post] = $this->publishedPost(maxParticipants: 3);
        $pending = $this->match($post, $this->student(), 'pending');
        $accepted = $this->match($post, $this->student(), 'accepted');

        $this->pause($post, $mentor);

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $pending->id, 'status' => 'pending']);
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $accepted->id, 'status' => 'accepted']);
        $this->assertSame(1, $this->occupiedCount($post));
    }

    public function test_acceptance_is_blocked_but_rejection_is_allowed_on_a_paused_post(): void
    {
        [$mentor, $post] = $this->publishedPost(maxParticipants: 3);
        $toAccept = $this->match($post, $this->student(), 'pending');
        $toReject = $this->match($post, $this->student(), 'pending');

        $this->pause($post, $mentor);

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$toAccept->id}/accept")
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_paused');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $toAccept->id, 'status' => 'pending']);

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$toReject->id}/reject")
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');
    }

    public function test_an_eligible_accepted_learner_can_still_be_scheduled_on_a_paused_post(): void
    {
        [$mentor, $post] = $this->publishedPost(maxParticipants: 3);
        $match = $this->match($post, $this->student(), 'accepted');

        $this->pause($post, $mentor);

        $this->actingAs($mentor, 'sanctum')
            ->getJson("/api/v1/peer-learning/posts/{$post->id}/available-matches")
            ->assertOk()
            ->assertJsonPath('data.0.id', $match->id);

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
                'match_ids' => [$match->id],
                'scheduled_at' => $this->date(11).'T10:00:00+06:30',
                'duration_minutes' => 60,
                'mode' => 'online',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.0.status', 'pending');
    }

    public function test_group_scheduling_remains_available_on_a_paused_post(): void
    {
        [$mentor, $post] = $this->publishedPost(maxParticipants: 3);
        $first = $this->match($post, $this->student(), 'accepted');
        $second = $this->match($post, $this->student(), 'accepted');

        $this->pause($post, $mentor);

        // Pausing changes no arrangement term, so neither learner is forced to
        // reconfirm before the group session is proposed.
        $this->assertSame(
            0,
            PeerLearningMatch::query()
                ->whereIn('id', [$first->id, $second->id])
                ->get()
                ->filter(fn (PeerLearningMatch $match): bool => $match->requiresReconfirmation())
                ->count()
        );

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$first->id}/bookings/propose", [
                'match_ids' => [$first->id, $second->id],
                'scheduled_at' => $this->date(11).'T10:00:00+06:30',
                'duration_minutes' => 60,
                'mode' => 'online',
            ])
            ->assertStatus(201)
            ->assertJsonCount(2, 'data');
    }

    public function test_rescheduling_after_a_decline_remains_available_on_a_paused_post(): void
    {
        [$mentor, $post] = $this->publishedPost(maxParticipants: 3);
        $learner = $this->student();
        $match = $this->match($post, $learner, 'accepted');

        // Pausing must NOT make the learner reconfirm: it changes no term of
        // the arrangement, so the accepted match stays directly schedulable.
        $this->pause($post, $mentor);

        $this->assertSame(
            (int) $post->arrangement_version,
            (int) DB::table('peer_learning_matches')->where('id', $match->id)->value('confirmed_arrangement_version')
        );

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
                'match_ids' => [$match->id],
                'scheduled_at' => $this->date(11).'T10:00:00+06:30',
                'duration_minutes' => 60,
                'mode' => 'online',
            ])
            ->assertStatus(201);

        $bookingId = (int) DB::table('mentoring_bookings')->where('peer_learning_match_id', $match->id)->value('id');

        $this->actingAs($learner, 'sanctum')
            ->postJson("/api/v1/peer-learning/bookings/{$bookingId}/reject")
            ->assertOk();

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
                'match_ids' => [$match->id],
                'scheduled_at' => $this->date(12).'T10:00:00+06:30',
                'duration_minutes' => 60,
                'mode' => 'online',
            ])
            ->assertStatus(201);
    }

    public function test_resuming_restores_normal_request_intake(): void
    {
        [$mentor, $post] = $this->publishedPost();
        $learner = $this->student();

        $this->pause($post, $mentor);

        $this->actingAs($learner, 'sanctum')
            ->postJson("/api/v1/mentors/posts/{$post->id}/requests", ['message' => 'Paused'])
            ->assertStatus(409);

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/mentor/posts/{$post->id}/resume")
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->actingAs($learner, 'sanctum')
            ->postJson("/api/v1/mentors/posts/{$post->id}/requests", ['message' => 'Resumed'])
            ->assertStatus(201);

        $this->assertSame(1, PeerLearningMatch::query()->where('mentor_post_id', $post->id)->count());
    }

    // --- Legacy archived compatibility -------------------------------------

    public function test_an_existing_accepted_learner_can_still_receive_a_session_on_an_archived_post(): void
    {
        [$mentor, $post] = $this->archivedWith($this->student(), 'accepted', $this->date(10), $this->date(20));

        $match = PeerLearningMatch::query()->where('mentor_post_id', $post->id)->firstOrFail();

        $this->actingAs($mentor, 'sanctum')
            ->getJson("/api/v1/peer-learning/posts/{$post->id}/available-matches")
            ->assertOk()
            ->assertJsonPath('data.0.id', $match->id);

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
                'match_ids' => [$match->id],
                'scheduled_at' => $this->date(11).'T10:00:00+06:30',
                'duration_minutes' => 60,
                'mode' => 'online',
            ])
            ->assertStatus(201);

        // The archive is not undone and no new match was created.
        $this->assertDatabaseHas('mentor_posts', ['id' => $post->id, 'status' => 'archived']);
        $this->assertSame(1, PeerLearningMatch::query()->where('mentor_post_id', $post->id)->count());
    }

    public function test_an_archived_post_still_blocks_new_requests_and_pending_acceptance(): void
    {
        [$mentor, $post] = $this->archivedWith($this->student(), 'pending', $this->date(10), $this->date(20));
        $pending = PeerLearningMatch::query()->where('mentor_post_id', $post->id)->firstOrFail();
        $learner = $this->student();

        $this->actingAs($learner, 'sanctum')
            ->postJson("/api/v1/mentors/posts/{$post->id}/requests", ['message' => 'Too late'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_unavailable');

        $request = $this->learningRequest($learner, 'open');

        $this->actingAs($learner, 'sanctum')
            ->postJson("/api/v1/peer-learning/requests/{$request}/matches", ['mentor_post_id' => $post->id])
            ->assertStatus(409);

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$pending->id}/accept")
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_archived');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $pending->id, 'status' => 'pending']);
        $this->assertSame(1, PeerLearningMatch::query()->where('mentor_post_id', $post->id)->count());
    }

    public function test_a_pending_match_on_an_archived_post_can_still_be_rejected_or_cancelled(): void
    {
        [$mentor, $post] = $this->archivedWith($this->student(), 'pending', $this->date(10), $this->date(20));
        $first = PeerLearningMatch::query()->where('mentor_post_id', $post->id)->firstOrFail();

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$first->id}/reject")
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $second = $this->match($post, $this->student(), 'pending');

        $this->actingAs($second->peerLearningRequest->learner, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$second->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    }

    public function test_expired_legacy_availability_prevents_scheduling_and_explains_it(): void
    {
        [$mentor, $post] = $this->archivedWith(
            $this->student(),
            'accepted',
            $this->date(-30),
            $this->date(-20)
        );
        $match = PeerLearningMatch::query()->with('peerLearningRequest')->where('mentor_post_id', $post->id)->firstOrFail();
        $learner = $match->peerLearningRequest->learner;

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
                'match_ids' => [$match->id],
                'scheduled_at' => $this->date(-10).'T10:00:00+06:30',
                'duration_minutes' => 60,
                'mode' => 'online',
            ])
            ->assertStatus(409);

        // No past-time or expired-availability bypass was introduced.
        $this->assertSame(0, DB::table('mentoring_bookings')->count());

        $this->actingAs($learner, 'sanctum')
            ->getJson('/api/v1/peer-learning/my-matches')
            ->assertOk()
            ->assertJsonPath('data.0.archived_availability_expired', true)
            ->assertJsonPath('data.0.mentor_post.status', 'archived');
    }

    public function test_a_learner_can_cancel_an_unschedulable_legacy_archived_match(): void
    {
        [$mentor, $post] = $this->archivedWith(
            $this->student(),
            'accepted',
            $this->date(-30),
            $this->date(-20)
        );
        $match = PeerLearningMatch::query()->with('peerLearningRequest')->where('mentor_post_id', $post->id)->firstOrFail();
        $learner = $match->peerLearningRequest->learner;

        $this->actingAs($learner, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'cancelled']);
        $this->assertSame(0, $this->occupiedCount($post));
        // The archived post itself is untouched.
        $this->assertDatabaseHas('mentor_posts', ['id' => $post->id, 'status' => 'archived']);
    }

    public function test_an_existing_confirmed_booking_on_an_archived_post_remains_usable(): void
    {
        [$mentor, $post] = $this->archivedWith($this->student(), 'accepted', $this->date(10), $this->date(20));
        $match = PeerLearningMatch::query()->where('mentor_post_id', $post->id)->firstOrFail();
        $booking = $this->booking($post, $match, 'confirmed', 'https://meet.google.com/original-link');

        // The mentor can still see and complete the session.
        $this->actingAs($mentor, 'sanctum')
            ->getJson("/api/v1/peer-learning/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.location_or_link', 'https://meet.google.com/original-link');

        // Archiving never rewrites the meeting details of an existing booking.
        $this->assertSame(
            'https://meet.google.com/original-link',
            (string) DB::table('mentoring_bookings')->where('id', $booking->id)->value('location_or_link')
        );
        $this->assertSame(
            (string) $booking->getRawOriginal('scheduled_at'),
            (string) DB::table('mentoring_bookings')->where('id', $booking->id)->value('scheduled_at')
        );
    }

    // --- Existing booking protection on paused and archived posts -----------

    public function test_confirm_decline_cancel_and_complete_work_regardless_of_post_status(): void
    {
        foreach (['paused', 'archived'] as $status) {
            [$mentor, $post] = $this->publishedPost(maxParticipants: 3, title: "Booking flow {$status}");
            $learner = $this->student();
            $match = $this->match($post, $learner, 'accepted');
            $this->setPostStatus($post, $status);

            $booking = $this->booking($post, $match, 'pending');

            $this->actingAs($learner, 'sanctum')
                ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")
                ->assertOk()
                ->assertJsonPath('data.status', 'confirmed');

            // Move past the session so the scheduler completes it. Completing
            // is about elapsed time, never about the post's lifecycle state.
            CarbonImmutable::setTestNow(
                CarbonImmutable::parse($this->date(12).'T23:00:00', 'Asia/Yangon')
            );

            $this->artisan('mentoring-bookings:complete-elapsed')->assertExitCode(0);

            $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'completed']);
            $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'completed']);

            CarbonImmutable::setTestNow();
        }
    }

    public function test_automatic_completion_ignores_post_status(): void
    {
        foreach (['draft', 'published', 'paused', 'archived'] as $status) {
            [$mentor, $post] = $this->publishedPost(maxParticipants: 1, title: "Auto {$status}");
            $match = $this->match($post, $this->student(), 'accepted');
            $booking = $this->booking($post, $match, 'confirmed');
            $this->setPostStatus($post, $status);

            CarbonImmutable::setTestNow(
                CarbonImmutable::parse($this->date(12).'T23:00:00', 'Asia/Yangon')
            );

            $this->artisan('mentoring-bookings:complete-elapsed')->assertExitCode(0);

            $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'completed']);
            $this->assertDatabaseHas('peer_learning_matches', ['id' => $match->id, 'status' => 'completed']);
        }

        CarbonImmutable::setTestNow();
    }

    public function test_cancelling_one_group_participant_leaves_the_others_untouched_on_a_paused_post(): void
    {
        [$mentor, $post] = $this->publishedPost(maxParticipants: 5);
        $rows = [];

        foreach (range(1, 3) as $index) {
            $learner = $this->student();
            $match = $this->match($post, $learner, 'accepted');
            $rows[$index] = ['match' => $match, 'booking' => $this->booking($post, $match, 'confirmed')];
        }

        $this->pause($post, $mentor);

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/bookings/{$rows[2]['booking']->id}/cancel")
            ->assertOk();

        $this->assertSame(2, $this->occupiedCount($post));
        $this->assertDatabaseHas('peer_learning_matches', ['id' => $rows[2]['match']->id, 'status' => 'cancelled']);

        foreach ([1, 3] as $index) {
            $this->assertDatabaseHas('mentoring_bookings', ['id' => $rows[$index]['booking']->id, 'status' => 'confirmed']);
            $this->assertDatabaseHas('peer_learning_matches', ['id' => $rows[$index]['match']->id, 'status' => 'accepted']);
        }
    }

    public function test_arrangement_reconfirmation_still_works_on_a_paused_post(): void
    {
        [$mentor, $post] = $this->publishedPost(maxParticipants: 3);
        $match = $this->match($post, $this->student(), 'accepted');

        // A real availability change bumps the version, so the learner must
        // reconfirm. A paused post must not block that acknowledgement.
        $this->pause($post, $mentor);

        $post->arrangement_version = (int) $post->arrangement_version + 1;
        $post->save();

        $this->actingAs($match->peerLearningRequest->learner, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/confirm-changes", [
                'arrangement_version' => (int) $post->arrangement_version,
            ])
            ->assertOk();

        $this->assertSame(
            (int) $post->arrangement_version,
            (int) DB::table('peer_learning_matches')->where('id', $match->id)->value('confirmed_arrangement_version')
        );
    }

    public function test_expiration_waits_for_the_last_window_and_rejects_pending_matches_once(): void
    {
        $endsAt = CarbonImmutable::parse('2026-04-21 12:00:00', 'Asia/Yangon');
        $this->travelTo($endsAt->subDays(20));
        [$mentor, $post] = $this->publishedPost();
        $post->availabilities()->create([
            'mentor_profile_id' => $post->mentor_profile_id,
            'start_date' => '2026-04-05',
            'end_date' => '2026-04-06',
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
            'is_default' => false,
        ]);
        $learner = $this->student();
        $pending = $this->match($post, $learner, 'pending');

        $this->travelTo($endsAt->subSecond());
        $this->artisan('mentor-posts:pause-expired')->assertSuccessful();
        $this->assertSame('published', $post->fresh()->status);
        $this->assertSame('pending', $pending->fresh()->status);

        $this->travelTo($endsAt);
        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$pending->id}/accept")
            ->assertJsonPath('code', 'mentor_post_unavailable');
        $this->artisan('mentor-posts:pause-expired')->assertSuccessful();
        $this->artisan('mentor-posts:pause-expired')->assertSuccessful();

        $this->getJson("/api/v1/mentor/posts/{$post->id}")->assertOk()
            ->assertJsonPath('data.status', 'archived')
            ->assertJsonPath('data.availability_expired', true)
            ->assertJsonPath('data.availability_expired_at', $endsAt->toISOString());
        $this->getJson('/api/v1/peer-learning/incoming-requests')->assertOk()->assertJsonPath('data', []);
        $this->assertSame('rejected', $pending->fresh()->status);
        $this->assertSame('open', $pending->peerLearningRequest->fresh()->status);
        $this->assertSame(0, $this->occupiedCount($post));
        $this->assertSame(1, $learner->notifications()->where('data->event', 'peer_learning.mentor_request_expired')->count());
    }

    public function test_expiration_rejects_every_unresolved_state_immediately_and_preserves_confirmed_history(): void
    {
        $endsAt = CarbonImmutable::parse('2026-04-21 12:00:00', 'Asia/Yangon');
        $this->travelTo($endsAt->subDays(20));
        [$mentor, $post] = $this->publishedPost(maxParticipants: 5);
        $pendingRequest = $this->match($post, $this->student(), 'pending');
        $unscheduled = $this->match($post, $this->student(), 'accepted');
        $unscheduled->peerLearningRequest->update(['status' => 'matched']);
        $unconfirmed = $this->match($post, $this->student(), 'accepted');
        $unconfirmed->peerLearningRequest->update(['status' => 'matched', 'source' => 'direct']);
        $pending = $this->booking($post, $unconfirmed, 'pending');
        $declined = $this->booking($post, $unscheduled, 'rejected');
        $confirmedMatch = $this->match($post, $this->student(), 'accepted');
        $confirmed = $this->booking($post, $confirmedMatch, 'confirmed');
        $confirmed->update(['scheduled_at' => $endsAt->addDays(8)->utc()]);
        $confirmedBefore = $confirmed->fresh()->getAttributes();
        $completedMatch = $this->match($post, $this->student(), 'completed');
        $completed = $this->booking($post, $completedMatch, 'completed');
        $completedBefore = $completed->fresh()->getAttributes();

        $this->travelTo($endsAt->subSecond());
        $this->artisan('mentor-posts:pause-expired')->assertSuccessful();
        $this->assertSame('published', $post->fresh()->status);
        $this->assertSame('pending', $pendingRequest->fresh()->status);
        $this->assertSame('accepted', $unconfirmed->fresh()->status);
        $this->assertSame('pending', $pending->fresh()->status);

        $this->travelTo($endsAt);
        $this->artisan('mentor-posts:pause-expired')->assertSuccessful();
        $this->artisan('mentor-posts:pause-expired')->assertSuccessful();

        $this->actingAs($mentor, 'sanctum')
            ->getJson('/api/v1/peer-learning/mentor/accepted-matches')->assertOk()->assertJsonPath('data', []);
        $this->assertSame('archived', $post->fresh()->status);
        $this->assertSame('rejected', $pendingRequest->fresh()->status);
        $this->assertSame('rejected', $unscheduled->fresh()->status);
        $this->assertSame('rejected', $unconfirmed->fresh()->status);
        $this->assertSame('open', $unscheduled->peerLearningRequest->fresh()->status);
        $this->assertSame('closed', $unconfirmed->peerLearningRequest->fresh()->status);
        $this->assertSame('rejected', $pending->fresh()->status);
        $this->assertSame('rejected', $declined->fresh()->status);
        $this->assertSame('accepted', $confirmedMatch->fresh()->status);
        $this->assertSame($confirmedBefore, $confirmed->fresh()->getAttributes());
        $this->assertSame('completed', $completedMatch->fresh()->status);
        $this->assertSame($completedBefore, $completed->fresh()->getAttributes());
        $this->assertSame(2, $this->occupiedCount($post));
        $this->assertDatabaseCount('peer_learning_requests', 5);
        $this->assertDatabaseCount('peer_learning_matches', 5);
        $this->assertDatabaseCount('mentoring_bookings', 4);
        $this->assertSame(1, DB::table('notifications')->where('data->event', 'peer_learning.mentor_request_expired')->count());
        $this->assertSame(2, DB::table('notifications')->where('data->event', 'peer_learning.mentor_acceptance_expired')->count());
        $message = DB::table('notifications')->whereIn('data->event', [
            'peer_learning.mentor_request_expired',
            'peer_learning.mentor_acceptance_expired',
        ])->value('data->message');
        $this->assertStringContainsString('expired and is now archived', $message);
    }

    public function test_archived_post_with_completed_history_cannot_be_deleted(): void
    {
        [$mentor, $post] = $this->archivedWith($this->student(), 'completed', '2026-04-11', '2026-04-21');
        $match = $post->peerLearningMatches()->sole();
        $booking = $this->booking($post, $match, 'completed');

        $this->actingAs($mentor, 'sanctum')->getJson('/api/v1/mentor/posts')
            ->assertOk()
            ->assertJsonPath('data.0.can_delete', false);

        $this->actingAs($mentor, 'sanctum')->deleteJson("/api/v1/mentor/posts/{$post->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_has_history');

        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'completed']);
        $this->assertDatabaseHas('mentor_posts', ['id' => $post->id, 'status' => 'archived']);
    }

    public function test_availability_repair_after_expiration_archives_and_rejects_the_acceptance(): void
    {
        $endsAt = CarbonImmutable::parse('2026-04-21 12:00:00', 'Asia/Yangon');
        $this->travelTo($endsAt->subDays(20));
        [$mentor, $post] = $this->publishedPost();
        $accepted = $this->match($post, $this->student(), 'accepted');

        $this->travelTo($endsAt);
        $this->artisan('mentor-posts:pause-expired')->assertSuccessful();

        $this->travelTo($endsAt->addSecond());
        $this->extendAvailabilityFor($post, $mentor, '2026-05-01')->assertConflict();
        $this->getJson('/api/v1/peer-learning/mentor/accepted-matches')->assertOk()
            ->assertJsonPath('data', []);
        $this->assertSame('archived', $post->fresh()->status);
        $this->assertSame('rejected', $accepted->fresh()->status);
        $this->assertSame(0, $this->occupiedCount($post));
    }

    public function test_late_extension_cannot_rescue_an_acceptance_before_the_scheduler_runs(): void
    {
        $endsAt = CarbonImmutable::parse('2026-04-21 12:00:00', 'Asia/Yangon');
        $this->travelTo($endsAt->subDays(20));
        [$mentor, $post] = $this->publishedPost();
        $learner = $this->student();
        $accepted = $this->match($post, $learner, 'accepted');
        $accepted->peerLearningRequest->update(['status' => 'matched', 'source' => 'direct']);

        $this->travelTo($endsAt->addSecond());
        $this->extendAvailabilityFor($post, $mentor, '2026-05-01')->assertConflict();
        $this->assertSame('archived', $post->fresh()->status);
        $this->assertSame('rejected', $accepted->fresh()->status);
        $this->getJson('/api/v1/peer-learning/mentor/accepted-matches')->assertOk()->assertJsonPath('data', []);
        $this->assertSame('closed', $accepted->peerLearningRequest->fresh()->status);
    }

    public function test_manual_pause_and_archive_remain_distinct_from_expired_availability(): void
    {
        $endsAt = CarbonImmutable::parse('2026-04-21 12:00:00', 'Asia/Yangon');
        $this->travelTo($endsAt->subDays(20));
        [$mentor, $paused] = $this->publishedPost();
        $this->pause($paused, $mentor);
        $pending = $this->match($paused, $this->student(), 'pending');
        [, $archived] = $this->archivedWith($this->student(), 'accepted', '2026-04-11', '2026-04-21');
        $legacyAcceptance = $archived->peerLearningMatches()->sole();

        $this->travelTo($endsAt->subDay());
        $this->artisan('mentor-posts:pause-expired')->assertSuccessful();
        $this->assertNull($paused->fresh()->availability_expired_at);
        $this->assertNull($archived->fresh()->availability_expired_at);
        $this->assertSame('pending', $pending->fresh()->status);
        $this->assertSame('accepted', $legacyAcceptance->fresh()->status);

        $this->travelTo($endsAt);
        $this->artisan('mentor-posts:pause-expired')->assertSuccessful();
        $this->assertSame('rejected', $pending->fresh()->status);
        $this->assertSame('archived', $paused->fresh()->status);
        $this->assertSame('accepted', $legacyAcceptance->fresh()->status);
        $this->assertSame('archived', $archived->fresh()->status);
    }

    public function test_expiration_rolls_back_when_a_notification_cannot_be_persisted(): void
    {
        $endsAt = CarbonImmutable::parse('2026-04-21 12:00:00', 'Asia/Yangon');
        $this->travelTo($endsAt->subDays(20));
        [, $post] = $this->publishedPost();
        $pending = $this->match($post, $this->student(), 'pending');

        $this->travelTo($endsAt);
        DB::unprepared("CREATE TRIGGER fail_notification BEFORE INSERT ON notifications BEGIN SELECT RAISE(ABORT, 'test notification failure'); END");

        try {
            app(MentorPostExpirationService::class)->processExpiredPosts();
            $this->fail('The expiration transaction should fail when its notification cannot be saved.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('test notification failure', $exception->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER fail_notification');
        }

        $this->assertSame('published', $post->fresh()->status);
        $this->assertNull($post->fresh()->availability_expired_at);
        $this->assertSame('pending', $pending->fresh()->status);
        $this->assertDatabaseCount('notifications', 0);

        $this->artisan('mentor-posts:pause-expired')->assertSuccessful();
        $this->assertSame('rejected', $pending->fresh()->status);
        $this->assertDatabaseCount('notifications', 1);
    }

    // --- Edit restriction & archive count regression (SQLite :memory:) -----

    public function test_pending_booking_blocks_editing_the_post(): void
    {
        [$mentor, $post] = $this->publishedPost(maxParticipants: 2);
        $match = $this->match($post, $this->student(), 'accepted');
        $this->booking($post, $match, 'pending');

        $this->actingAs($mentor, 'sanctum')
            ->getJson("/api/v1/mentor/posts/{$post->id}")
            ->assertOk()
            ->assertJsonPath('data.has_active_booking', true);

        $this->actingAs($mentor, 'sanctum')
            ->patchJson("/api/v1/mentor/posts/{$post->id}", ['title' => 'Blocked'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_has_active_booking');

        $this->assertDatabaseHas('mentor_posts', ['id' => $post->id, 'title' => 'Mentor session']);
    }

    public function test_confirmed_booking_blocks_editing_the_post(): void
    {
        [$mentor, $post] = $this->publishedPost(maxParticipants: 2);
        $match = $this->match($post, $this->student(), 'accepted');
        $this->booking($post, $match, 'confirmed');

        $this->actingAs($mentor, 'sanctum')
            ->patchJson("/api/v1/mentor/posts/{$post->id}", ['title' => 'Blocked'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'mentor_post_has_active_booking');
    }

    public function test_historical_bookings_do_not_block_editing(): void
    {
        [$mentor, $post] = $this->publishedPost(maxParticipants: 3);

        foreach (['completed', 'rejected', 'cancelled'] as $status) {
            $match = $this->match($post, $this->student(), 'accepted');
            $this->booking($post, $match, $status);
        }

        $this->actingAs($mentor, 'sanctum')
            ->getJson("/api/v1/mentor/posts/{$post->id}")
            ->assertOk()
            ->assertJsonPath('data.has_active_booking', false);

        $this->actingAs($mentor, 'sanctum')
            ->patchJson("/api/v1/mentor/posts/{$post->id}", ['title' => 'History only'])
            ->assertOk()
            ->assertJsonPath('data.title', 'History only');
    }

    public function test_archive_count_does_not_count_active_booked_learner_as_awaiting_session(): void
    {
        [$mentor, $post] = $this->publishedPost(maxParticipants: 3);
        $booked = $this->match($post, $this->student(), 'accepted');
        $this->booking($post, $booked, 'confirmed');
        $awaiting = $this->match($post, $this->student(), 'accepted');

        $this->actingAs($mentor, 'sanctum')
            ->getJson("/api/v1/mentor/posts/{$post->id}")
            ->assertOk()
            ->assertJsonPath('data.archive_blockers.accepted_matches', 1)
            ->assertJsonPath('data.archive_blockers.confirmed_bookings', 1)
            ->assertJsonPath('data.archive_blockers.total', 2);

        // The awaiting-session list matches the same rule: only the learner
        // without an active booking is listed as awaiting a session.
        $this->actingAs($mentor, 'sanctum')
            ->getJson('/api/v1/peer-learning/mentor/accepted-matches')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $awaiting->id);

        $this->assertSame('accepted', $awaiting->fresh()->status);
        $this->assertSame('accepted', $booked->fresh()->status);
    }

    public function test_expired_unresolved_pending_booking_is_rejected_and_post_archived(): void
    {
        $endsAt = CarbonImmutable::parse('2026-04-21 12:00:00', 'Asia/Yangon');
        $this->travelTo($endsAt->subDays(20));
        [$mentor, $post] = $this->publishedPost(maxParticipants: 2);
        $match = $this->match($post, $this->student(), 'accepted');
        $booking = $this->booking($post, $match, 'pending');

        // The unresolved proposal is rejected as soon as the availability expires.
        $this->travelTo($endsAt);
        $this->artisan('mentor-posts:pause-expired')->assertSuccessful();
        $this->assertDatabaseHas('mentoring_bookings', ['id' => $booking->id, 'status' => 'rejected']);
        $this->assertSame('rejected', $match->fresh()->status);
        $this->assertSame('archived', $post->fresh()->status);
    }

    private function extendAvailabilityFor(MentorPost $post, User $mentor, string $date): TestResponse
    {
        return $this->actingAs($mentor, 'sanctum')->patchJson("/api/v1/mentor/posts/{$post->id}", [
            'availability_slots' => [[
                'id' => $post->availabilities()->sole()->id,
                'start_date' => $date,
                'end_date' => $date,
                'start_time' => '09:00',
                'end_time' => '12:00',
            ]],
        ]);
    }

    // --- Fixtures -----------------------------------------------------------

    /**
     * @return array{0: User, 1: MentorPost}
     */
    private function publishedPost(
        int $maxParticipants = 1,
        string $title = 'Mentor session'
    ): array {
        $mentor = $this->student();
        $profile = MentorProfile::query()->create([
            'user_id' => $mentor->id,
            'introduction' => 'Intro',
            'experience' => 'Experience',
            'is_active' => true,
        ]);

        $post = MentorPost::query()->create([
            'mentor_profile_id' => $profile->id,
            'subject_offering_id' => $this->subjectOfferingId,
            'custom_topic_id' => null,
            'title' => $title,
            'description' => 'A practical learning session.',
            'teaching_mode' => 'online',
            'meeting_platform' => 'Google Meet',
            'meeting_url' => 'https://meet.google.com/example',
            'campus_location_id' => null,
            'status' => 'published',
            'max_participants' => $maxParticipants,
        ]);

        Availability::query()->create([
            'mentor_profile_id' => $profile->id,
            'mentor_post_id' => $post->id,
            'start_date' => $this->date(10),
            'end_date' => $this->date(20),
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'is_default' => false,
            'day_of_week' => null,
        ]);

        // Refresh so the database defaults (arrangement_version, status) are
        // actually present on the instance. Matches snapshot the version they
        // were created against, so a null default here would make every fixture
        // look like it needs reconfirmation.
        return [$mentor, $post->refresh()];
    }

    /**
     * A second, empty post owned by an existing mentor. Used to prove the
     * owner resource reports zero blockers for a post with no commitments.
     */
    private function secondPostFor(User $mentor): MentorPost
    {
        $profile = $mentor->mentorProfile ?? MentorProfile::query()->create([
            'user_id' => $mentor->id,
            'introduction' => 'Intro',
            'experience' => 'Experience',
            'is_active' => true,
        ]);

        return MentorPost::query()->create([
            'mentor_profile_id' => $profile->id,
            'subject_offering_id' => $this->subjectOfferingId,
            'custom_topic_id' => null,
            'title' => 'Untouched post',
            'description' => 'No commitments here.',
            'teaching_mode' => 'online',
            'meeting_platform' => 'Google Meet',
            'meeting_url' => 'https://meet.google.com/example',
            'campus_location_id' => null,
            'status' => 'published',
            'max_participants' => 1,
        ]);
    }

    private function pause(MentorPost $post, User $mentor): MentorPost
    {
        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/mentor/posts/{$post->id}/pause")
            ->assertOk();

        return $post->fresh();
    }

    /**
     * A post that is already archived, with one learner match in the given
     * state. Availability is written directly because an archived post must
     * never go through the publish validation path.
     *
     * @return array{0: User, 1: MentorPost}
     */
    private function archivedWith(
        User $learner,
        string $matchStatus,
        string $startDate,
        string $endDate
    ): array {
        [$mentor, $post] = $this->publishedPost();

        $post->availabilities()->update([
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);

        $this->setPostStatus($post, 'archived');
        $this->match($post, $learner, $matchStatus);

        return [$mentor, $post->fresh()];
    }

    private function setPostStatus(MentorPost $post, string $status): void
    {
        DB::table('mentor_posts')->where('id', $post->id)->update(['status' => $status]);
    }

    private function match(MentorPost $post, User $learner, string $status): PeerLearningMatch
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
            'status' => $status,
            'confirmed_arrangement_version' => (int) $post->arrangement_version,
        ]);
    }

    private function learningRequest(User $learner, string $status): int
    {
        return (int) PeerLearningRequest::query()->create([
            'learner_id' => $learner->id,
            'subject_offering_id' => $this->subjectOfferingId,
            'title' => 'Learning request',
            'description' => 'I need help with this topic.',
            'preferred_mode' => 'either',
            'status' => $status,
            'source' => 'feed',
        ])->id;
    }

    private function booking(
        MentorPost $post,
        PeerLearningMatch $match,
        string $status,
        ?string $locationOrLink = null
    ): MentoringBooking {
        return MentoringBooking::query()->create([
            'peer_learning_match_id' => $match->id,
            'scheduled_at' => CarbonImmutable::parse($this->date(11).'T10:00:00', 'Asia/Yangon')->utc(),
            'duration_minutes' => 60,
            'mode' => 'online',
            'location_or_link' => $locationOrLink ?? 'https://meet.google.com/example',
            'notes' => null,
            'status' => $status,
        ]);
    }

    private function occupiedCount(MentorPost $post): int
    {
        return app(PeerLearningMatchRepositoryInterface::class)
            ->occupiedParticipantCount((int) $post->id);
    }

    private function assertPostStillArchivable(MentorPost $post): void
    {
        $this->assertDatabaseHas('mentor_posts', [
            'id' => $post->id,
            'status' => 'published',
        ]);
    }

    private function date(int $daysFromNow): string
    {
        return CarbonImmutable::now('Asia/Yangon')->addDays($daysFromNow)->toDateString();
    }

    private function student(): User
    {
        return User::factory()->create(['role' => 'student', 'status' => 'active']);
    }

    private function createSubjectOffering(): int
    {
        $subjectId = DB::table('subjects')->insertGetId([
            'subject_name' => 'Mathematics',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('subject_offerings')->insertGetId([
            'subject_id' => $subjectId,
            'created_at' => now(),
            'updated_at' => now(),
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

        Schema::create('student_profiles', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('avatar_url')->nullable();
            $table->timestamps();
            $table->text('bio')->nullable();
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
        $addArrangementVersion = require database_path('migrations/2026_12_01_000001_add_arrangement_version_to_mentor_posts_table.php');
        $addArrangementVersion->up();
        $addMaxParticipants = require database_path('migrations/2026_11_18_000001_add_max_participants_to_mentor_posts_table.php');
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
