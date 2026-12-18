<?php

namespace App\Http\Resources\PeerLearning;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PeerLearningRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject_offering_id' => $this->subject_offering_id,
            'custom_topic_id' => $this->custom_topic_id,
            'title' => $this->title,
            'description' => $this->description,
            'learning_goal' => $this->learning_goal,
            'preferred_mode' => $this->preferred_mode,
            'preferred_availability' => $this->preferred_availability,
            'preferred_start_date' => $this->preferred_start_date
                ? substr((string) $this->preferred_start_date, 0, 10)
                : null,
            'preferred_end_date' => $this->preferred_end_date
                ? substr((string) $this->preferred_end_date, 0, 10)
                : null,
            'preferred_start_time' => $this->preferred_start_time
                ? substr((string) $this->preferred_start_time, 0, 5)
                : null,
            'preferred_end_time' => $this->preferred_end_time
                ? substr((string) $this->preferred_end_time, 0, 5)
                : null,
            'custom_topic' => $this->whenLoaded('customTopic', fn () => $this->customTopic
                ? [
                    'id' => $this->customTopic->id,
                    'title' => $this->customTopic->title,
                ]
                : null),
            'topic_title' => $this->when(
                $this->relationLoaded('customTopic')
                    || $this->relationLoaded('subjectOffering'),
                fn () => $this->customTopic?->title
                    ?? $this->subjectOffering?->subject?->subject_name
            ),
            'learner' => $this->whenLoaded('learner', fn () => $this->learner
                ? [
                    'id' => $this->learner->id,
                    'name' => $this->learner->name,
                    'avatar_url' => $this->learner->relationLoaded('studentProfile')
                        ? $this->learner->studentProfile?->avatar_url
                        : null,
                    'bio' => $this->learner->relationLoaded('studentProfile')
                        ? $this->learner->studentProfile?->bio
                        : null,
                    'academic_information' => $this->learner->relationLoaded('academicEnrollments')
                        ? $this->academicInformation()
                        : null,
                ]
                : null),
            'status' => $this->status,
            'source' => $this->source,
            'matches_count' => $this->whenCounted('peerLearningMatches'),
            // Derived dynamically from the recommendation strategy for owned
            // requests; absent on feed items and treated as false.
            'has_recommendations' => (bool) (
                $this->resource->getAttribute('has_recommendations') ?? false
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    private function academicInformation(): ?array
    {
        $enrollment = $this->learner->academicEnrollments->firstWhere('status', 'active')
            ?? $this->learner->academicEnrollments->first();

        if ($enrollment === null) {
            return null;
        }

        return [
            'academic_year' => $enrollment->academicYear?->name,
            'year_level' => $enrollment->yearLevel?->name,
            'semester' => $enrollment->semester?->name,
            'major_code' => $enrollment->major?->code,
        ];
    }
}
