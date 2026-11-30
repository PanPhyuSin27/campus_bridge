<?php

namespace App\Http\Resources\Mentor;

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
            'status' => $this->status,
            'availability_expired' => in_array($this->status, ['draft', 'published', 'paused'], true)
                && $this->relationLoaded('availabilities')
                && AvailabilityWindow::hasCompleteSlot($this->availabilities)
                && ! AvailabilityWindow::hasUsableSlot($this->availabilities),
            'max_participants' => (int) $this->max_participants,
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
}
