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
use App\Services\Mentor\MentorPostArrangement;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Checkpoint C: version-based arrangement reconfirmation.
 *
 * A mentor may edit a post freely; only a MEANINGFUL arrangement change bumps
 * the version and asks live learners to acknowledge it.
 */
class ArrangementReconfirmationTest extends TestCase
{
    private const POSTS = '/api/v1/mentor/posts';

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

    // --- Version semantics ------------------------------------------------

    public function test_cosmetic_edits_do_not_increment_the_arrangement_version(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();

        $this->assertSame(1, $this->versionOf($post));

        $this->patchPost($mentor, $post, ['title' => 'A better title'])->assertOk();
        $this->patchPost($mentor, $post, ['description' => 'Reworded description.'])->assertOk();

        $this->assertSame(1, $this->versionOf($post));
    }

    public function test_capacity_changes_do_not_increment_the_version(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot(['max_participants' => 3]);

        $this->patchPost($mentor, $post, ['max_participants' => 5])->assertOk();

        $this->assertSame(1, $this->versionOf($post));
    }

    public function test_meaningful_edit_increments_the_version_exactly_once(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $slot = $post->availabilities()->firstOrFail();

        $this->patchPost($mentor, $post, [
            'title' => 'Edited while moving the slot',
            'availability_slots' => [
                array_merge(['id' => $slot->id], $this->slot(10, '14:00', '16:00')),
            ],
        ])->assertOk();

        // One edit, several changed things, one increment.
        $this->assertSame(2, $this->versionOf($post));
    }

    public function test_equivalent_availability_payload_does_not_increment_the_version(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();

        $slot = $post->availabilities()->firstOrFail();

        // Same window, re-sent in the same shape.
        $this->patchPost($mentor, $post, [
            'availability_slots' => [
                array_merge(['id' => $slot->id], $this->slot(10, '10:00', '11:00')),
            ],
        ])->assertOk();

        $this->assertSame(1, $this->versionOf($post));
    }

    public function test_failed_edit_leaves_version_and_snapshots_unchanged(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $match = $this->acceptedMatch($post, $this->student());
        $before = $match->fresh()->confirmed_arrangement_version;

        // Missing required field -> validation rejection.
        $this->patchPost($mentor, $post, ['title' => ''])->assertUnprocessable();

        $this->assertSame(1, $this->versionOf($post));
        $this->assertSame($before, $match->fresh()->confirmed_arrangement_version);
    }

    // --- Learner reconfirmation -------------------------------------------

    public function test_pending_and_accepted_learners_require_reconfirmation(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $pending = $this->pendingMatch($post, $this->student());
        $accepted = $this->acceptedMatch($post, $this->student());

        $this->assertFalse($pending->fresh()->requiresReconfirmation());
        $this->assertFalse($accepted->fresh()->requiresReconfirmation());

        $this->moveSlot($mentor, $post);

        $this->assertTrue($pending->fresh()->requiresReconfirmation());
        $this->assertTrue($accepted->fresh()->requiresReconfirmation());
        // Status is untouched: confirmation state is separate.
        $this->assertSame('pending', $pending->fresh()->status);
        $this->assertSame('accepted', $accepted->fresh()->status);
    }

    public function test_historical_matches_do_not_require_reconfirmation(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();

        $rows = [];
        foreach (['rejected', 'cancelled', 'completed'] as $status) {
            $rows[$status] = $this->matchedWithStatus($post, $this->student(), $status);
        }

        $this->moveSlot($mentor, $post);

        foreach ($rows as $status => $match) {
            $this->assertFalse(
                $match->fresh()->requiresReconfirmation(),
                "A {$status} match must never require reconfirmation."
            );
        }
    }

