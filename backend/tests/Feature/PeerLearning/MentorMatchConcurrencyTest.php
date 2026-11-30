<?php

namespace Tests\Feature\PeerLearning;

use Tests\Support\InteractsWithIsolatedMySql;
use Tests\TestCase;

/**
 * Matching-side concurrency. Each scenario drives two independent HTTP workers
 * against the same disposable MySQL schema so the database, not the test
 * process, decides the winner.
 */
class MentorMatchConcurrencyTest extends TestCase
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

    public function test_two_mentors_cannot_both_accept_matches_for_the_same_request(): void
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');

        $mentorOneId = $this->isolatedUser([
            'name' => 'Same Request Mentor One',
            'email' => 'same_request_mentor_one@example.test',
        ]);
        $mentorTwoId = $this->isolatedUser([
            'name' => 'Same Request Mentor Two',
            'email' => 'same_request_mentor_two@example.test',
        ]);
        $learnerId = $this->isolatedUser([
            'name' => 'Same Request Learner',
            'email' => 'same_request_learner@example.test',
        ]);

        $profileOneId = $this->isolatedMentorProfile($mentorOneId);
        $profileTwoId = $this->isolatedMentorProfile($mentorTwoId);

        $postOneId = $this->isolatedMentorPost($profileOneId, $offeringId, [
            'title' => 'Same request post one',
        ]);
        $postTwoId = $this->isolatedMentorPost($profileTwoId, $offeringId, [
            'title' => 'Same request post two',
        ]);

        $requestId = $this->isolatedLearningRequest($learnerId, $offeringId, [
            'title' => 'One request, two mentors',
        ]);

        $matchOneId = $this->isolatedMatch($requestId, $profileOneId, $postOneId);
        $matchTwoId = $this->isolatedMatch($requestId, $profileTwoId, $postTwoId);

        $barrier = $this->isolatedWorkDir.'/same_request_barrier';
        $startedOne = $this->isolatedWorkDir.'/same_request_started_one';
        $startedTwo = $this->isolatedWorkDir.'/same_request_started_two';

        $workerOne = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $startedOne,
            'path' => '/api/v1/peer-learning/matches/'.$matchOneId.'/accept',
            'method' => 'POST',
            'body' => [],
            'token' => $this->isolatedToken($mentorOneId),
        ]);
        $workerTwo = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $startedTwo,
            'path' => '/api/v1/peer-learning/matches/'.$matchTwoId.'/accept',
            'method' => 'POST',
            'body' => [],
            'token' => $this->isolatedToken($mentorTwoId),
        ]);

        $this->waitForFile($startedOne);
        $this->waitForFile($startedTwo);
        touch($barrier);

        $resultOne = $this->waitForWorker($workerOne);
        $resultTwo = $this->waitForWorker($workerTwo);

        $this->assertWorkerHasNoTransportError($resultOne);
        $this->assertWorkerHasNoTransportError($resultTwo);

        $results = [$resultOne, $resultTwo];
        $successes = array_values(array_filter(
            $results,
            fn (array $result): bool => $result['ok'] === true
        ));
        $notPending = array_values(array_filter(
            $results,
            fn (array $result): bool => ($result['body']['code'] ?? null) === 'match_not_pending'
        ));

        $this->assertCount(1, $successes, 'Only one match may be accepted.');
        $this->assertCount(1, $notPending, 'The losing acceptance must see a non-pending match.');
        $this->assertSame(409, $notPending[0]['status']);

        $matches = $this->isolatedDb()
            ->table('peer_learning_matches')
            ->where('peer_learning_request_id', $requestId)
            ->orderBy('id')
            ->get();

        $this->assertSame(1, $matches->where('status', 'accepted')->count());
        $this->assertSame(1, $matches->where('status', 'cancelled')->count());
        $this->assertSame(
            'matched',
            $this->isolatedDb()
                ->table('peer_learning_requests')
                ->where('id', $requestId)
                ->value('status')
        );
    }

    public function test_concurrent_duplicate_direct_requests_create_only_one_match(): void
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');
        $mentorId = $this->isolatedUser([
            'name' => 'Direct Duplicate Mentor',
            'email' => 'direct_duplicate_mentor@example.test',
        ]);
        $learnerId = $this->isolatedUser([
            'name' => 'Direct Duplicate Learner',
            'email' => 'direct_duplicate_learner@example.test',
        ]);

        $profileId = $this->isolatedMentorProfile($mentorId);
        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Direct duplicate post',
        ]);
        $this->isolatedAvailability(
            $profileId,
            $postId,
            $this->isolatedDate(10),
            $this->isolatedDate(20),
            '10:00:00',
            '12:00:00'
        );

        $token = $this->isolatedToken($learnerId);
        $barrier = $this->isolatedWorkDir.'/direct_duplicate_barrier';
        $startedOne = $this->isolatedWorkDir.'/direct_duplicate_started_one';
        $startedTwo = $this->isolatedWorkDir.'/direct_duplicate_started_two';

        $config = [
            'barrier' => $barrier,
            'path' => '/api/v1/mentors/posts/'.$postId.'/requests',
            'method' => 'POST',
            'body' => ['message' => 'Please mentor me.'],
            'token' => $token,
        ];

        $workerOne = $this->startHttpWorker($config + ['started' => $startedOne]);
        $workerTwo = $this->startHttpWorker($config + ['started' => $startedTwo]);

        $this->waitForFile($startedOne);
        $this->waitForFile($startedTwo);
        touch($barrier);

        $resultOne = $this->waitForWorker($workerOne);
        $resultTwo = $this->waitForWorker($workerTwo);

        $this->assertWorkerHasNoTransportError($resultOne);
        $this->assertWorkerHasNoTransportError($resultTwo);

        $results = [$resultOne, $resultTwo];
        $successes = array_values(array_filter(
            $results,
            fn (array $result): bool => $result['ok'] === true
        ));
        $duplicates = array_values(array_filter(
            $results,
            fn (array $result): bool => ($result['body']['code'] ?? null) === 'duplicate_request'
        ));

        $this->assertCount(1, $successes, 'Only one direct request may succeed.');
        $this->assertCount(1, $duplicates, 'The other direct request must be a duplicate.');
        $this->assertSame(409, $duplicates[0]['status']);

        $this->assertSame(
            1,
            $this->isolatedDb()->table('peer_learning_requests')->count()
        );
        $this->assertSame(
            1,
            $this->isolatedDb()->table('peer_learning_matches')->count()
        );
    }

    public function test_concurrent_direct_and_feed_requests_create_only_one_match(): void
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');
        $mentorId = $this->isolatedUser([
            'name' => 'Direct Feed Mentor',
            'email' => 'direct_feed_mentor@example.test',
        ]);
        $learnerId = $this->isolatedUser([
            'name' => 'Direct Feed Learner',
            'email' => 'direct_feed_learner@example.test',
        ]);

        $profileId = $this->isolatedMentorProfile($mentorId);
        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Direct feed post',
        ]);
        $this->isolatedAvailability(
            $profileId,
            $postId,
            $this->isolatedDate(10),
            $this->isolatedDate(20),
            '10:00:00',
            '12:00:00'
        );

        $requestId = $this->isolatedLearningRequest($learnerId, $offeringId, [
            'title' => 'Feed request competing with direct',
        ]);

        $learnerToken = $this->isolatedToken($learnerId);
        $barrier = $this->isolatedWorkDir.'/direct_feed_barrier';
        $startedDirect = $this->isolatedWorkDir.'/direct_feed_started_direct';
        $startedFeed = $this->isolatedWorkDir.'/direct_feed_started_feed';

        $directWorker = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $startedDirect,
            'path' => '/api/v1/mentors/posts/'.$postId.'/requests',
            'method' => 'POST',
            'body' => ['message' => 'Direct request.'],
            'token' => $learnerToken,
        ]);
        $feedWorker = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $startedFeed,
            'path' => '/api/v1/peer-learning/requests/'.$requestId.'/matches',
            'method' => 'POST',
            'body' => ['mentor_post_id' => $postId],
            'token' => $learnerToken,
        ]);

        $this->waitForFile($startedDirect);
        $this->waitForFile($startedFeed);
        touch($barrier);

        $directResult = $this->waitForWorker($directWorker);
        $feedResult = $this->waitForWorker($feedWorker);

        $this->assertWorkerHasNoTransportError($directResult);
        $this->assertWorkerHasNoTransportError($feedResult);

        $results = [$directResult, $feedResult];
        $successes = array_values(array_filter(
            $results,
            fn (array $result): bool => $result['ok'] === true
        ));
        $duplicates = array_values(array_filter(
            $results,
            fn (array $result): bool => ($result['body']['code'] ?? null) === 'duplicate_request'
        ));

        $this->assertCount(1, $successes, 'Only one path may create a match.');
        $this->assertCount(1, $duplicates, 'The other path must be rejected as a duplicate.');
        $this->assertSame(409, $duplicates[0]['status']);

        $this->assertSame(
            1,
            $this->isolatedDb()
                ->table('peer_learning_matches')
                ->where('mentor_post_id', $postId)
                ->count()
        );
    }

    public function test_acceptance_committing_first_blocks_capacity_reduction(): void
    {
        $scenario = $this->capacityReductionScenario();

        $acceptanceLocked = $this->isolatedWorkDir.'/capacity_acceptance_locked';
        $acceptanceRelease = $this->isolatedWorkDir.'/capacity_acceptance_release';
        $reductionStarted = $this->isolatedWorkDir.'/capacity_reduction_started';

        $acceptanceWorker = $this->startHttpWorker([
            'barrier' => $this->isolatedWorkDir.'/capacity_acceptance_barrier',
            'started' => $this->isolatedWorkDir.'/capacity_acceptance_started',
            'path' => '/api/v1/peer-learning/matches/'.$scenario['pending_match_id'].'/accept',
            'method' => 'POST',
            'body' => [],
            'token' => $scenario['mentor_token'],
            'gate' => [
                'repository' => 'match',
                'after_signal' => $acceptanceLocked,
                'release' => $acceptanceRelease,
            ],
        ]);

        $this->waitForFile($this->isolatedWorkDir.'/capacity_acceptance_started');
        touch($this->isolatedWorkDir.'/capacity_acceptance_barrier');
        $this->waitForFile($acceptanceLocked);

        $reductionWorker = $this->startHttpWorker([
            'barrier' => $this->isolatedWorkDir.'/capacity_acceptance_barrier',
            'started' => $reductionStarted,
            'path' => '/api/v1/mentor/posts/'.$scenario['post_id'],
            'method' => 'PATCH',
            'body' => ['max_participants' => 1],
            'token' => $scenario['mentor_token'],
        ]);

        $this->waitForFile($reductionStarted);
        usleep(300000);

        touch($acceptanceRelease);

        $acceptanceResult = $this->waitForWorker($acceptanceWorker);
        $reductionResult = $this->waitForWorker($reductionWorker);

        $this->assertWorkerHasNoTransportError($acceptanceResult);
        $this->assertWorkerHasNoTransportError($reductionResult);

        $this->assertSame(200, $acceptanceResult['status']);
        $this->assertSame(422, $reductionResult['status']);
        $this->assertArrayHasKey('max_participants', $reductionResult['body']['errors'] ?? []);

        $this->assertCapacityInvariant($scenario['post_id']);
        $this->assertSame(2, $this->acceptedCount($scenario['post_id']));
        $this->assertSame(2, $this->postCapacity($scenario['post_id']));
    }

    public function test_capacity_reduction_committing_first_blocks_acceptance(): void
    {
        $scenario = $this->capacityReductionScenario();

        $reductionLocked = $this->isolatedWorkDir.'/capacity_reduction_locked';
        $reductionRelease = $this->isolatedWorkDir.'/capacity_reduction_release';
        $acceptanceStarted = $this->isolatedWorkDir.'/capacity_acceptance_started';

        $reductionWorker = $this->startHttpWorker([
            'barrier' => $this->isolatedWorkDir.'/capacity_reduction_barrier',
            'started' => $this->isolatedWorkDir.'/capacity_reduction_started',
            'path' => '/api/v1/mentor/posts/'.$scenario['post_id'],
            'method' => 'PATCH',
            'body' => ['max_participants' => 1],
            'token' => $scenario['mentor_token'],
            'gate' => [
                'repository' => 'mentor_post',
                'after_signal' => $reductionLocked,
                'release' => $reductionRelease,
            ],
        ]);

        $this->waitForFile($this->isolatedWorkDir.'/capacity_reduction_started');
        touch($this->isolatedWorkDir.'/capacity_reduction_barrier');
        $this->waitForFile($reductionLocked);

        $acceptanceWorker = $this->startHttpWorker([
            'barrier' => $this->isolatedWorkDir.'/capacity_reduction_barrier',
            'started' => $acceptanceStarted,
            'path' => '/api/v1/peer-learning/matches/'.$scenario['pending_match_id'].'/accept',
            'method' => 'POST',
            'body' => [],
            'token' => $scenario['mentor_token'],
        ]);

        $this->waitForFile($acceptanceStarted);
        usleep(300000);

        touch($reductionRelease);

        $reductionResult = $this->waitForWorker($reductionWorker);
        $acceptanceResult = $this->waitForWorker($acceptanceWorker);

        $this->assertWorkerHasNoTransportError($reductionResult);
        $this->assertWorkerHasNoTransportError($acceptanceResult);

        $this->assertSame(200, $reductionResult['status']);
        $this->assertSame(409, $acceptanceResult['status']);
        $this->assertSame('mentor_post_full', $acceptanceResult['body']['code'] ?? null);

        $this->assertCapacityInvariant($scenario['post_id']);
        $this->assertSame(1, $this->acceptedCount($scenario['post_id']));
        $this->assertSame(1, $this->postCapacity($scenario['post_id']));
    }

    /**
     * @return array<string, mixed>
     */
    private function capacityReductionScenario(): array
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

        $acceptedLearnerId = $this->isolatedUser([
            'name' => 'Already Accepted Learner',
            'email' => 'already_accepted_learner@example.test',
        ]);
        $pendingLearnerId = $this->isolatedUser([
            'name' => 'Pending Learner',
            'email' => 'pending_learner@example.test',
        ]);

        $acceptedRequestId = $this->isolatedLearningRequest($acceptedLearnerId, $offeringId, [
            'title' => 'Already accepted request',
            'status' => 'matched',
        ]);
        $this->isolatedMatch($acceptedRequestId, $profileId, $postId, 'accepted');

        $pendingRequestId = $this->isolatedLearningRequest($pendingLearnerId, $offeringId, [
            'title' => 'Pending request',
        ]);
        $pendingMatchId = $this->isolatedMatch($pendingRequestId, $profileId, $postId);

        return [
            'post_id' => $postId,
            'pending_match_id' => $pendingMatchId,
            'mentor_token' => $this->isolatedToken($mentorId),
        ];
    }

    private function acceptedCount(int $postId): int
    {
        return $this->isolatedDb()
            ->table('peer_learning_matches')
            ->where('mentor_post_id', $postId)
            ->whereIn('status', ['accepted', 'completed'])
            ->count();
    }

    private function postCapacity(int $postId): int
    {
        return (int) $this->isolatedDb()
            ->table('mentor_posts')
            ->where('id', $postId)
            ->value('max_participants');
    }

    private function assertCapacityInvariant(int $postId): void
    {
        $this->assertLessThanOrEqual(
            $this->postCapacity($postId),
            $this->acceptedCount($postId),
            'Accepted participants must never exceed the post capacity.'
        );
    }
}
