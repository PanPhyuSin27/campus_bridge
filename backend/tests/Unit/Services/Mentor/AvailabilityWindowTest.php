<?php

namespace Tests\Unit\Services\Mentor;

use App\Models\Availability;
use App\Services\Mentor\AvailabilityWindow;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class AvailabilityWindowTest extends TestCase
{
    public function test_booking_utc_instant_is_compared_in_yangon_time(): void
    {
        $slot = $this->slot('2026-01-02', '2026-01-02', '05:00:00', '07:00:00');

        // 2026-01-01 23:30 UTC is 2026-01-02 06:00 in Asia/Yangon.
        $bookingStart = CarbonImmutable::parse('2026-01-01 23:30:00', 'UTC');

        $this->assertTrue(
            AvailabilityWindow::bookingOverlapsSlot($bookingStart, 60, $slot)
        );
    }

    public function test_booking_that_ends_before_the_yangon_morning_window_does_not_overlap(): void
    {
        $slot = $this->slot('2026-01-02', '2026-01-02', '05:00:00', '07:00:00');

        // 2026-01-01 16:30 UTC is 2026-01-01 23:00 in Asia/Yangon and ends at
        // 2026-01-02 01:00, before the 05:00 window starts.
        $bookingStart = CarbonImmutable::parse('2026-01-01 16:30:00', 'UTC');

        $this->assertFalse(
            AvailabilityWindow::bookingOverlapsSlot($bookingStart, 120, $slot)
        );
    }

    public function test_booking_after_the_yangon_date_boundary_does_not_overlap_the_previous_day(): void
    {
        $slot = $this->slot('2026-01-02', '2026-01-02', '05:00:00', '07:00:00');

        // 2026-01-02 22:00 UTC is 2026-01-03 04:30 in Asia/Yangon and ends at
        // 05:30, on the next Yangon date.
        $bookingStart = CarbonImmutable::parse('2026-01-02 22:00:00', 'UTC');

        $this->assertFalse(
            AvailabilityWindow::bookingOverlapsSlot($bookingStart, 60, $slot)
        );
    }

    public function test_booking_on_the_next_yangon_date_overlaps_that_days_window(): void
    {
        $slot = $this->slot('2026-01-03', '2026-01-03', '05:00:00', '07:00:00');

        // 2026-01-02 22:30 UTC is 2026-01-03 05:00 in Asia/Yangon.
        $bookingStart = CarbonImmutable::parse('2026-01-02 22:30:00', 'UTC');

        $this->assertTrue(
            AvailabilityWindow::bookingOverlapsSlot($bookingStart, 60, $slot)
        );
    }

    public function test_booking_crossing_midnight_is_checked_against_each_day_window(): void
    {
        $slot = $this->slot('2026-01-02', '2026-01-03', '23:00:00', '23:30:00');

        // 2026-01-02 16:30 UTC is 2026-01-02 23:00 in Asia/Yangon. A 120 minute
        // booking ends at 2026-01-03 01:00 and overlaps the first day's window.
        $bookingStart = CarbonImmutable::parse('2026-01-02 16:30:00', 'UTC');

        $this->assertTrue(
            AvailabilityWindow::bookingOverlapsSlot($bookingStart, 120, $slot)
        );
    }

    private function slot(
        string $startDate,
        string $endDate,
        string $startTime,
        string $endTime
    ): Availability {
        return new Availability([
            'start_date' => $startDate,
            'end_date' => $endDate,
            'start_time' => $startTime,
            'end_time' => $endTime,
        ]);
    }
}
