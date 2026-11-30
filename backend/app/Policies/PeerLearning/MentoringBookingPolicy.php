<?php

namespace App\Policies\PeerLearning;

use App\Models\MentoringBooking;
use App\Models\User;

class MentoringBookingPolicy
{
    /**
     * Mentor can view any booking for their own posts.
     */
    public function viewMentor(User $user, MentoringBooking $booking): bool
    {
        return $this->isActiveStudent($user)
            && (int) ($booking->peerLearningMatch?->mentorProfile?->user_id) === $user->getKey();
    }

    /**
     * Learner can view their own booking.
     */
    public function viewLearner(User $user, MentoringBooking $booking): bool
    {
        return $this->isActiveStudent($user)
            && (int) ($booking->peerLearningMatch?->peerLearningRequest?->learner_id) === $user->getKey();
    }

    /**
     * Mentor can propose a session for their post.
     */
    public function propose(User $user, int $mentorPostId): bool
    {
        // Authorization is handled in the service via lockMentorPost and assertMentorOwnsPost
        return $this->isActiveStudent($user);
    }

    /**
     * Learner can confirm their pending booking.
     */
    public function confirm(User $user, MentoringBooking $booking): bool
    {
        return $this->viewLearner($user, $booking)
            && $booking->status === 'pending';
    }

    /**
     * Learner can reject their pending booking.
     */
    public function reject(User $user, MentoringBooking $booking): bool
    {
        return $this->viewLearner($user, $booking)
            && $booking->status === 'pending';
    }

    /**
     * Mentor or learner can cancel their pending/confirmed booking.
     */
    public function cancel(User $user, MentoringBooking $booking): bool
    {
        $isMentor = $this->viewMentor($user, $booking);
        $isLearner = $this->viewLearner($user, $booking);

        if (! $isMentor && ! $isLearner) {
            return false;
        }

        return in_array($booking->status, ['pending', 'confirmed'], true);
    }

    /**
     * Mentor can complete a confirmed booking.
     */
    public function complete(User $user, MentoringBooking $booking): bool
    {
        return $this->viewMentor($user, $booking)
            && $booking->status === 'confirmed';
    }

    private function isActiveStudent(User $user): bool
    {
        return $user->role === 'student'
            && $user->status === 'active';
    }
}