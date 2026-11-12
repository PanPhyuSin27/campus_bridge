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
            'campus_location_id' => $this->campus_location_id,
            'title' => $this->title,
            'description' => $this->description,
            'learning_goal' => $this->learning_goal,
            'preferred_mode' => $this->preferred_mode,
            'preferred_availability' => $this->preferred_availability,
            'status' => $this->status,
            'matches_count' => $this->whenCounted('peerLearningMatches'),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
