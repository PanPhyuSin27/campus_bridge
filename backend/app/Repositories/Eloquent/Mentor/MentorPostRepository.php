<?php

namespace App\Repositories\Eloquent\Mentor;

use App\Models\Availability;
use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Repositories\Contracts\Mentor\MentorPostRepositoryInterface;
use App\Services\Mentor\AvailabilityWindow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class MentorPostRepository implements MentorPostRepositoryInterface
{
    public function __construct(
        protected MentorPost $model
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
        return $this->model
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
            ->latest('id')
            ->get();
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

        if ($this->slotSetChanged($existing, $slots) && $this->postHasActiveCommitments($post)) {
            throw ValidationException::withMessages([
                'availability_slots' => 'Availability cannot be changed while this mentor post has pending or accepted mentor requests or active bookings.',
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

                if ($changed && $this->slotHasLearningRequests($slot)) {
                    throw ValidationException::withMessages([
                        "availability_slots.{$index}.id" => 'A slot referenced by a learning request cannot be changed.',
                    ]);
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
            if ($this->slotHasLearningRequests($slot)) {
                throw ValidationException::withMessages([
                    'availability_slots' => 'A slot referenced by a learning request cannot be removed.',
                ]);
            }
        }

        foreach ($omitted as $slot) {
            $slot->delete();
        }
    }

    public function reload(MentorPost $post): MentorPost
    {
        return $post->refresh()->load([
            'subjectOffering.subject',
            'customTopic',
            'customTopics',
            'campusLocation',
            'availabilities' => fn ($query) => $query->orderBy('start_date')
                ->orderBy('start_time')
                ->orderBy('id'),
        ]);
    }

    public function pauseExpiredPublishedPosts(CarbonImmutable $now): int
    {
        $pausedCount = 0;

        $this->model
            ->newQuery()
            ->where('status', 'published')
            ->whereDoesntHave(
                'availabilities',
                fn (Builder $query) => AvailabilityWindow::constrainUsable($query, $now)
            )
            ->select('id')
            ->chunkById(100, function (Collection $posts) use ($now, &$pausedCount): void {
                foreach ($posts as $candidate) {
                    $paused = DB::transaction(function () use ($candidate, $now): bool {
                        $post = $this->model
                            ->newQuery()
                            ->whereKey($candidate->id)
                            ->lockForUpdate()
                            ->first();

                        if ($post === null || $post->status !== 'published') {
                            return false;
                        }

                        $usableAvailabilityQuery = Availability::query()
                            ->where('mentor_post_id', $post->id);
                        AvailabilityWindow::constrainUsable($usableAvailabilityQuery, $now)
                            ->lockForUpdate();

                        if ($usableAvailabilityQuery->exists()) {
                            return false;
                        }

                        $post->status = 'paused';
                        $post->save();

                        return true;
                    });

                    $pausedCount += (int) $paused;
                }
            });

        return $pausedCount;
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
     * @param  \Illuminate\Database\Eloquent\Collection<int, Availability>  $existing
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

    private function slotHasLearningRequests(Availability $slot): bool
    {
        // The live peer_learning_requests table predates the documented
        // availability_id column. Treat the slot as unreferenced until that
        // schema drift is repaired by a separately approved forward migration.
        if (! Schema::hasColumn('peer_learning_requests', 'availability_id')) {
            return false;
        }

        return $slot->learningRequests()->exists();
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
