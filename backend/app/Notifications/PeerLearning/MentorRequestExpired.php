<?php

namespace App\Notifications\PeerLearning;

use App\Models\PeerLearningMatch;
use Illuminate\Notifications\Notification;

final class MentorRequestExpired extends Notification
{
    use BroadcastsDatabaseNotification;

    public function __construct(private readonly PeerLearningMatch $match) {}

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $cancelled = $this->match->status === 'cancelled';
        $postTitle = $this->match->mentorPost?->title ?? 'the mentor post';

        return [
            'event' => $cancelled
                ? 'peer_learning.mentor_acceptance_expired'
                : 'peer_learning.mentor_request_expired',
            'title' => $cancelled ? 'Unscheduled mentoring cancelled' : 'Mentor request expired',
            'message' => $cancelled
                ? "Your acceptance for \"{$postTitle}\" was cancelled because no session was confirmed within seven days of the post expiring."
                : "Your request for \"{$postTitle}\" was rejected because the post's availability ended.",
            'action_url' => '/peer-learning/requests?request='.$this->match->peer_learning_request_id,
            'decision' => $this->match->status,
            'peer_learning_match_id' => (int) $this->match->id,
            'mentor_post_id' => (int) $this->match->mentor_post_id,
            'peer_learning_request_id' => (int) $this->match->peer_learning_request_id,
        ];
    }
}
