<?php

namespace App\Notifications\PeerLearning;

use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use Illuminate\Notifications\Notification;

/**
 * Tells a learner that the mentor ended their accepted request before any
 * session was scheduled. The parent request returns to the learner, so the
 * action link points at their request list rather than the ended match.
 */
final class MentorCancelledAcceptance extends Notification
{
    use BroadcastsDatabaseNotification;

    public function __construct(private readonly PeerLearningMatch $match) {}

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $match = $this->match->loadMissing(['mentorProfile.user', 'mentorPost', 'peerLearningRequest']);
        $mentorName = $match->mentorProfile?->user?->name ?? 'Your mentor';
        $postTitle = $match->mentorPost?->title ?? 'the mentor post';
        $request = $match->peerLearningRequest;
        $actionUrl = $request?->source === PeerLearningRequest::SOURCE_FEED
            ? '/peer-learning/requests?request='.$match->peer_learning_request_id
            : '/peer-learning/mentors';

        return [
            'event' => 'peer_learning.mentor_acceptance_cancelled',
            'title' => 'Mentor acceptance cancelled',
            'message' => "{$mentorName} cancelled your accepted request for \"{$postTitle}\". You can send a new mentor request.",
            'action_url' => $actionUrl,
            'decision' => 'cancelled',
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
