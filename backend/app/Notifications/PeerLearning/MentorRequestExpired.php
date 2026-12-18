<?php

namespace App\Notifications\PeerLearning;

use App\Models\PeerLearningMatch;
use Illuminate\Notifications\Notification;

final class MentorRequestExpired extends Notification
{
    use BroadcastsDatabaseNotification;

    public function __construct(
        private readonly PeerLearningMatch $match,
        private readonly bool $acceptanceExpired = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $postTitle = $this->match->mentorPost?->title ?? 'the mentor post';

        return [
            'event' => $this->acceptanceExpired
                ? 'peer_learning.mentor_acceptance_expired'
                : 'peer_learning.mentor_request_expired',
            'title' => $this->acceptanceExpired ? 'Mentor acceptance expired' : 'Mentor request expired',
            'message' => "Your mentoring request or session proposal for \"{$postTitle}\" was rejected because the Mentor Post has expired and is now archived.",
            'action_url' => '/peer-learning/requests?request='.$this->match->peer_learning_request_id,
            'decision' => $this->match->status,
            'peer_learning_match_id' => (int) $this->match->id,
            'mentor_post_id' => (int) $this->match->mentor_post_id,
            'peer_learning_request_id' => (int) $this->match->peer_learning_request_id,
        ];
    }
}
