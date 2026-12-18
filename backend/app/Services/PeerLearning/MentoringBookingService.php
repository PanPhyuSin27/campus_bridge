<?php

namespace App\Services\PeerLearning;

use App\Exceptions\ApiException;
use App\Models\MentoringBooking;
use App\Models\MentorPost;
use App\Models\PeerLearningMatch;
use App\Models\User;
use App\Notifications\PeerLearning\MentoringSessionProposed;
use App\Notifications\PeerLearning\LearnerRespondedToSession;
use App\Notifications\PeerLearning\MentorCancelledConfirmedSession;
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
        protected MentorMatchRules $rules,
        protected PeerLearningRequestLifecycle $lifecycle
    ) {}

    /**
     * Preview conflicts for the selected learners and session. The report is
     * scoped to the authenticated mentor's post and selected learners only.
     *
     * @param  array{match_ids: array<int, int>, scheduled_at: string, duration_minutes: int, mode: 'online'|'in_person'}  $data
     * @return array<string, mixed>
     */
    public function reviewSession(
        int $mentorUserId,
        int $mentorPostId,
        array $data
    ): array {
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
            $this->lockParticipantUsers($participantUserIds);
            $post = $this->matchRepository->lockMentorPost($mentorPostId);
            $this->assertMentorOwnsPost($post, $mentorUserId);
            $this->assertPostAllowsScheduling($post, $data['match_ids']);
            $matches = $this->validateAndLockMatches($post, $data['match_ids']);
            $this->assertNoDuplicateActiveBookings($matches);

            $scheduledAt = $this->parseAndValidateScheduledAt($data['scheduled_at']);
            $this->validateDuration($data['duration_minutes']);
            $this->validateMode($post, $data['mode']);
            $this->validateSessionFitsAvailability($post, $scheduledAt, $data['duration_minutes']);
            $locationOrLink = $this->determineLocation($post, $data['mode']);

            return $this->buildConflictReview(
                $mentorUserId,
                $post,
                $matches,
                $scheduledAt,
                $data['duration_minutes'],
                $data['mode'],
                $locationOrLink
            );
        });
    }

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

            // Scheduling is allowed on published posts, on paused posts whose
            // learner already accepted, and on a legacy archived post for an
            // existing accepted learner. The match list is validated right
            // after this so the archived case is confirmed to be pre-existing.
            $this->assertPostAllowsScheduling($post, $data['match_ids']);

            // Validate and lock each selected match
            $matches = $this->validateAndLockMatches($post, $data['match_ids']);

            // Validate session timing
            $scheduledAt = $this->parseAndValidateScheduledAt($data['scheduled_at']);
            $this->validateDuration($data['duration_minutes']);
            $this->validateMode($post, $data['mode']);
            $this->validateSessionFitsAvailability($post, $scheduledAt, $data['duration_minutes']);

            // Build a current, privacy-limited conflict report after acquiring
            // participant locks. A changed report invalidates the review and
            // requires the mentor to confirm the refreshed details.
            $this->assertNoDuplicateActiveBookings($matches);
            $locationOrLink = $this->determineLocation($post, $data['mode']);
            $review = $this->buildConflictReview(
                $mentorUserId,
                $post,
                $matches,
                $scheduledAt,
                $data['duration_minutes'],
                $data['mode'],
                $locationOrLink
            );
            $mentorConflicts = $review['mentor_conflicts'];
            $learnerConflicts = $review['learners'];

            if ($mentorConflicts !== []) {
                throw new ApiException(
                    'This session conflicts with an existing booking on your schedule. Review the booking details and choose a different time.',
                    'mentor_booking_conflict',
                    409,
                    [],
                    ['conflict_review' => $review]
                );
            }

            if (count($matches) === 1 && $learnerConflicts !== []) {
                $conflict = $learnerConflicts[0];
                $name = $conflict['learner_name'];
                throw new ApiException(
                    "This session conflicts with an existing booking for {$name}. Review the booking details and choose a different time.",
                    'learner_booking_conflict',
                    409,
                    [],
                    ['conflict_review' => $review]
                );
            }

            $reviewedToken = $data['conflict_review_token'] ?? null;
            if ($reviewedToken !== null && ! hash_equals($review['review_token'], $reviewedToken)) {
                throw new ApiException(
                    'Scheduling conflicts changed since they were reviewed. Review the updated details before confirming.',
                    'conflict_review_changed',
                    409,
                    [],
                    ['conflict_review' => $review]
                );
            }

            if (count($matches) > 1 && $learnerConflicts !== [] && $reviewedToken === null) {
                throw new ApiException(
                    'Review the learner scheduling conflicts before confirming this group session.',
                    'conflict_review_required',
                    409,
                    [],
                    ['conflict_review' => $review]
                );
            }

            $conflictsByMatch = collect($learnerConflicts)->keyBy('match_id');

            // Create batch bookings
            $bookingData = array_map(function (PeerLearningMatch $match) use (
                $scheduledAt,
                $data,
                $locationOrLink,
                $conflictsByMatch
            ): array {
                return [
                    'peer_learning_match_id' => (int) $match->id,
                    'scheduled_at' => $scheduledAt->format('Y-m-d H:i:s'),
                    'duration_minutes' => $data['duration_minutes'],
                    'mode' => $data['mode'],
                    'location_or_link' => $locationOrLink,
                    'notes' => null,
                    'status' => $conflictsByMatch->has((int) $match->id) ? 'rejected' : 'pending',
                ];
            }, $matches);

            $bookings = $this->repository->createBatch($bookingData);

            // Load relations for response and notify each learner separately.
            // The notification links to that learner's own booking.
            $bookings = array_map(
                fn (MentoringBooking $b) => $this->loadForResponse($b),
                $bookings
            );

            foreach ($bookings as $booking) {
                if ($booking->status !== 'pending') {
                    continue;
                }

                $learner = $booking->peerLearningMatch?->peerLearningRequest?->learner;

                if ($learner !== null) {
                    $learner->notify(new MentoringSessionProposed($booking));
                }
            }

            return $bookings;
        });
    }

    /**
     * Learner confirms their pending booking.
     */
    public function confirmBooking(int $learnerUserId, int $bookingId): MentoringBooking
    {
        return DB::transaction(function () use ($learnerUserId, $bookingId): MentoringBooking {
            // Same lock order as cancellation and completion: post -> booking.
            $peek = $this->repository->findForResponse($bookingId);

            if ($peek === null) {
                throw new ApiException('This mentoring booking could not be found.', 'booking_not_found', 404);
            }

            $postId = $peek->peerLearningMatch?->mentor_post_id;

            if ($postId !== null) {
                $this->matchRepository->lockMentorPost((int) $postId);
            }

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

            return $this->notifyMentorOfLearnerResponse(
                $this->loadForResponse($booking),
                'confirmed'
            );
        });
    }

    /**
     * Learner rejects/declines their pending booking.
     */
    public function rejectBooking(int $learnerUserId, int $bookingId): MentoringBooking
    {
        return DB::transaction(function () use ($learnerUserId, $bookingId): MentoringBooking {
            // Same lock order as cancellation and completion: post -> booking.
            $peek = $this->repository->findForResponse($bookingId);

            if ($peek === null) {
                throw new ApiException('This mentoring booking could not be found.', 'booking_not_found', 404);
            }

            $postId = $peek->peerLearningMatch?->mentor_post_id;

            if ($postId !== null) {
                $this->matchRepository->lockMentorPost((int) $postId);
            }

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

            return $this->notifyMentorOfLearnerResponse(
                $this->loadForResponse($booking),
                'rejected'
            );
        });
    }

    /**
     * Mentor or learner cancels a pending or confirmed booking.
     *
     * Cancelling a booking ends that participant's mentoring commitment: the
     * booking becomes cancelled AND its match becomes cancelled, which releases
     * the participant's occupied seat. The match can no longer be scheduled, so
     * continuing requires a new mentoring request.
     *
     * Only this participant's rows are touched. Other participants in the same
     * group session keep their bookings, matches and confirmations untouched.
     *
     * Both actors share this single path, so their semantics cannot drift.
     */
    public function cancelBooking(int $userId, int $bookingId): MentoringBooking
    {
        return DB::transaction(function () use ($userId, $bookingId): MentoringBooking {
            // Consistent lock order, shared with acceptance, proposal,
            // confirmation, completion and capacity edits:
            //   mentor post -> booking -> match -> parent request.
            //
            // The post id is discovered with an unlocked read first purely to
            // acquire the shared post lock before anything else. Every mutating
            // read below is a locking read, so the unlocked peek cannot act on
            // stale state.
            $peek = $this->repository->findForResponse($bookingId);

            if ($peek === null) {
                throw new ApiException('This mentoring booking could not be found.', 'booking_not_found', 404);
            }

            $postId = $peek->peerLearningMatch?->mentor_post_id;

            if ($postId !== null) {
                $this->matchRepository->lockMentorPost((int) $postId);
            }

            // Booking lock.
            $booking = $this->repository->lockForUpdate($bookingId);

            // Match lock.
            $match = PeerLearningMatch::query()
                ->whereKey((int) $booking->peer_learning_match_id)
                ->lockForUpdate()
                ->first();

            if ($match === null) {
                throw new ApiException('This mentoring booking could not be found.', 'booking_not_found', 404);
            }

            $request = $match->peerLearningRequest;

            $isMentor = (int) ($match->mentorProfile?->user_id) === $userId;
            $isLearner = (int) ($request?->learner_id) === $userId;

            if (! $isMentor && ! $isLearner) {
                throw new ApiException(
                    'You are not authorized to cancel this booking.',
                    'forbidden',
                    403
                );
            }

            // Terminal states win. Cancellation must never overwrite a completed
            // booking, and a repeated cancellation must never release the seat
            // twice.
            if (! in_array($booking->status, ['pending', 'confirmed'], true)) {
                throw new ApiException(
                    'Only pending or confirmed bookings can be cancelled.',
                    'booking_not_cancellable'
                );
            }

            $wasConfirmed = $booking->status === 'confirmed';

            $booking->status = 'cancelled';
            $booking->save();

            // A cancelled match releases its seat: OCCUPYING_STATUSES no longer
            // includes it, so occupied capacity drops by exactly one. A completed
            // match stays completed, so cancelling an outdated booking can never
            // invalidate a newer terminal outcome.
            if (in_array($match->status, ['accepted', 'pending'], true)) {
                $match->status = 'cancelled';
                $match->save();
            }

            $this->lifecycle->reconcileAfterMatchChange($request);

            $booking = $this->loadForResponse($booking);

            if ($isLearner) {
                $this->notifyMentorOfLearnerResponse($booking, 'cancelled');
            } elseif ($isMentor && $wasConfirmed) {
                $learner = $booking->peerLearningMatch?->peerLearningRequest?->learner;

                if ($learner !== null) {
                    $learner->notify(new MentorCancelledConfirmedSession($booking));
                }
            }

            return $booking;
        });
    }

    /**
     * Mentor marks a confirmed booking as completed.
     */
    public function completeBooking(int $mentorUserId, int $bookingId): MentoringBooking
    {
        return DB::transaction(function () use ($mentorUserId, $bookingId): MentoringBooking {
            // Same lock order as cancellation: post -> booking -> match.
            $peek = $this->repository->findForResponse($bookingId);

            if ($peek === null) {
                throw new ApiException('This mentoring booking could not be found.', 'booking_not_found', 404);
            }

            $postId = $peek->peerLearningMatch?->mentor_post_id;

            if ($postId !== null) {
                $this->matchRepository->lockMentorPost((int) $postId);
            }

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

            $lockedMatch = PeerLearningMatch::query()
                ->whereKey((int) $booking->peer_learning_match_id)
                ->lockForUpdate()
                ->first();

            // Manual completion reports the precise reason instead of silently
            // skipping, unlike the automatic sweep which simply leaves the row.
            if ($booking->status !== 'confirmed') {
                throw new ApiException(
                    'Only confirmed bookings can be marked as completed.',
                    'booking_not_completable'
                );
            }

            if ($lockedMatch === null || $lockedMatch->status !== 'accepted') {
                throw new ApiException(
                    'This mentoring match is no longer active.',
                    'match_not_active',
                    409
                );
            }

            if (! $this->repository->sessionHasEnded($booking, AvailabilityWindow::now()->utc())) {
                throw new ApiException(
                    'The session has not ended yet.',
                    'session_not_ended'
                );
            }

            $this->applyCompletion($booking, $lockedMatch, AvailabilityWindow::now()->utc());

            return $this->loadForResponse($booking);
        });
    }

    /**
     * The single domain transition used by manual and automatic completion.
     *
     * Requirements:
     * - the booking must still be `confirmed` (a cancellation always wins),
     * - the associated match must still be `accepted` (a cancelled or already
     *   completed match is an inconsistent state and is left untouched),
     * - the session must actually have ended.
     *
     * Returns false when nothing was transitioned.
     */
    private function applyCompletion(
        MentoringBooking $booking,
        ?PeerLearningMatch $match,
        CarbonImmutable $nowUtc
    ): bool {
        if ($booking->status !== 'confirmed') {
            return false;
        }

        if ($match === null || $match->status !== 'accepted') {
            return false;
        }

        if (! $this->repository->sessionHasEnded($booking, $nowUtc)) {
            return false;
        }

        $booking->status = 'completed';
        $booking->save();

        $match->status = 'completed';
        $match->save();

        $this->lifecycle->reconcileAfterMatchChange($match->peerLearningRequest);

        return true;
    }

    /**
     * Automatically completes every confirmed booking whose session has ended.
     *
     * This represents elapsed scheduled time, not verified attendance.
     *
     * - Only `confirmed` bookings are candidates; pending, rejected and
     *   cancelled bookings are never completed.
     * - Each booking is processed in its own transaction with the booking row
     *   locked, so a scheduler run that fires late can never overwrite a
     *   cancellation that committed first: the status is re-read under the lock
     *   and a booking that is no longer confirmed is skipped.
     * - Idempotent: a completed booking never matches the candidate query again,
     *   so repeated runs produce no duplicate transitions.
     * - A cancelled participant in a group session never becomes a candidate,
     *   so the other participants complete independently.
     *
     * @return int number of bookings completed by this run
     */
    public function completeElapsedBookings(?CarbonImmutable $nowUtc = null, int $limit = 100): int
    {
        $nowUtc = ($nowUtc ?? AvailabilityWindow::now())->utc();

        $candidates = $this->repository->confirmedBookingsEndedBefore($nowUtc, $limit);

        $completed = 0;

        foreach ($candidates as $candidate) {
            $didComplete = DB::transaction(function () use ($candidate, $nowUtc): bool {
                // Same lock order as cancellation and manual completion:
                // post -> booking -> match.
                $peek = MentoringBooking::query()->whereKey((int) $candidate->id)->first();

                if ($peek === null) {
                    return false;
                }

                $postId = $peek->peerLearningMatch?->mentor_post_id;

                if ($postId !== null) {
                    $this->matchRepository->lockMentorPost((int) $postId);
                }

                $booking = MentoringBooking::query()
                    ->whereKey((int) $candidate->id)
                    ->lockForUpdate()
                    ->first();

                // Re-check under the lock. A concurrent cancellation, or a
                // previous run of this command, wins and the row is skipped.
                if ($booking === null || $booking->status !== 'confirmed') {
                    return false;
                }

                $match = PeerLearningMatch::query()
                    ->whereKey((int) $booking->peer_learning_match_id)
                    ->lockForUpdate()
                    ->first();

                return $this->applyCompletion($booking, $match, $nowUtc);
            });

            $completed += (int) $didComplete;
        }

        return $completed;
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
        // Reading the candidates is the same decision the propose endpoint
        // makes. A draft (or otherwise retired) post must not advertise
        // learners that proposing would then refuse.
        $this->assertPostAllowsScheduling($post);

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
     * Post-state gate for creating a new session proposal.
     *
     * - Published: normal scheduling.
     * - Paused: pausing only stops recruitment. Learners who were already
     *   accepted keep their commitment and must still be schedulable.
     * - Archived: permanent retirement, with one narrow compatibility exception
     *   for a learner who was already accepted on that post before it was
     *   archived. That exception releases no new commitment: it only lets the
     *   mentor fulfil an obligation the archive would otherwise strand. Every
     *   other rule (ownership, candidacy, capacity, conflicts, availability and
     *   reconfirmation) still applies unchanged.
     * - Anything else (draft): never schedulable.
     *
     * @param  array<int, int|string>|null  $matchIds
     */
    private function assertPostAllowsScheduling(MentorPost $post, ?array $matchIds = null): void
    {
        if (in_array($post->status, ['published', 'paused'], true)) {
            return;
        }

        if ($post->status === 'archived') {
            // The candidate-list endpoint passes no match ids: listing the
            // legacy accepted learners is allowed, and the propose endpoint's
            // selection check below is what actually restricts scheduling.
            if ($matchIds === null) {
                return;
            }

            $requested = array_values(array_unique(array_map('intval', $matchIds)));

            // Every requested match must already be an accepted match on this
            // archived post. Anything else would be a new commitment, which an
            // archived post can never receive.
            $allAccepted = $requested !== []
                && PeerLearningMatch::query()
                    ->whereIn('id', $requested)
                    ->where('mentor_post_id', (int) $post->id)
                    ->where('status', 'accepted')
                    ->count() === count($requested);

            if ($allAccepted) {
                return;
            }

            throw new ApiException(
                'This mentor post is archived. Sessions can only be proposed for learners who were already accepted before it was archived.',
                'mentor_post_archived',
                409
            );
        }

        throw new ApiException(
            'This mentor post cannot be scheduled in its current state. Publish it first.',
            'mentor_post_not_schedulable',
            409
        );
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

        // A learner who has not acknowledged the latest arrangement cannot be
        // scheduled: the session would be proposed against terms they have not
        // reviewed.
        foreach ($matches as $match) {
            $match->setRelation('mentorPost', $post);

            if ($match->requiresReconfirmation()) {
                throw new ApiException(
                    'One or more selected learners must confirm the updated mentor post arrangements before a session can be proposed.',
                    'arrangement_confirmation_required',
                    409
                );
            }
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
     * Conflict detection is based only on existing pending/confirmed booking
     * rows. Selected learners are evaluated independently, so participants in
     * this proposed group are never compared with one another.
     *
     * @param  array<int, PeerLearningMatch>  $matches
     * @return array<string, mixed>
     */
    private function buildConflictReview(
        int $mentorUserId,
        MentorPost $post,
        array $matches,
        CarbonImmutable $scheduledAt,
        int $durationMinutes,
        string $mode,
        ?string $locationOrLink
    ): array {
        $start = $scheduledAt->utc();
        $end = $start->addMinutes($durationMinutes);
        $mentorBookings = $this->repository->activeBookingsForMentor($mentorUserId)
            ->merge($this->repository->activeBookingsForLearner($mentorUserId))
            ->unique('id')
            ->filter(function (MentoringBooking $booking) use (
                $mentorUserId,
                $post,
                $start,
                $end,
                $scheduledAt,
                $durationMinutes,
                $mode,
                $locationOrLink
            ): bool {
                if (! $this->bookingOverlaps($booking, $start, $end)) {
                    return false;
                }

                $match = $booking->peerLearningMatch;
                $isMentorRole = (int) ($match?->mentorProfile?->user_id) === $mentorUserId;
                $isLearnerRole = (int) ($match?->peerLearningRequest?->learner_id) === $mentorUserId;

                if (
                    $isMentorRole
                    && ! $isLearnerRole
                    && (int) $match?->mentor_post_id === (int) $post->id
                    && $booking->getRawOriginal('scheduled_at') === $scheduledAt->format('Y-m-d H:i:s')
                    && (int) $booking->duration_minutes === $durationMinutes
                    && $booking->mode === $mode
                    && $booking->location_or_link === $locationOrLink
                ) {
                    return false;
                }

                return true;
            })
            ->values();

        $mentorConflicts = $mentorBookings
            ->map(fn (MentoringBooking $booking): array => $this->conflictBookingDetails($booking))
            ->all();
        $learnerConflicts = [];
        $learnerConflictRefs = [];

        foreach ($matches as $match) {
            $learner = $match->peerLearningRequest?->learner;
            $learnerId = (int) ($match->peerLearningRequest?->learner_id ?? 0);
            if ($learnerId === 0) {
                continue;
            }

            $conflictingBookings = $this->repository->activeBookingsForLearner($learnerId)
                ->merge($this->repository->activeBookingsForMentor($learnerId))
                ->unique('id')
                ->filter(fn (MentoringBooking $booking): bool => $this->bookingOverlaps($booking, $start, $end))
                ->values();

            if ($conflictingBookings->isNotEmpty()) {
                $learnerConflictRefs[(int) $match->id] = $conflictingBookings
                    ->map(fn (MentoringBooking $booking): array => $this->bookingFingerprint($booking))
                    ->sortBy('id')->values()->all();
                $learnerConflicts[] = [
                    'match_id' => (int) $match->id,
                    'learner_id' => $learnerId,
                    'learner_name' => $learner?->name ?? 'Learner',
                    'bookings' => $conflictingBookings
                        ->map(fn (MentoringBooking $booking): array => $this->conflictBookingDetails($booking))
                        ->all(),
                ];
            }
        }

        $matchIds = array_values(array_map(fn (PeerLearningMatch $match): int => (int) $match->id, $matches));
        sort($matchIds);
        $fingerprint = [
            'post_id' => (int) $post->id,
            'match_ids' => $matchIds,
            'scheduled_at' => $start->format('Y-m-d H:i:s'),
            'duration_minutes' => $durationMinutes,
            'mode' => $mode,
            'location_or_link' => $locationOrLink,
            'mentor_bookings' => $mentorBookings
                ->map(fn (MentoringBooking $booking): array => $this->bookingFingerprint($booking))
                ->sortBy('id')->values()->all(),
            'learner_booking_ids' => $learnerConflictRefs,
        ];

        return [
            'total_learners' => count($matches),
            'eligible_learners' => count($matches) - count($learnerConflicts),
            'conflicting_learners' => count($learnerConflicts),
            'learners' => $learnerConflicts,
            'mentor_conflicts' => $mentorConflicts,
            'review_token' => hash_hmac(
                'sha256',
                json_encode($fingerprint, JSON_THROW_ON_ERROR),
                (string) config('app.key')
            ),
        ];
    }

    private function bookingOverlaps(
        MentoringBooking $booking,
        CarbonImmutable $start,
        CarbonImmutable $end
    ): bool {
        $bookingStart = CarbonImmutable::parse(
            (string) $booking->getRawOriginal('scheduled_at'),
            'UTC'
        );
        $bookingEnd = $bookingStart->addMinutes((int) $booking->duration_minutes);

        return $bookingStart < $end && $bookingEnd > $start;
    }

    /** @return array{id: int, scheduled_at: string, duration_minutes: int, status: string, title: string} */
    private function bookingFingerprint(MentoringBooking $booking): array
    {
        return [
            'id' => (int) $booking->id,
            'scheduled_at' => (string) $booking->getRawOriginal('scheduled_at'),
            'duration_minutes' => (int) $booking->duration_minutes,
            'status' => (string) $booking->status,
            'title' => $booking->peerLearningMatch?->mentorPost?->title ?? 'Mentoring session',
        ];
    }

    /** @return array{title: string, scheduled_at: string, duration_minutes: int} */
    private function conflictBookingDetails(MentoringBooking $booking): array
    {
        return [
            'title' => $booking->peerLearningMatch?->mentorPost?->title ?? 'Mentoring session',
            'scheduled_at' => CarbonImmutable::parse(
                (string) $booking->getRawOriginal('scheduled_at'),
                'UTC'
            )->toISOString(),
            'duration_minutes' => (int) $booking->duration_minutes,
        ];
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
            'peerLearningRequest.customTopic',
            'peerLearningRequest.subjectOffering.subject',
            'mentorPost.customTopic',
            'mentorPost.customTopics',
            'mentorPost.subjectOffering.subject',
            'mentorProfile.user',
        ]);
    }

    /**
     * Notify the mentor after a learner responds to a proposed session.
     *
     * @param  'confirmed'|'rejected'|'cancelled'  $response
     */
    private function notifyMentorOfLearnerResponse(
        MentoringBooking $booking,
        string $response
    ): MentoringBooking {
        $mentor = $booking->peerLearningMatch?->mentorProfile?->user;

        if ($mentor !== null) {
            $mentor->notify(new LearnerRespondedToSession($booking, $response));
        }

        return $booking;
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
