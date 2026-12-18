<?php

namespace Tests\Feature\Mentor;

use App\Models\Availability;
use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MentorPostTest extends TestCase
{
    private const ENDPOINT = '/api/v1/mentor/posts';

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
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_unauthenticated_non_student_and_inactive_accounts_are_denied(): void
    {
        $this->postJson(self::ENDPOINT, $this->validPayload())->assertUnauthorized();

        $admin = $this->student(['role' => 'admin']);
        $this->actingAs($admin, 'sanctum')
            ->postJson(self::ENDPOINT, $this->validPayload())
            ->assertForbidden();

        $inactive = $this->student(['status' => 'inactive']);
        $this->actingAs($inactive, 'sanctum')
            ->postJson(self::ENDPOINT, $this->validPayload())
            ->assertForbidden();

        $this->assertDatabaseCount('mentor_posts', 0);
    }

    public function test_active_student_without_mentor_profile_cannot_create_a_post(): void
    {
        $student = $this->student();

        $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT, $this->validPayload())
            ->assertNotFound();
    }

    public function test_student_can_create_list_view_and_update_owned_draft_posts(): void
    {
        $student = $this->student();
        $this->profileFor($student);

        $created = $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT, $this->validPayload([
                'availability_slots' => [$this->slot(10), $this->slot(12)],
            ]))
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.meeting_url', 'https://meet.google.com/example')
            ->assertJsonCount(2, 'data.availability_slots')
            ->assertJsonMissingPath('data.mentor_profile_id');

        $postId = $created->json('data.id');
        $otherStudent = $this->student();
        $otherProfile = $this->profileFor($otherStudent);
        $otherPost = $otherProfile->mentorPosts()->create($this->postAttributes());

        $listResponse = $this->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $postId);
        $this->assertSame(
            [$postId],
            collect($listResponse->json('data'))->pluck('id')->all()
        );
        $this->assertNotSame($postId, $otherPost->id);

        $this->getJson(self::ENDPOINT.'/'.$postId)
            ->assertOk()
            ->assertJsonPath('data.id', $postId)
            // meeting_url is hidden at the model level, but the owner resource
            // must still expose it to the owning mentor.
            ->assertJsonPath('data.meeting_url', 'https://meet.google.com/example');

        $this->patchJson(self::ENDPOINT.'/'.$postId, [
            'title' => 'Updated title',
        ])->assertOk()
            ->assertJsonPath('data.title', 'Updated title');

        $this->assertDatabaseHas('mentor_posts', [
            'id' => $postId,
            'mentor_profile_id' => $student->mentorProfile->id,
            'title' => 'Updated title',
            'status' => 'draft',
        ]);
    }

    public function test_user_cannot_modify_another_mentors_post_or_slots(): void
    {
        $owner = $this->student();
        $ownerProfile = $this->profileFor($owner);
        $ownerPost = $this->createPost($owner, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $foreignSlotId = $ownerPost->availabilities()->firstOrFail()->id;

        $intruder = $this->student();
        $this->profileFor($intruder);

        $this->actingAs($intruder, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$ownerPost->id, [
                'title' => 'Unauthorized',
            ])
            ->assertForbidden();

        $ownPost = $this->createPost($intruder);
        $this->patchJson(self::ENDPOINT.'/'.$ownPost->id, [
            'availability_slots' => [
                array_merge(['id' => $foreignSlotId], $this->slot(10)),
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots.0.id']);

        $this->assertDatabaseHas('mentor_posts', [
            'id' => $ownerPost->id,
            'mentor_profile_id' => $ownerProfile->id,
        ]);
    }

    public function test_protected_fields_cannot_be_set_by_clients(): void
    {
        $student = $this->student();
        $this->profileFor($student);

        $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT, array_merge($this->validPayload(), [
                'mentor_profile_id' => 999,
                'status' => 'published',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mentor_profile_id', 'status']);
    }

    public function test_exactly_one_existing_topic_is_required(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $customTopicId = $this->createCustomTopic($student);

        $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT, $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('data.selected_topic.type', 'subject_offering');

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'subject_offering_id' => null,
            'custom_topic_id' => $customTopicId,
            'availability_slots' => [$this->slot(10, '16:00', '17:00')],
        ]))->assertCreated()
            ->assertJsonPath('data.selected_topic.type', 'custom');

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'custom_topic_id' => $customTopicId,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['subject_offering_id']);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'subject_offering_id' => null,
            'custom_topic_id' => null,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['custom_topic_ids']);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'subject_offering_id' => 9999,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['subject_offering_id']);
    }

    public function test_patch_validates_topic_selection_against_merged_state(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $customTopicId = $this->createCustomTopic($student);
        $post = $this->createPost($student, [
            'subject_offering_id' => null,
            'custom_topic_id' => $customTopicId,
        ]);

        $this->actingAs($student, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'subject_offering_id' => $this->subjectOfferingId,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['subject_offering_id']);

        $this->patchJson(self::ENDPOINT.'/'.$post->id, [
            'subject_offering_id' => $this->subjectOfferingId,
            'custom_topic_id' => null,
        ])->assertOk()
            ->assertJsonPath('data.subject_offering_id', $this->subjectOfferingId)
            ->assertJsonPath('data.custom_topic_id', null);
    }

    public function test_online_in_person_and_both_meeting_configurations_are_validated(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $locationId = $this->createCampusLocation();

        $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT, $this->validPayload())
            ->assertCreated();

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'teaching_mode' => 'in_person',
            'meeting_platform' => null,
            'meeting_url' => null,
            'campus_location_id' => $locationId,
            'availability_slots' => [$this->slot(10, '16:00', '17:00')],
        ]))->assertCreated()
            ->assertJsonPath('data.teaching_mode', 'in_person');

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'teaching_mode' => 'both',
            'campus_location_id' => $locationId,
            'availability_slots' => [$this->slot(10, '17:00', '18:00')],
        ]))->assertCreated()
            ->assertJsonPath('data.teaching_mode', 'both');

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'meeting_url' => 'http://example.test/meeting',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['meeting_url']);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'meeting_platform' => null,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['meeting_platform']);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'teaching_mode' => 'in_person',
            'meeting_platform' => null,
            'meeting_url' => null,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['campus_location_id']);

        $inactiveLocationId = $this->createCampusLocation(false);
        $this->postJson(self::ENDPOINT, $this->validPayload([
            'teaching_mode' => 'in_person',
            'meeting_platform' => null,
            'meeting_url' => null,
            'campus_location_id' => $inactiveLocationId,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['campus_location_id']);
    }

    public function test_availability_dates_times_overlap_and_touching_boundaries(): void
    {
        $student = $this->student();
        $this->profileFor($student);

        $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT, $this->validPayload([
                'availability_slots' => [$this->slot(10), $this->slot(10, '15:30', '16:30')],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots.1.start_time']);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'availability_slots' => [$this->slot(10, '15:00', '16:00'), $this->slot(10, '16:00', '17:00')],
        ]))->assertCreated()
            ->assertJsonCount(2, 'data.availability_slots');

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'availability_slots' => [array_merge($this->slot(12), [
                'end_date' => now('Asia/Yangon')->addDays(11)->toDateString(),
            ])],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots.0.end_date']);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'availability_slots' => [$this->slot(12, '16:00', '16:00')],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots.0.end_time']);
    }

    public function test_create_rejects_exact_and_partial_overlaps_with_sibling_posts(): void
    {
        $mentor = $this->student();
        $this->profileFor($mentor);
        $this->createPost($mentor, ['availability_slots' => [$this->slot(10, '15:00', '16:00')]]);

        $this->actingAs($mentor, 'sanctum')
            ->postJson(self::ENDPOINT, $this->validPayload([
                'availability_slots' => [$this->slot(10, '15:00', '16:00')],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots.0.start_time']);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'availability_slots' => [$this->slot(10, '15:30', '16:30')],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots.0.start_time']);
    }

    public function test_create_allows_adjacent_times_and_non_overlapping_dates(): void
    {
        $mentor = $this->student();
        $this->profileFor($mentor);
        $this->createPost($mentor, ['availability_slots' => [$this->slot(10, '15:00', '16:00')]]);

        $this->actingAs($mentor, 'sanctum')
            ->postJson(self::ENDPOINT, $this->validPayload([
                'availability_slots' => [$this->slot(10, '16:00', '17:00')],
            ]))
            ->assertCreated();

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'availability_slots' => [$this->slot(12, '15:00', '16:00', 0)],
        ]))
            ->assertCreated();
    }

    public function test_date_ranges_sharing_an_endpoint_date_overlap_across_posts(): void
    {
        $mentor = $this->student();
        $this->profileFor($mentor);
        $first = $this->slot(10, '15:00', '16:00', 1);
        $this->createPost($mentor, ['availability_slots' => [$first]]);
        $sharedDate = $first['end_date'];

        $this->actingAs($mentor, 'sanctum')
            ->postJson(self::ENDPOINT, $this->validPayload([
                'availability_slots' => [[
                    'start_date' => $sharedDate,
                    'end_date' => $sharedDate,
                    'start_time' => '15:30',
                    'end_time' => '16:30',
                ]],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots.0.start_time']);
    }

    public function test_update_rejects_sibling_overlap_but_allows_non_conflicting_edits(): void
    {
        $mentor = $this->student();
        $this->profileFor($mentor);
        $first = $this->createPost($mentor, ['availability_slots' => [$this->slot(10, '15:00', '16:00')]]);
        $second = $this->createPost($mentor, ['availability_slots' => [$this->slot(20, '15:00', '16:00')]]);

        $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$second->id, [
                'availability_slots' => [$this->slot(10, '15:30', '16:30')],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots.0.start_time']);

        $this->assertDatabaseHas('availability', [
            'mentor_post_id' => $second->id,
            'start_date' => $this->slot(20, '15:00', '16:00')['start_date'],
        ]);

        $this->patchJson(self::ENDPOINT.'/'.$second->id, [
            'title' => 'Safe title edit',
            'availability_slots' => [$this->slot(20, '15:00', '16:00')],
        ])->assertOk()->assertJsonPath('data.title', 'Safe title edit');

        $this->assertNotSame($first->id, $second->id);
    }

    public function test_another_mentors_overlapping_availability_does_not_block_creation(): void
    {
        $otherMentor = $this->student();
        $this->profileFor($otherMentor);
        $this->createPost($otherMentor, ['availability_slots' => [$this->slot(10, '15:00', '16:00')]]);

        $mentor = $this->student();
        $this->profileFor($mentor);
        $this->actingAs($mentor, 'sanctum')
            ->postJson(self::ENDPOINT, $this->validPayload([
                'availability_slots' => [$this->slot(10, '15:00', '16:00')],
            ]))
            ->assertCreated();
    }

    public function test_availability_slots_synchronize_without_touching_legacy_rows(): void
    {
        $student = $this->student();
        $profile = $this->profileFor($student);
        $legacy = Availability::query()->create(array_merge(
            $this->slot($profile->id),
            ['mentor_profile_id' => $profile->id]
        ));
        $post = $this->createPost($student, [
            'availability_slots' => [$this->slot(10), $this->slot(12)],
        ]);
        $first = $post->availabilities()->orderBy('id')->firstOrFail();
        $second = $post->availabilities()->orderByDesc('id')->firstOrFail();

        $this->actingAs($student, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'availability_slots' => [
                    array_merge(['id' => $first->id], $this->slot(10, '14:00', '15:00')),
                    $this->slot(14),
                ],
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data.availability_slots');

        $this->assertDatabaseHas('availability', [
            'id' => $legacy->id,
            'mentor_profile_id' => $profile->id,
            'mentor_post_id' => null,
        ]);
        $this->assertDatabaseHas('availability', [
            'id' => $first->id,
            'mentor_post_id' => $post->id,
        ]);
        $this->assertSame(
            '14:00',
            substr((string) DB::table('availability')->where('id', $first->id)->value('start_time'), 0, 5)
        );
        $this->assertDatabaseMissing('availability', ['id' => $second->id]);

        $this->patchJson(self::ENDPOINT.'/'.$post->id, [
            'title' => 'Leave schedule intact',
        ])->assertOk();
        $this->assertDatabaseCount('availability', 3);
    }

    public function test_failed_slot_synchronization_rolls_back_post_and_slot_changes(): void
    {
        $owner = $this->student();
        $this->profileFor($owner);
        $post = $this->createPost($owner, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $existing = $post->availabilities()->firstOrFail();

        $otherOwner = $this->student();
        $this->profileFor($otherOwner);
        $otherPost = $this->createPost($otherOwner, [
            'availability_slots' => [$this->slot(11)],
        ]);
        $foreignSlot = $otherPost->availabilities()->firstOrFail();

        $this->actingAs($owner, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'title' => 'Must roll back',
                'availability_slots' => [
                    array_merge(['id' => $existing->id], $this->slot(10, '14:00', '15:00')),
                    array_merge(['id' => $foreignSlot->id], $this->slot(12)),
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots.1.id']);

        $this->assertDatabaseHas('mentor_posts', [
            'id' => $post->id,
            'title' => 'Mentor session',
        ]);
        $this->assertSame(
            '15:00',
            substr((string) DB::table('availability')->where('id', $existing->id)->value('start_time'), 0, 5)
        );
    }

    public function test_referenced_availability_slot_can_be_changed_and_its_window_is_detached(): void
    {
        $student = $this->student();
        $profile = $this->profileFor($student);
        $post = $this->createPost($student, [
            'availability_slots' => [$this->slot(10), $this->slot(20)],
        ]);
        $slots = $post->availabilities()->orderBy('id')->get();
        $referenced = $slots->first();
        $unreferenced = $slots->last();

        $requestId = DB::table('peer_learning_requests')->insertGetId([
            'learner_id' => $student->id,
            'availability_id' => $referenced->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Checkpoint C: the window may move; learners reconfirm rather than the
        // mentor being locked out of editing forever.
        $this->actingAs($student, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'availability_slots' => [
                    array_merge(['id' => $referenced->id], $this->slot(10, '14:00', '15:00')),
                    array_merge(['id' => $unreferenced->id], $this->slot(20)),
                ],
            ])
            ->assertOk();

        $this->assertSame(
            2,
            (int) DB::table('mentor_posts')->where('id', $post->id)->value('arrangement_version')
        );
        $this->assertSame(
            '14:00',
            substr((string) DB::table('availability')->where('id', $referenced->id)->value('start_time'), 0, 5)
        );

        // The pre-edit window survives as a detached copy the request now points at.
        $history = DB::table('availability')
            ->where('mentor_profile_id', $profile->id)
            ->whereNull('mentor_post_id')
            ->first();

        $this->assertNotNull($history);
        $this->assertSame(
            '15:00',
            substr((string) $history->start_time, 0, 5)
        );
        $this->assertDatabaseHas('peer_learning_requests', [
            'id' => $requestId,
            'availability_id' => $history->id,
        ]);

        // The live row is no longer referenced, so it can be removed without
        // erasing the history row that holds the original window.
        $this->patchJson(self::ENDPOINT.'/'.$post->id, [
            'availability_slots' => [
                array_merge(['id' => $unreferenced->id], $this->slot(20)),
            ],
        ])->assertOk();

        $this->assertDatabaseMissing('availability', ['id' => $referenced->id]);
        $this->assertDatabaseHas('availability', ['id' => $history->id, 'mentor_post_id' => null]);
        $this->assertDatabaseHas('peer_learning_requests', [
            'id' => $requestId,
            'availability_id' => $history->id,
        ]);
    }

    public function test_referenced_availability_slot_cannot_be_removed_without_changing_it(): void
    {
        $mentor = $this->student();
        $this->profileFor($mentor);
        $post = $this->createPost($mentor, [
            'availability_slots' => [$this->slot(10), $this->slot(20)],
        ]);
        $slots = $post->availabilities()->orderBy('id')->get();
        $referenced = $slots->first();
        $unreferenced = $slots->last();

        $learner = $this->student();
        $requestId = $this->requestReferencing($learner, $referenced, 'cancelled');

        // Removing without first detaching the window would silently null the
        // historical reference, so it stays refused.
        $response = $this->patchJson(self::ENDPOINT.'/'.$post->id, [
            'availability_slots' => [
                array_merge(['id' => $unreferenced->id], $this->slot(20)),
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots']);

        $this->assertStringContainsString(
            'cannot be removed',
            implode(' ', (array) $response->json('errors')['availability_slots'])
        );

        $this->assertDatabaseHas('availability', ['id' => $referenced->id]);
        $this->assertDatabaseHas('peer_learning_requests', [
            'id' => $requestId,
            'availability_id' => $referenced->id,
        ]);
    }

    public function test_unreferenced_slot_can_still_be_removed(): void
    {
        $mentor = $this->student();
        $this->profileFor($mentor);
        $post = $this->createPost($mentor, [
            'availability_slots' => [$this->slot(10), $this->slot(20)],
        ]);
        $slots = $post->availabilities()->orderBy('id')->get();

        $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'availability_slots' => [
                    array_merge(['id' => $slots->first()->id], $this->slot(10)),
                ],
            ])
            ->assertOk();

        $this->assertDatabaseMissing('availability', ['id' => $slots->last()->id]);
    }

    public function test_historical_cancelled_and_rejected_matches_do_not_block_new_slot_additions(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $post = $this->createPost($student, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $slot = $post->availabilities()->firstOrFail();

        $cancelled = $this->requestReferencing($student, $slot, 'cancelled');
        $rejected = $this->requestReferencing($student, $slot, 'rejected');

        // Historical requests must not freeze the post: the mentor can still add
        // a fresh window and keep working.
        $this->actingAs($student, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'title' => 'Edited after cancellation',
                'availability_slots' => [
                    array_merge(['id' => $slot->id], $this->slot(10)),
                    $this->slot(25),
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Edited after cancellation')
            ->assertJsonCount(2, 'data.availability_slots');

        // History is preserved: the requests and their matches still exist and
        // still point at the original slot.
        $this->assertDatabaseHas('peer_learning_requests', ['id' => $cancelled, 'availability_id' => $slot->id]);
        $this->assertDatabaseHas('peer_learning_requests', ['id' => $rejected, 'availability_id' => $slot->id]);
        $this->assertDatabaseHas('peer_learning_matches', [
            'peer_learning_request_id' => $cancelled,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('peer_learning_matches', [
            'peer_learning_request_id' => $rejected,
            'status' => 'rejected',
        ]);
    }

    public function test_pending_match_no_longer_blocks_slot_edits_but_requires_reconfirmation(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $post = $this->createPost($student, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $slot = $post->availabilities()->firstOrFail();

        $this->requestReferencing($student, $slot, 'pending');

        // Checkpoint C: the mentor may move the window; the learner reconfirms.
        $this->actingAs($student, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'availability_slots' => [
                    array_merge(['id' => $slot->id], $this->slot(10, '14:00', '15:00')),
                ],
            ])
            ->assertOk();

        $this->assertSame(
            '14:00',
            substr((string) DB::table('availability')->where('id', $slot->id)->value('start_time'), 0, 5)
        );
        $this->assertSame(
            2,
            (int) DB::table('mentor_posts')->where('id', $post->id)->value('arrangement_version')
        );
    }

    public function test_accepted_match_no_longer_blocks_slot_edits_but_requires_reconfirmation(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $post = $this->createPost($student, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $slot = $post->availabilities()->firstOrFail();

        $this->requestReferencing($student, $slot, 'accepted');

        $this->actingAs($student, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'availability_slots' => [
                    array_merge(['id' => $slot->id], $this->slot(10, '14:00', '15:00')),
                ],
            ])
            ->assertOk();

        $this->assertSame(
            2,
            (int) DB::table('mentor_posts')->where('id', $post->id)->value('arrangement_version')
        );
    }

    public function test_mixed_history_and_active_reference_allows_the_edit_and_bumps_once(): void
    {
        $mentor = $this->student();
        $this->profileFor($mentor);
        $post = $this->createPost($mentor, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $slot = $post->availabilities()->firstOrFail();

        $this->requestReferencing($this->student(), $slot, 'cancelled');
        $this->requestReferencing($this->student(), $slot, 'rejected');
        $this->requestReferencing($this->student(), $slot, 'accepted');

        $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'availability_slots' => [
                    array_merge(['id' => $slot->id], $this->slot(10, '14:00', '15:00')),
                ],
            ])
            ->assertOk();

        $this->assertSame(
            2,
            (int) DB::table('mentor_posts')->where('id', $post->id)->value('arrangement_version')
        );
    }

    public function test_an_active_match_whose_parent_is_terminal_still_bumps_the_version(): void
    {
        $mentor = $this->student();
        $this->profileFor($mentor);
        $post = $this->createPost($mentor, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $slot = $post->availabilities()->firstOrFail();

        $requestId = $this->requestReferencing($this->student(), $slot, 'accepted');

        // Inconsistent legacy state: parent terminal while its match is still
        // accepted. The edit is allowed, and the version must still move so the
        // live learner is asked to reconfirm.
        DB::table('peer_learning_requests')->where('id', $requestId)->update(['status' => 'closed']);

        $this->actingAs($mentor, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'availability_slots' => [
                    array_merge(['id' => $slot->id], $this->slot(10, '14:00', '15:00')),
                ],
            ])
            ->assertOk();

        $this->assertSame(
            2,
            (int) DB::table('mentor_posts')->where('id', $post->id)->value('arrangement_version')
        );
    }

    public function test_active_match_on_same_slot_bumps_the_version_once(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $post = $this->createPost($student, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $slot = $post->availabilities()->firstOrFail();

        $this->requestReferencing($student, $slot, 'cancelled');
        $this->requestReferencing($student, $slot, 'accepted');

        $this->actingAs($student, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'availability_slots' => [
                    array_merge(['id' => $slot->id], $this->slot(10, '14:00', '15:00')),
                ],
            ])
            ->assertOk();

        $this->assertSame(
            2,
            (int) DB::table('mentor_posts')->where('id', $post->id)->value('arrangement_version')
        );
    }

    public function test_request_without_a_match_no_longer_blocks_slot_edits(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $post = $this->createPost($student, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $slot = $post->availabilities()->firstOrFail();

        $this->requestReferencing($student, $slot, null);

        $this->actingAs($student, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'availability_slots' => [
                    array_merge(['id' => $slot->id], $this->slot(10, '14:00', '15:00')),
                ],
            ])
            ->assertOk();

        $this->assertSame(
            2,
            (int) DB::table('mentor_posts')->where('id', $post->id)->value('arrangement_version')
        );
    }

    public function test_request_whose_only_match_was_cancelled_can_still_add_a_new_slot(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $post = $this->createPost($student, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $slot = $post->availabilities()->firstOrFail();

        $this->requestReferencing($student, $slot, 'cancelled');

        $this->actingAs($student, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'availability_slots' => [
                    array_merge(['id' => $slot->id], $this->slot(10)),
                    $this->slot(25),
                ],
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data.availability_slots');
    }

    /**
     * Creates a learning request pointing at a real availability row and,
     * optionally, a match for it with the given status.
     */
    private function requestReferencing(
        User $learner,
        Availability $slot,
        ?string $matchStatus
    ): int {
        $requestId = DB::table('peer_learning_requests')->insertGetId([
            'learner_id' => $learner->id,
            'availability_id' => $slot->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($matchStatus === null) {
            return $requestId;
        }

        DB::table('peer_learning_matches')->insert([
            'peer_learning_request_id' => $requestId,
            'mentor_profile_id' => $slot->mentor_profile_id,
            'mentor_post_id' => $slot->mentor_post_id,
            'message' => null,
            'status' => $matchStatus,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $requestId;
    }

    public function test_status_transitions_and_archived_terminal_state(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $post = $this->createPost($student, [
            'availability_slots' => [$this->slot(10)],
        ]);

        $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT.'/'.$post->id.'/publish')
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->postJson(self::ENDPOINT.'/'.$post->id.'/pause')
            ->assertOk()
            ->assertJsonPath('data.status', 'paused');

        $this->postJson(self::ENDPOINT.'/'.$post->id.'/resume')
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->postJson(self::ENDPOINT.'/'.$post->id.'/archive')
            ->assertOk()
            ->assertJsonPath('data.status', 'archived');

        $this->patchJson(self::ENDPOINT.'/'.$post->id, [
            'title' => 'No edits after archive',
        ])->assertConflict();

        $this->postJson(self::ENDPOINT.'/'.$post->id.'/resume')
            ->assertConflict();
    }

    public function test_owner_can_delete_only_archived_posts_with_no_learner_history(): void
    {
        $owner = $this->student();
        $this->profileFor($owner);
        $post = $this->createPost($owner, ['availability_slots' => [$this->slot(10)]]);
        $this->actingAs($owner, 'sanctum')
            ->postJson(self::ENDPOINT.'/'.$post->id.'/archive')
            ->assertOk();

        $this->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonPath('data.0.can_delete', true);

        $otherUser = $this->student();
        $this->actingAs($otherUser, 'sanctum')
            ->deleteJson(self::ENDPOINT.'/'.$post->id)
            ->assertForbidden();
        $this->assertDatabaseHas('mentor_posts', ['id' => $post->id, 'status' => 'archived']);

        $this->actingAs($owner, 'sanctum')
            ->deleteJson(self::ENDPOINT.'/'.$post->id)
            ->assertOk();
        $this->assertDatabaseMissing('mentor_posts', ['id' => $post->id]);
    }

    public function test_publishing_requires_active_profile_and_future_availability(): void
    {
        $student = $this->student();
        $profile = $this->profileFor($student);
        $postWithoutSlots = $profile->mentorPosts()->create($this->postAttributes());

        $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT.'/'.$postWithoutSlots->id.'/publish')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots']);

        $postWithSlot = $this->createPost($student, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $profile->is_active = false;
        $profile->save();

        $this->postJson(self::ENDPOINT.'/'.$postWithSlot->id.'/publish')
            ->assertConflict();
    }

    public function test_expiration_command_archives_published_and_paused_posts_with_no_usable_availability(): void
    {
        $now = CarbonImmutable::parse('2026-03-10 12:00:00', 'Asia/Yangon');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);

        $student = $this->student();
        $this->profileFor($student);

        $expiredPost = $this->createPost($student, ['availability_slots' => [$this->slot(10, '15:00', '16:00')]]);
        $this->postJson(self::ENDPOINT.'/'.$expiredPost->id.'/publish')->assertOk();
        $this->setAvailability($expiredPost, '2026-03-01', '2026-03-09', '13:00', '14:00');

        $rangePost = $this->createPost($student, ['availability_slots' => [$this->slot(12, '15:00', '16:00')]]);
        $this->postJson(self::ENDPOINT.'/'.$rangePost->id.'/publish')->assertOk();
        $this->setAvailability($rangePost, '2026-03-09', '2026-03-11', '08:00', '09:00');

        $todayExpiredPost = $this->createPost($student, ['availability_slots' => [$this->slot(14, '15:00', '16:00')]]);
        $this->postJson(self::ENDPOINT.'/'.$todayExpiredPost->id.'/publish')->assertOk();
        $this->setAvailability($todayExpiredPost, '2026-03-10', '2026-03-10', '08:00', '11:59');

        $invalidWindowPost = $this->createPost($student, ['availability_slots' => [$this->slot(16, '15:00', '16:00')]]);
        $this->postJson(self::ENDPOINT.'/'.$invalidWindowPost->id.'/publish')->assertOk();
        $this->setAvailability($invalidWindowPost, '2026-03-11', '2026-03-12', '17:00', '16:00');

        $pausedPost = $this->createPost($student, ['availability_slots' => [$this->slot(18, '15:00', '16:00')]]);
        $this->postJson(self::ENDPOINT.'/'.$pausedPost->id.'/publish')->assertOk();
        $this->postJson(self::ENDPOINT.'/'.$pausedPost->id.'/pause')->assertOk();
        $this->setAvailability($pausedPost, '2026-03-01', '2026-03-09', '13:00', '14:00');

        $archivedPost = $this->createPost($student, ['availability_slots' => [$this->slot(20, '15:00', '16:00')]]);
        $this->postJson(self::ENDPOINT.'/'.$archivedPost->id.'/publish')->assertOk();
        $this->postJson(self::ENDPOINT.'/'.$archivedPost->id.'/archive')->assertOk();
        $this->setAvailability($archivedPost, '2026-03-01', '2026-03-09', '13:00', '14:00');

        $draftPost = $this->createPost($student, ['availability_slots' => [$this->slot(22, '15:00', '16:00')]]);
        $this->setAvailability($draftPost, '2026-03-01', '2026-03-09', '13:00', '14:00');

        $validDraftPost = $this->createPost($student, ['availability_slots' => [$this->slot(24, '15:00', '16:00')]]);

        $mixedDraftPost = $this->createPost($student, [
            'availability_slots' => [$this->slot(10), $this->slot(12)],
        ]);
        $expiredMixedSlot = $mixedDraftPost->availabilities()->orderBy('id')->firstOrFail();
        DB::table('availability')
            ->where('id', $expiredMixedSlot->id)
            ->update([
                'start_date' => '2026-03-01',
                'end_date' => '2026-03-09',
                'start_time' => '13:00',
                'end_time' => '14:00',
            ]);

        $incompleteDraftPost = $student->mentorProfile->mentorPosts()->create(
            $this->postAttributes()
        );
        $incompleteDraftPost->availabilities()->create([
            'mentor_profile_id' => $student->mentorProfile->id,
            'is_default' => false,
            'day_of_week' => null,
        ]);

        $this->artisan('mentor-posts:pause-expired')->assertSuccessful();

        $this->assertDatabaseHas('mentor_posts', [
            'id' => $expiredPost->id,
            'status' => 'archived',
        ]);
        $this->assertDatabaseHas('mentor_posts', [
            'id' => $rangePost->id,
            'status' => 'published',
        ]);
        $this->assertDatabaseHas('mentor_posts', [
            'id' => $todayExpiredPost->id,
            'status' => 'archived',
        ]);
        $this->assertDatabaseHas('mentor_posts', [
            'id' => $invalidWindowPost->id,
            'status' => 'archived',
        ]);
        $this->assertDatabaseHas('mentor_posts', [
            'id' => $pausedPost->id,
            'status' => 'archived',
        ]);
        $this->assertDatabaseHas('mentor_posts', [
            'id' => $archivedPost->id,
            'status' => 'archived',
        ]);
        $this->assertDatabaseHas('mentor_posts', [
            'id' => $draftPost->id,
            'status' => 'draft',
        ]);

        $ownerPosts = $this->getJson(self::ENDPOINT)
            ->assertOk()
            ->json('data');
        $expiredOwnerPost = collect($ownerPosts)->firstWhere('id', $expiredPost->id);
        $rangeOwnerPost = collect($ownerPosts)->firstWhere('id', $rangePost->id);
        $this->assertTrue($expiredOwnerPost['availability_expired']);
        $this->assertFalse($rangeOwnerPost['availability_expired']);
        $this->assertTrue(
            collect($ownerPosts)->firstWhere('id', $draftPost->id)['availability_expired']
        );
        $this->assertFalse(
            collect($ownerPosts)->firstWhere('id', $validDraftPost->id)['availability_expired']
        );
        $this->assertFalse(
            collect($ownerPosts)->firstWhere('id', $mixedDraftPost->id)['availability_expired']
        );
        $this->assertFalse(
            collect($ownerPosts)->firstWhere('id', $incompleteDraftPost->id)['availability_expired']
        );
        $this->assertTrue(
            collect($ownerPosts)->firstWhere('id', $pausedPost->id)['availability_expired']
        );
        $this->assertFalse(
            collect($ownerPosts)->firstWhere('id', $archivedPost->id)['availability_expired']
        );

        $this->postJson(self::ENDPOINT.'/'.$draftPost->id.'/publish')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots']);
        $this->assertDatabaseHas('mentor_posts', [
            'id' => $draftPost->id,
            'status' => 'draft',
        ]);

        $this->patchJson(self::ENDPOINT.'/'.$draftPost->id, [
            'availability_slots' => [$this->slot(10)],
        ])->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.availability_expired', false);
        $this->postJson(self::ENDPOINT.'/'.$draftPost->id.'/publish')
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->postJson(self::ENDPOINT.'/'.$expiredPost->id.'/resume')
            ->assertConflict();

        $this->patchJson(self::ENDPOINT.'/'.$expiredPost->id, [
            'availability_slots' => [$this->slot(26)],
        ])->assertConflict();

        $this->artisan('mentor-posts:pause-expired')
            ->expectsOutput('Archived 0 mentor posts with expired availability.')
            ->assertExitCode(0);
    }

    public function test_published_post_cannot_be_updated_to_have_no_slots(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $post = $this->createPost($student, [
            'availability_slots' => [$this->slot(10)],
        ]);

        $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT.'/'.$post->id.'/publish')
            ->assertOk();

        $this->patchJson(self::ENDPOINT.'/'.$post->id, [
            'availability_slots' => [],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots']);

        $this->assertDatabaseCount('availability', 1);
        $this->assertDatabaseHas('mentor_posts', [
            'id' => $post->id,
            'status' => 'published',
        ]);
    }

    public function test_availability_is_required_when_creating_a_post(): void
    {
        $student = $this->student();
        $this->profileFor($student);

        $payload = $this->validPayload();
        unset($payload['availability_slots']);

        $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots']);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'availability_slots' => [],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots']);

        $this->assertDatabaseCount('mentor_posts', 0);
    }

    public function test_maximum_participants_is_required_bounded_and_updatable(): void
    {
        $student = $this->student();
        $this->profileFor($student);

        $payloadWithoutCapacity = $this->validPayload();
        unset($payloadWithoutCapacity['max_participants']);

        $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT, $payloadWithoutCapacity)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['max_participants']);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'max_participants' => 1,
        ]))->assertCreated()
            ->assertJsonPath('data.max_participants', 1);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'max_participants' => 30,
            'availability_slots' => [$this->slot(10, '16:00', '17:00')],
        ]))->assertCreated()
            ->assertJsonPath('data.max_participants', 30);

        foreach ([0, 31, 'two', 2.5] as $invalidCapacity) {
            $this->postJson(self::ENDPOINT, $this->validPayload([
                'max_participants' => $invalidCapacity,
            ]))->assertUnprocessable()
                ->assertJsonValidationErrors(['max_participants']);
        }

        $post = $this->createPost($student, [
            'max_participants' => 5,
            'availability_slots' => [$this->slot(12, '15:00', '16:00')],
        ]);

        $this->patchJson(self::ENDPOINT.'/'.$post->id, [
            'max_participants' => 0,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['max_participants']);

        $this->patchJson(self::ENDPOINT.'/'.$post->id, [
            'max_participants' => 30,
        ])->assertOk()
            ->assertJsonPath('data.max_participants', 30);
    }

    public function test_custom_topics_support_one_two_and_three_selections(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $first = $this->createCustomTopic($student, 'MySQL');
        $second = $this->createCustomTopic($student, 'Flutter');
        $third = $this->createCustomTopic($student, 'Laravel');

        $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT, $this->validPayload([
                'subject_offering_id' => null,
                'custom_topic_ids' => [$first],
            ]))
            ->assertCreated()
            ->assertJsonCount(1, 'data.custom_topics')
            ->assertJsonPath('data.custom_topics.0.id', $first)
            ->assertJsonPath('data.custom_topic_id', $first);

        $twoTopics = $this->postJson(self::ENDPOINT, $this->validPayload([
            'subject_offering_id' => null,
            'custom_topic_ids' => [$first, $second],
            'availability_slots' => [$this->slot(10, '16:00', '17:00')],
        ]))->assertCreated()
            ->assertJsonCount(2, 'data.custom_topics');

        $twoTopicPostId = $twoTopics->json('data.id');
        $this->assertDatabaseCount('mentor_post_topics', 3);
        $this->assertDatabaseHas('mentor_post_topics', [
            'mentor_post_id' => $twoTopicPostId,
            'custom_topic_id' => $first,
        ]);
        $this->assertDatabaseHas('mentor_post_topics', [
            'mentor_post_id' => $twoTopicPostId,
            'custom_topic_id' => $second,
        ]);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'subject_offering_id' => null,
            'custom_topic_ids' => [$first, $second, $third],
            'availability_slots' => [$this->slot(10, '17:00', '18:00')],
        ]))->assertCreated()
            ->assertJsonCount(3, 'data.custom_topics')
            ->assertJsonPath('data.custom_topic_ids', [$first, $second, $third]);
    }

    public function test_custom_topic_selection_rejects_empty_duplicate_and_unknown_ids(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $topicId = $this->createCustomTopic($student);

        $this->actingAs($student, 'sanctum');

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'subject_offering_id' => null,
            'custom_topic_ids' => [],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['custom_topic_ids']);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'subject_offering_id' => null,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['custom_topic_ids']);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'subject_offering_id' => null,
            'custom_topic_ids' => [$topicId, $topicId],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['custom_topic_ids.1']);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'subject_offering_id' => null,
            'custom_topic_ids' => [999999],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['custom_topic_ids.0']);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'subject_offering_id' => null,
            'custom_topic_ids' => [$topicId, 'not-an-id'],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['custom_topic_ids.1']);

        $this->assertDatabaseCount('mentor_posts', 0);
        $this->assertDatabaseCount('mentor_post_topics', 0);
    }

    public function test_legacy_custom_topic_alias_creates_pivot_and_stays_consistent(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $first = $this->createCustomTopic($student, 'MySQL');
        $second = $this->createCustomTopic($student, 'Flutter');
        $third = $this->createCustomTopic($student, 'Laravel');

        $legacy = $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT, $this->validPayload([
                'subject_offering_id' => null,
                'custom_topic_id' => $first,
            ]))
            ->assertCreated()
            ->assertJsonCount(1, 'data.custom_topics')
            ->assertJsonPath('data.custom_topic_id', $first);

        $this->assertDatabaseHas('mentor_post_topics', [
            'mentor_post_id' => $legacy->json('data.id'),
            'custom_topic_id' => $first,
        ]);

        $both = $this->postJson(self::ENDPOINT, $this->validPayload([
            'subject_offering_id' => null,
            'custom_topic_id' => $first,
            'custom_topic_ids' => [$first, $second],
            'availability_slots' => [$this->slot(10, '16:00', '17:00')],
        ]))->assertCreated()
            ->assertJsonCount(2, 'data.custom_topics')
            ->assertJsonPath('data.custom_topic_id', $first);

        $this->assertDatabaseHas('mentor_post_topics', [
            'mentor_post_id' => $both->json('data.id'),
            'custom_topic_id' => $second,
        ]);

        $this->postJson(self::ENDPOINT, $this->validPayload([
            'subject_offering_id' => null,
            'custom_topic_id' => $third,
            'custom_topic_ids' => [$first, $second],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['custom_topic_id']);
    }

    public function test_update_adds_removes_and_replaces_custom_topics(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $first = $this->createCustomTopic($student, 'MySQL');
        $second = $this->createCustomTopic($student, 'Flutter');
        $third = $this->createCustomTopic($student, 'Laravel');
        $post = $this->createPost($student, [
            'subject_offering_id' => null,
            'custom_topic_ids' => [$first, $second],
        ]);

        $this->actingAs($student, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'custom_topic_ids' => [$first, $second, $third],
            ])
            ->assertOk()
            ->assertJsonCount(3, 'data.custom_topics')
            ->assertJsonPath('data.custom_topic_id', $first);

        $this->assertDatabaseCount('mentor_post_topics', 3);

        $this->patchJson(self::ENDPOINT.'/'.$post->id, [
            'custom_topic_ids' => [$third],
        ])->assertOk()
            ->assertJsonCount(1, 'data.custom_topics')
            ->assertJsonPath('data.custom_topics.0.id', $third)
            ->assertJsonPath('data.custom_topic_id', $third);

        $this->assertDatabaseCount('mentor_post_topics', 1);
        $this->assertDatabaseHas('mentor_post_topics', [
            'mentor_post_id' => $post->id,
            'custom_topic_id' => $third,
        ]);

        $this->patchJson(self::ENDPOINT.'/'.$post->id, [
            'title' => 'Topics stay when omitted',
        ])->assertOk()
            ->assertJsonCount(1, 'data.custom_topics')
            ->assertJsonPath('data.custom_topics.0.id', $third);

        $this->patchJson(self::ENDPOINT.'/'.$post->id, [
            'subject_offering_id' => $this->subjectOfferingId,
            'custom_topic_ids' => [],
        ])->assertOk()
            ->assertJsonCount(0, 'data.custom_topics')
            ->assertJsonPath('data.custom_topic_id', null)
            ->assertJsonPath('data.subject_offering_id', $this->subjectOfferingId);

        $this->assertDatabaseCount('mentor_post_topics', 0);
        $this->assertDatabaseHas('mentor_posts', [
            'id' => $post->id,
            'custom_topic_id' => null,
            'subject_offering_id' => $this->subjectOfferingId,
        ]);
    }

    public function test_failed_update_rolls_back_custom_topic_changes(): void
    {
        $owner = $this->student();
        $this->profileFor($owner);
        $first = $this->createCustomTopic($owner, 'MySQL');
        $second = $this->createCustomTopic($owner, 'Flutter');
        $post = $this->createPost($owner, [
            'subject_offering_id' => null,
            'custom_topic_ids' => [$first],
        ]);

        $otherOwner = $this->student();
        $this->profileFor($otherOwner);
        $otherPost = $this->createPost($otherOwner);
        $foreignSlot = $otherPost->availabilities()->firstOrFail();

        $this->actingAs($owner, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'title' => 'Must roll back',
                'custom_topic_ids' => [$second],
                'availability_slots' => [
                    array_merge(['id' => $foreignSlot->id], $this->slot(12)),
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots.0.id']);

        $this->assertDatabaseHas('mentor_posts', [
            'id' => $post->id,
            'title' => 'Mentor session',
            'custom_topic_id' => $first,
        ]);
        $this->assertDatabaseHas('mentor_post_topics', [
            'mentor_post_id' => $post->id,
            'custom_topic_id' => $first,
        ]);
        $this->assertDatabaseMissing('mentor_post_topics', [
            'mentor_post_id' => $post->id,
            'custom_topic_id' => $second,
        ]);
    }

    public function test_expired_published_post_reports_an_actionable_error_and_can_be_repaired(): void
    {
        $now = CarbonImmutable::parse('2026-03-10 12:00:00', 'Asia/Yangon');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);

        $student = $this->student();
        $this->profileFor($student);
        $post = $this->createPost($student, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $slot = $post->availabilities()->firstOrFail();

        $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT.'/'.$post->id.'/publish')
            ->assertOk();

        // Availability lapses while the post stays published.
        $this->setAvailability($post, '2026-03-01', '2026-03-02', '09:00', '10:00');

        // The published-post invariant is preserved, but the message now tells
        // the mentor exactly what has to change.
        $response = $this->patchJson(self::ENDPOINT.'/'.$post->id, [
            'title' => 'Title only edit',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['availability_slots']);

        $this->assertStringContainsString(
            'at least one availability slot that ends in the future',
            (string) $response->json('errors.availability_slots.0')
        );

        // Nothing was saved: the title and the publication lifecycle are intact.
        $this->assertDatabaseHas('mentor_posts', [
            'id' => $post->id,
            'title' => 'Mentor session',
            'status' => 'published',
        ]);

        // Attempting to repair after expiry commits archival and rejects the edit.
        $this->patchJson(self::ENDPOINT.'/'.$post->id, [
            'title' => 'Repaired title',
            'availability_slots' => [
                array_merge(['id' => $slot->id], $this->slot(10, '13:00', '14:00')),
            ],
        ])->assertConflict();

        $this->assertDatabaseHas('mentor_posts', [
            'id' => $post->id,
            'title' => 'Mentor session',
            'status' => 'archived',
        ]);
        $this->assertDatabaseHas('availability', [
            'id' => $slot->id,
            'mentor_post_id' => $post->id,
        ]);
    }

    public function test_expired_draft_post_still_accepts_title_only_edits(): void
    {
        $now = CarbonImmutable::parse('2026-03-10 12:00:00', 'Asia/Yangon');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);

        $student = $this->student();
        $this->profileFor($student);
        $post = $this->createPost($student, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $this->setAvailability($post, '2026-03-01', '2026-03-02', '09:00', '10:00');

        $this->actingAs($student, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, ['title' => 'Draft title edit'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Draft title edit')
            ->assertJsonPath('data.status', 'draft');
    }

    public function test_capacity_cannot_drop_below_accepted_participants(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $post = $this->createPost($student, [
            'max_participants' => 3,
            'availability_slots' => [$this->slot(10)],
        ]);
        $slot = $post->availabilities()->firstOrFail();

        $this->requestReferencing($this->student(), $slot, 'accepted');
        $this->requestReferencing($this->student(), $slot, 'accepted');

        // Two learners occupy two seats, so capacity 1 would strand one of them.
        $this->actingAs($student, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, ['max_participants' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['max_participants']);

        // At the occupied count it is still allowed.
        $this->patchJson(self::ENDPOINT.'/'.$post->id, ['max_participants' => 2])
            ->assertOk()
            ->assertJsonPath('data.max_participants', 2);
    }

    public function test_cancelled_history_does_not_count_towards_occupied_capacity(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $post = $this->createPost($student, [
            'max_participants' => 2,
            'availability_slots' => [$this->slot(10)],
        ]);
        $slot = $post->availabilities()->firstOrFail();

        $this->requestReferencing($student, $slot, 'cancelled');

        $this->actingAs($student, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, ['max_participants' => 1])
            ->assertOk()
            ->assertJsonPath('data.max_participants', 1);
    }

    public function test_unauthenticated_and_non_owner_edits_of_released_slots_are_still_denied(): void
    {
        $owner = $this->student();
        $this->profileFor($owner);
        $post = $this->createPost($owner, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $slot = $post->availabilities()->firstOrFail();
        $this->requestReferencing($owner, $slot, 'cancelled');

        $intruder = $this->student();
        $this->profileFor($intruder);

        $this->actingAs($intruder, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, ['title' => 'Hijacked'])
            ->assertForbidden();

        $this->assertDatabaseHas('mentor_posts', [
            'id' => $post->id,
            'title' => 'Mentor session',
        ]);
    }

    public function test_archived_post_stays_uneditable_even_with_only_cancelled_history(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $post = $this->createPost($student, [
            'availability_slots' => [$this->slot(10)],
        ]);
        $slot = $post->availabilities()->firstOrFail();
        $this->requestReferencing($student, $slot, 'cancelled');

        $this->actingAs($student, 'sanctum')
            ->postJson(self::ENDPOINT.'/'.$post->id.'/archive')
            ->assertOk();

        $this->patchJson(self::ENDPOINT.'/'.$post->id, ['title' => 'Archived edit'])
            ->assertConflict();

        $this->assertDatabaseHas('mentor_posts', [
            'id' => $post->id,
            'title' => 'Mentor session',
            'status' => 'archived',
        ]);
    }

    public function test_slot_replacement_preserves_request_and_booking_history(): void
    {
        $student = $this->student();
        $this->profileFor($student);
        $post = $this->createPost($student, [
            'availability_slots' => [$this->slot(10), $this->slot(20)],
        ]);
        $slots = $post->availabilities()->orderBy('id')->get();
        $referenced = $slots->first();
        $removable = $slots->last();

        $requestId = $this->requestReferencing($student, $referenced, 'cancelled');

        $this->actingAs($student, 'sanctum')
            ->patchJson(self::ENDPOINT.'/'.$post->id, [
                'availability_slots' => [
                    array_merge(['id' => $referenced->id], $this->slot(10)),
                ],
            ])
            ->assertOk();

        // The referenced slot row is retained (history keeps pointing at it) and
        // the unreferenced one is removed as normal.
        $this->assertDatabaseHas('availability', ['id' => $referenced->id]);
        $this->assertDatabaseMissing('availability', ['id' => $removable->id]);
        $this->assertDatabaseHas('peer_learning_requests', [
            'id' => $requestId,
            'availability_id' => $referenced->id,
        ]);
    }

    private function student(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'student',
            'status' => 'active',
        ], $attributes));
    }

    private function profileFor(User $user, bool $isActive = true): MentorProfile
    {
        return MentorProfile::query()->create([
            'user_id' => $user->id,
            'is_active' => $isActive,
        ]);
    }

    private function createPost(User $user, array $overrides = []): MentorPost
    {
        if (! $user->mentorProfile) {
            $this->profileFor($user);
        }

        $response = $this->actingAs($user, 'sanctum')
            ->postJson(self::ENDPOINT, $this->validPayload($overrides));

        $response->assertCreated();

        return MentorPost::query()->findOrFail($response->json('data.id'));
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'subject_offering_id' => $this->subjectOfferingId,
            'title' => 'Mentor session',
            'description' => 'A practical learning session.',
            'teaching_mode' => 'online',
            'meeting_platform' => 'Google Meet',
            'meeting_url' => 'https://meet.google.com/example',
            'campus_location_id' => null,
            'max_participants' => 1,
            'availability_slots' => [$this->slot(10)],
        ], $overrides);
    }

    private function postAttributes(array $overrides = []): array
    {
        return array_merge([
            'subject_offering_id' => $this->subjectOfferingId,
            'title' => 'Mentor session',
            'description' => 'A practical learning session.',
            'teaching_mode' => 'online',
            'meeting_platform' => 'Google Meet',
            'meeting_url' => 'https://meet.google.com/example',
        ], $overrides);
    }

    private function slot(
        int $startDays = 10,
        string $startTime = '15:00',
        string $endTime = '16:00',
        int $endDays = 1,
        int $startDaysAdjustment = 0
    ): array {
        $startDate = now('Asia/Yangon')
            ->addDays($startDays + $startDaysAdjustment)
            ->toDateString();

        return [
            'start_date' => $startDate,
            'end_date' => now('Asia/Yangon')
                ->addDays($startDays + $startDaysAdjustment + $endDays)
                ->toDateString(),
            'start_time' => $startTime,
            'end_time' => $endTime,
        ];
    }

    private function setAvailability(
        MentorPost $post,
        string $startDate,
        string $endDate,
        string $startTime,
        string $endTime
    ): void {
        DB::table('availability')
            ->where('mentor_post_id', $post->id)
            ->update([
                'start_date' => $startDate,
                'end_date' => $endDate,
                'start_time' => $startTime,
                'end_time' => $endTime,
            ]);
    }

    private function createSubjectOffering(): int
    {
        $subjectId = DB::table('subjects')->insertGetId([
            'subject_name' => 'Mathematics',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('subject_offerings')->insertGetId([
            'subject_id' => $subjectId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createCustomTopic(User $user, string $title = 'Custom algebra'): int
    {
        return DB::table('custom_topics')->insertGetId([
            'user_id' => $user->id,
            'title' => $title,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createCampusLocation(bool $isActive = true): int
    {
        return DB::table('campus_locations')->insertGetId([
            'name' => 'Main Library',
            'is_active' => $isActive,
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

        Schema::create('campus_locations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('building')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('mentor_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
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
            $table->foreignId('subject_id')->nullable()->constrained();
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

        Schema::create('peer_learning_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('learner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('availability_id')
                ->nullable()
                ->constrained('availability')
                ->nullOnDelete();
            $table->string('status')->default('open');
            $table->string('source')->default('feed');
            $table->timestamps();
        });

        // Capacity enforcement reads peers' matches, so this fixture must model
        // the real schema instead of relying on a missing-table fallback.
        Schema::create('peer_learning_matches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('peer_learning_request_id')
                ->constrained('peer_learning_requests')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('mentor_profile_id');
            $table->unsignedBigInteger('mentor_post_id')->nullable();
            $table->text('message')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedInteger('confirmed_arrangement_version')->default(1);
            $table->json('confirmed_arrangement_snapshot')->nullable();
            $table->timestamp('arrangement_confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mentoring_bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('peer_learning_match_id')->constrained()->restrictOnDelete();
            $table->string('status');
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
    }
}
