<?php

namespace Tests\Feature\PeerLearning;

use App\Models\MentoringBooking;
use App\Services\PeerLearning\MentoringBookingService;
use Tests\Support\InteractsWithIsolatedMySql;
use Tests\TestCase;

/**
 * Booking-side concurrency. The workers share one disposable MySQL schema and
 * a test-only gate immediately before the booking insert, so both transactions
 * can pass their conflict checks before either row is written.
 */
class MentoringBookingConcurrencyTest extends TestCase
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

    public function test_concurrent_proposals_for_the_same_match_create_one_active_booking(): void
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');
        $mentorId = $this->isolatedUser([
            'name' => 'Duplicate Booking Mentor',
            'email' => 'duplicate_booking_mentor@example.test',
        ]);
        $profileId = $this->isolatedMentorProfile($mentorId);
        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Duplicate booking post',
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
            'name' => 'Duplicate Booking Learner',
            'email' => 'duplicate_booking_learner@example.test',
        ]);
        $matchId = $this->acceptedMatch($learnerId, $profileId, $postId, $offeringId);

        $barrier = $this->isolatedWorkDir.'/duplicate_booking_barrier';
        $beforeOne = $this->isolatedWorkDir.'/duplicate_booking_before_one';
        $beforeTwo = $this->isolatedWorkDir.'/duplicate_booking_before_two';
        $release = $this->isolatedWorkDir.'/duplicate_booking_release';

        $workerOne = $this->proposalWorker(
            $mentorId,
            $matchId,
            $this->isolatedDate(10).'T10:00:00+06:30',
            $barrier,
            $this->isolatedWorkDir.'/duplicate_booking_started_one',
            [
                'before_signal' => $beforeOne,
                'release' => $release,
            ]
        );
        $workerTwo = $this->proposalWorker(
            $mentorId,
            $matchId,
            $this->isolatedDate(10).'T10:00:00+06:30',
            $barrier,
            $this->isolatedWorkDir.'/duplicate_booking_started_two',
            [
                'before_signal' => $beforeTwo,
                'release' => $release,
            ]
        );

        $this->waitForFile($this->isolatedWorkDir.'/duplicate_booking_started_one');
        $this->waitForFile($this->isolatedWorkDir.'/duplicate_booking_started_two');
        touch($barrier);
        $this->waitForAnyFile([$beforeOne, $beforeTwo]);
        touch($release);

        $resultOne = $this->waitForWorker($workerOne);
        $resultTwo = $this->waitForWorker($workerTwo);

        $this->assertWorkerHasNoTransportError($resultOne);
        $this->assertWorkerHasNoTransportError($resultTwo);

        $this->assertProposalOutcome(
            [$resultOne, $resultTwo],
            'duplicate_booking'
        );

        $this->assertSame(
            1,
            MentoringBooking::query()
                ->where('peer_learning_match_id', $matchId)
                ->whereIn('status', ['pending', 'confirmed'])
                ->count()
        );
    }

    public function test_overlapping_sessions_on_different_posts_of_the_same_mentor_cannot_both_succeed(): void
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');
        $mentorId = $this->isolatedUser([
            'name' => 'Cross Post Mentor',
            'email' => 'cross_post_mentor@example.test',
        ]);
        $profileId = $this->isolatedMentorProfile($mentorId);

        $postOneId = $this->postWithSlot($profileId, $offeringId, 'Cross post one');
        $postTwoId = $this->postWithSlot($profileId, $offeringId, 'Cross post two');

        $learnerOneId = $this->isolatedUser([
            'name' => 'Cross Post Learner One',
            'email' => 'cross_post_learner_one@example.test',
        ]);
        $learnerTwoId = $this->isolatedUser([
            'name' => 'Cross Post Learner Two',
            'email' => 'cross_post_learner_two@example.test',
        ]);

        $matchOneId = $this->acceptedMatch($learnerOneId, $profileId, $postOneId, $offeringId);
        $matchTwoId = $this->acceptedMatch($learnerTwoId, $profileId, $postTwoId, $offeringId);

        [$resultOne, $resultTwo] = $this->raceProposals(
            $mentorId,
            $matchOneId,
            $mentorId,
            $matchTwoId,
            $this->isolatedDate(10).'T10:00:00+06:30',
            'cross_post'
        );

        $this->assertProposalOutcome(
            [$resultOne, $resultTwo],
            'mentor_booking_conflict'
        );

        $this->assertSame(1, MentoringBooking::query()->count());
    }

    public function test_overlapping_bookings_for_the_same_learner_cannot_both_succeed(): void
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');

        $mentorOneId = $this->isolatedUser([
            'name' => 'Cross Learner Mentor One',
            'email' => 'cross_learner_mentor_one@example.test',
        ]);
        $mentorTwoId = $this->isolatedUser([
            'name' => 'Cross Learner Mentor Two',
            'email' => 'cross_learner_mentor_two@example.test',
        ]);
        $profileOneId = $this->isolatedMentorProfile($mentorOneId);
        $profileTwoId = $this->isolatedMentorProfile($mentorTwoId);

        $postOneId = $this->postWithSlot($profileOneId, $offeringId, 'Cross learner post one');
        $postTwoId = $this->postWithSlot($profileTwoId, $offeringId, 'Cross learner post two');

        $learnerId = $this->isolatedUser([
            'name' => 'Double Booked Learner',
            'email' => 'double_booked_learner@example.test',
        ]);

        $matchOneId = $this->acceptedMatch($learnerId, $profileOneId, $postOneId, $offeringId);
        $matchTwoId = $this->acceptedMatch($learnerId, $profileTwoId, $postTwoId, $offeringId);

        [$resultOne, $resultTwo] = $this->raceProposals(
            $mentorOneId,
            $matchOneId,
            $mentorTwoId,
            $matchTwoId,
            $this->isolatedDate(10).'T10:00:00+06:30',
            'cross_learner'
        );

        $this->assertProposalOutcome(
            [$resultOne, $resultTwo],
            'learner_booking_conflict'
        );

        $this->assertSame(1, MentoringBooking::query()->count());
    }

    public function test_cross_role_mentor_and_learner_overlap_is_rejected(): void
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');

        // The same user teaches one post and learns on another.
        $dualRoleUserId = $this->isolatedUser([
            'name' => 'Dual Role User',
            'email' => 'dual_role_user@example.test',
        ]);
        $dualProfileId = $this->isolatedMentorProfile($dualRoleUserId);

        $otherMentorId = $this->isolatedUser([
            'name' => 'Other Mentor',
            'email' => 'other_mentor@example.test',
        ]);
        $otherProfileId = $this->isolatedMentorProfile($otherMentorId);

        $teachingPostId = $this->postWithSlot($dualProfileId, $offeringId, 'Dual role teaching post');
        $learningPostId = $this->postWithSlot($otherProfileId, $offeringId, 'Dual role learning post');

        $teachingLearnerId = $this->isolatedUser([
            'name' => 'Dual Role Teaching Learner',
            'email' => 'dual_role_teaching_learner@example.test',
        ]);

        $teachingMatchId = $this->acceptedMatch(
            $teachingLearnerId,
            $dualProfileId,
            $teachingPostId,
            $offeringId
        );
        $learningMatchId = $this->acceptedMatch(
            $dualRoleUserId,
            $otherProfileId,
            $learningPostId,
            $offeringId
        );

        [$teachingResult, $learningResult] = $this->raceProposals(
            $dualRoleUserId,
            $teachingMatchId,
            $otherMentorId,
            $learningMatchId,
            $this->isolatedDate(10).'T10:00:00+06:30',
            'cross_role'
        );

        $this->assertWorkerHasNoTransportError($teachingResult);
        $this->assertWorkerHasNoTransportError($learningResult);

        $results = [$teachingResult, $learningResult];
        $successes = array_values(array_filter(
            $results,
            fn (array $result): bool => $result['ok'] === true
        ));
        $conflicts = array_values(array_filter(
            $results,
            fn (array $result): bool => $result['status'] === 409
        ));

        $this->assertCount(
            1,
            $successes,
            'Only one side of the cross-role overlap may succeed. '.json_encode($results)
        );
        $this->assertCount(
            1,
            $conflicts,
            'The other side must be rejected. '.json_encode($results)
        );
        $this->assertContains(
            $conflicts[0]['body']['code'] ?? null,
            ['mentor_booking_conflict', 'learner_booking_conflict']
        );

        $this->assertSame(1, MentoringBooking::query()->count());
    }

    public function test_distinct_learners_can_join_the_same_genuine_group_session(): void
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');
        $mentorId = $this->isolatedUser([
            'name' => 'Group Session Mentor',
            'email' => 'group_session_mentor@example.test',
        ]);
        $profileId = $this->isolatedMentorProfile($mentorId);
        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Genuine group session post',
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

        $learnerOneId = $this->isolatedUser([
            'name' => 'Group Learner One',
            'email' => 'group_learner_one@example.test',
        ]);
        $learnerTwoId = $this->isolatedUser([
            'name' => 'Group Learner Two',
            'email' => 'group_learner_two@example.test',
        ]);

        $matchOneId = $this->acceptedMatch($learnerOneId, $profileId, $postId, $offeringId);
        $matchTwoId = $this->acceptedMatch($learnerTwoId, $profileId, $postId, $offeringId);

        [$resultOne, $resultTwo] = $this->raceProposals(
            $mentorId,
            $matchOneId,
            $mentorId,
            $matchTwoId,
            $this->isolatedDate(10).'T10:00:00+06:30',
            'group_session'
        );

        $this->assertWorkerHasNoTransportError($resultOne);
        $this->assertWorkerHasNoTransportError($resultTwo);

        $this->assertSame(201, $resultOne['status']);
        $this->assertSame(201, $resultTwo['status']);
        $this->assertSame(2, MentoringBooking::query()->count());

        $bookingOneId = (int) MentoringBooking::query()
            ->where('peer_learning_match_id', $matchOneId)
            ->value('id');
        $bookingTwoId = (int) MentoringBooking::query()
            ->where('peer_learning_match_id', $matchTwoId)
            ->value('id');

        $service = app(MentoringBookingService::class);
        $service->confirmBooking($learnerOneId, $bookingOneId);
        $service->confirmBooking($learnerTwoId, $bookingTwoId);

        $this->assertSame(2, MentoringBooking::query()->where('status', 'confirmed')->count());

        // Confirmation changes only booking state. It must not consume another
        // mentor-post seat or alter the accepted matches.
        $this->assertSame(
            2,
            (int) $this->isolatedDb()
                ->table('mentor_posts')
                ->where('id', $postId)
                ->value('max_participants')
        );
        $this->assertSame(
            2,
            $this->isolatedDb()
                ->table('peer_learning_matches')
                ->where('mentor_post_id', $postId)
                ->whereIn('status', ['accepted', 'completed'])
                ->count()
        );
        $this->assertSame(
            2,
            $this->isolatedDb()
                ->table('peer_learning_matches')
                ->where('mentor_post_id', $postId)
                ->where('status', 'accepted')
                ->count()
        );
    }

    /**
     * Start two proposal workers at the same barrier and release them together.
     * The booking gate holds both workers just before their insert.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function raceProposals(
        int $mentorOneId,
        int $matchOneId,
        int $mentorTwoId,
        int $matchTwoId,
        string $scheduledAt,
        string $prefix
    ): array {
        $barrier = $this->isolatedWorkDir.'/'.$prefix.'_barrier';
        $startedOne = $this->isolatedWorkDir.'/'.$prefix.'_started_one';
        $startedTwo = $this->isolatedWorkDir.'/'.$prefix.'_started_two';
        $beforeOne = $this->isolatedWorkDir.'/'.$prefix.'_before_one';
        $beforeTwo = $this->isolatedWorkDir.'/'.$prefix.'_before_two';
        $release = $this->isolatedWorkDir.'/'.$prefix.'_release';

        $workerOne = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $startedOne,
            'path' => '/api/v1/peer-learning/matches/'.$matchOneId.'/bookings/propose',
            'method' => 'POST',
            'body' => $this->proposalBody($matchOneId, $scheduledAt),
            'token' => $this->isolatedToken($mentorOneId),
            'gate' => [
                'repository' => 'booking',
                'before_signal' => $beforeOne,
                'release' => $release,
            ],
        ]);
        $workerTwo = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $startedTwo,
            'path' => '/api/v1/peer-learning/matches/'.$matchTwoId.'/bookings/propose',
            'method' => 'POST',
            'body' => $this->proposalBody($matchTwoId, $scheduledAt),
            'token' => $this->isolatedToken($mentorTwoId),
            'gate' => [
                'repository' => 'booking',
                'before_signal' => $beforeTwo,
                'release' => $release,
            ],
        ]);

        $this->waitForFile($startedOne);
        $this->waitForFile($startedTwo);
        touch($barrier);

        // A correct implementation may serialize one worker before the gate.
        // Wait briefly for both, then release whichever reached it.
        $this->waitForAnyFile([$beforeOne, $beforeTwo]);
        touch($release);

        return [
            $this->waitForWorker($workerOne),
            $this->waitForWorker($workerTwo),
        ];
    }

    private function proposalWorker(
        int $mentorId,
        int $matchId,
        string $scheduledAt,
        string $barrier,
        string $started,
        array $gate
    ): array {
        return $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $started,
            'path' => '/api/v1/peer-learning/matches/'.$matchId.'/bookings/propose',
            'method' => 'POST',
            'body' => $this->proposalBody($matchId, $scheduledAt),
            'token' => $this->isolatedToken($mentorId),
            'gate' => ['repository' => 'booking'] + $gate,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function proposalBody(int $matchId, string $scheduledAt): array
    {
        return [
            'match_ids' => [$matchId],
            'scheduled_at' => $scheduledAt,
            'duration_minutes' => 60,
            'mode' => 'online',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $results
     */
    private function assertProposalOutcome(array $results, string $conflictCode): void
    {
        $successes = array_values(array_filter(
            $results,
            fn (array $result): bool => $result['ok'] === true
        ));
        $conflicts = array_values(array_filter(
            $results,
            fn (array $result): bool => $result['status'] === 409
        ));

        $this->assertCount(1, $successes, 'Exactly one proposal may succeed.');
        $this->assertCount(1, $conflicts, 'Exactly one proposal must be rejected.');
        $this->assertSame($conflictCode, $conflicts[0]['body']['code'] ?? null);
    }

    private function postWithSlot(int $profileId, int $offeringId, string $title): int
    {
        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => $title,
        ]);
        $this->isolatedAvailability(
            $profileId,
            $postId,
            $this->isolatedDate(10),
            $this->isolatedDate(20),
            '10:00:00',
            '12:00:00'
        );

        return $postId;
    }

    private function acceptedMatch(
        int $learnerId,
        int $profileId,
        int $postId,
        int $offeringId
    ): int {
        $requestId = $this->isolatedLearningRequest($learnerId, $offeringId, [
            'title' => 'Booking concurrency request',
            'status' => 'matched',
        ]);

        return $this->isolatedMatch($requestId, $profileId, $postId, 'accepted');
    }
}
