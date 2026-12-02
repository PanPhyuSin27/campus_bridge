<?php

namespace Tests\Feature\PeerLearning;

use App\Services\PeerLearning\MentoringBookingService;
use Tests\Support\InteractsWithIsolatedMySql;
use Tests\TestCase;

/**
 * Group-session cancellation under real MySQL concurrency.
 *
 * Two participants of the same five-person group session cancel at the same
 * instant from separate worker processes. The test-only gate holds both
 * transactions at their booking lock, so a missing or inconsistent lock order
 * would surface here as a lost update, a deadlock, or a damaged neighbour.
 *
 * These tests require a verified isolated MySQL server and are skipped
 * otherwise. Sequential SQLite tests do not prove concurrent correctness.
 */
class BookingCancellationConcurrencyTest extends TestCase
{
    use InteractsWithIsolatedMySql;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpIsolatedMySql();
    }

    protected function tearDown(): void
    {
        $this->tearDownIsolatedMySql();

        parent::tearDown();
    }

    public function test_two_participants_cancelling_one_group_session_do_not_disturb_the_others(): void
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');
        $mentorId = $this->isolatedUser([
            'name' => 'Group Cancel Mentor',
            'email' => 'group_cancel_mentor@example.test',
        ]);
        $profileId = $this->isolatedMentorProfile($mentorId);
        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Group cancel post',
            'max_participants' => 5,
        ]);
        $this->isolatedAvailability(
            $profileId,
            $postId,
            $this->isolatedDate(10),
            $this->isolatedDate(20),
            '10:00:00',
            '12:00:00'
        );

        $sessionAt = $this->isolatedDate(10).'T10:00:00+06:30';

        $learners = [];
        $matches = [];
        $bookings = [];

        foreach (range(1, 5) as $index) {
            $learnerId = $this->isolatedUser([
                'name' => 'Group Cancel Learner '.$index,
                'email' => 'group_cancel_learner_'.$index.'@example.test',
            ]);
            $learners[$index] = $learnerId;
            $matches[$index] = $this->acceptedMatch($learnerId, $profileId, $postId, $offeringId);
        }

        $service = app(MentoringBookingService::class);

        // The mentor proposes the same group session to all five, then each
        // learner confirms independently.
        $service->proposeSession(
            $mentorId,
            $postId,
            [
                'match_ids' => array_values($matches),
                'scheduled_at' => $sessionAt,
                'duration_minutes' => 60,
                'mode' => 'online',
            ]
        );

        foreach ($learners as $index => $learnerId) {
            $bookingId = (int) $this->isolatedDb()
                ->table('mentoring_bookings')
                ->where('peer_learning_match_id', $matches[$index])
                ->value('id');

            $bookings[$index] = $bookingId;
            $service->confirmBooking($learnerId, $bookingId);
        }

        $this->assertSame(5, $this->occupiedCount($postId));

        // Snapshot the three participants who must remain untouched.
        $untouched = [3, 4, 5];
        $snapshots = [];

        foreach ($untouched as $index) {
            $row = $this->isolatedDb()->table('mentoring_bookings')->where('id', $bookings[$index])->first();
            $snapshots[$index] = (array) $row;
        }

        // Two participants cancel simultaneously.
        $prefix = 'group_cancel';
        $barrier = $this->isolatedWorkDir.'/'.$prefix.'_barrier';
        $startedOne = $this->isolatedWorkDir.'/'.$prefix.'_started_one';
        $startedTwo = $this->isolatedWorkDir.'/'.$prefix.'_started_two';
        $beforeOne = $this->isolatedWorkDir.'/'.$prefix.'_before_one';
        $beforeTwo = $this->isolatedWorkDir.'/'.$prefix.'_before_two';
        $release = $this->isolatedWorkDir.'/'.$prefix.'_release';

        $cancellationWorker = fn (int $learnerId, int $bookingId, string $started, string $before): array => $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $started,
            'path' => '/api/v1/peer-learning/bookings/'.$bookingId.'/cancel',
            'method' => 'POST',
            'body' => [],
            'token' => $this->isolatedToken($learnerId),
            'gate' => [
                'repository' => 'booking',
                'before_signal' => $before,
                'release' => $release,
            ],
        ]);

        $workerOne = $cancellationWorker($learners[1], $bookings[1], $startedOne, $beforeOne);
        $workerTwo = $cancellationWorker($learners[2], $bookings[2], $startedTwo, $beforeTwo);

        $this->waitForFile($startedOne);
        $this->waitForFile($startedTwo);
        touch($barrier);

        $this->waitForAnyFile([$beforeOne, $beforeTwo]);
        touch($release);

        $resultOne = $this->waitForWorker($workerOne);
        $resultTwo = $this->waitForWorker($workerTwo);

        $this->assertWorkerHasNoTransportError($resultOne);
        $this->assertWorkerHasNoTransportError($resultTwo);

        $this->assertSame(200, $resultOne['status'], json_encode($resultOne));
        $this->assertSame(200, $resultTwo['status'], json_encode($resultTwo));

        // Both cancellations released exactly one seat each.
        $this->assertSame(3, $this->occupiedCount($postId));

        foreach ([1, 2] as $index) {
            $this->assertSame(
                'cancelled',
                $this->isolatedDb()->table('mentoring_bookings')->where('id', $bookings[$index])->value('status')
            );
            $this->assertSame(
                'cancelled',
                $this->isolatedDb()->table('peer_learning_matches')->where('id', $matches[$index])->value('status')
            );
        }

        // The remaining three are byte-identical to their snapshot.
        foreach ($untouched as $index) {
            $after = (array) $this->isolatedDb()
                ->table('mentoring_bookings')
                ->where('id', $bookings[$index])
                ->first();

            $this->assertSame('confirmed', $after['status']);
            $this->assertSame($snapshots[$index]['scheduled_at'], $after['scheduled_at']);
            $this->assertSame($snapshots[$index]['duration_minutes'], $after['duration_minutes']);
            $this->assertSame($snapshots[$index]['mode'], $after['mode']);
            $this->assertSame($snapshots[$index]['location_or_link'], $after['location_or_link']);
            $this->assertSame($snapshots[$index]['updated_at'], $after['updated_at']);

            $this->assertSame(
                'accepted',
                $this->isolatedDb()->table('peer_learning_matches')->where('id', $matches[$index])->value('status')
            );
        }
    }

    public function test_repeated_concurrent_cancellation_of_the_same_booking_releases_one_seat(): void
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');
        $mentorId = $this->isolatedUser([
            'name' => 'Repeat Cancel Mentor',
            'email' => 'repeat_cancel_mentor@example.test',
        ]);
        $profileId = $this->isolatedMentorProfile($mentorId);
        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Repeat cancel post',
            'max_participants' => 2,
        ]);
        $this->isolatedAvailability(
            $profileId,
            $postId,
            $this->isolatedDate(10),
            $this->isolatedDate(20),
            '10:00:00',
            '12:00:00'
        );

        $sessionAt = $this->isolatedDate(10).'T10:00:00+06:30';

        $learnerOneId = $this->isolatedUser([
            'name' => 'Repeat Cancel Learner One',
            'email' => 'repeat_cancel_learner_one@example.test',
        ]);
        $learnerTwoId = $this->isolatedUser([
            'name' => 'Repeat Cancel Learner Two',
            'email' => 'repeat_cancel_learner_two@example.test',
        ]);

        $matchOneId = $this->acceptedMatch($learnerOneId, $profileId, $postId, $offeringId);
        $matchTwoId = $this->acceptedMatch($learnerTwoId, $profileId, $postId, $offeringId);

        $service = app(MentoringBookingService::class);

        $service->proposeSession($mentorId, $postId, [
            'match_ids' => [$matchOneId, $matchTwoId],
            'scheduled_at' => $sessionAt,
            'duration_minutes' => 60,
            'mode' => 'online',
        ]);

        $bookingOneId = (int) $this->isolatedDb()
            ->table('mentoring_bookings')
            ->where('peer_learning_match_id', $matchOneId)
            ->value('id');
        $bookingTwoId = (int) $this->isolatedDb()
            ->table('mentoring_bookings')
            ->where('peer_learning_match_id', $matchTwoId)
            ->value('id');

        $service->confirmBooking($learnerOneId, $bookingOneId);
        $service->confirmBooking($learnerTwoId, $bookingTwoId);

        $this->assertSame(2, $this->occupiedCount($postId));

        // Two workers cancel the SAME booking simultaneously.
        $prefix = 'repeat_cancel';
        $barrier = $this->isolatedWorkDir.'/'.$prefix.'_barrier';
        $startedOne = $this->isolatedWorkDir.'/'.$prefix.'_started_one';
        $startedTwo = $this->isolatedWorkDir.'/'.$prefix.'_started_two';
        $beforeOne = $this->isolatedWorkDir.'/'.$prefix.'_before_one';
        $beforeTwo = $this->isolatedWorkDir.'/'.$prefix.'_before_two';
        $release = $this->isolatedWorkDir.'/'.$prefix.'_release';

        $cancellationWorker = fn (string $started, string $before): array => $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $started,
            'path' => '/api/v1/peer-learning/bookings/'.$bookingOneId.'/cancel',
            'method' => 'POST',
            'body' => [],
            'token' => $this->isolatedToken($learnerOneId),
            'gate' => [
                'repository' => 'booking',
                'before_signal' => $before,
                'release' => $release,
            ],
        ]);

        $workerOne = $cancellationWorker($startedOne, $beforeOne);
        $workerTwo = $cancellationWorker($startedTwo, $beforeTwo);

        $this->waitForFile($startedOne);
        $this->waitForFile($startedTwo);
        touch($barrier);

        $this->waitForAnyFile([$beforeOne, $beforeTwo]);
        touch($release);

        $resultOne = $this->waitForWorker($workerOne);
        $resultTwo = $this->waitForWorker($workerTwo);

        $this->assertWorkerHasNoTransportError($resultOne);
        $this->assertWorkerHasNoTransportError($resultTwo);

        // Exactly one cancellation succeeds; the repeat is rejected.
        $statuses = [$resultOne['status'], $resultTwo['status']];
        sort($statuses);

        $this->assertSame([200, 409], $statuses, json_encode([$resultOne, $resultTwo]));

        // One seat was released, not two: the other participant is untouched.
        $this->assertSame(1, $this->occupiedCount($postId));
        $this->assertSame(
            'confirmed',
            $this->isolatedDb()->table('mentoring_bookings')->where('id', $bookingTwoId)->value('status')
        );
        $this->assertSame(
            'accepted',
            $this->isolatedDb()->table('peer_learning_matches')->where('id', $matchTwoId)->value('status')
        );
    }

    public function test_concurrent_cancellation_and_completion_produce_one_terminal_state(): void
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');
        $mentorId = $this->isolatedUser([
            'name' => 'Cancel Complete Mentor',
            'email' => 'cancel_complete_mentor@example.test',
        ]);
        $profileId = $this->isolatedMentorProfile($mentorId);
        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Cancel complete post',
        ]);
        $this->isolatedAvailability(
            $profileId,
            $postId,
            $this->isolatedDate(10),
            $this->isolatedDate(20),
            '10:00:00',
            '12:00:00'
        );

        $learnerId = $this->isolatedUser([
            'name' => 'Cancel Complete Learner',
            'email' => 'cancel_complete_learner@example.test',
        ]);
        $matchId = $this->acceptedMatch($learnerId, $profileId, $postId, $offeringId);

        $service = app(MentoringBookingService::class);

        $service->proposeSession($mentorId, $postId, [
            'match_ids' => [$matchId],
            'scheduled_at' => $this->isolatedDate(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ]);

        $bookingId = (int) $this->isolatedDb()
            ->table('mentoring_bookings')
            ->where('peer_learning_match_id', $matchId)
            ->value('id');

        $service->confirmBooking($learnerId, $bookingId);

        // Move the session into the past so completion is eligible.
        $this->isolatedDb()->table('mentoring_bookings')->where('id', $bookingId)->update([
            'scheduled_at' => now()->utc()->subHours(3)->format('Y-m-d H:i:s'),
        ]);

        $prefix = 'cancel_complete';
        $barrier = $this->isolatedWorkDir.'/'.$prefix.'_barrier';
        $startedOne = $this->isolatedWorkDir.'/'.$prefix.'_started_one';
        $startedTwo = $this->isolatedWorkDir.'/'.$prefix.'_started_two';
        $beforeOne = $this->isolatedWorkDir.'/'.$prefix.'_before_one';
        $beforeTwo = $this->isolatedWorkDir.'/'.$prefix.'_before_two';
        $release = $this->isolatedWorkDir.'/'.$prefix.'_release';

        // Worker one cancels through HTTP; worker two runs the completion sweep
        // through the console command.
        $workerOne = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $startedOne,
            'path' => '/api/v1/peer-learning/bookings/'.$bookingId.'/cancel',
            'method' => 'POST',
            'body' => [],
            'token' => $this->isolatedToken($learnerId),
            'gate' => [
                'repository' => 'booking',
                'before_signal' => $beforeOne,
                'release' => $release,
            ],
        ]);

        $workerTwo = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $startedTwo,
            'path' => '/api/v1/peer-learning/bookings/'.$bookingId.'/complete',
            'method' => 'POST',
            'body' => [],
            'token' => $this->isolatedToken($mentorId),
            'gate' => [
                'repository' => 'booking',
                'before_signal' => $beforeTwo,
                'release' => $release,
            ],
        ]);

        $this->waitForFile($startedOne);
        $this->waitForFile($startedTwo);
        touch($barrier);

        $this->waitForAnyFile([$beforeOne, $beforeTwo]);
        touch($release);

        $resultOne = $this->waitForWorker($workerOne);
        $resultTwo = $this->waitForWorker($workerTwo);

        $this->assertWorkerHasNoTransportError($resultOne);
        $this->assertWorkerHasNoTransportError($resultTwo);

        // Exactly one terminal transition wins; they can never both apply.
        $statuses = [$resultOne['status'], $resultTwo['status']];
        sort($statuses);

        $this->assertSame([200, 409], $statuses, json_encode([$resultOne, $resultTwo]));

        $bookingStatus = $this->isolatedDb()
            ->table('mentoring_bookings')
            ->where('id', $bookingId)
            ->value('status');
        $matchStatus = $this->isolatedDb()
            ->table('peer_learning_matches')
            ->where('id', $matchId)
            ->value('status');

        // Booking and match agree with each other and are terminal.
        $this->assertContains($bookingStatus, ['cancelled', 'completed']);
        $this->assertSame($bookingStatus, $matchStatus);
    }

    /**
     * The scenario the previous pass could not demonstrate: a cancellation
     * releasing the final seat at the exact moment an acceptance is competing
     * for it.
     *
     * The post has capacity 2 and is full. Worker one cancels an accepted
     * participant (freeing a seat); worker two accepts a pending request. Both
     * are released together while holding their post lock, so the occupied
     * count is read from current committed state rather than a stale REPEATABLE
     * READ snapshot.
     *
     * Capacity must never exceed the maximum, and the outcomes must be
     * consistent whichever worker wins.
     */
    public function test_concurrent_cancellation_and_acceptance_respect_maximum_capacity(): void
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');
        $mentorId = $this->isolatedUser([
            'name' => 'Capacity Race Mentor',
            'email' => 'capacity_race_mentor@example.test',
        ]);
        $profileId = $this->isolatedMentorProfile($mentorId);
        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Capacity race post',
            'max_participants' => 2,
        ]);
        $this->isolatedAvailability(
            $profileId,
            $postId,
            $this->isolatedDate(10),
            $this->isolatedDate(20),
            '10:00:00',
            '12:00:00'
        );

        $service = app(MentoringBookingService::class);

        // Two accepted participants fill the post to 2/2.
        $leavingLearnerId = $this->isolatedUser([
            'name' => 'Capacity Race Leaving Learner',
            'email' => 'capacity_race_leaving@example.test',
        ]);
        $stayingLearnerId = $this->isolatedUser([
            'name' => 'Capacity Race Staying Learner',
            'email' => 'capacity_race_staying@example.test',
        ]);

        $leavingMatchId = $this->acceptedMatch($leavingLearnerId, $profileId, $postId, $offeringId);
        $stayingMatchId = $this->acceptedMatch($stayingLearnerId, $profileId, $postId, $offeringId);

        $this->assertSame(2, $this->occupiedCount($postId));

        // Both get a confirmed booking so the leaving one can be cancelled.
        $service->proposeSession($mentorId, $postId, [
            'match_ids' => [$leavingMatchId, $stayingMatchId],
            'scheduled_at' => $this->isolatedDate(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ]);

        $leavingBookingId = (int) $this->isolatedDb()
            ->table('mentoring_bookings')
            ->where('peer_learning_match_id', $leavingMatchId)
            ->value('id');
        $stayingBookingId = (int) $this->isolatedDb()
            ->table('mentoring_bookings')
            ->where('peer_learning_match_id', $stayingMatchId)
            ->value('id');

        $service->confirmBooking($leavingLearnerId, $leavingBookingId);
        $service->confirmBooking($stayingLearnerId, $stayingBookingId);

        // A third learner holds a pending request competing for the last seat.
        $waitingLearnerId = $this->isolatedUser([
            'name' => 'Capacity Race Waiting Learner',
            'email' => 'capacity_race_waiting@example.test',
        ]);
        $waitingRequestId = $this->isolatedLearningRequest($waitingLearnerId, $offeringId, [
            'title' => 'Capacity race waiting request',
            'status' => 'open',
        ]);
        $waitingMatchId = $this->isolatedMatch($waitingRequestId, $profileId, $postId, 'pending');

        $prefix = 'capacity_race';
        $barrier = $this->isolatedWorkDir.'/'.$prefix.'_barrier';
        $startedOne = $this->isolatedWorkDir.'/'.$prefix.'_started_one';
        $startedTwo = $this->isolatedWorkDir.'/'.$prefix.'_started_two';
        $beforeOne = $this->isolatedWorkDir.'/'.$prefix.'_before_one';
        $beforeTwo = $this->isolatedWorkDir.'/'.$prefix.'_before_two';
        $release = $this->isolatedWorkDir.'/'.$prefix.'_release';

        // Worker one: the learner cancels their confirmed booking.
        $workerCancel = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $startedOne,
            'path' => '/api/v1/peer-learning/bookings/'.$leavingBookingId.'/cancel',
            'method' => 'POST',
            'body' => [],
            'token' => $this->isolatedToken($leavingLearnerId),
            'gate' => [
                'repository' => 'booking',
                'before_signal' => $beforeOne,
                'release' => $release,
            ],
        ]);

        // Worker two: the mentor accepts the pending request for the last seat.
        $workerAccept = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $startedTwo,
            'path' => '/api/v1/peer-learning/matches/'.$waitingMatchId.'/accept',
            'method' => 'POST',
            'body' => [],
            'token' => $this->isolatedToken($mentorId),
            'gate' => [
                'repository' => 'match',
                'before_signal' => $beforeTwo,
                'release' => $release,
            ],
        ]);

        $this->waitForFile($startedOne);
        $this->waitForFile($startedTwo);
        touch($barrier);

        $this->waitForAnyFile([$beforeOne, $beforeTwo]);
        touch($release);

        $resultCancel = $this->waitForWorker($workerCancel);
        $resultAccept = $this->waitForWorker($workerAccept);

        $this->assertWorkerHasNoTransportError($resultCancel);
        $this->assertWorkerHasNoTransportError($resultAccept);

        // The cancellation must always succeed.
        $this->assertSame(200, $resultCancel['status'], json_encode($resultCancel));

        $acceptStatus = $resultAccept['status'];

        // The acceptance either won the freed seat or was rejected as full.
        $this->assertContains($acceptStatus, [200, 409], json_encode($resultAccept));

        // A 409 here must be the capacity conflict, not an unrelated error.
        if ($acceptStatus === 409) {
            $this->assertSame(
                'mentor_post_full',
                $resultAccept['body']['code'] ?? null,
                'A 409 must represent the expected capacity conflict. '.json_encode($resultAccept)
            );
        }

        $occupied = $this->occupiedCount($postId);

        // The occupied capacity depends on whether the acceptance won the seat:
        //   cancellation + successful acceptance -> the seat is immediately
        //   re-taken, so capacity stays at the maximum (2);
        //   cancellation only -> the freed seat remains free (1).
        $expectedOccupied = $acceptStatus === 200 ? 2 : 1;

        $this->assertSame($expectedOccupied, $occupied, json_encode([$resultCancel, $resultAccept]));
        $this->assertLessThanOrEqual(2, $occupied, 'Occupied capacity exceeded the post maximum.');

        // The leaving participant is fully released.
        $this->assertSame(
            'cancelled',
            $this->isolatedDb()->table('mentoring_bookings')->where('id', $leavingBookingId)->value('status')
        );
        $this->assertSame(
            'cancelled',
            $this->isolatedDb()->table('peer_learning_matches')->where('id', $leavingMatchId)->value('status')
        );

        // The untouched participant keeps their confirmed seat.
        $this->assertSame(
            'confirmed',
            $this->isolatedDb()->table('mentoring_bookings')->where('id', $stayingBookingId)->value('status')
        );
        $this->assertSame(
            'accepted',
            $this->isolatedDb()->table('peer_learning_matches')->where('id', $stayingMatchId)->value('status')
        );

        // The waiting match is consistent with the acceptance outcome.
        $waitingStatus = $this->isolatedDb()
            ->table('peer_learning_matches')
            ->where('id', $waitingMatchId)
            ->value('status');

        if ($acceptStatus === 200) {
            $this->assertSame('accepted', $waitingStatus);
        } else {
            $this->assertSame('pending', $waitingStatus);
        }
    }

    /**
     * Deterministic order A: the cancellation acquires the mentor post lock
     * first and commits, freeing a seat. The waiting acceptance then reads the
     * freshly committed occupied count and succeeds.
     *
     * The gate is enabled on the cancellation worker only, so the acceptance
     * worker is deliberately started after the cancellation has fully committed.
     */
    public function test_cancellation_first_then_acceptance_takes_the_freed_seat(): void
    {
        $fixture = $this->capacityRaceFixture();

        $prefix = 'order_cancel_first';
        $cancellation = $this->cancelThenAccept(
            $fixture,
            $prefix,
            cancelFirst: true
        );

        $this->assertWorkerHasNoTransportError($cancellation['cancel']);
        $this->assertWorkerHasNoTransportError($cancellation['accept']);

        $this->assertSame(200, $cancellation['cancel']['status'], json_encode($cancellation['cancel']));
        $this->assertSame(200, $cancellation['accept']['status'], json_encode($cancellation['accept']));

        // The freed seat was immediately re-taken, so capacity is back at max.
        $this->assertSame(2, $this->occupiedCount($fixture['postId']));

        $this->assertSame(
            'cancelled',
            $this->isolatedDb()->table('mentoring_bookings')->where('id', $fixture['leavingBookingId'])->value('status')
        );
        $this->assertSame(
            'cancelled',
            $this->isolatedDb()->table('peer_learning_matches')->where('id', $fixture['leavingMatchId'])->value('status')
        );
        $this->assertSame(
            'accepted',
            $this->isolatedDb()->table('peer_learning_matches')->where('id', $fixture['waitingMatchId'])->value('status')
        );
        $this->assertSame(
            'confirmed',
            $this->isolatedDb()->table('mentoring_bookings')->where('id', $fixture['stayingBookingId'])->value('status')
        );

        // The leaving learner's parent request is reconciled back to open.
        $this->assertSame(
            'open',
            $this->isolatedDb()
                ->table('peer_learning_requests')
                ->where('id', $fixture['leavingRequestId'])
                ->value('status')
        );
    }

    /**
     * Deterministic order B: the acceptance acquires the mentor post lock first
     * while the post is still full, returns the capacity conflict, and the
     * cancellation then succeeds leaving the seat free.
     */
    public function test_acceptance_first_returns_capacity_conflict_then_cancellation_frees_the_seat(): void
    {
        $fixture = $this->capacityRaceFixture();

        $prefix = 'order_accept_first';
        $outcome = $this->cancelThenAccept(
            $fixture,
            $prefix,
            cancelFirst: false
        );

        $this->assertWorkerHasNoTransportError($outcome['cancel']);
        $this->assertWorkerHasNoTransportError($outcome['accept']);

        // Acceptance lost: it must be the capacity conflict, not another error.
        $this->assertSame(409, $outcome['accept']['status'], json_encode($outcome['accept']));
        $this->assertSame('mentor_post_full', $outcome['accept']['body']['code'] ?? null);

        // The cancellation still succeeds afterwards.
        $this->assertSame(200, $outcome['cancel']['status'], json_encode($outcome['cancel']));

        // Only the cancelled seat was released; nothing re-took it.
        $this->assertSame(1, $this->occupiedCount($fixture['postId']));

        $this->assertSame(
            'cancelled',
            $this->isolatedDb()->table('mentoring_bookings')->where('id', $fixture['leavingBookingId'])->value('status')
        );
        $this->assertSame(
            'cancelled',
            $this->isolatedDb()->table('peer_learning_matches')->where('id', $fixture['leavingMatchId'])->value('status')
        );

        // The rejected acceptance leaves the waiting match untouched.
        $this->assertSame(
            'pending',
            $this->isolatedDb()->table('peer_learning_matches')->where('id', $fixture['waitingMatchId'])->value('status')
        );

        // The untouched participant keeps their confirmed seat.
        $this->assertSame(
            'confirmed',
            $this->isolatedDb()->table('mentoring_bookings')->where('id', $fixture['stayingBookingId'])->value('status')
        );
        $this->assertSame(
            'accepted',
            $this->isolatedDb()->table('peer_learning_matches')->where('id', $fixture['stayingMatchId'])->value('status')
        );
    }

    /**
     * Builds a capacity-2 post that is full, plus one pending rival request.
     *
     * @return array<string, int>
     */
    private function capacityRaceFixture(): array
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');
        $mentorId = $this->isolatedUser([
            'name' => 'Ordered Race Mentor',
            'email' => 'ordered_race_mentor_'.bin2hex(random_bytes(4)).'@example.test',
        ]);
        $profileId = $this->isolatedMentorProfile($mentorId);
        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Ordered race post',
            'max_participants' => 2,
        ]);
        $this->isolatedAvailability(
            $profileId,
            $postId,
            $this->isolatedDate(10),
            $this->isolatedDate(20),
            '10:00:00',
            '12:00:00'
        );

        $service = app(MentoringBookingService::class);

        $leavingLearnerId = $this->isolatedUser([
            'name' => 'Ordered Race Leaving',
            'email' => 'ordered_race_leaving_'.bin2hex(random_bytes(4)).'@example.test',
        ]);
        $stayingLearnerId = $this->isolatedUser([
            'name' => 'Ordered Race Staying',
            'email' => 'ordered_race_staying_'.bin2hex(random_bytes(4)).'@example.test',
        ]);

        $leavingRequestId = $this->isolatedLearningRequest($leavingLearnerId, $offeringId, [
            'title' => 'Ordered race leaving request',
            'status' => 'matched',
        ]);
        $leavingMatchId = $this->isolatedMatch($leavingRequestId, $profileId, $postId, 'accepted');
        $stayingMatchId = $this->acceptedMatch($stayingLearnerId, $profileId, $postId, $offeringId);

        $service->proposeSession($mentorId, $postId, [
            'match_ids' => [$leavingMatchId, $stayingMatchId],
            'scheduled_at' => $this->isolatedDate(10).'T10:00:00+06:30',
            'duration_minutes' => 60,
            'mode' => 'online',
        ]);

        $leavingBookingId = (int) $this->isolatedDb()
            ->table('mentoring_bookings')
            ->where('peer_learning_match_id', $leavingMatchId)
            ->value('id');
        $stayingBookingId = (int) $this->isolatedDb()
            ->table('mentoring_bookings')
            ->where('peer_learning_match_id', $stayingMatchId)
            ->value('id');

        $service->confirmBooking($leavingLearnerId, $leavingBookingId);
        $service->confirmBooking($stayingLearnerId, $stayingBookingId);

        $waitingLearnerId = $this->isolatedUser([
            'name' => 'Ordered Race Waiting',
            'email' => 'ordered_race_waiting_'.bin2hex(random_bytes(4)).'@example.test',
        ]);
        $waitingRequestId = $this->isolatedLearningRequest($waitingLearnerId, $offeringId, [
            'title' => 'Ordered race waiting request',
            'status' => 'open',
        ]);
        $waitingMatchId = $this->isolatedMatch($waitingRequestId, $profileId, $postId, 'pending');

        $this->assertSame(2, $this->occupiedCount($postId));

        return [
            'mentorId' => $mentorId,
            'postId' => $postId,
            'leavingLearnerId' => $leavingLearnerId,
            'leavingBookingId' => $leavingBookingId,
            'leavingMatchId' => $leavingMatchId,
            'leavingRequestId' => $leavingRequestId,
            'stayingBookingId' => $stayingBookingId,
            'stayingMatchId' => $stayingMatchId,
            'waitingMatchId' => $waitingMatchId,
        ];
    }

    /**
     * Runs the two actions in a fixed order.
     *
     * When $cancelFirst is true the cancellation is driven to completion before
     * the acceptance worker starts; otherwise the acceptance is driven to
     * completion first. Both still run through real worker processes so the
     * production HTTP stack and its transactions are exercised.
     *
     * @param  array<string, int>  $fixture
     * @return array{cancel: array<string, mixed>, accept: array<string, mixed>}
     */
    private function cancelThenAccept(array $fixture, string $prefix, bool $cancelFirst): array
    {
        $cancel = fn (): array => $this->runOrderedWorker(
            $prefix.'_cancel',
            '/api/v1/peer-learning/bookings/'.$fixture['leavingBookingId'].'/cancel',
            $fixture['leavingLearnerId']
        );

        $accept = fn (): array => $this->runOrderedWorker(
            $prefix.'_accept',
            '/api/v1/peer-learning/matches/'.$fixture['waitingMatchId'].'/accept',
            $fixture['mentorId']
        );

        if ($cancelFirst) {
            return ['cancel' => $cancel(), 'accept' => $accept()];
        }

        return ['accept' => $accept(), 'cancel' => $cancel()];
    }

    /**
     * Runs one worker and waits for it to finish. The barrier is created up front
     * so the worker proceeds immediately; ordering comes from the caller waiting
     * for each worker before starting the next.
     *
     * @return array<string, mixed>
     */
    private function runOrderedWorker(string $prefix, string $path, int $actorUserId): array
    {
        $barrier = $this->isolatedWorkDir.'/'.$prefix.'_barrier';
        $started = $this->isolatedWorkDir.'/'.$prefix.'_started';

        touch($barrier);

        $worker = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $started,
            'path' => $path,
            'method' => 'POST',
            'body' => [],
            'token' => $this->isolatedToken($actorUserId),
        ]);

        $this->waitForFile($started);

        return $this->waitForWorker($worker);
    }

    private function occupiedCount(int $postId): int
    {
        return (int) $this->isolatedDb()
            ->table('peer_learning_matches as matches')
            ->join(
                'peer_learning_requests as requests',
                'requests.id',
                '=',
                'matches.peer_learning_request_id'
            )
            ->where('matches.mentor_post_id', $postId)
            ->whereIn('matches.status', ['accepted', 'completed'])
            ->distinct()
            ->count('requests.learner_id');
    }

    private function acceptedMatch(int $learnerId, int $profileId, int $postId, int $offeringId): int
    {
        $requestId = $this->isolatedLearningRequest($learnerId, $offeringId, [
            'title' => 'Cancellation concurrency request',
            'status' => 'matched',
        ]);

        return $this->isolatedMatch($requestId, $profileId, $postId, 'accepted');
    }
}