    public function test_two_learners_confirm_the_same_version_independently(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $firstLearner = $this->student();
        $secondLearner = $this->student();
        $first = $this->acceptedMatch($post, $firstLearner);
        $second = $this->acceptedMatch($post, $secondLearner);

        $this->moveSlot($mentor, $post);

        $this->confirm($firstLearner, $first, 2)->assertOk();
        $this->assertFalse($first->fresh()->requiresReconfirmation());
        // The other learner is unaffected by the first one's action.
        $this->assertTrue($second->fresh()->requiresReconfirmation());

        $this->confirm($secondLearner, $second, 2)->assertOk();
        $this->assertFalse($second->fresh()->requiresReconfirmation());
    }

    public function test_confirmation_preserves_pending_and_accepted_status(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $pendingLearner = $this->student();
        $acceptedLearner = $this->student();
        $pending = $this->pendingMatch($post, $pendingLearner);
        $accepted = $this->acceptedMatch($post, $acceptedLearner);

        $this->moveSlot($mentor, $post);
        $capacityBefore = $this->occupiedCount($post);

        $this->confirm($pendingLearner, $pending, 2)->assertOk();
        $this->confirm($acceptedLearner, $accepted, 2)->assertOk();

        $this->assertSame('pending', $pending->fresh()->status);
        $this->assertSame('accepted', $accepted->fresh()->status);
        // Confirming never reserves capacity again.
        $this->assertSame($capacityBefore, $this->occupiedCount($post));
    }

    public function test_stale_version_confirmation_is_rejected(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        $this->moveSlot($mentor, $post);   // -> 2
        $this->moveSlot($mentor, $post, '16:00', '18:00'); // -> 3

        $this->confirm($learner, $match, 2)
            ->assertStatus(409)
            ->assertJsonPath('code', 'arrangement_version_stale');

        $this->assertTrue($match->fresh()->requiresReconfirmation());

        $this->confirm($learner, $match, 3)->assertOk();
        $this->assertFalse($match->fresh()->requiresReconfirmation());
    }

    public function test_duplicate_confirmation_is_safe(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $this->moveSlot($mentor, $post);

        $this->confirm($learner, $match, 2)->assertOk();
        $confirmedAt = $match->fresh()->arrangement_confirmed_at;

        $this->confirm($learner, $match, 2)->assertOk();

        // No second write and no state damage.
        $this->assertSame(
            $confirmedAt?->toIso8601String(),
            $match->fresh()->arrangement_confirmed_at?->toIso8601String()
        );
        $this->assertSame(2, $match->fresh()->confirmed_arrangement_version);
    }

    public function test_multiple_edits_preserve_the_last_acknowledged_snapshot(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        $this->moveSlot($mentor, $post);            // -> 2, learner confirms
        $this->confirm($learner, $match, 2)->assertOk();
        $acknowledged = $match->fresh()->confirmed_arrangement_snapshot;

        $this->moveSlot($mentor, $post, '16:00', '17:00'); // -> 3

        // The mentor editing again must not overwrite what the learner agreed to.
        $this->assertSame($acknowledged, $match->fresh()->confirmed_arrangement_snapshot);
        $this->assertSame(2, $match->fresh()->confirmed_arrangement_version);
        $this->assertTrue($match->fresh()->requiresReconfirmation());
    }

    public function test_new_matches_acknowledge_the_current_version(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $this->moveSlot($mentor, $post); // -> 2

        $match = $this->pendingMatch($post, $this->student());

        $this->assertSame(2, $match->fresh()->confirmed_arrangement_version);
        $this->assertFalse($match->fresh()->requiresReconfirmation());
    }

    public function test_unauthorized_users_cannot_confirm_another_learners_match(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $owner = $this->student();
        $intruder = $this->student();
        $match = $this->acceptedMatch($post, $owner);
        $this->moveSlot($mentor, $post);

        $this->confirm($intruder, $match, 2)->assertForbidden();
        $this->assertTrue($match->fresh()->requiresReconfirmation());
    }

    // --- Guards -----------------------------------------------------------

    public function test_mentor_acceptance_is_blocked_until_reconfirmation(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $learner = $this->student();
        $match = $this->pendingMatch($post, $learner);

        $this->moveSlot($mentor, $post);

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/accept")
            ->assertStatus(409)
            ->assertJsonPath('code', 'arrangement_confirmation_required');

        $this->confirm($learner, $match, 2)->assertOk();

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/accept")
            ->assertOk();
    }

