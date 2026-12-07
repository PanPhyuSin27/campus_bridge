<?php

namespace App\Notifications\PeerLearning;

use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use Illuminate\Notifications\Notification;

class MentorRequestResponded extends Notification
{
    public function __construct(
        private readonly PeerLearningMatch $match,
        private readonly string $decision
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $match = $this->match->loadMissing([
            'mentorProfile.user',
            'mentorPost',
            'peerLearningRequest',
        ]);

        $accepted = $this->decision === 'accepted';
        $mentorName = $match->mentorProfile?->user?->name ?? 'Your mentor';
        $postTitle = $match->mentorPost?->title
            ?? $match->peerLearningRequest?->title
            ?? 'learning request';
        $request = $match->peerLearningRequest;

        if ($accepted) {
            $actionUrl = '/peer-learning/matched-mentors?match='.$match->id;
        } elseif ($request?->source === PeerLearningRequest::SOURCE_FEED) {
            $actionUrl = '/peer-learning/requests?request='.$request->id;
        } else {
            $actionUrl = '/peer-learning/mentors';
        }

        $decisionLabel = $accepted ? 'accepted' : 'rejected';

        return [
            'event' => 'peer_learning.mentor_request_'.$decisionLabel,
            'title' => $accepted ? 'Mentor request accepted' : 'Mentor request rejected',
            'message' => "{$mentorName} {$decisionLabel} your request for \"{$postTitle}\".",
            'action_url' => $actionUrl,
            'decision' => $decisionLabel,
            'mentor_name' => $mentorName,
            'mentor_post_title' => $postTitle,
            'peer_learning_match_id' => (int) $match->id,
            'mentor_post_id' => $match->mentor_post_id === null
                ? null
                : (int) $match->mentor_post_id,
            'peer_learning_request_id' => (int) $match->peer_learning_request_id,
        ];
    }
}
