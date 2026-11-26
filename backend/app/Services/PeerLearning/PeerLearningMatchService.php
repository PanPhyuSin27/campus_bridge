<?php

namespace App\Services\PeerLearning;

use App\Exceptions\ApiException;
use App\Models\Availability;
use App\Models\MentorPost;
use App\Models\MentoringBooking;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use App\Services\Mentor\AvailabilityWindow;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class PeerLearningMatchService
{
    public function __construct(
        protected PeerLearningMatchRepositoryInterface $repository
    ) {}

    /**
     * @param  array{mentor_post_id: int|string, message?: string|null}  $data
     */
    public function createForLearner(
        int $learnerId,
        PeerLearningRequest $request,
        array $data
    ): PeerLearningMatch {
        try {
            return DB::transaction(function () use ($learnerId, $request, $data): PeerLearningMatch {
                // Lock the learner before reading any active requests. This is
                // the shared serialization point for request creation and must
                // be reused by acceptance and booking workflows.
                $this->repository->lockLearner($learnerId);

                $lockedRequest = $this->repository->findRequestForUpdate(
                    $learnerId,
                    $request->id
                );

                $this->assertRequestIsOpen($lockedRequest);

                $post = $this->repository->findPostWithRelations(
                    (int) $data['mentor_post_id']
                );

                $this->assertPostIsRequestable($post, $learnerId);
                $this->assertTopicMatches($lockedRequest, $post);
                $this->assertModeMatches($lockedRequest, $post);

                if ($this->repository->findDuplicate($lockedRequest->id, $post->id) !== null) {
                    throw new ApiException(
                        'You have already sent a mentor request for this post.',
                        'duplicate_request'
                    );
                }

                $now = AvailabilityWindow::now();
                $candidateSlots = $this->usableSlots($post->availabilities, $now);

                if ($candidateSlots === []) {
                    throw $this->mentorPostUnavailable();
                }

                $this->assertNoAvailabilityConflict($learnerId, $candidateSlots, $now);
                $this->assertNoBookingConflict($learnerId, $candidateSlots);

                $match = $this->repository->create([
                    'peer_learning_request_id' => $lockedRequest->id,
                    'mentor_profile_id' => $post->mentor_profile_id,
                    'mentor_post_id' => $post->id,
                    'message' => $data['message'] ?? null,
                    'status' => 'pending',
                ]);

                return $this->repository->loadForResponse($match);
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new ApiException(
                    'You have already sent a mentor request for this post.',
                    'duplicate_request'
                );
            }

            throw $exception;
        }
    }

    public function acceptForMentor(
        int $mentorUserId,
        PeerLearningMatch $match
    ): PeerLearningMatch {
        return $this->respondToMatch($mentorUserId, $match, 'accepted');
    }

    public function rejectForMentor(
        int $mentorUserId,
        PeerLearningMatch $match
    ): PeerLearningMatch {
        return $this->respondToMatch($mentorUserId, $match, 'rejected');
    }

    private function respondToMatch(
        int $mentorUserId,
        PeerLearningMatch $match,
        string $decision
    ): PeerLearningMatch {
        return DB::transaction(function () use ($mentorUserId, $match, $decision): PeerLearningMatch {
            $learnerId = (int) $match->peerLearningRequest()->value('learner_id');

            $this->repository->lockLearner($learnerId);
            $request = $this->repository->findRequestForUpdate(
                $learnerId,
                (int) $match->peer_learning_request_id
            );

            $matches = PeerLearningMatch::query()
                ->where('peer_learning_request_id', $request->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $lockedMatch = $matches->firstWhere('id', $match->id);

            if ($lockedMatch === null) {
                throw new ApiException('This mentor request could not be found.', 'match_not_found', 404);
            }

            $post = $lockedMatch->mentorPost()
                ->with('mentorProfile')
                ->first();

            if (
                $post === null
                || (int) ($post->mentorProfile?->user_id) !== $mentorUserId
            ) {
                throw new ApiException('You cannot respond to this mentor request.', 'forbidden', 403);
            }

            if ($lockedMatch->status !== 'pending') {
                throw new ApiException(
                    'This mentor request is no longer pending.',
                    'match_not_pending'
                );
            }

            if ($decision === 'accepted') {
                if ($matches->contains(fn (PeerLearningMatch $other): bool => $other->status === 'accepted')) {
                    throw new ApiException(
                        'Another mentor request for this learning request has already been accepted.',
                        'request_already_matched'
                    );
                }

                $lockedMatch->status = 'accepted';
                $lockedMatch->save();

                PeerLearningMatch::query()
                    ->where('peer_learning_request_id', $request->id)
                    ->where('id', '!=', $lockedMatch->id)
                    ->where('status', 'pending')
                    ->update(['status' => 'cancelled']);

                $request->status = 'matched';
                $request->save();
            } else {
                $lockedMatch->status = 'rejected';
                $lockedMatch->save();
            }

            return $this->repository->loadForResponse($lockedMatch);
        });
    }

    private function assertRequestIsOpen(PeerLearningRequest $request): void
    {
        if ($request->status !== 'open') {
            throw new ApiException(
                'This learning request is no longer open for mentor requests.',
                'request_not_open'
            );
        }
    }

    private function assertPostIsRequestable(MentorPost $post, int $learnerId): void
    {
        if ($post->status !== 'published') {
            throw $this->mentorPostUnavailable();
        }

        $profile = $post->mentorProfile;

        if ($profile === null || ! $profile->is_active) {
            throw $this->mentorPostUnavailable();
        }

        $mentorUser = $profile->user;

        if (
            $mentorUser === null
            || $mentorUser->role !== 'student'
            || $mentorUser->status !== 'active'
        ) {
            throw $this->mentorPostUnavailable();
        }

        if ((int) $mentorUser->getKey() === $learnerId) {
            throw new ApiException(
                'You cannot request mentoring from yourself.',
                'self_request',
                422,
                ['mentor_post_id' => ['You cannot request mentoring from yourself.']]
            );
        }
    }

    private function assertTopicMatches(
        PeerLearningRequest $request,
        MentorPost $post
    ): void {
        if ($request->subject_offering_id !== null) {
            if ((int) $post->subject_offering_id !== (int) $request->subject_offering_id) {
                throw $this->topicMismatch();
            }

            return;
        }

        if ($request->custom_topic_id !== null) {
            $topicId = (int) $request->custom_topic_id;
            $postCoversTopic = (int) $post->custom_topic_id === $topicId
                || $post->customTopics->contains(
                    fn ($topic): bool => (int) $topic->id === $topicId
                );

            if (! $postCoversTopic) {
                throw $this->topicMismatch();
            }

            return;
        }

        throw $this->topicMismatch();
    }

    private function assertModeMatches(
        PeerLearningRequest $request,
        MentorPost $post
    ): void {
        $preferredMode = $request->preferred_mode ?? 'either';

        $compatible = $preferredMode === 'either'
            || ($preferredMode === 'online'
                && in_array($post->teaching_mode, ['online', 'both'], true))
            || ($preferredMode === 'in_person'
                && in_array($post->teaching_mode, ['in_person', 'both'], true));

        if (! $compatible) {
            throw new ApiException(
                'This mentor post does not support your preferred learning mode.',
                'mode_mismatch',
                422,
                ['mentor_post_id' => ['This mentor post does not support your preferred learning mode.']]
            );
        }
    }

    /**
     * Compare every usable candidate slot with every usable slot on each active
     * match belonging to the learner, across all of the learner's requests.
     *
     * @param  array<int, Availability>  $candidateSlots
     */
    private function assertNoAvailabilityConflict(
        int $learnerId,
        array $candidateSlots,
        CarbonImmutable $now
    ): void {
        $pendingOverlap = false;
        $acceptedOverlap = false;

        foreach ($this->repository->activeMatchesForLearner($learnerId) as $match) {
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
            throw new ApiException(
                'You already have an accepted mentor request during this availability period.',
                'accepted_request_conflict'
            );
        }

        if ($pendingOverlap) {
            throw new ApiException(
                'You already have a pending mentor request during this availability period.',
                'pending_request_conflict'
            );
        }
    }

    /**
     * @param  array<int, Availability>  $candidateSlots
     */
    private function assertNoBookingConflict(
        int $learnerId,
        array $candidateSlots
    ): void {
        foreach ($this->repository->activeBookingsForLearner($learnerId) as $booking) {
            $start = $this->bookingStartUtc($booking);
            $duration = (int) $booking->duration_minutes;

            foreach ($candidateSlots as $slot) {
                if (AvailabilityWindow::bookingOverlapsSlot($start, $duration, $slot)) {
                    throw new ApiException(
                        'You already have a confirmed booking that overlaps this availability period.',
                        'booking_conflict'
                    );
                }
            }
        }
    }

    /**
     * mentoring_bookings.scheduled_at is a naive DATETIME. The future Booking
     * API must persist it as a UTC instant; read the raw value so the
     * interpretation does not depend on the application timezone.
     */
    private function bookingStartUtc(MentoringBooking $booking): CarbonImmutable
    {
        $raw = $booking->getRawOriginal('scheduled_at');

        if ($raw instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($raw)->utc();
        }

        return CarbonImmutable::parse((string) $raw, 'UTC');
    }

    /**
     * @return array<int, Availability>
     */
    private function usableSlots(iterable $availabilities, CarbonImmutable $now): array
    {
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

    private function mentorPostUnavailable(): ApiException
    {
        return new ApiException(
            'This mentor post is not currently available for new requests.',
            'mentor_post_unavailable'
        );
    }

    private function topicMismatch(): ApiException
    {
        return new ApiException(
            'This mentor post does not cover the topic of your learning request.',
            'topic_mismatch',
            422,
            ['mentor_post_id' => ['This mentor post does not cover the topic of your learning request.']]
        );
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? $exception->getCode();
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return $sqlState === '23000'
            || $driverCode === 1062
            || str_contains(strtolower($exception->getMessage()), 'unique constraint failed');
    }
}