    public function test_new_scheduling_is_blocked_until_reconfirmation(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        $this->moveSlot($mentor, $post);

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
                'match_ids' => [$match->id],
                'scheduled_at' => $this->date(11).'T14:00:00+06:30',
                'duration_minutes' => 60,
                'mode' => 'online',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'arrangement_confirmation_required');

        $this->confirm($learner, $match, 2)->assertOk();

        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
                'match_ids' => [$match->id],
                'scheduled_at' => $this->date(11).'T14:00:00+06:30',
                'duration_minutes' => 60,
                'mode' => 'online',
            ])
            ->assertStatus(201);
    }

    public function test_unconfirmed_learners_are_excluded_from_scheduling_candidates(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $confirmedLearner = $this->student();
        $unconfirmedLearner = $this->student();
        $confirmed = $this->acceptedMatch($post, $confirmedLearner);
        $unconfirmed = $this->acceptedMatch($post, $unconfirmedLearner);

        $this->moveSlot($mentor, $post);
        $this->confirm($confirmedLearner, $confirmed, 2)->assertOk();

        $response = $this->actingAs($mentor, 'sanctum')
            ->getJson("/api/v1/peer-learning/posts/{$post->id}/available-matches")
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($confirmed->id, $ids);
        $this->assertNotContains($unconfirmed->id, $ids);
    }

    // --- Booking protection -----------------------------------------------

    public function test_availability_change_is_refused_while_a_booking_is_active(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot(['max_participants' => 2]);
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $booking = $this->proposeAndConfirm($mentor, $match, $learner);
        $scheduledAt = $booking->fresh()->getRawOriginal('scheduled_at');

        // Moving the window would silently invalidate a session the learner will
        // attend, and this endpoint must never rewrite an existing booking.
        $slot = $post->availabilities()->firstOrFail();
        $this->patchPost($mentor, $post, [
            'availability_slots' => [
                array_merge(['id' => $slot->id], $this->slot(10, '14:00', '16:00')),
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['availability_slots']);

        // Nothing moved: the booking and the version are untouched.
        $this->assertSame($scheduledAt, $booking->fresh()->getRawOriginal('scheduled_at'));
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertSame(1, $this->versionOf($post));

        // The learner can still manage that booking.
        $this->actingAs($learner, 'sanctum')
            ->getJson("/api/v1/peer-learning/bookings/{$booking->id}")
            ->assertOk();
    }

    public function test_cosmetic_edit_is_allowed_while_a_booking_is_active(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot(['max_participants' => 2]);
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $this->proposeAndConfirm($mentor, $match, $learner);

        // A title change touches no arrangement, so the protection does not apply.
        $this->patchPost($mentor, $post, ['title' => 'Renamed post'])->assertOk();
        $this->assertSame(1, $this->versionOf($post));
    }

    public function test_cancellation_after_reconfirmation_still_releases_capacity(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        // No booking yet, so the arrangement may move and reconfirmation applies.
        $this->moveSlot($mentor, $post);
        $this->confirm($learner, $match, 2)->assertOk();

        $booking = $this->proposeAndConfirm($mentor, $match, $learner, $this->date(10).'T14:00:00+06:30');

        $this->actingAs($learner, 'sanctum')
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/cancel")
            ->assertOk();

        $this->assertSame(0, $this->occupiedCount($post));
        $this->assertSame('cancelled', $match->fresh()->status);
    }

    public function test_private_meeting_link_is_never_exposed_in_arrangement_payloads(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $this->moveSlot($mentor, $post);

        $response = $this->actingAs($learner, 'sanctum')
            ->getJson('/api/v1/peer-learning/my-matches')
            ->assertOk();

        $payload = json_encode($response->json());

        $this->assertStringNotContainsString('meet.google.com/example', (string) $payload);
    }

    public function test_meeting_link_only_change_bumps_the_version_but_never_exposes_the_link(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        $this->patchPost($mentor, $post, [
            'meeting_url' => 'https://meet.google.com/a-different-link',
        ])->assertOk();

        $this->assertSame(2, $this->versionOf($post));
        $this->assertTrue($match->fresh()->requiresReconfirmation());

        $response = $this->actingAs($learner, 'sanctum')
            ->getJson('/api/v1/peer-learning/my-matches')
            ->assertOk()
            ->assertJsonPath('data.0.requires_confirmation', true)
            ->assertJsonPath('data.0.current_arrangement.meeting_arrangements_changed', true);

        $payload = json_encode($response->json());
        $this->assertStringNotContainsString('a-different-link', (string) $payload);
        $this->assertStringNotContainsString('meet.google.com/example', (string) $payload);

        $snapshot = $match->fresh()->confirmed_arrangement_snapshot;
        $this->assertIsArray($snapshot);
        $this->assertArrayNotHasKey('meeting_url', $snapshot);
        $this->assertStringNotContainsString(
            'meet.google.com/example',
            (string) json_encode($snapshot)
        );
    }

    public function test_pending_learner_sees_reconfirmation_state_as_the_arrangement_changes(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $learner = $this->student();
        $pending = $this->pendingMatch($post, $learner);

        $this->actingAs($learner, 'sanctum')
            ->getJson('/api/v1/peer-learning/my-matches')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pending->id)
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.requires_confirmation', false);

        $this->moveSlot($mentor, $post);

        $this->actingAs($learner, 'sanctum')
            ->getJson('/api/v1/peer-learning/my-matches')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pending->id)
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.requires_confirmation', true);

        $this->confirm($learner, $pending, 2)->assertOk();

        $this->actingAs($learner, 'sanctum')
            ->getJson('/api/v1/peer-learning/my-matches')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pending->id)
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.requires_confirmation', false);
    }

    public function test_topic_cannot_change_while_commitments_exist(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $this->acceptedMatch($post, $this->student());

        $this->patchPost($mentor, $post, [
            'subject_offering_id' => null,
            'custom_topic_id' => $this->createCustomTopic($mentor),
        ])->assertUnprocessable()->assertJsonValidationErrors(['subject_offering_id']);
    }

    public function test_unchanged_official_subject_allows_availability_edit_with_pending_learner(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $pending = $this->pendingMatch($post, $this->student());
        $slot = $post->availabilities()->firstOrFail();

        // Mirrors the edit form: it re-sends the current official subject and an
        // explicitly empty custom-topic set while only the slot changes.
        $this->patchPost($mentor, $post, [
            'subject_offering_id' => $post->subject_offering_id,
            'custom_topic_id' => null,
            'custom_topic_ids' => [],
            'availability_slots' => [
                array_merge(['id' => $slot->id], $this->slot(10, '14:00', '16:00')),
            ],
        ])->assertOk();

        $this->assertSame(2, $this->versionOf($post));
        $this->assertTrue($pending->fresh()->requiresReconfirmation());
        $this->assertSame('14:00', substr((string) $slot->fresh()->start_time, 0, 5));
    }

    public function test_unchanged_official_subject_allows_availability_edit_with_accepted_learner(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $accepted = $this->acceptedMatch($post, $this->student());
        $slot = $post->availabilities()->firstOrFail();

        $this->patchPost($mentor, $post, [
            'subject_offering_id' => $post->subject_offering_id,
            'custom_topic_id' => null,
            'custom_topic_ids' => [],
            'availability_slots' => [
                array_merge(['id' => $slot->id], $this->slot(10, '14:00', '16:00')),
            ],
        ])->assertOk();

        $this->assertSame(2, $this->versionOf($post));
        $this->assertTrue($accepted->fresh()->requiresReconfirmation());
    }

    public function test_unchanged_official_subject_allows_title_and_description_edits(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $pending = $this->pendingMatch($post, $this->student());

        $this->patchPost($mentor, $post, [
            'subject_offering_id' => $post->subject_offering_id,
            'custom_topic_id' => null,
            'custom_topic_ids' => [],
            'title' => 'Updated title',
            'description' => 'Updated description.',
        ])->assertOk()
            ->assertJsonPath('data.title', 'Updated title')
            ->assertJsonPath('data.description', 'Updated description.');

        $this->assertSame(1, $this->versionOf($post));
        $this->assertFalse($pending->fresh()->requiresReconfirmation());
    }

    public function test_unchanged_multiple_custom_topics_allow_availability_edit(): void
    {
        [$mentor, $post, $topicIds] = $this->publishedCustomTopicPostWithSlot(['MySQL', 'Flutter']);
        $pending = $this->pendingMatch($post, $this->student());
        $slot = $post->availabilities()->firstOrFail();

        $this->patchPost($mentor, $post, [
            'subject_offering_id' => null,
            'custom_topic_id' => $topicIds[0],
            'custom_topic_ids' => $topicIds,
            'availability_slots' => [
                array_merge(['id' => $slot->id], $this->slot(10, '14:00', '16:00')),
            ],
        ])->assertOk()
            ->assertJsonCount(2, 'data.custom_topics');

        $this->assertSame(2, $this->versionOf($post));
        $this->assertTrue($pending->fresh()->requiresReconfirmation());
    }

    public function test_equivalent_topic_ids_as_strings_and_integers_are_not_changes(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $pending = $this->pendingMatch($post, $this->student());
        $slot = $post->availabilities()->firstOrFail();

        $this->patchPost($mentor, $post, [
            'subject_offering_id' => (string) $post->subject_offering_id,
            'custom_topic_id' => null,
            'custom_topic_ids' => [],
            'availability_slots' => [
                array_merge(['id' => $slot->id], $this->slot(10, '14:00', '16:00')),
            ],
        ])->assertOk();

        $this->assertSame(2, $this->versionOf($post));
        $this->assertTrue($pending->fresh()->requiresReconfirmation());

        [$customMentor, $customPost, $topicIds] = $this->publishedCustomTopicPostWithSlot(['MySQL', 'Flutter']);
        $customPending = $this->pendingMatch($customPost, $this->student());
        $customSlot = $customPost->availabilities()->firstOrFail();

        $this->patchPost($customMentor, $customPost, [
            'subject_offering_id' => null,
            'custom_topic_id' => (string) $topicIds[0],
            'custom_topic_ids' => array_map('strval', $topicIds),
            'availability_slots' => [
                array_merge(['id' => $customSlot->id], $this->slot(10, '14:00', '16:00')),
            ],
        ])->assertOk();

        $this->assertSame(2, $this->versionOf($customPost));
        $this->assertTrue($customPending->fresh()->requiresReconfirmation());
    }

    public function test_equivalent_custom_topic_ids_in_a_different_order_are_not_changes(): void
    {
        [$mentor, $post, $topicIds] = $this->publishedCustomTopicPostWithSlot(['MySQL', 'Flutter']);
        $pending = $this->pendingMatch($post, $this->student());
        $reordered = array_reverse($topicIds);

        $this->patchPost($mentor, $post, [
            'subject_offering_id' => null,
            'custom_topic_id' => $reordered[0],
            'custom_topic_ids' => $reordered,
        ])->assertOk();

        $this->assertSame(1, $this->versionOf($post));
        $this->assertFalse($pending->fresh()->requiresReconfirmation());
        $this->assertSame($topicIds[0], $post->fresh()->custom_topic_id);
        $this->assertEqualsCanonicalizing(
            $topicIds,
            $post->customTopics()->pluck('custom_topics.id')->map(fn ($id): int => (int) $id)->all()
        );
    }

    public function test_actual_official_subject_change_with_pending_learner_remains_blocked(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $pending = $this->pendingMatch($post, $this->student());
        $newSubjectOfferingId = $this->createSubjectOffering('Physics');

        $this->patchPost($mentor, $post, [
            'subject_offering_id' => $newSubjectOfferingId,
            'custom_topic_id' => null,
            'custom_topic_ids' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors(['subject_offering_id']);

        $this->assertSame(1, $this->versionOf($post));
        $this->assertFalse($pending->fresh()->requiresReconfirmation());
        $this->assertSame($this->subjectOfferingId, (int) $post->fresh()->subject_offering_id);
    }

    public function test_actual_custom_topic_change_with_accepted_learner_remains_blocked(): void
    {
        [$mentor, $post, $topicIds] = $this->publishedCustomTopicPostWithSlot(['MySQL']);
        $accepted = $this->acceptedMatch($post, $this->student());
        $newTopicId = $this->createCustomTopic($mentor, 'Laravel');

        $this->patchPost($mentor, $post, [
            'subject_offering_id' => null,
            'custom_topic_id' => $newTopicId,
            'custom_topic_ids' => [$newTopicId],
        ])->assertUnprocessable()->assertJsonValidationErrors(['subject_offering_id']);

        $this->assertSame(1, $this->versionOf($post));
        $this->assertFalse($accepted->fresh()->requiresReconfirmation());
        $this->assertSame($topicIds[0], $post->fresh()->custom_topic_id);
        $this->assertEqualsCanonicalizing(
            $topicIds,
            $post->customTopics()->pluck('custom_topics.id')->map(fn ($id): int => (int) $id)->all()
        );
    }

    public function test_switching_between_official_and_custom_topics_remains_blocked(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $this->acceptedMatch($post, $this->student());
        $customTopicId = $this->createCustomTopic($mentor, 'MySQL');

        $this->patchPost($mentor, $post, [
            'subject_offering_id' => null,
            'custom_topic_id' => $customTopicId,
            'custom_topic_ids' => [$customTopicId],
        ])->assertUnprocessable()->assertJsonValidationErrors(['subject_offering_id']);

        [$customMentor, $customPost, $topicIds] = $this->publishedCustomTopicPostWithSlot(['Flutter']);
        $this->pendingMatch($customPost, $this->student());

        $this->patchPost($customMentor, $customPost, [
            'subject_offering_id' => $this->subjectOfferingId,
            'custom_topic_id' => null,
            'custom_topic_ids' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors(['subject_offering_id']);

        $this->assertSame($topicIds[0], $customPost->fresh()->custom_topic_id);
    }

    public function test_failed_topic_change_preserves_version_slots_and_snapshots(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $accepted = $this->acceptedMatch($post, $this->student());
        $slot = $post->availabilities()->firstOrFail();
        $snapshot = $accepted->fresh()->confirmed_arrangement_snapshot;
        $newSubjectOfferingId = $this->createSubjectOffering('Physics');

        $this->patchPost($mentor, $post, [
            'subject_offering_id' => $newSubjectOfferingId,
            'custom_topic_id' => null,
            'custom_topic_ids' => [],
            'title' => 'Must not be saved',
            'availability_slots' => [
                array_merge(['id' => $slot->id], $this->slot(10, '14:00', '16:00')),
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['subject_offering_id']);

        $this->assertSame(1, $this->versionOf($post));
        $this->assertSame('Mentor session', $post->fresh()->title);
        $this->assertSame('10:00', substr((string) $slot->fresh()->start_time, 0, 5));
        $this->assertSame($snapshot, $accepted->fresh()->confirmed_arrangement_snapshot);
        $this->assertFalse($accepted->fresh()->requiresReconfirmation());
    }

    public function test_unchanged_saves_do_not_trigger_reconfirmation(): void
    {
        [$mentor, $post, $topicIds] = $this->publishedCustomTopicPostWithSlot(['MySQL', 'Flutter']);
        $pending = $this->pendingMatch($post, $this->student());
        $slot = $post->availabilities()->firstOrFail();

        $this->patchPost($mentor, $post, [
            'subject_offering_id' => null,
            'custom_topic_id' => $topicIds[0],
            'custom_topic_ids' => $topicIds,
            'title' => 'Mentor session',
            'description' => 'A practical learning session.',
            'teaching_mode' => 'online',
            'meeting_platform' => 'Google Meet',
            'meeting_url' => 'https://meet.google.com/example',
            'campus_location_id' => null,
            'max_participants' => 1,
            'availability_slots' => [
                array_merge(['id' => $slot->id], $this->slot(10, '10:00', '11:00')),
            ],
        ])->assertOk();

        $this->assertSame(1, $this->versionOf($post));
        $this->assertFalse($pending->fresh()->requiresReconfirmation());
    }

    public function test_topic_lock_flag_tracks_live_commitments(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();

        $this->patchPost($mentor, $post, ['title' => 'No commitments yet'])
            ->assertOk()
            ->assertJsonPath('data.topic_change_locked', false);

        $this->pendingMatch($post, $this->student());

        $this->patchPost($mentor, $post, ['title' => 'Pending learner'])
            ->assertOk()
            ->assertJsonPath('data.topic_change_locked', true);
    }

    public function test_availability_lock_flag_tracks_active_bookings_only(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);

        $this->patchPost($mentor, $post, ['title' => 'Accepted, no booking'])
            ->assertOk()
            ->assertJsonPath('data.availability_change_locked', false);

        $this->proposeAndConfirm($mentor, $match, $learner);

        $this->patchPost($mentor, $post, ['title' => 'Booking exists'])
            ->assertOk()
            ->assertJsonPath('data.availability_change_locked', true);

        $this->actingAs($mentor, 'sanctum')
            ->getJson(self::POSTS)
            ->assertOk()
            ->assertJsonPath('data.0.availability_change_locked', true);
    }

    public function test_meeting_details_remain_editable_with_an_active_booking(): void
    {
        [$mentor, $post] = $this->publishedPostWithSlot();
        $learner = $this->student();
        $match = $this->acceptedMatch($post, $learner);
        $this->proposeAndConfirm($mentor, $match, $learner);

        $this->patchPost($mentor, $post, [
            'meeting_platform' => 'Zoom',
            'meeting_url' => 'https://zoom.us/j/updated',
        ])->assertOk()
            ->assertJsonPath('data.meeting_platform', 'Zoom')
            ->assertJsonPath('data.meeting_url', 'https://zoom.us/j/updated')
            ->assertJsonPath('data.availability_change_locked', true);
    }

    // --- Fixtures ---------------------------------------------------------

    private function versionOf(MentorPost $post): int
    {
        return (int) DB::table('mentor_posts')->where('id', $post->id)->value('arrangement_version');
    }

    private function occupiedCount(MentorPost $post): int
    {
        return app(PeerLearningMatchRepositoryInterface::class)
            ->occupiedParticipantCount((int) $post->id);
    }

    private function patchPost(User $mentor, MentorPost $post, array $payload)
    {
        return $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::POSTS.'/'.$post->id, $payload);
    }

    private function confirm(User $learner, PeerLearningMatch $match, int $version)
    {
        return $this->actingAs($learner, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/confirm-changes", [
                'arrangement_version' => $version,
            ]);
    }

    /**
     * Moves the post's only slot, which is a meaningful time change.
     */
    private function moveSlot(
        User $mentor,
        MentorPost $post,
        string $start = '14:00',
        string $end = '16:00'
    ): void {
        $slot = $post->availabilities()->firstOrFail();

        $this->patchPost($mentor, $post, [
            'availability_slots' => [
                array_merge(['id' => $slot->id], $this->slot(10, $start, $end)),
            ],
        ])->assertOk();
    }

    /**
     * @return array{0: User, 1: MentorPost}
     */
    private function publishedPostWithSlot(array $overrides = []): array
    {
        [$mentor, $profile] = $this->mentor();

        $post = MentorPost::query()->create(array_merge([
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
            'arrangement_version' => 1,
        ], $overrides));

        Availability::query()->create([
            'mentor_profile_id' => $profile->id,
            'mentor_post_id' => $post->id,
            'start_date' => $this->date(10),
            'end_date' => $this->date(20),
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'is_default' => false,
            'day_of_week' => null,
        ]);

        return [$mentor->fresh(), $post->fresh()];
    }

    /**
     * @param  array<int, string>  $topicTitles
     * @return array{0: User, 1: MentorPost, 2: array<int, int>}
     */
    private function publishedCustomTopicPostWithSlot(array $topicTitles): array
    {
        [$mentor, $post] = $this->publishedPostWithSlot([
            'subject_offering_id' => null,
            'custom_topic_id' => null,
        ]);

        $topicIds = array_map(
            fn (string $title): int => $this->createCustomTopic($mentor, $title),
            $topicTitles
        );

        $post->customTopics()->sync($topicIds);
        $post->forceFill(['custom_topic_id' => $topicIds[0] ?? null])->save();

        return [$mentor, $post->fresh(), $topicIds];
    }

    private function proposeAndConfirm(
        User $mentor,
        PeerLearningMatch $match,
        User $learner,
        ?string $scheduledAt = null
    ): MentoringBooking {
        $this->actingAs($mentor, 'sanctum')
            ->postJson("/api/v1/peer-learning/matches/{$match->id}/bookings/propose", [
                'match_ids' => [$match->id],
                'scheduled_at' => $scheduledAt ?? $this->date(10).'T10:00:00+06:30',
                'duration_minutes' => 60,
                'mode' => 'online',
            ])
            ->assertStatus(201);

        $booking = MentoringBooking::query()
            ->where('peer_learning_match_id', $match->id)
            ->firstOrFail();

        $this->actingAs($learner, 'sanctum')
            ->postJson("/api/v1/peer-learning/bookings/{$booking->id}/confirm")
            ->assertOk();

        return $booking->fresh();
    }

    private function pendingMatch(MentorPost $post, User $learner): PeerLearningMatch
    {
        return $this->matchedWithStatus($post, $learner, 'pending');
    }

    private function acceptedMatch(MentorPost $post, User $learner): PeerLearningMatch
    {
        return $this->matchedWithStatus($post, $learner, 'accepted');
    }

    private function matchedWithStatus(
        MentorPost $post,
        User $learner,
        string $status
    ): PeerLearningMatch {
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
            // Read the CURRENT version: the caller's $post instance may predate a
            // mentor edit made earlier in the test.
            'confirmed_arrangement_version' => (int) MentorPost::query()
                ->whereKey($post->id)
                ->value('arrangement_version'),
            'confirmed_arrangement_snapshot' => app(MentorPostArrangement::class)::snapshot($post->loadMissing('availabilities')),
            'arrangement_confirmed_at' => now(),
        ]);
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

    private function slot(int $daysFromNow, string $start = '10:00', string $end = '11:00'): array
    {
        return [
            'start_date' => $this->date($daysFromNow),
            'end_date' => $this->date($daysFromNow + 10),
            'start_time' => $start,
            'end_time' => $end,
        ];
    }

    private function date(int $daysFromNow): string
    {
        return now('Asia/Yangon')->addDays($daysFromNow)->toDateString();
    }

    private function createSubjectOffering(string $name): int
    {
        $subjectId = DB::table('subjects')->insertGetId([
            'subject_name' => $name, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('subject_offerings')->insertGetId([
            'subject_id' => $subjectId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function createCustomTopic(User $user, string $title = 'Custom topic'): int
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
            $table->unsignedBigInteger('user_id')->nullable();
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
        $addMaxParticipants->up();

        $addArrangementVersion = require database_path('migrations/2026_12_01_000001_add_arrangement_version_to_mentor_posts_table.php');
        $addArrangementVersion->up();

        Schema::create('mentor_post_topics', function ($table): void {
            $table->unsignedBigInteger('mentor_post_id');
            $table->unsignedBigInteger('custom_topic_id');
            $table->primary(['mentor_post_id', 'custom_topic_id']);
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
            $table->string('mode')->default('online');
            $table->string('location_or_link', 500)->nullable();
            $table->text('notes')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });
    }
}
