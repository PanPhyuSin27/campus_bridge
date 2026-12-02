<?php

namespace App\Http\Resources\PeerLearning;

use App\Models\PeerLearningMatch;
use App\Services\Mentor\AvailabilityWindow;
use App\Services\Mentor\MentorPostArrangement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LearnerMatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var PeerLearningMatch $match */
        $match = $this->resource;

        $mentorUser = $match->mentorProfile?->user;
        $bookings = $match->mentoringBookings;
        $activeBooking = $bookings->first(
            fn ($booking) => in_array($booking->status, ['pending', 'confirmed'], true)
        );
        // Prefer the booking that still matters. Falling back to the latest
        // row keeps a cancelled/declined session visible as history instead of
        // making the card look as if nothing was ever proposed.
        $latestBooking = $activeBooking ?? $bookings->sortByDesc('id')->first();

        $topicTitle = $match->peerLearningRequest?->customTopic?->title
            ?? $match->peerLearningRequest?->subjectOffering?->subject?->subject_name;

        return [
            'id' => (int) $match->id,
            'status' => $match->status,
            'requires_confirmation' => $match->requiresReconfirmation(),
            'arrangement_version' => $match->mentorPost?->arrangement_version,
            'confirmed_arrangement_version' => (int) $match->confirmed_arrangement_version,
            'confirmed_arrangement' => $match->confirmed_arrangement_snapshot
                ? MentorPostArrangement::describe($match->confirmed_arrangement_snapshot)
                : null,
            'current_arrangement' => $match->mentorPost
                ? MentorPostArrangement::describe(
                    MentorPostArrangement::snapshot(
                        $match->mentorPost->loadMissing('availabilities')
                    ),
                    $match->confirmed_arrangement_snapshot
                )
                : null,
            'message' => $match->message,
            'mentor' => $mentorUser ? [
                'id' => (int) $mentorUser->id,
                'name' => $mentorUser->name,
                'avatar_url' => $mentorUser->studentProfile?->avatar_url,
            ] : null,
            'mentor_post' => $match->mentorPost ? [
                'id' => (int) $match->mentorPost->id,
                'title' => $match->mentorPost->title,
                'teaching_mode' => $match->mentorPost->teaching_mode,
                // Lifecycle state, so the learner can tell a paused or retired
                // post apart from a cancelled or completed match.
                'status' => $match->mentorPost->status,
            ] : null,
            'topic_title' => $topicTitle,
            // An accepted match with no active booking is still waiting for the
            // mentor to propose a session.
            'awaiting_scheduling' => $match->status === 'accepted' && $activeBooking === null,
            // An archived post is read-only, but a learner accepted before the
            // archive may still need a session. When that post's availability
            // has already lapsed, scheduling is impossible and the learner is
            // told so instead of waiting forever.
            'archived_availability_expired' => $this->archivedAvailabilityExpired($match),
            // Only a non-sensitive summary is exposed. The private meeting link
            // stays hidden until the learner confirms the booking.
            'booking' => $latestBooking ? [
                'id' => (int) $latestBooking->id,
                'status' => $latestBooking->status,
                'scheduled_at' => $latestBooking->scheduled_at?->toISOString(),
                'mode' => $latestBooking->mode,
            ] : null,
            'created_at' => $match->created_at?->toISOString(),
        ];
    }

    private function archivedAvailabilityExpired(PeerLearningMatch $match): bool
    {
        $post = $match->mentorPost;

        if ($post === null || $post->status !== 'archived') {
            return false;
        }

        $slots = $post->relationLoaded('availabilities')
            ? $post->availabilities
            : $post->availabilities()->get();

        return ! AvailabilityWindow::hasUsableSlot($slots);
    }
}
