<?php

namespace Tests\Support\Concurrency;

use App\Models\MentoringBooking;
use App\Repositories\Eloquent\PeerLearning\MentoringBookingRepository;

final class GatedMentoringBookingRepository extends MentoringBookingRepository
{
    public function __construct(
        MentoringBooking $model,
        private readonly ConcurrencyGate $gate
    ) {
        parent::__construct($model);
    }

    /**
     * Pause immediately before the batch insert. Both workers can therefore
     * finish their conflict checks before either booking is written, which is
     * the exact window a cross-transaction conflict check must close.
     *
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
}
