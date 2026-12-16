<?php

namespace App\Notifications\PeerLearning;

use App\Models\PeerLearningMatch;
use Illuminate\Notifications\Notification;

class LearnerCancelledAcceptedRequest extends Notification
{
    use BroadcastsDatabaseNotification;

    public function __construct(private readonly PeerLearningMatch $match) {}

    public function toDatabase(object $notifiable): array
    {
        $match = $this->match->loadMissing([
            'peerLearningRequest.learner',
            'mentorPost',
        ]);
        $learnerName = $match->peerLearningRequest?->learner?->name ?? 'A learner';
        $postTitle = $match->mentorPost?->title ?? 'your mentor post';

        return [
            'event' => 'peer_learning.accepted_request_cancelled',
            'title' => 'Accepted learner cancelled request',
            'message' => "{$learnerName} cancelled their accepted request for \"{$postTitle}\".",
            'action_url' => '/peer-learning/mentor?section=posts',
            'peer_learning_match_id' => (int) $match->id,
            'mentor_post_id' => $match->mentor_post_id === null
                ? null
                : (int) $match->mentor_post_id,
            'peer_learning_request_id' => (int) $match->peer_learning_request_id,
            'learner_name' => $learnerName,
            'mentor_post_title' => $postTitle,
        ];
    }
}
