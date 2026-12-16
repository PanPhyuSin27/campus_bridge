<?php

namespace App\Repositories\Eloquent\PeerLearning;

use App\Models\MentorPost;
use App\Models\MentoringBooking;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Models\User;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class PeerLearningMatchRepository implements PeerLearningMatchRepositoryInterface
{
    public function __construct(
        protected PeerLearningMatch $model
    ) {}

    public function lockLearner(int $learnerId): void
    {
        User::query()
            ->whereKey($learnerId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function findRequestForUpdate(
        int $learnerId,
        int $requestId
    ): PeerLearningRequest {
        return PeerLearningRequest::query()
            ->where('learner_id', $learnerId)
            ->whereKey($requestId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function findPostWithRelations(int $postId): MentorPost
    {
        // Lock after the learner row, matching the mentor edit flow which locks
        // the post before touching its availability slots. This prevents a
        // mentor edit from changing the windows while a request is validated.
        return MentorPost::query()
            ->with([
                'mentorProfile.user',
                'subjectOffering',
                'customTopic',
                'customTopics',
                'availabilities',
            ])
            ->lockForUpdate()
            ->findOrFail($postId);
    }

    public function findDuplicate(
        int $requestId,
        int $postId
    ): ?PeerLearningMatch {
        return $this->model
            ->newQuery()
            ->where('peer_learning_request_id', $requestId)
            ->where('mentor_post_id', $postId)
            ->first();
    }

    public function lockMentorPost(int $postId): MentorPost
    {
        // Lock ordering: learner row -> request row -> mentor post row. The
        // mentor post is the shared synchronization point for capacity, so
        // concurrent acceptances serialize on this row and each reads the
        // occupied count after the previous one committed.
        return MentorPost::query()
            ->whereKey($postId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function learnerHasActiveMatchOnPost(int $learnerId, int $postId): bool
    {
        return $this->learnerMatchStatusOnPost($learnerId, $postId) !== null;
    }

    public function learnerMatchStatusOnPost(int $learnerId, int $postId, ?int $requestId = null): ?string
    {
        $matches = $this->model
            ->newQuery()
            ->where('mentor_post_id', $postId)
            ->whereHas(
                'peerLearningRequest',
                fn ($query) => $query->where('learner_id', $learnerId)
            );

        $activeStatus = (clone $matches)->whereIn('status', ['pending', 'accepted', 'completed'])->value('status');

        // A Learning Request can only match a post once, even after rejection or cancellation.
        return $activeStatus ?? ($requestId === null
            ? null
            : $matches->where('peer_learning_request_id', $requestId)->value('status'));
    }

    public function occupiedParticipantCount(int $postId, bool $forUpdate = false): int
    {
        // Count distinct learners: one learner never occupies two seats on the
        // same post, matching the set-based recommendation count exactly.
        return $this->occupyingParticipantCountQuery($postId, $forUpdate)
            ->count('requests.learner_id');
    }

    public function occupiedParticipantCounts(array $postIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $postIds)));

        if ($ids === []) {
            return [];
        }

        return $this->model
            ->newQuery()
            ->from('peer_learning_matches as matches')
            ->join(
                'peer_learning_requests as requests',
                'requests.id',
                '=',
                'matches.peer_learning_request_id'
            )
            ->whereIn('matches.mentor_post_id', $ids)
            ->whereIn('matches.status', PeerLearningMatch::OCCUPYING_STATUSES)
            ->groupBy('matches.mentor_post_id')
            ->selectRaw(
                'matches.mentor_post_id as mentor_post_id, '
                .'COUNT(DISTINCT requests.learner_id) as occupied_count'
            )
            ->pluck('occupied_count', 'mentor_post_id')
            ->mapWithKeys(fn ($count, $postId): array => [(int) $postId => (int) $count])
            ->all();
    }

    /**
     * A learner occupies a seat once per post, even if several of their
     * learning requests were accepted onto the same post. Distinguishing by
     * learner_id keeps the count aligned with "participants per post".
     *
     * Under MySQL REPEATABLE READ a plain SELECT reads the transaction snapshot
     * taken at the first read, so a concurrent acceptance committed after that
     * point would be invisible and two learners could both claim the last seat.
     * $forUpdate adds LOCK IN SHARE MODE to the underlying parent rows, which
     * forces a read of the latest committed version. We intentionally do NOT
     * lock the matched rows: they may include rows another acceptance is
     * currently holding, and locking them would introduce deadlocks between
     * sibling match sets. The mentor post FOR UPDATE lock, taken first, already
     * serializes every capacity reader for this post.
     */
    private function occupyingParticipantCountQuery(
        int $postId,
        bool $forUpdate = false
    ): \Illuminate\Database\Eloquent\Builder {
        return $this->model
            ->newQuery()
            ->from('peer_learning_matches as matches')
            ->join(
                'peer_learning_requests as requests',
                'requests.id',
                '=',
                'matches.peer_learning_request_id'
            )
            ->where('matches.mentor_post_id', $postId)
            ->whereIn('matches.status', PeerLearningMatch::OCCUPYING_STATUSES)
            ->when($forUpdate, fn ($query) => $query->lock('for share'))
            ->select('requests.learner_id')
            ->distinct();
    }

    public function matchedPostIdsForRequest(int $requestId): array
    {
        return $this->model
            ->newQuery()
            ->where('peer_learning_request_id', $requestId)
            ->whereNotNull('mentor_post_id')
            ->pluck('mentor_post_id')
            ->map(fn ($postId): int => (int) $postId)
            ->all();
    }

    public function activeMatchesForLearner(int $learnerId): Collection
    {
        return $this->model
            ->newQuery()
            ->whereIn('status', ['pending', 'accepted'])
            ->whereNotNull('mentor_post_id')
            ->whereHas(
                'peerLearningRequest',
                fn ($query) => $query->where('learner_id', $learnerId)
            )
            ->with(['mentorPost.availabilities'])
            ->get();
    }

    /** @param array<string, int|string|null> $filters
     *  @return Collection<int, PeerLearningMatch>
     */
    public function learnerMatchesForLearner(int $learnerId, array $filters = []): Collection
    {
        return $this->model
            ->newQuery()
            ->whereHas(
                'peerLearningRequest',
                fn (Builder $query) => $query->where('learner_id', $learnerId)
            )
            ->whereIn('status', ['pending', 'accepted', 'completed'])
            ->when(
                $filters['status'] ?? null,
                fn (Builder $query, string $status) => $query->where('status', $status)
            )
            ->when($filters['topic_type'] ?? null, function (Builder $query, string $topicType): void {
                if ($topicType === 'custom') {
                    $query->where(function (Builder $customQuery): void {
                        $customQuery->whereHas(
                            'peerLearningRequest',
                            fn (Builder $request) => $request->whereNotNull('custom_topic_id')
                        )->orWhereHas('mentorPost.customTopics');
                    });
                } else {
                    $query->whereHas('peerLearningRequest', function (Builder $request): void {
                        $request->whereNotNull('subject_offering_id');
                    });
                }
            })
            ->when($filters['academic_year_id'] ?? null, function (Builder $query, int|string $yearId): void {
                $query->whereHas(
                    'peerLearningRequest.subjectOffering',
                    fn (Builder $offering) => $offering->where('academic_year_id', $yearId)
                );
            })
            ->when($filters['year_level_id'] ?? null, function (Builder $query, int|string $levelId): void {
                $query->whereHas(
                    'peerLearningRequest.subjectOffering',
                    fn (Builder $offering) => $offering->where('year_level_id', $levelId)
                );
            })
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $term = '%'.$search.'%';

                $query->where(function (Builder $searchQuery) use ($term): void {
                    $searchQuery
                        ->whereHas(
                            'mentorProfile.user',
                            fn (Builder $mentor) => $mentor->where('name', 'like', $term)
                        )
                        ->orWhereHas(
                            'mentorPost',
                            fn (Builder $post) => $post->where('title', 'like', $term)
                        )
                        ->orWhereHas('mentorPost.customTopics', function (Builder $topic) use ($term): void {
                            $topic->where('title', 'like', $term);
                        })
                        ->orWhereHas('peerLearningRequest', function (Builder $request) use ($term): void {
                            $request
                                ->where('title', 'like', $term)
                                ->orWhereHas(
                                    'customTopic',
                                    fn (Builder $topic) => $topic->where('title', 'like', $term)
                                )
                                ->orWhereHas('subjectOffering.subject', function (Builder $subject) use ($term): void {
                                    $subject->where('subject_name', 'like', $term)
                                        ->orWhere('subject_code', 'like', $term);
                                });
                        });
                });
            })
            ->with([
                'mentorPost',
                'mentorProfile.user.studentProfile',
                'peerLearningRequest.customTopic',
                'peerLearningRequest.subjectOffering.subject',
                'mentoringBookings',
            ])
            ->latest()
            ->get();
    }

    public function activeBookingsForLearner(int $learnerId): Collection
    {
        return MentoringBooking::query()
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereHas(
                'peerLearningMatch.peerLearningRequest',
                fn ($query) => $query->where('learner_id', $learnerId)
            )
            ->get();
    }

    public function incomingForMentor(int $mentorUserId): Collection
    {
        return $this->model
            ->newQuery()
            ->where('status', 'pending')
            ->whereHas(
                'mentorPost.mentorProfile',
                fn ($query) => $query->where('user_id', $mentorUserId)
            )
            ->with([
                'mentorPost.customTopic',
                'mentorPost.customTopics',
                'mentorPost.subjectOffering.subject',
                'peerLearningRequest.learner',
                'peerLearningRequest.subjectOffering.subject',
                'peerLearningRequest.customTopic',
            ])
            ->latest()
            ->get();
    }

    public function create(array $data): PeerLearningMatch
    {
        return $this->model->newQuery()->create($data);
    }

    public function loadForResponse(PeerLearningMatch $match): PeerLearningMatch
    {
        return $match->load([
            'peerLearningRequest.customTopic',
            'peerLearningRequest.subjectOffering.subject',
            'mentorProfile.user',
            'mentorPost.customTopic',
            'mentorPost.customTopics',
            'mentorPost.subjectOffering.subject',
        ]);
    }
}
