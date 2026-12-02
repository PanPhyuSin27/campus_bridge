<?php

namespace Tests\Feature\PeerLearning;

use App\Models\MentorPost;
use App\Services\Mentor\MentorPostService;
use Tests\Support\InteractsWithIsolatedMySql;
use Tests\TestCase;

/**
 * Checkpoint C concurrency: a mentor editing the arrangement while a learner is
 * confirming it.
 *
 * The dangerous outcome is a learner acknowledging a version whose contents they
 * never saw. The post row is the shared synchronization point: the edit locks it
 * before bumping the version, and the confirmation locks it before reading the
 * version, so one always observes the other's committed state.
 */
class ArrangementConfirmationConcurrencyTest extends TestCase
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

    public function test_confirmation_that_acquires_the_post_lock_first_acknowledges_the_version_it_reviewed(): void
    {
        $fixture = $this->fixture();

        $prefix = 'arrangement_confirm_first';
        $barrier = $this->isolatedWorkDir.'/'.$prefix.'_barrier';
        $confirmLocked = $this->isolatedWorkDir.'/'.$prefix.'_confirm_locked';
        $editLocked = $this->isolatedWorkDir.'/'.$prefix.'_edit_locked';
        $release = $this->isolatedWorkDir.'/'.$prefix.'_release';

        // The barrier is already satisfied; ordering is controlled by which
        // worker is allowed to reach the post lock first.
        touch($barrier);

        // Worker one: the learner confirms version 2 (the version they reviewed).
        $workerConfirm = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/peer-learning/matches/'.$fixture['matchId'].'/confirm-changes',
            'method' => 'POST',
            'body' => ['arrangement_version' => 2],
            'token' => $this->isolatedToken($fixture['learnerId']),
            'gate' => [
                'repository' => 'match',
                'after_signal' => $confirmLocked,
                'release' => $release,
            ],
        ]);

        // Confirmation holds the post lock before the edit can start.
        $this->waitForFile($confirmLocked);

        // Worker two: the mentor edits the arrangement again (would become v3).
        $workerEdit = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/mentor/posts/'.$fixture['postId'],
            'method' => 'PATCH',
            'body' => [
                'availability_slots' => [[
                    'id' => $fixture['slotId'],
                    'start_date' => $this->isolatedDate(10),
                    'end_date' => $this->isolatedDate(20),
                    'start_time' => '16:00',
                    'end_time' => '18:00',
                ]],
            ],
            'token' => $this->isolatedToken($fixture['mentorId']),
            'gate' => [
                'repository' => 'mentor_post',
                'after_signal' => $editLocked,
                'release' => $release,
            ],
        ]);

        touch($release);

        $confirm = $this->waitForWorker($workerConfirm);
        $edit = $this->waitForWorker($workerEdit);

        $this->assertWorkerHasNoTransportError($confirm);
        $this->assertWorkerHasNoTransportError($edit);

        // Confirmation committed first, so it acknowledged exactly the version
        // it read. The later edit then moved the post ahead and re-opened the
        // reconfirmation requirement.
        $this->assertSame(200, $confirm['status'], json_encode($confirm));
        $this->assertSame(200, $edit['status'], json_encode($edit));
        $this->assertSame(
            2,
            (int) $this->isolatedDb()
                ->table('peer_learning_matches')
                ->where('id', $fixture['matchId'])
                ->value('confirmed_arrangement_version')
        );
        $this->assertSame(
            3,
            (int) $this->isolatedDb()
                ->table('mentor_posts')
                ->where('id', $fixture['postId'])
                ->value('arrangement_version')
        );
    }

    public function test_edit_that_acquires_the_post_lock_first_makes_the_stale_confirmation_fail(): void
    {
        $fixture = $this->fixture();

        $prefix = 'arrangement_edit_first';
        $barrier = $this->isolatedWorkDir.'/'.$prefix.'_barrier';
        $editLocked = $this->isolatedWorkDir.'/'.$prefix.'_edit_locked';
        $confirmLocked = $this->isolatedWorkDir.'/'.$prefix.'_confirm_locked';
        $release = $this->isolatedWorkDir.'/'.$prefix.'_release';

        touch($barrier);

        // Worker one: the mentor owns the post lock and waits before committing.
        $workerEdit = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/mentor/posts/'.$fixture['postId'],
            'method' => 'PATCH',
            'body' => [
                'availability_slots' => [[
                    'id' => $fixture['slotId'],
                    'start_date' => $this->isolatedDate(10),
                    'end_date' => $this->isolatedDate(20),
                    'start_time' => '16:00',
                    'end_time' => '18:00',
                ]],
            ],
            'token' => $this->isolatedToken($fixture['mentorId']),
            'gate' => [
                'repository' => 'mentor_post',
                'after_signal' => $editLocked,
                'release' => $release,
            ],
        ]);

        $this->waitForFile($editLocked);

        // Worker two: the learner confirms version 2, which is about to be stale.
        $workerConfirm = $this->startHttpWorker([
            'barrier' => $barrier,
            'path' => '/api/v1/peer-learning/matches/'.$fixture['matchId'].'/confirm-changes',
            'method' => 'POST',
            'body' => ['arrangement_version' => 2],
            'token' => $this->isolatedToken($fixture['learnerId']),
            'gate' => [
                'repository' => 'match',
                'after_signal' => $confirmLocked,
                'release' => $release,
            ],
        ]);

        touch($release);

        $edit = $this->waitForWorker($workerEdit);
        $confirm = $this->waitForWorker($workerConfirm);

        $this->assertWorkerHasNoTransportError($edit);
        $this->assertWorkerHasNoTransportError($confirm);

        $this->assertSame(200, $edit['status'], json_encode($edit));
        $this->assertSame(409, $confirm['status'], json_encode($confirm));
        $this->assertSame('arrangement_version_stale', $confirm['body']['code'] ?? null);

        // The rejected confirmation wrote nothing, so the match still needs to
        // acknowledge the newly committed version.
        $this->assertSame(
            1,
            (int) $this->isolatedDb()
                ->table('peer_learning_matches')
                ->where('id', $fixture['matchId'])
                ->value('confirmed_arrangement_version')
        );
        $this->assertSame(
            3,
            (int) $this->isolatedDb()
                ->table('mentor_posts')
                ->where('id', $fixture['postId'])
                ->value('arrangement_version')
        );
    }

    /**
     * @return array<string, int>
     */
    private function fixture(): array
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');

        $mentorId = $this->isolatedUser([
            'name' => 'Arrangement Race Mentor',
            'email' => 'arrangement_race_mentor_'.bin2hex(random_bytes(4)).'@example.test',
        ]);
        $profileId = $this->isolatedMentorProfile($mentorId);

        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Arrangement race post',
            'max_participants' => 2,
        ]);

        $slotId = $this->isolatedAvailability(
            $profileId,
            $postId,
            $this->isolatedDate(10),
            $this->isolatedDate(20),
            '10:00:00',
            '12:00:00'
        );

        $learnerId = $this->isolatedUser([
            'name' => 'Arrangement Race Learner',
            'email' => 'arrangement_race_learner_'.bin2hex(random_bytes(4)).'@example.test',
        ]);

        $requestId = $this->isolatedLearningRequest($learnerId, $offeringId, [
            'title' => 'Arrangement race request',
            'status' => 'matched',
        ]);

        $matchId = $this->isolatedMatch($requestId, $profileId, $postId, 'accepted');

        // Move the post to version 2 by making a real meaningful change, so the
        // learner has something concrete to confirm.
        $post = MentorPost::query()->findOrFail($postId);
        app(MentorPostService::class)->updateForUser($mentorId, $postId, [
            'availability_slots' => [[
                'id' => $slotId,
                'start_date' => $this->isolatedDate(10),
                'end_date' => $this->isolatedDate(20),
                'start_time' => '14:00',
                'end_time' => '16:00',
            ]],
        ]);

        $this->assertSame(
            2,
            (int) $this->isolatedDb()->table('mentor_posts')->where('id', $postId)->value('arrangement_version')
        );

        $this->assertSame(
            1,
            (int) $this->isolatedDb()->table('peer_learning_matches')->where('id', $matchId)->value('confirmed_arrangement_version')
        );

        return [
            'mentorId' => $mentorId,
            'postId' => $postId,
            'slotId' => $slotId,
            'matchId' => $matchId,
            'learnerId' => $learnerId,
        ];
    }
}
