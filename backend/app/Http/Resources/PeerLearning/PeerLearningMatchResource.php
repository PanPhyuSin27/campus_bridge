<?php

namespace App\Http\Resources\PeerLearning;

use App\Services\Mentor\MentorPostArrangement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PeerLearningMatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'peer_learning_request_id' => (int) $this->peer_learning_request_id,
            'mentor_profile_id' => (int) $this->mentor_profile_id,
            'mentor_post_id' => $this->mentor_post_id === null
                ? null
                : (int) $this->mentor_post_id,
            'message' => $this->message,
            'status' => $this->status,
            'requires_confirmation' => $this->resource->loadMissing('mentorPost.availabilities')
                && $this->requiresReconfirmation(),
            'arrangement_version' => $this->mentorPost?->arrangement_version,
            'confirmed_arrangement_version' => $this->confirmed_arrangement_version,
            'confirmed_arrangement' => $this->confirmed_arrangement_snapshot
                ? MentorPostArrangement::describe($this->confirmed_arrangement_snapshot)
                : null,
            'current_arrangement' => $this->mentorPost
                ? MentorPostArrangement::describe(
                    MentorPostArrangement::snapshot($this->mentorPost)
                )
                : null,
            'mentor_post' => $this->whenLoaded('mentorPost', fn () => $this->mentorPost
                ? [
                    'id' => (int) $this->mentorPost->id,
                    'title' => $this->mentorPost->title,
                    'topic_titles' => $this->mentorPostTopicTitles(),
                    'teaching_mode' => $this->mentorPost->teaching_mode,
                    'status' => $this->mentorPost->status,
                ]
                : null),
            'peer_learning_request' => $this->whenLoaded(
                'peerLearningRequest',
                fn () => $this->peerLearningRequest
                    ? [
                        'id' => (int) $this->peerLearningRequest->id,
                        'title' => $this->peerLearningRequest->title,
                        'description' => $this->peerLearningRequest->description,
                        'topic_title' => $this->peerLearningRequest->customTopic?->title
                            ?? $this->peerLearningRequest->subjectOffering?->subject?->subject_name,
                        'learner' => $this->peerLearningRequest->relationLoaded('learner')
                            ? [
                                'id' => (int) $this->peerLearningRequest->learner->id,
                                'name' => $this->peerLearningRequest->learner->name,
                            ]
                            : null,
                    ]
                    : null
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    /** @return list<string> */
    private function mentorPostTopicTitles(): array
    {
        $post = $this->mentorPost;
        if ($post === null) {
            return [];
        }

        $titles = [];

        if ($post->relationLoaded('subjectOffering')
            && $post->subjectOffering?->relationLoaded('subject')) {
            $titles[] = $post->subjectOffering->subject?->subject_name;
        }

        if ($post->relationLoaded('customTopic')) {
            $titles[] = $post->customTopic?->title;
        }

        if ($post->relationLoaded('customTopics')) {
            foreach ($post->customTopics as $topic) {
                $titles[] = $topic->title;
            }
        }

        return array_values(array_unique(array_filter(
            array_map(static fn (?string $title): string => trim((string) $title), $titles),
            static fn (string $title): bool => $title !== ''
        )));
    }
}
