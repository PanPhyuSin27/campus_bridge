<?php

namespace App\Notifications\PeerLearning;

use App\Models\PeerLearningMatch;
use Illuminate\Notifications\Notification;

class LearnerRespondedToArrangement extends Notification
{
    public function __construct(
        private readonly PeerLearningMatch $match,
        private readonly string $response
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $match = $this->match->loadMissing([
            'peerLearningRequest.learner',
            'mentorPost',
        ]);
        $learnerName = $match->peerLearningRequest?->learner?->name ?? 'A learner';
        $postTitle = $match->mentorPost?->title ?? 'your mentor post';
        $cancelled = $this->response === 'cancelled';
        $actionUrl = match (true) {
            $cancelled => '/peer-learning/mentor?section=posts',
            $match->status === 'pending' => '/peer-learning/mentor?section=incoming&request='.$match->id,
            default => '/peer-learning/mentor?section=learners',
        };

        return [
            'event' => 'peer_learning.arrangement_'.$this->response,
            'title' => $cancelled ? 'Learner withdrew from updated arrangement' : 'Arrangement confirmed',
            'message' => $cancelled
                ? "{$learnerName} cancelled their request after the arrangements changed for \"{$postTitle}\"."
                : "{$learnerName} confirmed the updated arrangements for \"{$postTitle}\".",
            'action_url' => $actionUrl,
            'response' => $this->response,
            'peer_learning_match_id' => (int) $match->id,
            'mentor_post_id' => $match->mentor_post_id === null
                ? null
                : (int) $match->mentor_post_id,
            'learner_name' => $learnerName,
            'mentor_post_title' => $postTitle,
            'arrangement_version' => (int) ($match->mentorPost?->arrangement_version ?? 0),
        ];
    }
}
