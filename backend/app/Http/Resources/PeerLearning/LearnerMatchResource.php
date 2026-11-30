<?php

namespace App\Http\Resources\PeerLearning;

use App\Models\PeerLearningMatch;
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
            ] : null,
            'topic_title' => $topicTitle,
            // An accepted match with no active booking is still waiting for the
            // mentor to propose a session.
            'awaiting_scheduling' => $match->status === 'accepted' && $activeBooking === null,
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
}
