<?php

namespace Tests\Feature\AI;

use App\Services\AI\AISystemPrompt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PeerLearningBookingGuidanceTest extends TestCase
{
    #[Test]
    public function assembled_prompt_explains_booking_conflict_review_and_preserves_privacy_limits(): void
    {
        $prompt = preg_replace('/\s+/', ' ', app(AISystemPrompt::class)->build());

        foreach ([
            'Mentor Post availability windows and learner',
            'Only actual active',
            'pending or confirmed',
            'cancelled, rejected and completed bookings do not block',
            'Do not compare learners attending the same group session against one another',
            'Only learners with conflicts are rejected',
            'Conflict review is not confirmation',
            'If the report changes, the mentor must review it again',
            'Do not claim a session was scheduled',
            'No tool exposes booking records or conflict reports',
            'Never search by ID',
            'Never reveal private meeting information',
        ] as $requiredGuidance) {
            $this->assertStringContainsString($requiredGuidance, $prompt);
        }
    }
}
