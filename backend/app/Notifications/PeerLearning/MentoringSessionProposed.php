<?php

namespace App\Notifications\PeerLearning;

use App\Models\MentoringBooking;
use App\Services\Mentor\AvailabilityWindow;
use Illuminate\Notifications\Notification;

class MentoringSessionProposed extends Notification
{
    public function __construct(private readonly MentoringBooking $booking) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $booking = $this->booking->loadMissing([
            'peerLearningMatch.peerLearningRequest',
            'peerLearningMatch.mentorPost',
            'peerLearningMatch.mentorProfile.user',
        ]);
        $match = $booking->peerLearningMatch;
        $mentorName = $match?->mentorProfile?->user?->name ?? 'Your mentor';
        $postTitle = $match?->mentorPost?->title ?? 'your learning request';
        $scheduledAt = $booking->scheduled_at
            ?->copy()
            ->setTimezone(AvailabilityWindow::TIMEZONE);
        $formattedDate = $scheduledAt?->format('M j, Y \\a\\t g:i A') ?? 'a new time';

        return [
            'event' => 'peer_learning.session_proposed',
            'title' => 'New session proposal',
            'message' => "{$mentorName} proposed a session for \"{$postTitle}\" on {$formattedDate}.",
            'action_url' => '/peer-learning/bookings?booking='.$booking->id,
            'mentoring_booking_id' => (int) $booking->id,
            'peer_learning_match_id' => $match?->id === null ? null : (int) $match->id,
            'mentor_post_id' => $match?->mentor_post_id === null
                ? null
                : (int) $match->mentor_post_id,
            'scheduled_at' => $booking->scheduled_at?->toISOString(),
            'duration_minutes' => (int) $booking->duration_minutes,
            'mode' => $booking->mode,
        ];
    }
}
