<?php

namespace Tests\Feature\PeerLearning;

use Tests\Support\InteractsWithIsolatedMySql;
use Tests\TestCase;

/**
 * Lifecycle concurrency: archive and pause versus the operations that create or
 * accept a learner commitment.
 *
 * All four participants take the mentor post row as their first lock:
 *
 *   archive   -> findOwnedPostForUpdate()     (post FOR UPDATE)
 *   request   -> findPostWithRelations()      (post FOR UPDATE)
 *   accept    -> lockMentorPost()             (post FOR UPDATE)
 *   cancel    -> lockMentorPost()             (post FOR UPDATE)
 *
 * Because they share that row, exactly one side of each race can win, and the
 * loser observes the committed state of the winner. These tests force the
 * ordering with the file gates used by the existing concurrency suites.
 */
class MentorPostLifecycleConcurrencyTest extends TestCase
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

    public function test_archive_committing_first_makes_a_new_request_fail(): void
    {
        $scenario = $this->requestScenario();

        $prefix = 'archive_first_request';
        $archiveLocked = $this->isolatedWorkDir.'/'.$prefix.'_locked';
        $release = $this->isolatedWorkDir.'/'.$prefix.'_release';
        $barrier = $this->isolatedWorkDir.'/'.$prefix.'_barrier';
        touch($barrier);

        $archiveWorker = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/mentor/posts/'.$scenario['post_id'].'/archive',
            'method' => 'POST',
            'body' => [],
            'token' => $scenario['mentor_token'],
            'gate' => [
                'repository' => 'mentor_post',
                'after_signal' => $archiveLocked,
                'release' => $release,
            ],
        ]);

        $this->waitForFile($archiveLocked);

        $requestWorker = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/mentors/posts/'.$scenario['post_id'].'/requests',
            'method' => 'POST',
            'body' => ['message' => 'Too late'],
            'token' => $scenario['learner_token'],
        ]);

        touch($release);

        $archive = $this->waitForWorker($archiveWorker);
        $request = $this->waitForWorker($requestWorker);

        $this->assertWorkerHasNoTransportError($archive);
        $this->assertWorkerHasNoTransportError($request);

        // Archive won the post lock, so the request sees the archived state.
        $this->assertSame(200, $archive['status'], json_encode($archive));
        $this->assertSame(409, $request['status'], json_encode($request));
        $this->assertSame('mentor_post_unavailable', $request['body']['code'] ?? null);

        $this->assertSame('archived', $this->postStatus($scenario['post_id']));
        $this->assertSame(0, $this->matchCount($scenario['post_id']));
    }

    public function test_request_committing_first_makes_archive_fail(): void
    {
        $scenario = $this->requestScenario();

        $prefix = 'request_first_archive';
        $requestLocked = $this->isolatedWorkDir.'/'.$prefix.'_locked';
        $release = $this->isolatedWorkDir.'/'.$prefix.'_release';
        $barrier = $this->isolatedWorkDir.'/'.$prefix.'_barrier';
        touch($barrier);

        $requestWorker = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/mentors/posts/'.$scenario['post_id'].'/requests',
            'method' => 'POST',
            'body' => ['message' => 'First'],
            'token' => $scenario['learner_token'],
            'gate' => [
                'repository' => 'match',
                'after_signal' => $requestLocked,
                'release' => $release,
            ],
        ]);

        $this->waitForFile($requestLocked);

        $archiveWorker = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/mentor/posts/'.$scenario['post_id'].'/archive',
            'method' => 'POST',
            'body' => [],
            'token' => $scenario['mentor_token'],
        ]);

        touch($release);

        $request = $this->waitForWorker($requestWorker);
        $archive = $this->waitForWorker($archiveWorker);

        $this->assertWorkerHasNoTransportError($request);
        $this->assertWorkerHasNoTransportError($archive);

        // The pending match committed first, so the archive must detect it and
        // refuse instead of stranding the learner.
        $this->assertSame(201, $request['status'], json_encode($request));
        $this->assertSame(409, $archive['status'], json_encode($archive));
        $this->assertSame('mentor_post_has_active_commitments', $archive['body']['code'] ?? null);
        $this->assertSame(1, $archive['body']['errors']['commitments']['pending_matches'] ?? 0);

        $this->assertSame('published', $this->postStatus($scenario['post_id']));
        $this->assertSame(1, $this->matchCount($scenario['post_id']));
    }

    public function test_acceptance_and_archive_serialize_on_the_post_lock(): void
    {
        $scenario = $this->pendingAcceptanceScenario();

        $prefix = 'archive_accept';
        $acceptLocked = $this->isolatedWorkDir.'/'.$prefix.'_accept_locked';
        $release = $this->isolatedWorkDir.'/'.$prefix.'_release';
        $barrier = $this->isolatedWorkDir.'/'.$prefix.'_barrier';
        touch($barrier);

        $acceptWorker = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/peer-learning/matches/'.$scenario['match_id'].'/accept',
            'method' => 'POST',
            'body' => [],
            'token' => $scenario['mentor_token'],
            'gate' => [
                'repository' => 'match',
                'after_signal' => $acceptLocked,
                'release' => $release,
            ],
        ]);

        $this->waitForFile($acceptLocked);

        $archiveWorker = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/mentor/posts/'.$scenario['post_id'].'/archive',
            'method' => 'POST',
            'body' => [],
            'token' => $scenario['mentor_token'],
        ]);

        touch($release);

        $accept = $this->waitForWorker($acceptWorker);
        $archive = $this->waitForWorker($archiveWorker);

        $this->assertWorkerHasNoTransportError($accept);
        $this->assertWorkerHasNoTransportError($archive);

        // Acceptance won, so the post now has an accepted commitment and the
        // archive is refused.
        $this->assertSame(200, $accept['status'], json_encode($accept));
        $this->assertSame(409, $archive['status'], json_encode($archive));
        $this->assertSame('mentor_post_has_active_commitments', $archive['body']['code'] ?? null);
        $this->assertSame(1, $archive['body']['errors']['commitments']['accepted_matches'] ?? 0);

        $this->assertSame('published', $this->postStatus($scenario['post_id']));
        $this->assertSame('accepted', $this->matchStatus($scenario['match_id']));
    }

    public function test_acceptance_cannot_succeed_after_pause_committed_first(): void
    {
        $scenario = $this->pendingAcceptanceScenario();

        $prefix = 'pause_accept';
        $pauseLocked = $this->isolatedWorkDir.'/'.$prefix.'_pause_locked';
        $release = $this->isolatedWorkDir.'/'.$prefix.'_release';
        $barrier = $this->isolatedWorkDir.'/'.$prefix.'_barrier';
        touch($barrier);

        $pauseWorker = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/mentor/posts/'.$scenario['post_id'].'/pause',
            'method' => 'POST',
            'body' => [],
            'token' => $scenario['mentor_token'],
            'gate' => [
                'repository' => 'mentor_post',
                'after_signal' => $pauseLocked,
                'release' => $release,
            ],
        ]);

        $this->waitForFile($pauseLocked);

        $acceptWorker = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/peer-learning/matches/'.$scenario['match_id'].'/accept',
            'method' => 'POST',
            'body' => [],
            'token' => $scenario['mentor_token'],
        ]);

        touch($release);

        $pause = $this->waitForWorker($pauseWorker);
        $accept = $this->waitForWorker($acceptWorker);

        $this->assertWorkerHasNoTransportError($pause);
        $this->assertWorkerHasNoTransportError($accept);

        $this->assertSame(200, $pause['status'], json_encode($pause));
        $this->assertSame(409, $accept['status'], json_encode($accept));
        $this->assertSame('mentor_post_paused', $accept['body']['code'] ?? null);

        $this->assertSame('paused', $this->postStatus($scenario['post_id']));
        $this->assertSame('pending', $this->matchStatus($scenario['match_id']));
    }

    public function test_acceptance_committing_first_blocks_a_concurrent_pause_of_the_request(): void
    {
        $scenario = $this->pendingAcceptanceScenario();

        $prefix = 'accept_pause';
        $acceptLocked = $this->isolatedWorkDir.'/'.$prefix.'_accept_locked';
        $release = $this->isolatedWorkDir.'/'.$prefix.'_release';
        $barrier = $this->isolatedWorkDir.'/'.$prefix.'_barrier';
        touch($barrier);

        $acceptWorker = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/peer-learning/matches/'.$scenario['match_id'].'/accept',
            'method' => 'POST',
            'body' => [],
            'token' => $scenario['mentor_token'],
            'gate' => [
                'repository' => 'match',
                'after_signal' => $acceptLocked,
                'release' => $release,
            ],
        ]);

        $this->waitForFile($acceptLocked);

        $pauseWorker = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/mentor/posts/'.$scenario['post_id'].'/pause',
            'method' => 'POST',
            'body' => [],
            'token' => $scenario['mentor_token'],
        ]);

        touch($release);

        $accept = $this->waitForWorker($acceptWorker);
        $pause = $this->waitForWorker($pauseWorker);

        $this->assertWorkerHasNoTransportError($accept);
        $this->assertWorkerHasNoTransportError($pause);

        // Pausing is allowed with live learners; it must not cancel them. The
        // accepted commitment survives the pause untouched.
        $this->assertSame(200, $accept['status'], json_encode($accept));
        $this->assertSame(200, $pause['status'], json_encode($pause));

        $this->assertSame('paused', $this->postStatus($scenario['post_id']));
        $this->assertSame('accepted', $this->matchStatus($scenario['match_id']));
    }

    public function test_archive_versus_cancelling_the_final_commitment(): void
    {
        $scenario = $this->acceptedScenario();

        $prefix = 'archive_cancel';
        $cancelLocked = $this->isolatedWorkDir.'/'.$prefix.'_cancel_locked';
        $release = $this->isolatedWorkDir.'/'.$prefix.'_release';
        $barrier = $this->isolatedWorkDir.'/'.$prefix.'_barrier';
        touch($barrier);

        $cancelWorker = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/peer-learning/matches/'.$scenario['match_id'].'/cancel',
            'method' => 'POST',
            'body' => [],
            'token' => $scenario['learner_token'],
            'gate' => [
                'repository' => 'match',
                'after_signal' => $cancelLocked,
                'release' => $release,
            ],
        ]);

        $this->waitForFile($cancelLocked);

        $archiveWorker = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/mentor/posts/'.$scenario['post_id'].'/archive',
            'method' => 'POST',
            'body' => [],
            'token' => $scenario['mentor_token'],
        ]);

        touch($release);

        $cancel = $this->waitForWorker($cancelWorker);
        $archive = $this->waitForWorker($archiveWorker);

        $this->assertWorkerHasNoTransportError($cancel);
        $this->assertWorkerHasNoTransportError($archive);

        // The cancellation released the only commitment before the archive read
        // the counts, so the archive is allowed. Neither operation rewrote the
        // other's terminal state.
        $this->assertSame(200, $cancel['status'], json_encode($cancel));
        $this->assertSame(200, $archive['status'], json_encode($archive));

        $this->assertSame('archived', $this->postStatus($scenario['post_id']));
        $this->assertSame('cancelled', $this->matchStatus($scenario['match_id']));
    }

    // --- Scenarios ----------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function requestScenario(): array
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');

        $mentorId = $this->isolatedUser([
            'name' => 'Archive Request Mentor',
            'email' => 'archive_request_mentor_'.bin2hex(random_bytes(4)).'@example.test',
        ]);
        $learnerId = $this->isolatedUser([
            'name' => 'Archive Request Learner',
            'email' => 'archive_request_learner_'.bin2hex(random_bytes(4)).'@example.test',
        ]);

        $profileId = $this->isolatedMentorProfile($mentorId);
        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Archive versus request post',
        ]);

        $this->isolatedAvailability(
            $profileId,
            $postId,
            $this->isolatedDate(10),
            $this->isolatedDate(20),
            '10:00:00',
            '12:00:00'
        );

        return [
            'post_id' => $postId,
            'mentor_token' => $this->isolatedToken($mentorId),
            'learner_token' => $this->isolatedToken($learnerId),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function pendingAcceptanceScenario(): array
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');

        $mentorId = $this->isolatedUser([
            'name' => 'Pause Accept Mentor',
            'email' => 'pause_accept_mentor_'.bin2hex(random_bytes(4)).'@example.test',
        ]);
        $learnerId = $this->isolatedUser([
            'name' => 'Pause Accept Learner',
            'email' => 'pause_accept_learner_'.bin2hex(random_bytes(4)).'@example.test',
        ]);

        $profileId = $this->isolatedMentorProfile($mentorId);
        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Pause versus acceptance post',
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

        $requestId = $this->isolatedLearningRequest($learnerId, $offeringId, [
            'title' => 'Pause versus acceptance request',
        ]);
        $matchId = $this->isolatedMatch($requestId, $profileId, $postId, 'pending');

        return [
            'post_id' => $postId,
            'match_id' => $matchId,
            'mentor_token' => $this->isolatedToken($mentorId),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function acceptedScenario(): array
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');

        $mentorId = $this->isolatedUser([
            'name' => 'Archive Cancel Mentor',
            'email' => 'archive_cancel_mentor_'.bin2hex(random_bytes(4)).'@example.test',
        ]);
        $learnerId = $this->isolatedUser([
            'name' => 'Archive Cancel Learner',
            'email' => 'archive_cancel_learner_'.bin2hex(random_bytes(4)).'@example.test',
        ]);

        $profileId = $this->isolatedMentorProfile($mentorId);
        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Archive versus cancellation post',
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
            'title' => 'Archive versus cancellation request',
            'status' => 'matched',
        ]);
        $matchId = $this->isolatedMatch($requestId, $profileId, $postId, 'accepted');

        return [
            'post_id' => $postId,
            'match_id' => $matchId,
            'mentor_token' => $this->isolatedToken($mentorId),
            'learner_token' => $this->isolatedToken($learnerId),
        ];
    }

    // --- Assertions ---------------------------------------------------------

    private function postStatus(int $postId): string
    {
        return (string) $this->isolatedDb()
            ->table('mentor_posts')
            ->where('id', $postId)
            ->value('status');
    }

    private function matchStatus(int $matchId): string
    {
        return (string) $this->isolatedDb()
            ->table('peer_learning_matches')
            ->where('id', $matchId)
            ->value('status');
    }

    private function matchCount(int $postId): int
    {
        return (int) $this->isolatedDb()
            ->table('peer_learning_matches')
            ->where('mentor_post_id', $postId)
            ->count();
    }
}
