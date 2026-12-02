<?php

namespace Tests\Support\Concurrency;

use App\Models\MentoringBooking;
use App\Repositories\Eloquent\PeerLearning\MentoringBookingRepository;

/**
 * Booking repository that pauses inside the cancellation transaction right after
 * the booking row lock has been taken, before the match row is touched.
 *
 * Two cancellation workers released together therefore both hold their booking
 * lock and both proceed into the match stage, which is the exact window where a
 * missing post/match lock would let one participant's cancellation disturb
 * another participant of the same group session.
 */
final class GatedMentoringBookingRepository extends MentoringBookingRepository
{
    public function __construct(
        MentoringBooking $model,
        private readonly ConcurrencyGate $gate
    ) {
        parent::__construct($model);
    }

    /**
     * @param  array<int, array<string, mixed>>  $data
     * @return array<int, MentoringBooking>
     */
    public function createBatch(array $data): array
    {
        $this->gate->before();
        $this->gate->waitForRelease();

        $bookings = parent::createBatch($data);

        $this->gate->after();

        return $bookings;
    }

    /**
     * The cancellation path locks the mentor post first (through
     * lockMentorPost), then the booking. Signal around that booking lock so
     * the parent can release both workers simultaneously.
     */
    public function lockForUpdate(int $bookingId): MentoringBooking
    {
        $booking = parent::lockForUpdate($bookingId);

        // Only the cancellation/ completion entry points reach here with the
        // gate enabled; the first locking read in the transaction is the one
        // worth synchronising on.
        $this->gate->beforeOnce();
        $this->gate->waitForRelease();

        return $booking;
    }
}
