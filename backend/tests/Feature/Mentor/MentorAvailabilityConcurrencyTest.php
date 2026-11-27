<?php

namespace Tests\Feature\Mentor;

use Tests\Support\InteractsWithIsolatedMySql;
use Tests\TestCase;

class MentorAvailabilityConcurrencyTest extends TestCase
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

    public function test_an_availability_edit_cannot_land_after_a_concurrent_request_creates_a_match(): void
    {
        $scenario = $this->scenario();

        $requestLocked = $this->isolatedWorkDir.'/request_locked';
        $requestRelease = $this->isolatedWorkDir.'/request_release';
        $editBefore = $this->isolatedWorkDir.'/edit_before';
        $editAfter = $this->isolatedWorkDir.'/edit_after';

        $requestWorker = $this->startHttpWorker([
            'barrier' => $this->isolatedWorkDir.'/request_first_barrier',
            'started' => $this->isolatedWorkDir.'/request_first_started',
            'path' => '/api/v1/peer-learning/requests/'
                .$scenario['request_id'].'/matches',
            'method' => 'POST',
            'body' => ['mentor_post_id' => $scenario['post_id']],
            'token' => $scenario['learner_token'],
            'gate' => [
                'repository' => 'match',
                'after_signal' => $requestLocked,
                'release' => $requestRelease,
            ],
        ]);

        $this->waitForFile($this->isolatedWorkDir.'/request_first_started');
        touch($this->isolatedWorkDir.'/request_first_barrier');
        $this->waitForFile($requestLocked);

        $editWorker = $this->startHttpWorker([
            'barrier' => $this->isolatedWorkDir.'/request_first_barrier',
            'started' => $this->isolatedWorkDir.'/edit_second_started',
            'path' => '/api/v1/mentor/posts/'.$scenario['post_id'],
            'method' => 'PATCH',
            'body' => [
                'availability_slots' => [[
                    'id' => $scenario['slot_id'],
                    'start_date' => $scenario['start_date'],
                    'end_date' => $scenario['end_date'],
                    'start_time' => '12:00',
                    'end_time' => '13:00',
                ]],
            ],
            'token' => $scenario['mentor_token'],
            'gate' => [
                'repository' => 'mentor_post',
                'before_signal' => $editBefore,
            ],
        ]);

        $this->waitForFile($this->isolatedWorkDir.'/edit_second_started');
        $this->waitForFile($editBefore);
        usleep(300000);

        touch($requestRelease);

        $requestResult = $this->waitForWorker($requestWorker);
        $editResult = $this->waitForWorker($editWorker);

        $this->assertWorkerHasNoTransportError($requestResult);
        $this->assertWorkerHasNoTransportError($editResult);

        $this->assertSame(201, $requestResult['status']);
        $this->assertSame(422, $editResult['status']);
        $this->assertArrayHasKey(
            'availability_slots',
            $editResult['body']['errors'] ?? []
        );

        $this->assertSame(
            1,
            $this->isolatedDb()->table('peer_learning_matches')->count()
        );

        $slot = $this->isolatedDb()
            ->table('availability')
            ->where('id', $scenario['slot_id'])
            ->first();

        $this->assertSame('10:00:00', $slot->start_time);
        $this->assertSame('11:00:00', $slot->end_time);
    }

    public function test_a_request_started_after_an_availability_edit_uses_the_new_window(): void
    {
        $scenario = $this->scenario();

        $editLocked = $this->isolatedWorkDir.'/edit_locked';
        $editRelease = $this->isolatedWorkDir.'/edit_release';
        $requestBefore = $this->isolatedWorkDir.'/request_before';

        $editWorker = $this->startHttpWorker([
            'barrier' => $this->isolatedWorkDir.'/edit_first_barrier',
            'started' => $this->isolatedWorkDir.'/edit_first_started',
            'path' => '/api/v1/mentor/posts/'.$scenario['post_id'],
            'method' => 'PATCH',
            'body' => [
                'availability_slots' => [[
                    'id' => $scenario['slot_id'],
                    'start_date' => $scenario['start_date'],
                    'end_date' => $scenario['end_date'],
                    'start_time' => '14:00',
                    'end_time' => '15:00',
                ]],
            ],
            'token' => $scenario['mentor_token'],
            'gate' => [
                'repository' => 'mentor_post',
                'after_signal' => $editLocked,
                'release' => $editRelease,
            ],
        ]);

        $this->waitForFile($this->isolatedWorkDir.'/edit_first_started');
        touch($this->isolatedWorkDir.'/edit_first_barrier');
        $this->waitForFile($editLocked);

        $requestWorker = $this->startHttpWorker([
            'barrier' => $this->isolatedWorkDir.'/edit_first_barrier',
            'started' => $this->isolatedWorkDir.'/request_second_started',
            'path' => '/api/v1/peer-learning/requests/'
                .$scenario['request_id'].'/matches',
            'method' => 'POST',
            'body' => ['mentor_post_id' => $scenario['post_id']],
            'token' => $scenario['learner_token'],
            'gate' => [
                'repository' => 'match',
                'before_signal' => $requestBefore,
            ],
        ]);

        $this->waitForFile($this->isolatedWorkDir.'/request_second_started');
        $this->waitForFile($requestBefore);
        usleep(300000);

        touch($editRelease);

        $editResult = $this->waitForWorker($editWorker);
        $requestResult = $this->waitForWorker($requestWorker);

        $this->assertWorkerHasNoTransportError($editResult);
        $this->assertWorkerHasNoTransportError($requestResult);

        $this->assertSame(200, $editResult['status']);
        $this->assertSame(201, $requestResult['status']);

        $this->assertSame(
            1,
            $this->isolatedDb()->table('peer_learning_matches')->count()
        );

        $slot = $this->isolatedDb()
            ->table('availability')
            ->where('id', $scenario['slot_id'])
            ->first();

        $this->assertSame('14:00:00', $slot->start_time);
        $this->assertSame('15:00:00', $slot->end_time);
    }

    /**
     * @return array<string, mixed>
     */
    private function scenario(): array
    {
        $offeringId = $this->isolatedSubjectOffering('Mathematics');

        $mentorId = $this->isolatedUser([
            'name' => 'Availability Mentor',
            'email' => 'availability_mentor@example.test',
        ]);
        $learnerId = $this->isolatedUser([
            'name' => 'Availability Learner',
            'email' => 'availability_learner@example.test',
        ]);

        $profileId = $this->isolatedMentorProfile($mentorId);
        $postId = $this->isolatedMentorPost($profileId, $offeringId, [
            'title' => 'Availability race post',
        ]);

        $startDate = $this->isolatedDate(10);
        $endDate = $this->isolatedDate(20);

        $slotId = $this->isolatedAvailability(
            $profileId,
            $postId,
            $startDate,
            $endDate,
            '10:00:00',
            '11:00:00'
        );

        $requestId = $this->isolatedLearningRequest($learnerId, $offeringId, [
            'title' => 'Availability race request',
        ]);

        return [
            'post_id' => $postId,
            'slot_id' => $slotId,
            'request_id' => $requestId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'mentor_token' => $this->isolatedToken($mentorId),
            'learner_token' => $this->isolatedToken($learnerId),
        ];
    }
}
