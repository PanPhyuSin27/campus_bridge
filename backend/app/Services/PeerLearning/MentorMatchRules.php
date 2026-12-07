<?php

namespace App\Services\PeerLearning;

use App\Exceptions\ApiException;
use App\Models\Availability;
use App\Models\MentorPost;
use App\Models\MentoringBooking;
use App\Models\PeerLearningRequest;
use App\Services\Mentor\AvailabilityWindow;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Single source of truth for mentor request eligibility.
 *
 * Manual request creation and automatic recommendations both use these rules
 * so a recommended post is always one the manual endpoint would accept.
 */
final class MentorMatchRules
{
    /**
     * Capacity policy (Option B): a post's max_participants is occupied by
     * accepted and completed matches only. Pending, rejected and cancelled
     * matches never occupy capacity.
     *
     * @see \App\Models\PeerLearningMatch::OCCUPYING_STATUSES
     */
    public function capacityState(MentorPost $post, int $occupiedParticipants): array
    {
        $max = max(0, (int) $post->max_participants);
        $occupied = max(0, $occupiedParticipants);
        $remaining = max(0, $max - $occupied);

        return [
            'max_participants' => $max,
            'occupied_participants_count' => $occupied,
            'remaining_capacity' => $remaining,
            'is_full' => $remaining === 0,
        ];
    }

    public function postIsFull(MentorPost $post, int $occupiedParticipants): bool
    {
        return $this->capacityState($post, $occupiedParticipants)['is_full'];
    }

    public function mentorPostFull(): ApiException
    {
        return new ApiException(
            'This mentor post has reached its maximum number of participants.',
            'mentor_post_full',
            409
        );
    }

    public function postIsRequestable(MentorPost $post): bool
    {
        if ($post->status !== 'published') {
            return false;
        }

        $profile = $post->mentorProfile;

        if ($profile === null || ! $profile->is_active) {
            return false;
        }

        $mentorUser = $profile->user;

        return $mentorUser !== null
            && $mentorUser->role === 'student'
            && $mentorUser->status === 'active';
    }

    public function isSelfRequest(MentorPost $post, int $learnerId): bool
    {
        return (int) ($post->mentorProfile?->user_id) === $learnerId;
    }

    public function postMatchesRequest(
        MentorPost $post,
        PeerLearningRequest $request,
        int $learnerId
    ): bool {
        // Descriptions and learning goals help people understand each other's
        // posts, but they are not matching criteria. Eligibility is determined
        // by the shared topic and compatible learning mode; availability,
        // capacity and conflicts are checked by the recommendation strategy.
        return $this->postIsRequestable($post)
            && ! $this->isSelfRequest($post, $learnerId)
            && $this->topicMatches($request, $post)
            && $this->modeMatches($request, $post);
    }

    public function topicMatches(
        PeerLearningRequest $request,
        MentorPost $post
    ): bool {
        if ($request->subject_offering_id !== null) {
            return (int) $post->subject_offering_id === (int) $request->subject_offering_id;
        }

        if ($request->custom_topic_id !== null) {
            $topicId = (int) $request->custom_topic_id;

            return (int) $post->custom_topic_id === $topicId
                || $post->customTopics->contains(
                    fn ($topic): bool => (int) $topic->id === $topicId
                );
        }

        return false;
    }

    public function modeMatches(
        PeerLearningRequest $request,
        MentorPost $post
    ): bool {
        $preferredMode = $request->preferred_mode ?? 'either';

        return $preferredMode === 'either'
            || ($preferredMode === 'online'
                && in_array($post->teaching_mode, ['online', 'both'], true))
            || ($preferredMode === 'in_person'
                && in_array($post->teaching_mode, ['in_person', 'both'], true));
    }

    /**
     * Lower is better: 0 exact mode, 1 flexible "both", 2 no match.
     */
    public function modeSpecificityRank(
        PeerLearningRequest $request,
        MentorPost $post
    ): int {
        $preferredMode = $request->preferred_mode ?? 'either';

        if ($preferredMode === 'either' || $post->teaching_mode === $preferredMode) {
            return 0;
        }

        return $post->teaching_mode === 'both' ? 1 : 2;
    }

    public function hasPreferredWindow(PeerLearningRequest $request): bool
    {
        return $request->preferred_start_date !== null
            || ($request->preferred_start_time !== null
                && $request->preferred_end_time !== null);
    }

