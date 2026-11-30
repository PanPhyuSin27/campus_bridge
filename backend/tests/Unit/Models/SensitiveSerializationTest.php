<?php

namespace Tests\Unit\Models;

use App\Models\MentorPost;
use App\Models\MentoringBooking;
use Tests\TestCase;

/**
 * The recommendation payload carries raw MentorPost models. These tests pin the
 * model-level serialization boundary so a future API cannot accidentally emit
 * private join links or booking details through array/JSON output.
 */
class SensitiveSerializationTest extends TestCase
{
    public function test_mentor_post_serialization_hides_meeting_url(): void
    {
        $post = new MentorPost([
            'title' => 'Algebra',
            'teaching_mode' => 'online',
            'meeting_platform' => 'Google Meet',
            'meeting_url' => 'https://meet.google.com/private-link',
            'status' => 'published',
            'max_participants' => 5,
        ]);

        $array = $post->toArray();

        $this->assertArrayNotHasKey('meeting_url', $array);
        $this->assertArrayHasKey('meeting_platform', $array);
        $this->assertStringNotContainsString(
            'private-link',
            json_encode($post)
        );

        // Attribute access is unchanged, so owner resources keep working.
        $this->assertSame('https://meet.google.com/private-link', $post->meeting_url);
    }

    public function test_mentoring_booking_serialization_hides_private_details(): void
    {
        $booking = new MentoringBooking([
            'scheduled_at' => '2026-12-12 10:30:00',
            'duration_minutes' => 60,
            'mode' => 'online',
            'location_or_link' => 'https://meet.google.com/private-booking',
            'notes' => 'Private learner note',
            'status' => 'confirmed',
        ]);

        $array = $booking->toArray();

        $this->assertArrayNotHasKey('location_or_link', $array);
        $this->assertArrayNotHasKey('notes', $array);
        $this->assertArrayHasKey('scheduled_at', $array);
        $this->assertStringNotContainsString('private-booking', json_encode($booking));

        // Attribute access is unchanged for authorized flows.
        $this->assertSame('https://meet.google.com/private-booking', $booking->location_or_link);
        $this->assertSame('Private learner note', $booking->notes);
    }
}
