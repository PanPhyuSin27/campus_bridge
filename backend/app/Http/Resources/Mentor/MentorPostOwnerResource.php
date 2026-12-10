<?php

namespace App\Http\Resources\Mentor;

use App\Repositories\Contracts\Mentor\MentorPostRepositoryInterface;
use App\Services\Mentor\AvailabilityWindow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MentorPostOwnerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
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
            // Availability can only be edited while no proposed or confirmed
            // booking exists. Meeting details stay editable regardless.
            'availability_change_locked' => (bool) (
                $this->has_active_bookings
                ?? $this->hasActiveBookings()
            ),
            'status' => $this->status,
            // Authoritative archive gate for the owner UI. The server re-checks
            // the same counts under the post lock before archiving, so this is
            // only an explanation aid, never the enforcement point.
            'archive_blockers' => $this->archiveBlockers(),
            'availability_expired' => in_array($this->status, ['draft', 'published', 'paused'], true)
                && $this->relationLoaded('availabilities')
                && AvailabilityWindow::hasCompleteSlot($this->availabilities)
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
                ])->values()
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    /**
     * Pending/accepted matches and pending/confirmed bookings that make an
     * archive unsafe. History alone never blocks it.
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
                'accepted_matches' => (int) ($this->unresolved_accepted_matches_count ?? 0),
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
