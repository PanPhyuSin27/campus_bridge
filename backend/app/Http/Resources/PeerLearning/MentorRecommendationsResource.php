<?php

namespace App\Http\Resources\PeerLearning;

use App\Models\MentorPost;
use App\Models\PeerLearningRequest;
use App\Services\Matching\Data\MatchResult;
use App\Services\Matching\Data\RankedMatch;
use App\Services\Matching\MentorRecommendationService;
use App\Services\Mentor\AvailabilityWindow;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Mentor-centric recommendation payload.
 *
 * One card per mentor. Each card carries every compatible post, already filtered
 * and capacity-checked by the matching strategy. Raw Eloquent models and the
 * MatchingService result are never serialized directly.
 */
class MentorRecommendationsResource extends JsonResource
{
    public function __construct(
        private readonly MatchResult $result,
        private readonly PeerLearningRequest $learningRequest,
        private readonly MentorRecommendationService $service,
        private readonly CarbonImmutable $generatedAt
    ) {
        parent::__construct($result);
    }

    public function toArray(Request $request): array
    {
        return [
            'meta' => [
                'peer_learning_request_id' => (int) $this->learningRequest->id,
                'generated_at' => $this->generatedAt->toIso8601String(),
                'requested_limit' => $this->result->limit,
                'returned_count' => $this->result->count(),
            ],
            'data' => array_map(
                fn (RankedMatch $ranked): array => $this->card($ranked),
                $this->result->matches
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function card(RankedMatch $ranked): array
    {
        $payload = $ranked->candidate->payload;
        $profile = $payload['mentor_profile'];
        $mentor = $profile?->user;

        /** @var array<int, MentorPost> $posts */
        $posts = $payload['posts'];

        $compatiblePosts = array_map(
            fn (MentorPost $post): array => $this->post($post, $ranked),
            $posts
        );

        return [
            'mentor' => [
                'mentor_profile_id' => (int) ($profile?->id ?? 0),
                'user_id' => (int) ($profile?->user_id ?? 0),
                'name' => $mentor?->name,
            ],
            'rank' => $ranked->rank,
            'reasons' => array_values($ranked->reasons),
            'compatible_posts_count' => count($posts),
            'compatible_posts' => array_values($compatiblePosts),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function post(MentorPost $post, RankedMatch $ranked): array
    {
        $capacity = $this->service->capacityForPost($ranked->candidate, $post);

        return [
            'id' => (int) $post->id,
            'title' => $post->title,
            'teaching_mode' => $post->teaching_mode,
            'topics' => $this->topics($post),
            'availability_slots' => $this->availabilitySlots($post),
            'next_available_at' => $this->nextAvailableAt($post),
            'max_participants' => $capacity['max_participants'],
            'occupied_participants_count' => $capacity['occupied_participants_count'],
            'remaining_capacity' => $capacity['remaining_capacity'],
            'is_full' => $capacity['is_full'],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function topics(MentorPost $post): array
    {
        $topics = [];

        if ($post->subject_offering_id !== null) {
            $topics[] = [
                'type' => 'official',
                'id' => (int) $post->subject_offering_id,
                'title' => $post->subjectOffering?->subject?->subject_name,
            ];
        }

        foreach ($post->customTopics as $topic) {
            $topics[] = [
                'type' => 'custom',
                'id' => (int) $topic->id,
                'title' => $topic->title,
            ];
        }

        if ($topics === [] && $post->customTopic !== null) {
            $topics[] = [
                'type' => 'custom',
                'id' => (int) $post->customTopic->id,
                'title' => $post->customTopic->title,
            ];
        }

        return $topics;
    }

    /**
     * Public availability only: date and time windows. No meeting link or
     * booking reference is ever included.
     *
     * @return array<int, array<string, mixed>>
     */
    private function availabilitySlots(MentorPost $post): array
    {
        $now = AvailabilityWindow::now();

        return $post->availabilities
            ->filter(fn ($slot): bool => AvailabilityWindow::isUsable($slot, $now))
            ->map(fn ($slot): array => [
                'start_date' => AvailabilityWindow::dateValue($slot->start_date),
                'end_date' => AvailabilityWindow::dateValue($slot->end_date),
                'start_time' => AvailabilityWindow::timeValue($slot->start_time),
                'end_time' => AvailabilityWindow::timeValue($slot->end_time),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, string|null>|null
     */
    private function nextAvailableAt(MentorPost $post): ?array
    {
        $slot = $this->availabilitySlots($post)[0] ?? null;

        if ($slot === null) {
            return null;
        }

        return [
            'start_date' => $slot['start_date'],
            'start_time' => $slot['start_time'],
        ];
    }
}
