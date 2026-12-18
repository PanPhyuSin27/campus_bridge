<?php

namespace App\Http\Resources\Mentor;

use App\Http\Resources\Mentor\Concerns\FormatsMentorDiscovery;
use App\Repositories\Contracts\Mentor\MentorPostRepositoryInterface;
use App\Services\Mentor\AvailabilityWindow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MentorPostOwnerResource extends JsonResource
{
    use FormatsMentorDiscovery;

    public function toArray(Request $request): array
    {
        $availabilitySlots = $this->availabilitySlotsForPost($this->resource);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'selected_topic' => $this->when(
                $this->relationLoaded('subjectOffering')
                    || $this->relationLoaded('customTopic'),
                fn () => $this->customTopic
                    ? [
                        'type' => 'custom',
                        'id' => $this->customTopic->id,
                        'title' => $this->customTopic->title,
                        'subtitle' => $this->customTopic->subtitle,
                    ]
                    : ($this->subjectOffering
                        ? [
                            'type' => 'subject_offering',
                            'id' => $this->subjectOffering->id,
                            'subject_offering_id' => $this->subjectOffering->id,
                            'title' => $this->subjectOffering->subject?->subject_name,
                        ]
                        : null)
            ),
            'subject_offering_id' => $this->subject_offering_id,
            'custom_topic_id' => $this->custom_topic_id,
            'custom_topic_ids' => $this->whenLoaded(
                'customTopics',
                fn () => $this->customTopics
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->values()
            ),
            'custom_topics' => $this->whenLoaded(
                'customTopics',
                fn () => $this->customTopics->map(fn ($topic): array => [
                    'id' => $topic->id,
                    'title' => $topic->title,
                    'subtitle' => $topic->subtitle,
                ])->values()
            ),
            'teaching_mode' => $this->teaching_mode,
            'meeting_platform' => $this->meeting_platform,
            'meeting_url' => $this->meeting_url,
            'campus_location' => $this->whenLoaded(
                'campusLocation',
                fn () => $this->campusLocation
                    ? [
                        'id' => $this->campusLocation->id,
                        'name' => $this->campusLocation->name,
                        'building' => $this->campusLocation->building,
                    ]
                    : null
            ),
            'campus_location_id' => $this->campus_location_id,
            // The edit form uses this to lock topic selection without blocking
            // availability, title, description, mode or meeting edits.
            'topic_change_locked' => (bool) (
                $this->has_active_topic_commitments
                ?? $this->hasActiveTopicCommitments()
            ),
            // A pending or confirmed booking locks editing the post entirely.
            // Historical bookings (completed, rejected, cancelled) never do.
            'has_active_booking' => (bool) (
                $this->has_active_bookings
                ?? $this->hasActiveBookings()
            ),
            // Availability can only be edited while no proposed or confirmed
            // booking exists.
            'availability_change_locked' => (bool) (
                $this->has_active_bookings
                ?? $this->hasActiveBookings()
            ),
            'status' => $this->status,
            // Deletion is allowed only for an archived post with no learner
            // history. The service rechecks both conditions under lock.
            'can_delete' => $this->status === 'archived'
                && ! (bool) ($this->has_learner_history
                    ?? $this->peerLearningMatches()->exists())
                && ! (bool) ($this->has_availability_requests
                    ?? $this->availabilities()->whereHas('learningRequests')->exists()),
            // Authoritative archive gate for the owner UI. The server re-checks
            // the same counts under the post lock before archiving, so this is
            // only an explanation aid, never the enforcement point.
            'archive_blockers' => $this->archiveBlockers(),
            'availability_expired_at' => $this->availability_expired_at?->toISOString(),
            'availability_expired' => $this->status === 'archived'
                ? $this->availability_expired_at !== null
                : in_array($this->status, ['draft', 'published', 'paused'], true)
                    && $this->relationLoaded('availabilities')
                    && ($this->availability_expired_at !== null || AvailabilityWindow::hasCompleteSlot($this->availabilities))
                    && ! AvailabilityWindow::hasUsableSlot($this->availabilities),
            'max_participants' => (int) $this->max_participants,
            'occupied_participants_count' => (int) ($this->occupied_participants_count ?? 0),
            'availability_slots' => $this->whenLoaded(
                'availabilities',
                fn () => $this->availabilities->map(fn ($slot): array => [
                    'id' => $slot->id,
                    'start_date' => $slot->start_date
                        ? substr((string) $slot->start_date, 0, 10)
                        : null,
                    'end_date' => $slot->end_date
                        ? substr((string) $slot->end_date, 0, 10)
                        : null,
                    'start_time' => $slot->start_time
                        ? substr((string) $slot->start_time, 0, 5)
                        : null,
                    'end_time' => $slot->end_time
                        ? substr((string) $slot->end_time, 0, 5)
                        : null,
                    'is_upcoming' => $this->slotIsUpcoming($slot, AvailabilityWindow::now()),
                ])->values()
            ),
            // Same availability summary the public card uses: the earliest
            // upcoming usable slot and the upcoming-slot count come from the
            // shared helper so expired slots never count and a still-usable
            // multi-day window stays eligible.
            'next_available_at' => $this->when(
                $this->relationLoaded('availabilities'),
                fn () => $this->nextAvailableAt($this->ownerUpcomingSlots($availabilitySlots))
            ),
            'has_upcoming_availability' => $this->when(
                $this->relationLoaded('availabilities'),
                fn () => $this->ownerUpcomingSlots($availabilitySlots) !== []
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $slots
     * @return array<int, array<string, mixed>>
     */
    private function ownerUpcomingSlots(array $slots): array
    {
        return array_values(array_filter(
            $slots,
            fn (array $slot): bool => $slot['is_upcoming'] === true
        ));
    }

    /**
     * Pending/accepted matches and pending/confirmed bookings that make an
     * archive unsafe. History alone never blocks it.
     *
     * An accepted learner who already has a pending or confirmed booking is
     * represented by the booking totals and is NOT counted again as awaiting a
     * session.
     *
     * @return array{pending_matches: int, accepted_matches: int, pending_bookings: int, confirmed_bookings: int, total: int}
     */
    private function archiveBlockers(): array
    {
        // Already archived posts have nothing left to decide.
        if ($this->status === 'archived') {
            return [
                'pending_matches' => 0,
                'accepted_matches' => 0,
                'pending_bookings' => 0,
                'confirmed_bookings' => 0,
                'total' => 0,
            ];
        }

        // The owner list and single-post endpoints eager-load these counts, so
        // rendering a page of posts costs no extra queries. The fallback covers
        // models loaded another way (for example immediately after a write).
        // `getAttributes()` is used because the attribute bag is protected and
        // `$this->attributes` would resolve to a (missing) model attribute.
        $attributes = $this->resource->getAttributes();

        if (array_key_exists('unresolved_pending_matches_count', $attributes)) {
            $counts = [
                'pending_matches' => (int) ($this->unresolved_pending_matches_count ?? 0),
                'accepted_matches' => (int) (
                    $this->awaiting_session_learners_count
                    ?? $this->unresolved_accepted_matches_count
                    ?? 0
                ),
                'pending_bookings' => (int) ($this->unresolved_pending_bookings_count ?? 0),
                'confirmed_bookings' => (int) ($this->unresolved_confirmed_bookings_count ?? 0),
            ];
        } else {
            $counts = app(MentorPostRepositoryInterface::class)
                ->unresolvedCommitments((int) $this->id);
        }

        return array_merge($counts, ['total' => array_sum($counts)]);
    }
}
