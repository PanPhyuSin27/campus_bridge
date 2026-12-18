<?php

namespace App\Notifications\PeerLearning;

use App\Models\MentorPost;
use App\Models\PeerLearningRequest;
use Illuminate\Notifications\Notification;

class LearnerMentorPostMatched extends Notification
{
    use BroadcastsDatabaseNotification;

    public function __construct(
        private readonly PeerLearningRequest $request,
        private readonly MentorPost $post
    ) {}

    public function toDatabase(object $notifiable): array
    {
        $post = $this->post->loadMissing('mentorProfile.user');
        $request = $this->request->loadMissing(['subjectOffering.subject', 'customTopic']);
        $mentor = $post->mentorProfile?->user;
        $mentorName = $mentor?->name ?? 'A mentor';
        $topicTitle = $request->customTopic?->title
            ?? $request->subjectOffering?->subject?->subject_name;
        $message = "{$mentorName} shared \"{$post->title}\", which matches your learning request \"{$request->title}\"";
        $message .= $topicTitle !== null ? " on \"{$topicTitle}\"." : '.';

        return [
            'event' => 'peer_learning.mentor_post_match_found',
            'title' => 'A mentor post matches your request',
            'message' => $message,
            'action_url' => '/peer-learning/mentors?learningRequest='.$request->id,
            'peer_learning_request_id' => (int) $request->id,
            'mentor_post_id' => (int) $post->id,
            'mentor_profile_id' => (int) $post->mentor_profile_id,
            'mentor_name' => $mentorName,
            'mentor_post_title' => $post->title,
            'learning_request_title' => $request->title,
            'topic_title' => $topicTitle,
        ];
    }
}
