<?php

namespace App\Repositories\Eloquent\Mentor;

use App\Models\Availability;
use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Repositories\Contracts\Mentor\MentorPostRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class MentorPostRepository implements MentorPostRepositoryInterface
{
    public function __construct(
        protected MentorPost $model,
        protected PeerLearningMatchRepositoryInterface $matches
    ) {}

    public function findProfileForUser(int $userId, bool $lock = false): MentorProfile
    {
        $query = MentorProfile::query()->where('user_id', $userId);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    public function listForProfile(int $profileId, array $filters = []): Collection
    {
        $posts = $this->model
            ->newQuery()
            ->where('mentor_profile_id', $profileId)
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $term = "%{$search}%";

                    $searchQuery
                        ->where('title', 'like', $term)
                        ->orWhere('description', 'like', $term)
                        ->orWhereHas('customTopic', fn (Builder $topicQuery) =>
                            $topicQuery->where('title', 'like', $term)
                        )
                        ->orWhereHas('customTopics', fn (Builder $topicQuery) =>
                            $topicQuery->where('title', 'like', $term)
                        )
                        ->orWhereHas('subjectOffering.subject', fn (Builder $subjectQuery) =>
                            $subjectQuery->where('subject_name', 'like', $term)
                        );
                });
            })
            ->when($filters['teaching_mode'] ?? null, function (Builder $query, string $mode): void {
                $query->where('teaching_mode', $mode);
            })
            ->when($filters['status'] ?? null, function (Builder $query, string $status): void {
                $query->where('status', $status);
            })
            ->when($filters['topic_type'] ?? null, function (Builder $query, string $topicType): void {
                $topicType === 'official'
                    ? $query->whereNotNull('subject_offering_id')
                    : $query->whereNull('subject_offering_id');
            })
            ->when($filters['academic_year_id'] ?? null, function (Builder $query, int|string $academicYearId): void {
                $query->whereHas('subjectOffering', fn (Builder $offeringQuery) =>
                    $offeringQuery->where('academic_year_id', $academicYearId)
                );
            })
            ->when($filters['year_level_id'] ?? null, function (Builder $query, int|string $yearLevelId): void {
                $query->whereHas('subjectOffering', fn (Builder $offeringQuery) =>
                    $offeringQuery->where('year_level_id', $yearLevelId)
                );
            })
            ->with([
                'subjectOffering.subject',
                'customTopic',
                'customTopics',
                'campusLocation',
                'availabilities' => fn ($query) => $query->orderBy('start_date')
                    ->orderBy('start_time')
                    ->orderBy('id'),
            ])
            ->withExists([
                'peerLearningMatches as has_active_topic_commitments' => fn (Builder $query) => $query
                    ->whereIn('status', array_unique([
                        ...PeerLearningMatch::CONFIRMABLE_STATUSES,
                        ...PeerLearningMatch::OCCUPYING_STATUSES,
                    ])),
                'peerLearningMatches as has_learner_history',
                'availabilities as has_availability_requests' => fn (Builder $query) => $query
                    ->whereHas('learningRequests'),
            ])
            ->withCount([
                'peerLearningMatches as unresolved_pending_matches_count' => fn (Builder $query) => $query
                    ->where('status', 'pending'),
                'peerLearningMatches as unresolved_accepted_matches_count' => fn (Builder $query) => $query
                    ->where('status', 'accepted'),
            ])
            ->when(
                Schema::hasTable('mentoring_bookings'),
                fn (Builder $query) => $query->withExists([
                    'peerLearningMatches as has_active_bookings' => fn (Builder $relation) => $relation
                        ->whereHas(
                            'mentoringBookings',
                            fn (Builder $booking) => $booking
                                ->whereIn('status', ['pending', 'confirmed'])
                        ),
                ])->withCount([
                    'peerLearningMatches as awaiting_session_learners_count' => fn (Builder $relation) => $relation
                        ->where('status', 'accepted')
                        ->whereDoesntHave(
                            'mentoringBookings',
                            fn (Builder $booking) => $booking
                                ->whereIn('status', ['pending', 'confirmed'])
                        ),
                    'peerLearningMatches as unresolved_pending_bookings_count' => fn (Builder $relation) => $relation
                        ->whereHas(
                            'mentoringBookings',
                            fn (Builder $booking) => $booking->where('status', 'pending')
                        ),
                    'peerLearningMatches as unresolved_confirmed_bookings_count' => fn (Builder $relation) => $relation
                        ->whereHas(
                            'mentoringBookings',
                            fn (Builder $booking) => $booking->where('status', 'confirmed')
                        ),
                ])
            )
            ->latest('id')
            ->get();

        $occupiedCounts = $this->matches->occupiedParticipantCounts($posts->modelKeys());

        $posts->each(function (MentorPost $post) use ($occupiedCounts): void {
            $post->setAttribute(
                'occupied_participants_count',
                $occupiedCounts[$post->id] ?? 0
            );
        });

        return $posts;
    }

    public function createForProfile(int $profileId, array $data): MentorPost
    {
        $post = $this->model->newQuery()->create(array_merge($data, [
            'mentor_profile_id' => $profileId,
            'status' => 'draft',
        ]));

        return $post;
    }

    public function findOwnedPost(int $profileId, int $postId): MentorPost
    {
        return $this->model
            ->newQuery()
            ->where('mentor_profile_id', $profileId)
            ->whereKey($postId)
            ->firstOrFail();
    }

    public function findOwnedPostForUpdate(int $userId, int $postId): MentorPost
    {
        return $this->model
            ->newQuery()
            ->whereKey($postId)
            ->whereHas('mentorProfile', fn ($query) => $query->where('user_id', $userId))
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function update(MentorPost $post, array $data): MentorPost
    {
        $post->fill($data);
        $post->save();

        return $post;
    }

    public function syncCustomTopics(MentorPost $post, array $topicIds): void
    {
        $post->customTopics()->sync(array_values(array_unique(array_map('intval', $topicIds))));
    }

    public function syncAvailabilitySlots(
        MentorPost $post,
        int $profileId,
        array $slots
    ): void {
        // Serialize with Request Mentor submissions, which lock the same post
        // row before reading its availability windows. This keeps the
        // commitment check and the slot rewrite in one critical section.
        MentorPost::query()->whereKey($post->id)->lockForUpdate()->first();

        $existing = $post->availabilities()->lockForUpdate()->get()->keyBy('id');

        // Checkpoint C: changing the availability while learners are still
        // deciding is allowed, but it must not move a window out from under a
        // session that has ALREADY been proposed or confirmed. Those bookings
        // carry their own scheduled_at/duration/mode, yet silently relocating
        // the window a learner is attending would still break their agreement,
        // and this endpoint must never rewrite a booking.
        //
        // So: pending and accepted matches alone no longer block the edit (they
        // are asked to reconfirm instead), but an ACTIVE booking does.
        if ($this->slotSetChanged($existing, $slots) && $this->postHasActiveBookings($post)) {
            throw ValidationException::withMessages([
                'availability_slots' => 'Availability cannot be changed while this mentor post has a proposed or confirmed booking. '
                    .'Resolve that booking first, then update the availability.',
            ]);
        }

        $retainedIds = [];

        foreach ($slots as $index => $attributes) {
            $slotId = $attributes['id'] ?? null;
            unset($attributes['id']);

            if ($slotId !== null) {
                $slot = $existing->get((int) $slotId);

                if (! $slot instanceof Availability) {
                    throw ValidationException::withMessages([
                        "availability_slots.{$index}.id" => 'The selected availability slot does not belong to this post.',
                    ]);
                }

                $retainedIds[] = $slot->id;
                $changed = $this->slotValues($slot->only([
                    'start_date',
                    'end_date',
                    'start_time',
                    'end_time',
                ])) !== $this->slotValues($attributes);

                if ($changed && $this->slotIsReferenced($slot)) {
                    // `availability` has no history table, so rewriting this row
                    // in place would destroy the exact window the referencing
                    // requests were matched against. Detach a copy of the
                    // current window and repoint those requests before the live
                    // row moves; the clone stores real historical data and makes
                    // no claim about learner consent.
                    $this->captureSlotHistory($slot);
                }

                $slot->fill($attributes);
                $slot->save();

                continue;
            }

            $post->availabilities()->create(array_merge($attributes, [
                'mentor_profile_id' => $profileId,
                'is_default' => false,
                'day_of_week' => null,
            ]));
        }

        $omitted = $existing->except($retainedIds);

        foreach ($omitted as $slot) {
            // Never delete a referenced slot: the foreign key is nullOnDelete,
            // so removal would erase the historical availability link. The
            // mentor can still move the window with an in-place update.
            if ($this->slotIsReferenced($slot)) {
                throw ValidationException::withMessages([
                    'availability_slots' => 'A slot that a learning request refers to cannot be removed. '
                        .'Change its dates or times instead, so the request history stays intact.',
                ]);
            }
        }

        foreach ($omitted as $slot) {
            $slot->delete();
        }
    }

    public function reload(MentorPost $post): MentorPost
    {
        $post = $post->refresh()
            ->load([
                'subjectOffering.subject',
                'customTopic',
                'customTopics',
                'campusLocation',
                'availabilities' => fn ($query) => $query->orderBy('start_date')
                    ->orderBy('start_time')
                    ->orderBy('id'),
            ])
            ->loadExists([
                'peerLearningMatches as has_active_topic_commitments' => fn (Builder $query) => $query
                    ->whereIn('status', array_unique([
                        ...PeerLearningMatch::CONFIRMABLE_STATUSES,
                        ...PeerLearningMatch::OCCUPYING_STATUSES,
                    ])),
                'peerLearningMatches as has_learner_history',
                'availabilities as has_availability_requests' => fn (Builder $query) => $query
                    ->whereHas('learningRequests'),
            ])
            ->loadCount([
                'peerLearningMatches as unresolved_pending_matches_count' => fn (Builder $query) => $query
                    ->where('status', 'pending'),
                'peerLearningMatches as unresolved_accepted_matches_count' => fn (Builder $query) => $query
                    ->where('status', 'accepted'),
            ]);

        if (Schema::hasTable('mentoring_bookings')) {
            $post->loadExists([
                'peerLearningMatches as has_active_bookings' => fn (Builder $query) => $query
                    ->whereHas(
                        'mentoringBookings',
                        fn (Builder $booking) => $booking
                            ->whereIn('status', ['pending', 'confirmed'])
                    ),
            ]);

            $post->loadCount([
                'peerLearningMatches as awaiting_session_learners_count' => fn (Builder $relation) => $relation
                    ->where('status', 'accepted')
                    ->whereDoesntHave(
                        'mentoringBookings',
                        fn (Builder $booking) => $booking
                            ->whereIn('status', ['pending', 'confirmed'])
                    ),
                'peerLearningMatches as unresolved_pending_bookings_count' => fn (Builder $query) => $query
                    ->whereHas(
                        'mentoringBookings',
                        fn (Builder $booking) => $booking->where('status', 'pending')
                    ),
                'peerLearningMatches as unresolved_confirmed_bookings_count' => fn (Builder $query) => $query
                    ->whereHas(
                        'mentoringBookings',
                        fn (Builder $booking) => $booking->where('status', 'confirmed')
                    ),
            ]);
        }

        return $post;
    }

    /**
     * The counts that decide whether a post may be archived.
     *
     * Only unresolved commitments count: pending/accepted matches and
     * pending/confirmed bookings. Completed, rejected and cancelled history is
     * deliberately excluded, and occupied capacity is NOT used as a proxy
     * because completed matches intentionally keep their seat.
     *
     * @return array{pending_matches: int, accepted_matches: int, pending_bookings: int, confirmed_bookings: int}
     */
    public function unresolvedCommitments(int $postId): array
    {
        $counts = [
            'pending_matches' => 0,
            'accepted_matches' => 0,
            'pending_bookings' => 0,
            'confirmed_bookings' => 0,
        ];

        if (! Schema::hasTable('peer_learning_matches')) {
            return $counts;
        }

        $matchCounts = DB::table('peer_learning_matches')
            ->where('mentor_post_id', $postId)
            ->whereIn('status', ['pending', 'accepted'])
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) as aggregate')
            ->pluck('aggregate', 'status');

        $counts['pending_matches'] = (int) ($matchCounts['pending'] ?? 0);
        $counts['accepted_matches'] = (int) ($matchCounts['accepted'] ?? 0);

        if (! Schema::hasTable('mentoring_bookings')) {
            return $counts;
        }

        $bookingCounts = DB::table('mentoring_bookings as bookings')
            ->join(
                'peer_learning_matches as matches',
                'matches.id',
                '=',
                'bookings.peer_learning_match_id'
            )
            ->where('matches.mentor_post_id', $postId)
            ->whereIn('bookings.status', ['pending', 'confirmed'])
            ->groupBy('bookings.status')
            ->selectRaw('bookings.status as status, COUNT(*) as aggregate')
            ->pluck('aggregate', 'status');

        $counts['pending_bookings'] = (int) ($bookingCounts['pending'] ?? 0);
        $counts['confirmed_bookings'] = (int) ($bookingCounts['confirmed'] ?? 0);

        // Accepted learners who already have a pending or confirmed booking
        // are counted in the booking totals, not as awaiting a session.
        $awaitingCount = DB::table('peer_learning_matches as matches')
            ->where('matches.mentor_post_id', $postId)
            ->where('matches.status', 'accepted')
            ->whereNotExists(function ($booking): void {
                $booking->selectRaw('1')
                    ->from('mentoring_bookings as active_bookings')
                    ->whereColumn('active_bookings.peer_learning_match_id', 'matches.id')
                    ->whereIn('active_bookings.status', ['pending', 'confirmed']);
            })
            ->count();

        $counts['accepted_matches'] = (int) $awaitingCount;

        return $counts;
    }

    /**
     * Before a referenced slot is rewritten, detach the window it currently
     * holds into an unreferenced history row and point the existing requests at
     * that copy.
     *
     * `availability` has no history table, so rewriting the live row would
     * otherwise destroy the exact window those requests were matched against.
     * Cloning is honest: it stores data that really existed at edit time and
     * makes no claim about learner consent. The live row is then free to move.
     */
    private function captureSlotHistory(Availability $slot): void
    {
        if (! Schema::hasColumn('peer_learning_requests', 'availability_id')) {
            return;
        }

        $requestIds = PeerLearningRequest::query()
            ->where('availability_id', $slot->id)
            ->lockForUpdate()
            ->pluck('id');

        if ($requestIds->isEmpty()) {
            return;
        }

        $history = $slot->replicate([
            'mentor_post_id',
            'is_default',
            'day_of_week',
        ]);

        // Detached from the post so it is never offered as an editable slot.
        $history->mentor_post_id = null;
        $history->is_default = false;
        $history->day_of_week = null;
        $history->save();

        PeerLearningRequest::query()
            ->whereIn('id', $requestIds)
            ->update(['availability_id' => $history->id]);
    }

    /**
     * A post with an already proposed or confirmed booking. Changing its
     * availability would silently invalidate that session, so the edit is
     * refused rather than rewriting the booking.
     */
    private function postHasActiveBookings(MentorPost $post): bool
    {
        if (! Schema::hasTable('mentoring_bookings')) {
            return false;
        }

        if (! Schema::hasColumn('peer_learning_matches', 'mentor_post_id')) {
            return false;
        }

        return DB::table('mentoring_bookings as bookings')
            ->join(
                'peer_learning_matches as matches',
                'matches.id',
                '=',
                'bookings.peer_learning_match_id'
            )
            ->where('matches.mentor_post_id', $post->id)
            ->whereIn('bookings.status', ['pending', 'confirmed'])
            ->exists();
    }

    /**
     * A post with pending or accepted matches is an active commitment. Its
     * availability must stay stable so learners keep the windows they were
     * matched against. Pending and confirmed bookings are protected too.
     */
    private function postHasActiveCommitments(MentorPost $post): bool
    {
        if (! Schema::hasTable('peer_learning_matches')) {
            return false;
        }

        $hasPostColumn = Schema::hasColumn('peer_learning_matches', 'mentor_post_id');

        if ($hasPostColumn) {
            $hasActiveMatch = DB::table('peer_learning_matches')
                ->where('mentor_post_id', $post->id)
                ->whereIn('status', ['pending', 'accepted'])
                ->exists();

            if ($hasActiveMatch) {
                return true;
            }
        }

        if (! $hasPostColumn || ! Schema::hasTable('mentoring_bookings')) {
            return false;
        }

        return DB::table('mentoring_bookings as bookings')
            ->join(
                'peer_learning_matches as matches',
                'matches.id',
                '=',
                'bookings.peer_learning_match_id'
            )
            ->where('matches.mentor_post_id', $post->id)
            ->whereIn('bookings.status', ['pending', 'confirmed'])
            ->exists();
    }

    /**
     * @param  Collection<int, Availability>  $existing
     */
    private function slotSetChanged(Collection $existing, array $slots): bool
    {
        if (count($slots) !== $existing->count()) {
            return true;
        }

        $retainedIds = [];

        foreach ($slots as $attributes) {
            $slotId = $attributes['id'] ?? null;

            if ($slotId === null) {
                return true;
            }

            $slot = $existing->get((int) $slotId);

            if (! $slot instanceof Availability) {
                return true;
            }

            $retainedIds[] = (int) $slotId;

            if ($this->slotValues($slot->only([
                'start_date',
                'end_date',
                'start_time',
                'end_time',
            ])) !== $this->slotValues($attributes)) {
                return true;
            }
        }

        return count(array_unique($retainedIds)) !== $existing->count();
    }

    private function slotIsReferenced(Availability $slot): bool
    {
        if (! Schema::hasColumn('peer_learning_requests', 'availability_id')) {
            return false;
        }

        return PeerLearningRequest::query()
            ->where('availability_id', $slot->id)
            ->exists();
    }

    private function slotValues(array $attributes): array
    {
        return [
            'start_date' => substr((string) ($attributes['start_date'] ?? ''), 0, 10),
            'end_date' => substr((string) ($attributes['end_date'] ?? ''), 0, 10),
            'start_time' => substr((string) ($attributes['start_time'] ?? ''), 0, 5),
            'end_time' => substr((string) ($attributes['end_time'] ?? ''), 0, 5),
        ];
    }
}
