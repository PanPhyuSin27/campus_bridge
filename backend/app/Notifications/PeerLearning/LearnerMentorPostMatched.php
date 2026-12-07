<?php

namespace App\Notifications\PeerLearning;

use App\Models\MentorPost;
use App\Models\PeerLearningRequest;
use Illuminate\Notifications\Notification;

class LearnerMentorPostMatched extends Notification
{
    public function __construct(
        private readonly PeerLearningRequest $request,
        private readonly MentorPost $post
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $post = $this->post->loadMissing('mentorProfile.user');
        $mentor = $post->mentorProfile?->user;
        $mentorName = $mentor?->name ?? 'A mentor';

        return [
            'event' => 'peer_learning.mentor_post_match_found',
            'title' => 'A mentor post matches your request',
            'message' => "{$mentorName} shared \"{$post->title}\", which matches your learning request \"{$this->request->title}\".",
            'action_url' => '/peer-learning/mentors?learningRequest='.$this->request->id,
            'peer_learning_request_id' => (int) $this->request->id,
            'mentor_post_id' => (int) $post->id,
            'mentor_profile_id' => (int) $post->mentor_profile_id,
            'mentor_name' => $mentorName,
            'mentor_post_title' => $post->title,
            'learning_request_title' => $this->request->title,
        ];
    }
}
