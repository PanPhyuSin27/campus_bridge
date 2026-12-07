<?php

namespace App\Notifications\PeerLearning;

use App\Models\PeerLearningMatch;
use Illuminate\Notifications\Notification;

class MentorPostStatusChanged extends Notification
{
    public function __construct(
        private readonly PeerLearningMatch $match,
        private readonly string $status
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $match = $this->match->loadMissing(['mentorProfile.user', 'mentorPost']);
        $mentorName = $match->mentorProfile?->user?->name ?? 'Your mentor';
        $postTitle = $match->mentorPost?->title ?? 'a mentor post';
        $paused = $this->status === 'paused';

        return [
            'event' => $paused
                ? 'peer_learning.mentor_post_paused'
                : 'peer_learning.mentor_post_resumed',
            'title' => $paused ? 'Mentor post paused' : 'Mentor post resumed',
            'message' => $paused
                ? "{$mentorName} paused \"{$postTitle}\". Your accepted match remains active, but the post is not accepting new learners."
                : "{$mentorName} resumed \"{$postTitle}\". Your accepted match remains active.",
            'action_url' => '/peer-learning/matched-mentors?match='.$match->id,
            'post_status' => $this->status,
            'peer_learning_match_id' => (int) $match->id,
            'mentor_post_id' => $match->mentor_post_id === null
                ? null
                : (int) $match->mentor_post_id,
            'mentor_name' => $mentorName,
            'mentor_post_title' => $postTitle,
        ];
    }
}
