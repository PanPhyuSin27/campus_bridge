<?php

namespace App\Services\PeerLearning;

use App\Exceptions\ApiException;
use App\Models\MentoringBooking;
use App\Models\MentorPost;
use App\Models\PeerLearningMatch;
use App\Models\User;
use App\Repositories\Contracts\PeerLearning\MentoringBookingRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use App\Services\Mentor\AvailabilityWindow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class MentoringBookingService
{
    public function __construct(
        protected MentoringBookingRepositoryInterface $repository,
        protected PeerLearningMatchRepositoryInterface $matchRepository,
        protected MentorMatchRules $rules
    ) {}

    /**
     * Mentor proposes a session for one or more accepted matches on their post.
     *
     * @param  array{match_ids: array<int, int>, scheduled_at: string, duration_minutes: int, mode: 'online'|'in_person'}  $data
     * @return array<int, MentoringBooking>
     */
    public function proposeSession(
        int $mentorUserId,
        int $mentorPostId,
        array $data
    ): array {
        // Read the participant identities before opening the transaction so the
        // transaction's first read is the row lock below, not a stale snapshot.
        $participantUserIds = $this->participantUserIdsForProposal(
            $mentorUserId,
            $mentorPostId,
            $data['match_ids']
        );

        return DB::transaction(function () use (
            $mentorUserId,
            $mentorPostId,
            $data,
            $participantUserIds
        ): array {
            // A user can be a mentor on one post and a learner on another. Lock
            // every participant in a stable order before reading conflicts so
            // same-mentor, same-learner and cross-role proposals serialize on
            // the same rows.
            $this->lockParticipantUsers($participantUserIds);

            // Lock the mentor post next. This is the same post row used by
            // match creation, acceptance and capacity edits.
            $post = $this->matchRepository->lockMentorPost($mentorPostId);

            // Verify mentor owns this post
            $this->assertMentorOwnsPost($post, $mentorUserId);

            // Validate and lock each selected match
            $matches = $this->validateAndLockMatches($post, $data['match_ids']);

            // Validate session timing
            $scheduledAt = $this->parseAndValidateScheduledAt($data['scheduled_at']);
            $this->validateDuration($data['duration_minutes']);
            $this->validateMode($post, $data['mode']);
            $this->validateSessionFitsAvailability($post, $scheduledAt, $data['duration_minutes']);

            // Check for conflicts
            $this->assertNoDuplicateActiveBookings($matches);
            $this->assertNoLearnerConflicts($matches, $scheduledAt, $data['duration_minutes']);
            // Determine location/link from the mentor post
            $locationOrLink = $this->determineLocation($post, $data['mode']);

            $this->assertNoMentorConflict($mentorUserId, $mentorPostId, $scheduledAt, $data['duration_minutes'], $data['mode'], $locationOrLink);

            // Create batch bookings
            $bookingData = array_map(function (PeerLearningMatch $match) use (
                $scheduledAt,
                $data,
                $locationOrLink
            ): array {
                return [
                    'peer_learning_match_id' => (int) $match->id,
                    'scheduled_at' => $scheduledAt->format('Y-m-d H:i:s'),
                    'duration_minutes' => $data['duration_minutes'],
                    'mode' => $data['mode'],
                    'location_or_link' => $locationOrLink,
                    'notes' => null,
                    'status' => 'pending',
                ];
            }, $matches);

            $bookings = $this->repository->createBatch($bookingData);

            // Load relations for response
            return array_map(
                fn (MentoringBooking $b) => $this->loadForResponse($b),
                $bookings
            );
        });
    }

    /**
     * Learner confirms their pending booking.
     */
    public function confirmBooking(int $learnerUserId, int $bookingId): MentoringBooking
    {
        return DB::transaction(function () use ($learnerUserId, $bookingId): MentoringBooking {
            $booking = $this->repository->lockForUpdate($bookingId);

            // Verify learner owns this booking
            $this->assertLearnerOwnsBooking($booking, $learnerUserId);

            // Verify booking is pending
            if ($booking->status !== 'pending') {
                throw new ApiException(
                    'This booking is no longer pending.',
                    'booking_not_pending'
                );
            }

            // A pending booking expires as soon as its session starts. Allowing
            // a late confirmation would create a booking for a session that is
            // already underway or over.
            $scheduledAtUtc = CarbonImmutable::parse(
                (string) $booking->getRawOriginal('scheduled_at'),
                'UTC'
            );

            if ($scheduledAtUtc <= AvailabilityWindow::now()->utc()) {
                throw new ApiException(
                    'This booking can no longer be confirmed because the session has already started.',
                    'booking_expired'
                );
            }

            // Check learner conflict (excluding this booking)
            if ($this->repository->hasLearnerBookingConflict(
                $learnerUserId,
                $booking->scheduled_at->format('Y-m-d H:i:s'),
                $booking->duration_minutes,
                $bookingId
            )) {
                throw new ApiException(
                    'You have another confirmed or pending booking that overlaps with this session.',
                    'booking_conflict'
                );
            }

            // Check capacity for group session
            $match = $booking->peerLearningMatch;
            $confirmedCount = $this->repository->countConfirmedOnSession(
                (int) $match->mentor_post_id,
                $booking->scheduled_at->format('Y-m-d H:i:s'),
                $booking->duration_minutes,
                $booking->mode
            );

            $post = $match->mentorPost;
            $maxParticipants = (int) $post->max_participants;

            if ($confirmedCount >= $maxParticipants) {
                throw new ApiException(
                    'This session has reached its maximum number of participants.',
                    'session_full'
                );
            }

            // Confirm the booking
            $booking->status = 'confirmed';
            $booking->save();

            return $this->loadForResponse($booking);
        });
    }

    /**
     * Learner rejects/declines their pending booking.
     */
    public function rejectBooking(int $learnerUserId, int $bookingId): MentoringBooking
    {
        return DB::transaction(function () use ($learnerUserId, $bookingId): MentoringBooking {
            $booking = $this->repository->lockForUpdate($bookingId);

            $this->assertLearnerOwnsBooking($booking, $learnerUserId);

            if ($booking->status !== 'pending') {
                throw new ApiException(
                    'This booking is no longer pending.',
                    'booking_not_pending'
                );
            }

            $booking->status = 'rejected';
            $booking->save();

            return $this->loadForResponse($booking);
        });
    }

    /**
     * Mentor or learner cancels a pending or confirmed booking.
     */
    public function cancelBooking(int $userId, int $bookingId): MentoringBooking
    {
        return DB::transaction(function () use ($userId, $bookingId): MentoringBooking {
            $booking = $this->repository->lockForUpdate($bookingId);

            $match = $booking->peerLearningMatch;
            $isMentor = (int) ($match->mentorProfile?->user_id) === $userId;
            $isLearner = (int) ($match->peerLearningRequest?->learner_id) === $userId;

            if (! $isMentor && ! $isLearner) {
                throw new ApiException(
                    'You are not authorized to cancel this booking.',
                    'forbidden',
                    403
                );
            }

            if (! in_array($booking->status, ['pending', 'confirmed'], true)) {
                throw new ApiException(
                    'Only pending or confirmed bookings can be cancelled.',
                    'booking_not_cancellable'
                );
            }

            $booking->status = 'cancelled';
            $booking->save();

            return $this->loadForResponse($booking);
        });
    }

    /**
     * Mentor marks a confirmed booking as completed.
     */
    public function completeBooking(int $mentorUserId, int $bookingId): MentoringBooking
    {
        return DB::transaction(function () use ($mentorUserId, $bookingId): MentoringBooking {
            $booking = $this->repository->lockForUpdate($bookingId);

            $match = $booking->peerLearningMatch;

            // Verify mentor owns the post
            if ((int) ($match->mentorProfile?->user_id) !== $mentorUserId) {
                throw new ApiException(
                    'You are not authorized to complete this booking.',
                    'forbidden',
                    403
                );
            }

            if ($booking->status !== 'confirmed') {
                throw new ApiException(
                    'Only confirmed bookings can be marked as completed.',
                    'booking_not_completable'
                );
            }

            // Verify session time has passed (in Asia/Yangon)
            $now = AvailabilityWindow::now();
            $sessionEnd = CarbonImmutable::parse($booking->scheduled_at, 'UTC')
                ->addMinutes($booking->duration_minutes)
                ->setTimezone(AvailabilityWindow::TIMEZONE);

            if ($sessionEnd > $now) {
                throw new ApiException(
                    'The session has not ended yet.',
                    'session_not_ended'
                );
            }

            $booking->status = 'completed';
            $booking->save();

            // Transition the accepted match to completed
            $match->status = 'completed';
            $match->save();

            return $this->loadForResponse($booking);
        });
    }

    /**
     * Get all bookings for the authenticated learner.
     *
     * @return array<int, MentoringBooking>
     */
    public function getLearnerBookings(int $learnerUserId, array $filters = []): array
    {
        return $this->repository->learnerBookingList($learnerUserId, $filters)
            ->map(fn ($b) => $this->loadForResponse($b))
            ->all();
    }

    /**
     * Get all bookings for the authenticated mentor.
     *
     * @return array<int, MentoringBooking>
     */
    public function getMentorBookings(int $mentorUserId, array $filters = []): array
    {
        return $this->repository->mentorBookingList($mentorUserId, $filters)
            ->map(fn ($b) => $this->loadForResponse($b))
            ->all();
    }

    /**
     * Get booking details for authorized user.
     */
    public function getBookingDetails(int $userId, int $bookingId): ?MentoringBooking
    {
        $booking = $this->repository->findForResponse($bookingId);

        if ($booking === null) {
            return null;
        }

        $match = $booking->peerLearningMatch;
        $isMentor = (int) ($match->mentorProfile?->user_id) === $userId;
        $isLearner = (int) ($match->peerLearningRequest?->learner_id) === $userId;

        if (! $isMentor && ! $isLearner) {
            throw new ApiException(
                'You are not authorized to view this booking.',
                'forbidden',
                403
            );
        }

        // Hide private info from unconfirmed learners
        if ($isLearner && $booking->status !== 'confirmed') {
            $booking->location_or_link = null;
            $booking->notes = null;
        }

        return $booking;
    }

    /**
     * Get accepted matches for a mentor's post that are available for scheduling.
     *
     * @return array<int, PeerLearningMatch>
     */
    public function getAvailableMatchesForPost(int $mentorUserId, int $mentorPostId): array
    {
        $post = $this->matchRepository->lockMentorPost($mentorPostId);
        $this->assertMentorOwnsPost($post, $mentorUserId);

        return $this->repository->acceptedMatchesWithoutActiveBooking($mentorPostId)
            ->map(fn ($m) => $this->loadMatchForResponse($m))
            ->all();
    }

    /**
     * The post's still-usable availability windows, in the shape the scheduling
     * dialog uses to offer valid start times.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAvailabilitySlotsForPost(int $mentorUserId, int $mentorPostId): array
    {
        $post = MentorPost::query()
            ->with(['mentorProfile', 'availabilities'])
            ->findOrFail($mentorPostId);

        $this->assertMentorOwnsPost($post, $mentorUserId);

        $now = AvailabilityWindow::now();

        return collect($this->rules->usableSlots($post->availabilities, $now))
            ->map(fn ($slot): array => [
                'start_date' => AvailabilityWindow::dateValue($slot->start_date),
                'end_date' => AvailabilityWindow::dateValue($slot->end_date),
                'start_time' => AvailabilityWindow::timeValue($slot->start_time),
                'end_time' => AvailabilityWindow::timeValue($slot->end_time),
            ])
            ->values()
            ->all();
    }

    // --- Validation helpers ---

    private function assertMentorOwnsPost(MentorPost $post, int $mentorUserId): void
    {
        if ((int) ($post->mentorProfile?->user_id) !== $mentorUserId) {
            throw new ApiException(
                'You do not own this mentor post.',
                'forbidden',
                403
            );
        }
    }

    /**
     * The mentor and every selected learner are participants whose calendars
     * must not overlap. Their user rows are the cross-role synchronization
     * points.
     *
     * @param  array<int, int|string>  $matchIds
     * @return array<int, int>
     */
    private function participantUserIdsForProposal(
        int $mentorUserId,
        int $mentorPostId,
        array $matchIds
    ): array {
        $ids = array_values(array_unique(array_map('intval', $matchIds)));

        if ($ids === []) {
            return [$mentorUserId];
        }

        $learnerIds = PeerLearningMatch::query()
            ->whereIn('id', $ids)
            ->where('mentor_post_id', $mentorPostId)
            ->with('peerLearningRequest:id,learner_id')
            ->get()
            ->map(fn (PeerLearningMatch $match): int => (int) ($match->peerLearningRequest?->learner_id ?? 0))
            ->filter(fn (int $learnerId): bool => $learnerId > 0)
            ->all();

        return array_values(array_unique(array_merge([$mentorUserId], $learnerIds)));
    }

    /**
     * @param  array<int, int>  $userIds
     */
    private function lockParticipantUsers(array $userIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        sort($ids);

        // Lock one row at a time in ascending order. A single IN (...) query
        // does not guarantee the order in which InnoDB acquires the row locks,
        // and two proposals that share more than one participant could then
        // deadlock.
        foreach ($ids as $id) {
            User::query()
                ->whereKey($id)
                ->lockForUpdate()
                ->first();
        }
    }

    /**
     * @param  array<int, int>  $matchIds
     * @return array<int, PeerLearningMatch>
     */
    private function validateAndLockMatches(MentorPost $post, array $matchIds): array
    {
        if ($matchIds === []) {
            throw new ApiException(
                'At least one accepted match must be selected.',
                'no_matches_selected'
            );
        }

        $uniqueIds = array_values(array_unique(array_map('intval', $matchIds)));

        if (count($uniqueIds) !== count($matchIds)) {
            throw new ApiException(
                'Duplicate match IDs are not allowed.',
                'duplicate_match_ids'
            );
        }

        $matches = PeerLearningMatch::query()
            ->whereIn('id', $uniqueIds)
            ->where('mentor_post_id', $post->id)
            ->where('status', 'accepted')
            ->lockForUpdate()
            ->get();

        if ($matches->count() !== count($uniqueIds)) {
            throw new ApiException(
                'One or more selected matches are not accepted or do not belong to this post.',
                'invalid_match_selection'
            );
        }

        return $matches->all();
    }

    private function parseAndValidateScheduledAt(string $scheduledAt): CarbonImmutable
    {
        try {
            $scheduled = CarbonImmutable::parse($scheduledAt, 'Asia/Yangon')->utc();
        } catch (\Throwable) {
            throw new ApiException(
                'Invalid scheduled date/time format. Use ISO 8601.',
                'invalid_scheduled_at'
            );
        }

        $now = AvailabilityWindow::now();

        if ($scheduled->setTimezone(AvailabilityWindow::TIMEZONE) <= $now) {
            throw new ApiException(
                'The session must be scheduled in the future.',
                'session_in_past'
            );
        }

        return $scheduled;
    }

    private function validateDuration(int $durationMinutes): void
    {
        if ($durationMinutes < 1 || $durationMinutes > 480) {
            throw new ApiException(
                'Duration must be between 1 and 480 minutes.',
                'invalid_duration'
            );
        }
    }

    private function validateMode(MentorPost $post, string $mode): void
    {
        if (! in_array($mode, ['online', 'in_person'], true)) {
            throw new ApiException(
                'Invalid teaching mode.',
                'invalid_mode'
            );
        }

        $postMode = $post->teaching_mode;

        if ($mode === 'online' && ! in_array($postMode, ['online', 'both'], true)) {
            throw new ApiException(
                'This post does not support online sessions.',
                'mode_not_supported'
            );
        }

        if ($mode === 'in_person' && ! in_array($postMode, ['in_person', 'both'], true)) {
            throw new ApiException(
                'This post does not support in-person sessions.',
                'mode_not_supported'
            );
        }
    }

    private function validateSessionFitsAvailability(
        MentorPost $post,
        CarbonImmutable $scheduledAtUtc,
        int $durationMinutes
    ): void {
        $scheduledAtYangon = $scheduledAtUtc->setTimezone(AvailabilityWindow::TIMEZONE);
        $sessionEndYangon = $scheduledAtYangon->addMinutes($durationMinutes);

        $availabilities = $this->rules->usableSlots($post->availabilities, $scheduledAtUtc);

        $fits = false;
        foreach ($availabilities as $slot) {
            $slotStartDate = AvailabilityWindow::dateValue($slot->start_date);
            $slotEndDate = AvailabilityWindow::dateValue($slot->end_date);
            $slotStartTime = AvailabilityWindow::timeValue($slot->start_time);
            $slotEndTime = AvailabilityWindow::timeValue($slot->end_time);

            if (
                $slotStartDate === null
                || $slotEndDate === null
                || $slotStartTime === null
                || $slotEndTime === null
            ) {
                continue;
            }

            $sessionDate = $scheduledAtYangon->toDateString();
            $sessionEndDate = $sessionEndYangon->toDateString();

            if ($sessionDate < $slotStartDate || $sessionDate > $slotEndDate) {
                continue;
            }

            if ($sessionEndDate > $slotEndDate) {
                continue;
            }

            $slotStart = CarbonImmutable::parse("$sessionDate $slotStartTime", AvailabilityWindow::TIMEZONE);
            $slotEnd = CarbonImmutable::parse("$sessionDate $slotEndTime", AvailabilityWindow::TIMEZONE);

            // Handle overnight slots
            if ($slotEnd <= $slotStart) {
                $slotEnd = $slotEnd->addDay();
            }

            if ($scheduledAtYangon >= $slotStart && $sessionEndYangon <= $slotEnd) {
                $fits = true;
                break;
            }
        }

        if (! $fits) {
            throw new ApiException(
                'The selected time does not fit within any available window for this post.',
                'availability_mismatch'
            );
        }
    }

    private function assertNoDuplicateActiveBookings(array $matches): void
    {
        foreach ($matches as $match) {
            if ($this->repository->matchHasActiveBooking((int) $match->id)) {
                throw new ApiException(
                    'One or more selected matches already have an active booking.',
                    'duplicate_booking'
                );
            }
        }
    }

    /**
     * @param  array<int, PeerLearningMatch>  $matches
     */
    private function assertNoLearnerConflicts(
        array $matches,
        CarbonImmutable $scheduledAt,
        int $durationMinutes
    ): void {
        foreach ($matches as $match) {
            $learnerId = (int) $match->peerLearningRequest->learner_id;

            if ($this->repository->hasLearnerBookingConflict(
                $learnerId,
                $scheduledAt->format('Y-m-d H:i:s'),
                $durationMinutes
            )) {
                throw new ApiException(
                    'One or more selected learners have a conflicting booking.',
                    'learner_booking_conflict'
                );
            }
        }
    }

    private function assertNoMentorConflict(
        int $mentorUserId,
        int $mentorPostId,
        CarbonImmutable $scheduledAt,
        int $durationMinutes,
        string $mode,
        ?string $locationOrLink
    ): void {
        if ($this->repository->hasMentorBookingConflict(
            $mentorUserId,
            $mentorPostId,
            $scheduledAt->format('Y-m-d H:i:s'),
            $durationMinutes,
            $mode,
            $locationOrLink
        )) {
            throw new ApiException(
                'You have another session that overlaps with this time.',
                'mentor_booking_conflict'
            );
        }
    }

    private function determineLocation(MentorPost $post, string $mode): string
    {
        if ($mode === 'online') {
            return $post->meeting_url ?? 'To be arranged';
        }

        if ($post->campus_location_id !== null && $post->campusLocation !== null) {
            $loc = $post->campusLocation;

            return $loc->building
                ? "{$loc->name} · {$loc->building}"
                : $loc->name;
        }

        return 'To be arranged';
    }

    private function loadForResponse(MentoringBooking $booking): MentoringBooking
    {
        return $booking->load([
            'peerLearningMatch.peerLearningRequest.learner',
            'peerLearningMatch.mentorPost.customTopic',
            'peerLearningMatch.mentorPost.customTopics',
            'peerLearningMatch.mentorPost.subjectOffering.subject',
            'peerLearningMatch.mentorProfile.user',
        ]);
    }

    private function loadMatchForResponse(PeerLearningMatch $match): PeerLearningMatch
    {
        return $match->load([
            'peerLearningRequest.learner',
            'mentorPost',
            'mentorProfile.user',
        ]);
    }

    private function assertLearnerOwnsBooking(MentoringBooking $booking, int $learnerUserId): void
    {
        if ((int) ($booking->peerLearningMatch->peerLearningRequest?->learner_id) !== $learnerUserId) {
            throw new ApiException(
                'You are not authorized to modify this booking.',
                'forbidden',
                403
            );
        }
    }
}
