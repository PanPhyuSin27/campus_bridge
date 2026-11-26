<?php

namespace Tests\Feature\PeerLearning;

use Tests\Support\InteractsWithIsolatedMySql;
use Tests\TestCase;

class RequestMentorConcurrencyTest extends TestCase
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

    public function test_only_one_of_two_concurrent_overlapping_requests_succeeds(): void
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');

        $learnerId = $this->isolatedUser([
            'name' => 'Concurrent Learner',
            'email' => 'concurrent_learner@example.test',
        ]);
        $mentorOneId = $this->isolatedUser([
            'name' => 'Concurrent Mentor One',
            'email' => 'concurrent_mentor_one@example.test',
        ]);
        $mentorTwoId = $this->isolatedUser([
            'name' => 'Concurrent Mentor Two',
            'email' => 'concurrent_mentor_two@example.test',
        ]);

        $profileOneId = $this->isolatedMentorProfile($mentorOneId);
        $profileTwoId = $this->isolatedMentorProfile($mentorTwoId);

        $postOneId = $this->isolatedMentorPost($profileOneId, $offeringId, [
            'title' => 'Concurrent post one',
        ]);
        $postTwoId = $this->isolatedMentorPost($profileTwoId, $offeringId, [
            'title' => 'Concurrent post two',
        ]);

        $startDate = $this->isolatedDate(10);
        $endDate = $this->isolatedDate(20);

        $this->isolatedAvailability(
            $profileOneId,
            $postOneId,
            $startDate,
            $endDate,
            '10:00:00',
            '12:00:00'
        );
        $this->isolatedAvailability(
            $profileTwoId,
            $postTwoId,
            $startDate,
            $endDate,
            '11:00:00',
            '13:00:00'
        );

        $requestOneId = $this->isolatedLearningRequest($learnerId, $offeringId, [
            'title' => 'Concurrent request one',
        ]);
        $requestTwoId = $this->isolatedLearningRequest($learnerId, $offeringId, [
            'title' => 'Concurrent request two',
        ]);

        $token = $this->isolatedToken($learnerId);
        $barrier = $this->isolatedWorkDir.'/request_mentor_barrier';
        $startedOne = $this->isolatedWorkDir.'/request_mentor_started_one';
        $startedTwo = $this->isolatedWorkDir.'/request_mentor_started_two';

        $workerOne = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $startedOne,
            'path' => '/api/v1/peer-learning/requests/'.$requestOneId.'/matches',
            'method' => 'POST',
            'body' => ['mentor_post_id' => $postOneId],
            'token' => $token,
        ]);

        $workerTwo = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $startedTwo,
            'path' => '/api/v1/peer-learning/requests/'.$requestTwoId.'/matches',
            'method' => 'POST',
            'body' => ['mentor_post_id' => $postTwoId],
            'token' => $token,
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
        $conflicts = array_values(array_filter(
            $results,
            fn (array $result): bool => $result['status'] === 409
        ));

        $this->assertCount(1, $successes, 'Exactly one concurrent request must succeed.');
        $this->assertCount(1, $conflicts, 'Exactly one concurrent request must be rejected.');
        $this->assertSame(
            'pending_request_conflict',
            $conflicts[0]['body']['code'] ?? null
        );
        $this->assertSame(
            1,
            $this->isolatedDb()->table('peer_learning_matches')->count(),
            'Only one match may be persisted.'
        );

        $match = $this->isolatedDb()->table('peer_learning_matches')->first();
        $this->assertSame('pending', $match->status);
        $this->assertContains(
            (int) $match->mentor_post_id,
            [$postOneId, $postTwoId]
        );
        $this->assertSame(
            $successes[0]['body']['data']['mentor_post_id'] ?? null,
            (int) $match->mentor_post_id
        );
    }
}
