<?php

namespace App\Notifications\PeerLearning;

use App\Models\PeerLearningMatch;
use Illuminate\Notifications\Notification;

class MentorRequestReceived extends Notification
{
    public function __construct(
        private readonly PeerLearningMatch $match
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $match = $this->match->loadMissing([
            'mentorPost',
            'peerLearningRequest.learner',
        ]);

        $learnerName = $match->peerLearningRequest?->learner?->name
            ?? 'A learner';

        $postTitle = $match->mentorPost?->title
            ?? 'your mentor post';

        return [
            'event' => 'peer_learning.mentor_request_received',
            'title' => 'New learner request',
            'message' => "{$learnerName} sent a request to your mentor post \"{$postTitle}\".",
            'action_url' => '/peer-learning/mentor?section=incoming&request='.$match->id,
            'peer_learning_match_id' => (int) $match->id,
            'mentor_post_id' => $match->mentor_post_id
                ? (int) $match->mentor_post_id
                : null,
            'peer_learning_request_id' => (int) $match->peer_learning_request_id,
        ];
    }
}
