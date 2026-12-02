<?php

namespace App\Repositories\Eloquent\PeerLearning;

use App\Models\MentoringBooking;
use App\Models\PeerLearningMatch;
use App\Models\User;
use App\Repositories\Contracts\PeerLearning\MentoringBookingRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class MentoringBookingRepository implements MentoringBookingRepositoryInterface
{
    public function __construct(
        protected MentoringBooking $model
    ) {}

    public function findForResponse(int $bookingId): ?MentoringBooking
    {
        return $this->model
            ->newQuery()
            ->with([
                'peerLearningMatch.peerLearningRequest.learner',
                'peerLearningMatch.mentorPost',
                'peerLearningMatch.mentorProfile.user',
            ])
            ->find($bookingId);
    }

    public function lockForUpdate(int $bookingId): MentoringBooking
    {
        return $this->model
            ->newQuery()
            ->whereKey($bookingId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * @param  array<int, array<string, mixed>>  $data
     * @return array<int, MentoringBooking>
     */
    public function createBatch(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $bookings = [];

            foreach ($data as $bookingData) {
                $bookings[] = $this->model->newQuery()->create($bookingData);
            }

            return $bookings;
        });
    }

    public function activeBookingsForLearner(int $learnerId): Collection
    {
        return $this->model
            ->newQuery()
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereHas(
                'peerLearningMatch.peerLearningRequest',
                fn ($query) => $query->where('learner_id', $learnerId)
            )
            ->with([
                'peerLearningMatch.peerLearningRequest.learner',
                'peerLearningMatch.mentorPost',
                'peerLearningMatch.mentorProfile.user',
            ])
            ->orderBy('scheduled_at')
            ->get();
    }

    /**
     * Bookings the learner should see in their list: everything still open plus
     * the most recent closed ones. Without the closed rows a cancelled or
     * declined session silently disappears and the learner cannot tell what
     * happened to it, nor reschedule through their Matched Mentors page.
     */
    public function learnerBookingList(int $learnerId, int $closedLimit = 20): Collection
    {
        $open = $this->activeBookingsForLearner($learnerId);

        $closed = $this->model
            ->newQuery()
            ->whereIn('status', ['cancelled', 'rejected', 'completed', 'no_show'])
            ->whereHas(
                'peerLearningMatch.peerLearningRequest',
                fn ($query) => $query->where('learner_id', $learnerId)
            )
            ->with([
                'peerLearningMatch.peerLearningRequest.learner',
                'peerLearningMatch.mentorPost',
                'peerLearningMatch.mentorProfile.user',
            ])
            ->latest('scheduled_at')
            ->limit($closedLimit)
            ->get();

        // Collection::concat() re-indexes by the models' string keys and would
        // let one booking overwrite another. merge() appends instead.
        return $closed->merge($open)->values();
    }

    /**
     * Mentor-facing list: open bookings plus the most recent closed ones, so a
     * declined or completed session stays visible as history.
     */
    public function mentorBookingList(int $mentorUserId, int $closedLimit = 20): Collection
    {
        $open = $this->activeBookingsForMentor($mentorUserId);

        $closed = $this->model
            ->newQuery()
            ->whereIn('status', ['cancelled', 'rejected', 'completed', 'no_show'])
            ->whereHas(
                'peerLearningMatch.mentorProfile',
                fn ($query) => $query->where('user_id', $mentorUserId)
            )
            ->with([
                'peerLearningMatch.peerLearningRequest.learner',
                'peerLearningMatch.mentorPost',
                'peerLearningMatch.mentorProfile.user',
            ])
            ->latest('scheduled_at')
            ->limit($closedLimit)
            ->get();

        // Collection::concat() re-indexes by the models' string keys and would
        // let one booking overwrite another. merge() appends instead.
        return $closed->merge($open)->values();
    }

    public function activeBookingsForMentor(int $mentorUserId): Collection
    {
        return $this->model
            ->newQuery()
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereHas(
                'peerLearningMatch.mentorProfile',
                fn ($query) => $query->where('user_id', $mentorUserId)
            )
            ->with([
                'peerLearningMatch.peerLearningRequest.learner',
                'peerLearningMatch.mentorPost',
                'peerLearningMatch.mentorProfile.user',
            ])
            ->orderBy('scheduled_at')
            ->get();
    }

    public function bookingsForMatch(int $matchId): Collection
    {
        return $this->model
            ->newQuery()
            ->where('peer_learning_match_id', $matchId)
            ->with([
                'peerLearningMatch.peerLearningRequest.learner',
                'peerLearningMatch.mentorPost',
                'peerLearningMatch.mentorProfile.user',
            ])
            ->orderBy('scheduled_at')
            ->get();
    }

    public function matchHasActiveBooking(int $matchId): bool
    {
        return $this->model
            ->newQuery()
            ->where('peer_learning_match_id', $matchId)
            ->whereIn('status', ['pending', 'confirmed'])
            ->exists();
    }

    public function countConfirmedOnSession(
        int $mentorPostId,
        string $scheduledAt,
        int $durationMinutes,
        string $mode
    ): int {
        // Parse the scheduled_at to compare
        $scheduled = CarbonImmutable::parse($scheduledAt, 'UTC');

        return $this->model
            ->newQuery()
            ->whereHas(
                'peerLearningMatch',
                fn ($query) => $query->where('mentor_post_id', $mentorPostId)
            )
            ->where('status', 'confirmed')
            ->where('duration_minutes', $durationMinutes)
            ->where('mode', $mode)
            ->whereRaw('scheduled_at = ?', [$scheduled->format('Y-m-d H:i:s')])
            ->count();
    }

    public function hasLearnerBookingConflict(
        int $learnerId,
        string $scheduledAt,
        int $durationMinutes,
        ?int $excludeBookingId = null
    ): bool {
        $scheduled = CarbonImmutable::parse($scheduledAt, 'UTC');
        $end = $scheduled->addMinutes($durationMinutes);

        return $this->model
            ->newQuery()
            ->whereIn('status', ['pending', 'confirmed'])
            // A user may be a learner in this booking and a mentor in another
            // one. Both roles are the same person's calendar, so both must be
            // considered. The mentor-role group-session exception does not
            // apply here: a learner cannot attend while teaching.
            ->where(function ($query) use ($learnerId) {
                $query->whereHas(
                    'peerLearningMatch.peerLearningRequest',
                    fn ($inner) => $inner->where('learner_id', $learnerId)
                )->orWhereHas(
                    'peerLearningMatch.mentorProfile',
                    fn ($inner) => $inner->where('user_id', $learnerId)
                );
            })
            ->when($excludeBookingId !== null, fn ($query) => $query->where('id', '!=', $excludeBookingId))
            ->where(function ($query) use ($scheduled, $end) {
                // Overlap: existing.start < new.end AND existing.end > new.start
                $driver = DB::connection()->getDriverName();
                $endExpr = $driver === 'sqlite'
                    ? "datetime(scheduled_at, '+' || duration_minutes || ' minutes')"
                    : 'DATE_ADD(scheduled_at, INTERVAL duration_minutes MINUTE)';
                $query->whereRaw('scheduled_at < ?', [$end->format('Y-m-d H:i:s')])
                    ->whereRaw($endExpr.' > ?', [$scheduled->format('Y-m-d H:i:s')]);
            })
            ->exists();
    }

    public function hasMentorBookingConflict(
        int $mentorUserId,
        int $mentorPostId,
        string $scheduledAt,
        int $durationMinutes,
        string $mode,
        ?string $locationOrLink,
        ?int $excludeBookingId = null
    ): bool {
        $scheduled = CarbonImmutable::parse($scheduledAt, 'UTC');
        $end = $scheduled->addMinutes($durationMinutes);

        return $this->model
            ->newQuery()
            ->whereIn('status', ['pending', 'confirmed'])
            ->when($excludeBookingId !== null, fn ($query) => $query->where('id', '!=', $excludeBookingId))
            ->where(function ($query) use ($scheduled, $end) {
                // Overlap: existing.start < new.end AND existing.end > new.start
                $driver = DB::connection()->getDriverName();
                $endExpr = $driver === 'sqlite'
                    ? "datetime(scheduled_at, '+' || duration_minutes || ' minutes')"
                    : 'DATE_ADD(scheduled_at, INTERVAL duration_minutes MINUTE)';
                $query->whereRaw('scheduled_at < ?', [$end->format('Y-m-d H:i:s')])
                    ->whereRaw($endExpr.' > ?', [$scheduled->format('Y-m-d H:i:s')]);
            })
            ->where(function ($query) use (
                $mentorUserId,
                $mentorPostId,
                $scheduled,
                $durationMinutes,
                $mode,
                $locationOrLink
            ) {
                // Mentor-role sessions only conflict when they are not the same
                // genuine group session (post, time, duration, mode, location).
                $query->where(function ($mentorRole) use (
                    $mentorUserId,
                    $mentorPostId,
                    $scheduled,
                    $durationMinutes,
                    $mode,
                    $locationOrLink
                ) {
                    $mentorRole->whereHas(
                        'peerLearningMatch.mentorProfile',
                        fn ($inner) => $inner->where('user_id', $mentorUserId)
                    )->where(function ($session) use (
                        $mentorPostId,
                        $scheduled,
                        $durationMinutes,
                        $mode,
                        $locationOrLink
                    ) {
                        $session->where('scheduled_at', '!=', $scheduled->format('Y-m-d H:i:s'))
                            ->orWhere('duration_minutes', '!=', $durationMinutes)
                            ->orWhere('mode', '!=', $mode)
                            ->orWhere('location_or_link', '!=', $locationOrLink)
                            ->orWhereHas(
                                'peerLearningMatch',
                                fn ($match) => $match->where('mentor_post_id', '!=', $mentorPostId)
                            );
                    });
                })->orWhereHas(
                    // The same user may be a learner elsewhere. Any overlapping
                    // booking in that role is a real conflict.
                    'peerLearningMatch.peerLearningRequest',
                    fn ($inner) => $inner->where('learner_id', $mentorUserId)
                );
            })
            ->exists();
    }

    public function acceptedMatchesWithoutActiveBooking(int $mentorPostId): Collection
    {
        return PeerLearningMatch::query()
            ->where('mentor_post_id', $mentorPostId)
            ->where('status', 'accepted')
            // A learner awaiting reconfirmation is not a scheduling candidate.
            ->whereHas(
                'mentorPost',
                fn ($query) => $query->whereColumn(
                    'mentor_posts.arrangement_version',
                    '<=',
                    'peer_learning_matches.confirmed_arrangement_version'
                )
            )
            ->whereDoesntHave(
                'mentoringBookings',
                fn ($query) => $query->whereIn('status', ['pending', 'confirmed'])
            )
            ->with([
                'peerLearningRequest.learner',
                'mentorPost',
                'mentorProfile.user',
            ])
            ->get();
    }

    /**
     * Confirmed bookings whose session has already ended, in bounded batches.
     *
     * The session-end predicate is applied in SQL rather than after the LIMIT.
     * Filtering after the limit would let long-running sessions at the front of
     * the id order permanently starve eligible bookings behind them.
     *
     * `scheduled_at` is stored as UTC wall-clock text, so
     * `scheduled_at + duration_minutes` can be compared against the UTC instant
     * entirely in the database.
     *
     * @return Collection<int, MentoringBooking>
     */
    public function confirmedBookingsEndedBefore(
        CarbonImmutable $nowUtc,
        int $limit = 100
    ): Collection {
        $driver = DB::connection()->getDriverName();

        // Only the explicit UTC text is ever generated here; no user input is
        // interpolated into the raw expression.
        $now = $nowUtc->format('Y-m-d H:i:s');

        $endExpr = $driver === 'sqlite'
            ? "datetime(scheduled_at, '+' || duration_minutes || ' minutes')"
            : 'DATE_ADD(scheduled_at, INTERVAL duration_minutes MINUTE)';

        return $this->model
            ->newQuery()
            ->where('status', 'confirmed')
            ->whereRaw($endExpr.' <= ?', [$now])
            // Only rows whose match is still accepted can ever be completed.
            // Leaving inconsistent confirmed/non-accepted rows in the candidate
            // set would let them occupy a batch slot on every run and starve
            // genuinely eligible bookings behind them.
            ->whereHas(
                'peerLearningMatch',
                fn ($query) => $query->where('status', 'accepted')
            )
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The instant a booking's session ends.
     */
    public function sessionHasEnded(MentoringBooking $booking, CarbonImmutable $nowUtc): bool
    {
        $start = CarbonImmutable::parse(
            (string) $booking->getRawOriginal('scheduled_at'),
            'UTC'
        );

        return $start->addMinutes((int) $booking->duration_minutes) <= $nowUtc;
    }
}
