<?php

namespace App\Http\Resources\PeerLearning;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MentoringBookingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $booking = $this->resource;
        $match = $booking->peerLearningMatch;
        $mentorPost = $match->mentorPost;
        $isMentor = $this->isMentor($request);
        $isLearner = $this->isLearner($request);
        $postTopicTitles = [];

        if ($mentorPost?->customTopic?->title) {
            $postTopicTitles[] = $mentorPost->customTopic->title;
        }

        if ($mentorPost?->subjectOffering?->subject?->subject_name) {
            $postTopicTitles[] = $mentorPost->subjectOffering->subject->subject_name;
        }

        foreach ($mentorPost?->customTopics ?? [] as $topic) {
            $postTopicTitles[] = $topic->title;
        }

        // Hide private info from unconfirmed learners
        $showPrivate = $isMentor || ($isLearner && $booking->status === 'confirmed');

        return [
            'id' => (int) $booking->id,
            'peer_learning_match_id' => (int) $booking->peer_learning_match_id,
            'scheduled_at' => $booking->scheduled_at?->toISOString(),
            'duration_minutes' => (int) $booking->duration_minutes,
            'mode' => $booking->mode,
            'location_or_link' => $showPrivate ? $booking->location_or_link : null,
            'notes' => $showPrivate ? $booking->notes : null,
            'status' => $booking->status,
            'mentor_post' => $mentorPost ? [
                'id' => (int) $mentorPost->id,
                'title' => $mentorPost->title,
                'teaching_mode' => $mentorPost->teaching_mode,
                'topic_titles' => array_values(array_unique($postTopicTitles)),
                // A confirmed booking stays valid when its post is paused or
                // archived, so its lifecycle is exposed without implying the
                // booking itself changed.
                'status' => $mentorPost->status,
            ] : null,
            'learner' => $isMentor && $match->peerLearningRequest?->learner ? [
                'id' => (int) $match->peerLearningRequest->learner->id,
                'name' => $match->peerLearningRequest->learner->name,
            ] : null,
            'mentor' => $isLearner && $match->mentorProfile?->user ? [
                'id' => (int) $match->mentorProfile->user->id,
                'name' => $match->mentorProfile->user->name,
            ] : null,
            'created_at' => $booking->created_at?->toISOString(),
            'updated_at' => $booking->updated_at?->toISOString(),
        ];
    }

    private function isMentor(Request $request): bool
    {
        $user = $request->user();

        if (! $user) {
            return false;
        }

        $match = $this->resource->peerLearningMatch;

        return (int) ($match->mentorProfile?->user_id) === (int) $user->getKey();
    }

    private function isLearner(Request $request): bool
    {
        $user = $request->user();

        if (! $user) {
            return false;
        }

        $match = $this->resource->peerLearningMatch;

        return (int) ($match->peerLearningRequest?->learner_id) === (int) $user->getKey();
    }
}