    /**
     * Lower is better: 0 exact date + time overlap, 1 date-only or time-only
     * overlap, 2 no overlap. Requests without a preferred window are neutral.
     *
     * @param  iterable<int, Availability>  $slots
     */
    public function preferredWindowRank(
        PeerLearningRequest $request,
        iterable $slots
    ): int {
        if (! $this->hasPreferredWindow($request)) {
            return 0;
        }

        $hasDate = $request->preferred_start_date !== null;
        $hasTime = $request->preferred_start_time !== null
            && $request->preferred_end_time !== null;

        $requestStartDate = AvailabilityWindow::dateValue($request->preferred_start_date);
        $requestEndDate = AvailabilityWindow::dateValue($request->preferred_end_date)
            ?? $requestStartDate;
        $requestStartTime = AvailabilityWindow::timeValue($request->preferred_start_time);
        $requestEndTime = AvailabilityWindow::timeValue($request->preferred_end_time);

        $best = 2;

        foreach ($slots as $slot) {
            if (! $slot instanceof Availability) {
                continue;
            }

            if ($hasDate) {
                $slotStartDate = AvailabilityWindow::dateValue($slot->start_date);
                $slotEndDate = AvailabilityWindow::dateValue($slot->end_date);

                if (
                    $requestStartDate === null
                    || $requestEndDate === null
                    || $slotStartDate === null
                    || $slotEndDate === null
                    || $requestStartDate > $slotEndDate
                    || $slotStartDate > $requestEndDate
                ) {
                    continue;
                }
            }

            if ($hasTime) {
                $slotStartTime = AvailabilityWindow::timeValue($slot->start_time);
                $slotEndTime = AvailabilityWindow::timeValue($slot->end_time);

                if (
                    $requestStartTime === null
                    || $requestEndTime === null
                    || $slotStartTime === null
                    || $slotEndTime === null
                    || $requestStartTime >= $requestEndTime
                    || $slotStartTime >= $slotEndTime
                    || $requestStartTime >= $slotEndTime
                    || $slotStartTime >= $requestEndTime
                ) {
                    continue;
                }
            }

            if ($hasDate && $hasTime) {
                return 0;
            }

            $best = min($best, 1);
        }

        return $best;
    }

    /**
     * @param  iterable<int, Availability>  $slots
     */
    public function earliestSlotKey(
        iterable $slots,
        CarbonImmutable $now
    ): ?string {
        $today = $now->setTimezone(AvailabilityWindow::TIMEZONE)->toDateString();
        $earliest = null;

        foreach ($slots as $slot) {
            if (! $slot instanceof Availability) {
                continue;
            }

            $date = AvailabilityWindow::dateValue($slot->start_date);
            $time = AvailabilityWindow::timeValue($slot->start_time);

            if ($date === null || $time === null) {
                continue;
            }

            $key = max($date, $today).' '.$time;

            if ($earliest === null || $key < $earliest) {
                $earliest = $key;
            }
        }

        return $earliest;
    }

    /**
     * @return array<int, Availability>
     */
    public function usableSlots(
        iterable $availabilities,
        CarbonImmutable $now
    ): array {
        $usable = [];

        foreach ($availabilities as $availability) {
            if (
                $availability instanceof Availability
                && AvailabilityWindow::isUsable($availability, $now)
            ) {
                $usable[] = $availability;
            }
        }

        return $usable;
    }

    /**
     * Return the conflict code that manual request creation would report, or
     * null when the candidate slots are free.
     *
     * @param  array<int, Availability>  $candidateSlots
     */
    public function availabilityConflictCode(
        array $candidateSlots,
        iterable $activeMatches,
        CarbonImmutable $now
    ): ?string {
        $pendingOverlap = false;
        $acceptedOverlap = false;

        foreach ($activeMatches as $match) {
            $post = $match->mentorPost;

            if ($post === null) {
                continue;
            }

            $existingSlots = $this->usableSlots($post->availabilities, $now);

            foreach ($candidateSlots as $candidate) {
                foreach ($existingSlots as $existing) {
                    if (! AvailabilityWindow::slotsOverlap($candidate, $existing)) {
                        continue;
                    }

                    if ($match->status === 'accepted') {
                        $acceptedOverlap = true;
                    } else {
                        $pendingOverlap = true;
                    }

                    continue 3;
                }
            }
        }

        if ($acceptedOverlap) {
            return 'accepted_request_conflict';
        }

        return $pendingOverlap ? 'pending_request_conflict' : null;
    }

    /**
     * @param  array<int, Availability>  $candidateSlots
     */
    public function hasBookingConflict(
        array $candidateSlots,
        iterable $activeBookings
    ): bool {
        foreach ($activeBookings as $booking) {
            if (! $booking instanceof MentoringBooking) {
                continue;
            }

            $start = $this->bookingStartUtc($booking);
            $duration = (int) $booking->duration_minutes;

            foreach ($candidateSlots as $slot) {
                if (AvailabilityWindow::bookingOverlapsSlot($start, $duration, $slot)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * mentoring_bookings.scheduled_at is a naive DATETIME. The future Booking
     * API must persist it as a UTC instant; read the raw value so the
     * interpretation does not depend on the application timezone.
     */
    public function bookingStartUtc(MentoringBooking $booking): CarbonImmutable
    {
        $raw = $booking->getRawOriginal('scheduled_at');

        if ($raw instanceof DateTimeInterface) {
            return CarbonImmutable::instance($raw)->utc();
        }

        return CarbonImmutable::parse((string) $raw, 'UTC');
    }
}
