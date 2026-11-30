<?php

namespace Tests\Feature\PeerLearning;

use Tests\Support\InteractsWithIsolatedMySql;
use Tests\TestCase;

/**
 * Two different learners race for the final seat of a capacity-1 mentor post.
 * The learner row lock cannot serialize them because they are different
 * learners, so the mentor post row is the shared synchronization point.
 *
 * Requires an isolated MySQL instance; skipped otherwise.
 */
class MentorPostCapacityConcurrencyTest extends TestCase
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

    public function test_only_one_of_two_learners_can_take_the_last_seat(): void
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');

        $mentorId = $this->isolatedUser([
            'name' => 'Capacity Mentor',
            'email' => 'capacity_mentor@example.test',
        ]);
        $profileId = $this->isolatedMentorProfile($mentorId);

        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Single seat post',
            'max_participants' => 1,
        ]);

        $startDate = $this->isolatedDate(10);
        $endDate = $this->isolatedDate(20);
        $this->isolatedAvailability(
            $profileId,
            $postId,
            $startDate,
            $endDate,
            '10:00:00',
            '12:00:00'
        );

        // Two distinct learners, each with their own pending request that
        // overlaps the same availability window.
        $learnerOneId = $this->isolatedUser([
            'name' => 'Capacity Learner One',
            'email' => 'capacity_learner_one@example.test',
        ]);
        $learnerTwoId = $this->isolatedUser([
            'name' => 'Capacity Learner Two',
            'email' => 'capacity_learner_two@example.test',
        ]);

        $requestOneId = $this->isolatedLearningRequest($learnerOneId, $offeringId, [
            'title' => 'Capacity request one',
        ]);
        $requestTwoId = $this->isolatedLearningRequest($learnerTwoId, $offeringId, [
            'title' => 'Capacity request two',
        ]);

        $matchOneId = $this->isolatedPendingMatch($requestOneId, $profileId, $postId);
        $matchTwoId = $this->isolatedPendingMatch($requestTwoId, $profileId, $postId);

        $mentorToken = $this->isolatedToken($mentorId);
        $barrier = $this->isolatedWorkDir.'/capacity_barrier';
        $startedOne = $this->isolatedWorkDir.'/capacity_started_one';
        $startedTwo = $this->isolatedWorkDir.'/capacity_started_two';

        $workerOne = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $startedOne,
            'path' => '/api/v1/peer-learning/matches/'.$matchOneId.'/accept',
            'method' => 'POST',
            'body' => [],
            'token' => $mentorToken,
        ]);

        $workerTwo = $this->startHttpWorker([
            'barrier' => $barrier,
            'started' => $startedTwo,
            'path' => '/api/v1/peer-learning/matches/'.$matchTwoId.'/accept',
            'method' => 'POST',
            'body' => [],
            'token' => $mentorToken,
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
        $fullConflicts = array_values(array_filter(
            $results,
            fn (array $result): bool => ($result['body']['code'] ?? null) === 'mentor_post_full'
        ));

        $this->assertCount(1, $successes, 'Exactly one learner may take the final seat.');
        $this->assertCount(1, $fullConflicts, 'The other acceptance must fail as mentor_post_full.');
        $this->assertSame(409, $fullConflicts[0]['status']);

        $this->assertSame(
            1,
            $this->isolatedDb()
                ->table('peer_learning_matches')
                ->where('mentor_post_id', $postId)
                ->where('status', 'accepted')
                ->count(),
            'Only one accepted match may occupy the single seat.'
        );

        // The losing match is untouched (still pending), not silently dropped.
        $this->assertSame(
            1,
            $this->isolatedDb()
                ->table('peer_learning_matches')
                ->where('mentor_post_id', $postId)
                ->where('status', 'pending')
                ->count()
        );
    }

    private function isolatedPendingMatch(
        int $requestId,
        int $profileId,
        int $postId
    ): int {
        return (int) $this->isolatedDb()->table('peer_learning_matches')->insertGetId([
            'peer_learning_request_id' => $requestId,
            'mentor_profile_id' => $profileId,
            'mentor_post_id' => $postId,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
