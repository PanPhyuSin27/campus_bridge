<?php

namespace App\Repositories\Contracts\PeerLearning;

use App\Models\MentoringBooking;
use App\Models\PeerLearningMatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

interface MentoringBookingRepositoryInterface
{
    /**
     * Find a booking by ID with relations loaded for response.
     */
    public function findForResponse(int $bookingId): ?MentoringBooking;

    /**
     * Find a booking with lock for update.
     */
    public function lockForUpdate(int $bookingId): MentoringBooking;

    /**
     * Create multiple bookings in a single transaction.
     *
     * @param  array<int, array<string, mixed>>  $data
     * @return array<int, MentoringBooking>
     */
    public function createBatch(array $data): array;

    /**
     * Get all pending and confirmed bookings for a learner.
     *
     * @return Collection<int, MentoringBooking>
     */
    public function activeBookingsForLearner(int $learnerId): Collection;

    /**
     * Get all pending and confirmed bookings for a mentor (across their posts).
     *
     * @return Collection<int, MentoringBooking>
     */
    public function activeBookingsForMentor(int $mentorUserId): Collection;

    /**
     * Learner booking list: open bookings plus recent closed ones.
     *
     * @return Collection<int, MentoringBooking>
     */
    public function learnerBookingList(
        int $learnerId,
        array $filters = [],
        int $closedLimit = 20
    ): Collection;

    /**
     * Mentor booking list: open bookings plus recent closed ones.
     *
     * @return Collection<int, MentoringBooking>
     */
    public function mentorBookingList(
        int $mentorUserId,
        array $filters = [],
        int $closedLimit = 20
    ): Collection;

    /**
     * Get all bookings for a specific match.
     *
     * @return Collection<int, MentoringBooking>
     */
    public function bookingsForMatch(int $matchId): Collection;

    /**
     * Check if a match already has an active (pending or confirmed) booking.
     */
    public function matchHasActiveBooking(int $matchId): bool;

    /**
     * Count confirmed learners on a specific group session.
     * Group session defined by: mentor_post_id, scheduled_at, duration_minutes, mode.
     */
    public function countConfirmedOnSession(
        int $mentorPostId,
        string $scheduledAt,
        int $durationMinutes,
        string $mode
    ): int;

    /**
     * Check for conflicting bookings for a user acting as a learner.
     * Conflicts with pending or confirmed bookings that overlap in time,
     * including bookings where the same user is the mentor (cross-role).
     */
    public function hasLearnerBookingConflict(
        int $learnerId,
        string $scheduledAt,
        int $durationMinutes,
        ?int $excludeBookingId = null
    ): bool;

    /**
     * Check for conflicting bookings for a user acting as a mentor.
     * Conflicts with pending or confirmed bookings that overlap in time,
     * including bookings where the same user is a learner (cross-role). The
     * identical genuine-group-session exception applies only to mentor-role
     * bookings.
     */
    public function hasMentorBookingConflict(
        int $mentorUserId,
        int $mentorPostId,
        string $scheduledAt,
        int $durationMinutes,
        string $mode,
        ?string $locationOrLink,
        ?int $excludeBookingId = null
    ): bool;

    /**
     * Get accepted matches for a mentor's post that don't have active bookings.
     *
     * @return Collection<int, PeerLearningMatch>
     */
    public function acceptedMatchesWithoutActiveBooking(int $mentorPostId): Collection;

    /**
     * Confirmed bookings whose session end instant has passed, oldest first.
     *
     * @return Collection<int, MentoringBooking>
     */
    public function confirmedBookingsEndedBefore(
        CarbonImmutable $nowUtc,
        int $limit = 100
    ): Collection;

    /**
     * Whether the booking's scheduled_at + duration_minutes is at or before now.
     */
    public function sessionHasEnded(MentoringBooking $booking, CarbonImmutable $nowUtc): bool;
}
