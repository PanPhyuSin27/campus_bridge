<?php

namespace App\Notifications\PeerLearning;

use App\Models\MentoringBooking;
use App\Services\Mentor\AvailabilityWindow;
use Illuminate\Notifications\Notification;

class LearnerRespondedToSession extends Notification
{
    public function __construct(
        private readonly MentoringBooking $booking,
        private readonly string $response
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $booking = $this->booking->loadMissing([
            'peerLearningMatch.peerLearningRequest.learner',
            'peerLearningMatch.mentorPost',
        ]);
        $match = $booking->peerLearningMatch;
        $learnerName = $match?->peerLearningRequest?->learner?->name ?? 'A learner';
        $postTitle = $match?->mentorPost?->title ?? 'your mentor post';
        $scheduledAt = $booking->scheduled_at
            ?->copy()
            ->setTimezone(AvailabilityWindow::TIMEZONE);
        $formattedDate = $scheduledAt?->format('M j, Y \\a\\t g:i A') ?? 'the proposed time';
        $verb = match ($this->response) {
            'confirmed' => 'confirmed',
            'rejected' => 'declined',
            'cancelled' => 'cancelled',
            default => 'responded to',
        };
        $title = match ($this->response) {
            'confirmed' => 'Session confirmed',
            'rejected' => 'Session declined',
            'cancelled' => 'Session cancelled',
            default => 'Session updated',
        };

        return [
            'event' => 'peer_learning.session_'.$this->response,
            'title' => $title,
            'message' => "{$learnerName} {$verb} the session for \"{$postTitle}\" on {$formattedDate}.",
            'action_url' => '/peer-learning/mentor?section=bookings&booking='.$booking->id,
            'response' => $this->response,
            'mentoring_booking_id' => (int) $booking->id,
            'peer_learning_match_id' => $match?->id === null ? null : (int) $match->id,
            'mentor_post_id' => $match?->mentor_post_id === null
                ? null
                : (int) $match->mentor_post_id,
            'learner_name' => $learnerName,
            'scheduled_at' => $booking->scheduled_at?->toISOString(),
        ];
    }
}
