<?php

namespace App\Notifications\PeerLearning;

use App\Models\MentoringBooking;
use App\Services\Mentor\AvailabilityWindow;
use Illuminate\Notifications\Notification;

class MentorCancelledConfirmedSession extends Notification
{
    public function __construct(private readonly MentoringBooking $booking) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $booking = $this->booking->loadMissing([
            'peerLearningMatch.mentorProfile.user',
            'peerLearningMatch.mentorPost',
        ]);
        $match = $booking->peerLearningMatch;
        $mentorName = $match?->mentorProfile?->user?->name ?? 'Your mentor';
        $postTitle = $match?->mentorPost?->title ?? 'your mentoring session';
        $scheduledAt = $booking->scheduled_at
            ?->copy()
            ->setTimezone(AvailabilityWindow::TIMEZONE);
        $formattedDate = $scheduledAt?->format('M j, Y \\a\\t g:i A') ?? 'the scheduled time';

        return [
            'event' => 'peer_learning.session_cancelled',
            'title' => 'Confirmed session cancelled',
            'message' => "{$mentorName} cancelled your confirmed session for \"{$postTitle}\" on {$formattedDate}.",
            'action_url' => '/peer-learning/bookings?booking='.$booking->id,
            'cancelled_by' => 'mentor',
            'mentoring_booking_id' => (int) $booking->id,
            'peer_learning_match_id' => $match?->id === null ? null : (int) $match->id,
            'mentor_post_id' => $match?->mentor_post_id === null
                ? null
                : (int) $match->mentor_post_id,
            'mentor_name' => $mentorName,
            'mentor_post_title' => $postTitle,
            'scheduled_at' => $booking->scheduled_at?->toISOString(),
        ];
    }
}
