<?php

namespace App\Notifications\PeerLearning;

use App\Models\PeerLearningMatch;
use Illuminate\Notifications\Notification;

class MentorPostUpdated extends Notification
{
    /**
     * @param  array<int, string>  $changedFields
     */
    public function __construct(
        private readonly PeerLearningMatch $match,
        private readonly array $changedFields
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

        return [
            'event' => 'peer_learning.mentor_post_updated',
            'title' => 'Mentor post updated',
            'message' => "{$mentorName} updated details for \"{$postTitle}\". Review the latest post information.",
            'action_url' => '/peer-learning/matched-mentors?match='.$match->id,
            'peer_learning_match_id' => (int) $match->id,
            'mentor_post_id' => $match->mentor_post_id === null
                ? null
                : (int) $match->mentor_post_id,
            'mentor_name' => $mentorName,
            'mentor_post_title' => $postTitle,
            'changed_fields' => $this->changedFields,
        ];
    }
}
