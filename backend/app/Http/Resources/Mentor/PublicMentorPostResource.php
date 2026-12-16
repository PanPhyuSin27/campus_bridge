<?php

namespace App\Http\Resources\Mentor;

use App\Http\Resources\Mentor\Concerns\FormatsMentorDiscovery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicMentorPostResource extends JsonResource
{
    use FormatsMentorDiscovery;

    public function toArray(Request $request): array
    {
        $slots = $this->availabilitySlotsForPost($this->resource);
        $upcomingSlots = array_values(array_filter(
            $slots,
            fn (array $slot): bool => $slot['is_upcoming']
        ));
        $mentor = $this->relationLoaded('mentorProfile') && $this->mentorProfile
            ? $this->mentorIdentityPayload($this->mentorProfile)
            : null;

        return [
            'id' => (int) $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'mentor' => $mentor,
            'topics' => $this->topicsForPost($this->resource),
            'teaching_mode' => $this->teaching_mode,
            'meeting_platform' => $this->meeting_platform,
            'campus_location' => $this->whenLoaded(
                'campusLocation',
                fn () => $this->campusLocation
                    ? [
                        'id' => (int) $this->campusLocation->id,
                        'name' => $this->campusLocation->name,
                        'building' => $this->campusLocation->building,
                    ]
                    : null
            ),
            'max_participants' => (int) $this->max_participants,
            'occupied_participants_count' => (int) ($this->occupied_participants_count ?? 0),
            'remaining_capacity' => max(
                0,
                (int) $this->max_participants - (int) ($this->occupied_participants_count ?? 0)
            ),
            'is_full' => (int) ($this->occupied_participants_count ?? 0) >= (int) $this->max_participants,
            'viewer_request_status' => $this->whenHas('viewer_request_status'),
            'availability_slots' => $slots,
            'has_upcoming_availability' => $upcomingSlots !== [],
            'next_available_at' => $this->nextAvailableAt($upcomingSlots),
            'status' => $this->status,
            'mentor_profile_id' => (int) $this->mentor_profile_id,
            'subject_offering_id' => $this->subject_offering_id
                ? (int) $this->subject_offering_id
                : null,
            'custom_topic_id' => $this->custom_topic_id
                ? (int) $this->custom_topic_id
                : null,
            'campus_location_id' => $this->campus_location_id
                ? (int) $this->campus_location_id
                : null,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
