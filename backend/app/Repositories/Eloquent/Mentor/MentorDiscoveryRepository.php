<?php

namespace App\Repositories\Eloquent\Mentor;

use App\Models\CampusLocation;
use App\Models\CustomTopic;
use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Models\SubjectOffering;
use App\Repositories\Contracts\Mentor\MentorDiscoveryRepositoryInterface;
use App\Services\Mentor\AvailabilityWindow;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MentorDiscoveryRepository implements MentorDiscoveryRepositoryInterface
{
    private const DEFAULT_PER_PAGE = 12;

    private const FILTER_OPTION_LIMIT = 500;

    public function paginateMentors(
        array $filters = [],
        ?int $perPage = null,
        ?int $excludeUserId = null
    ): LengthAwarePaginator {
        $perPage ??= self::DEFAULT_PER_PAGE;
        $now = AvailabilityWindow::now();
        $search = trim((string) ($filters['search'] ?? ''));
        $postFilters = $filters;
        unset($postFilters['search'], $postFilters['per_page'], $postFilters['page']);

        $query = $this->eligibleMentorQuery()
            ->when(
                $excludeUserId !== null,
                fn(Builder $mentorQuery) => $mentorQuery->where('user_id', '!=', $excludeUserId)
            )
            ->whereHas('mentorPosts', function (Builder $postQuery) use ($postFilters, $now): void {
                $this->applyPublishedPostScope($postQuery, $now);
                $this->applyPostFilters($postQuery, $postFilters, $now);
            });

        if ($search !== '') {
            $query->where(function (Builder $searchQuery) use ($search, $postFilters, $now): void {
                $searchQuery
                    ->whereHas('user', function (Builder $userQuery) use ($search): void {
                        $userQuery->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('mentorPosts', function (Builder $postQuery) use ($search, $postFilters, $now): void {
                        $this->applyPublishedPostScope($postQuery, $now);
                        $this->applyPostFilters($postQuery, $postFilters, $now);
                        $this->applyPostSearch($postQuery, $search);
                    });
            });
        }

        return $query
            ->with($this->mentorRelations($now))
            ->withCount([
                'mentorPosts as published_posts_count' => fn(Builder $postQuery) => $this
                    ->applyPublishedPostScope($postQuery, $now),
            ])
            ->orderByDesc('published_posts_count')
            ->orderBy('mentor_profiles.id')
            ->paginate($perPage);
    }

    public function paginatePublishedPosts(
        array $filters = [],
        ?int $perPage = null,
        ?int $excludeUserId = null
    ): LengthAwarePaginator {
        $perPage ??= self::DEFAULT_PER_PAGE;
        $now = AvailabilityWindow::now();

        $search = trim((string) ($filters['search'] ?? ''));

        unset($filters['search'], $filters['per_page'], $filters['page']);

        $query = MentorPost::query();

        $this->applyPublishedPostScope($query, $now);

        $query->whereHas('mentorProfile', function (Builder $profileQuery) use ($excludeUserId): void {
            $this->applyEligibleMentorScope($profileQuery);

            if ($excludeUserId !== null) {
                $profileQuery->where('user_id', '!=', $excludeUserId);
            }
        });

        $this->applyPostFilters($query, $filters, $now);

        if ($search !== '') {
            $this->applyPostSearch($query, $search);
        }

        return $query
            ->addSelect([
                'occupied_participants_count' => $this->occupiedParticipantsSubquery(),
            ])
            ->with([
                'mentorProfile.user.studentProfile',
                ...$this->postRelations(),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findEligibleMentor(int $mentorProfileId): MentorProfile
    {
        $now = AvailabilityWindow::now();

        return $this->eligibleMentorQuery()
            ->whereKey($mentorProfileId)
            ->whereHas('mentorPosts', function (Builder $postQuery) use ($now): void {
                $this->applyPublishedPostScope($postQuery, $now);
            })
            ->with($this->mentorRelations($now))
            ->firstOrFail();
    }

    public function findPublishedPost(int $postId): MentorPost
    {
        $now = AvailabilityWindow::now();
        $query = MentorPost::query()->whereKey($postId);
        $this->applyPublishedPostScope($query, $now);

        return $query
            ->whereHas('mentorProfile', function (Builder $profileQuery): void {
                $this->applyEligibleMentorScope($profileQuery);
            })
            // Occupied seats as one correlated subquery: no N+1, and no
            // participant identities leak into the public payload.
            ->addSelect(['occupied_participants_count' => $this->occupiedParticipantsSubquery()])
            ->with([
                'mentorProfile.user.studentProfile',
                'mentorProfile.user.academicEnrollments' => fn ($query) => $query
                    ->with([
                        'academicYear:id,name',
                        'yearLevel:id,name',
                        'major:id,name',
                        'semester:id,name',
                    ])
                    ->orderByDesc('id'),
                ...$this->postRelations(),
            ])
            ->firstOrFail();
    }

    /**
     * Distinct learners holding an accepted or completed seat on each post.
     * Pending matches do not occupy capacity (Option B).
     */
    private function occupiedParticipantsSubquery(): \Illuminate\Database\Query\Builder
    {
        return \Illuminate\Support\Facades\DB::table('peer_learning_matches as matches')
            ->join(
                'peer_learning_requests as requests',
                'requests.id',
                '=',
                'matches.peer_learning_request_id'
            )
            ->whereColumn('matches.mentor_post_id', 'mentor_posts.id')
            ->whereIn('matches.status', \App\Models\PeerLearningMatch::OCCUPYING_STATUSES)
            ->selectRaw('COUNT(DISTINCT requests.learner_id)');
    }

    public function filterOptions(): array
    {
        $now = AvailabilityWindow::now();
        $customTopics = CustomTopic::query()
            ->whereHas('mentorPosts', function (Builder $postQuery) use ($now): void {
                $this->applyEligiblePostScope($postQuery, $now);
            })
            ->orderBy('title')
            ->orderBy('id')
            ->limit(self::FILTER_OPTION_LIMIT)
            ->get(['id', 'title', 'subtitle']);

        $subjectOfferingIds = $this->eligiblePublishedPostsQuery($now)
            ->whereNotNull('subject_offering_id')
            ->distinct()
            ->pluck('subject_offering_id');

        $subjectOfferings = SubjectOffering::query()
            ->whereIn('id', $subjectOfferingIds)
            ->with([
                'subject:id,subject_name,subject_code',
                'academicYear:id,name',
                'yearLevel:id,name',
                'major:id,name',
                'semester:id,name',
            ])
            ->orderBy('id')
            ->limit(self::FILTER_OPTION_LIMIT)
            ->get();

        $campusLocationIds = $this->eligiblePublishedPostsQuery($now)
            ->whereNotNull('campus_location_id')
            ->distinct()
            ->pluck('campus_location_id');

        $campusLocations = CampusLocation::query()
            ->where('is_active', true)
            ->whereIn('id', $campusLocationIds)
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::FILTER_OPTION_LIMIT)
            ->get(['id', 'name', 'building']);

        return [
            'custom_topics' => $customTopics->map(fn(CustomTopic $topic): array => [
                'id' => (int) $topic->id,
                'title' => $topic->title,
                'subtitle' => $topic->subtitle,
            ])->values()->all(),
            'subject_offerings' => $subjectOfferings->map(
                fn(SubjectOffering $offering): array => [
                    'id' => (int) $offering->id,
                    'subject_name' => $offering->subject?->subject_name,
                    'subject_code' => $offering->subject?->subject_code,
                    'academic_year_id' => $offering->academic_year_id === null
                        ? null
                        : (int) $offering->academic_year_id,
                    'academic_year' => $offering->academicYear?->name,
                    'year_level_id' => $offering->year_level_id === null
                        ? null
                        : (int) $offering->year_level_id,
                    'year_level' => $offering->yearLevel?->name,
                    'major' => $offering->major?->name,
                    'semester' => $offering->semester?->name,
                ]
            )->values()->all(),
            'campus_locations' => $campusLocations->map(
                fn(CampusLocation $location): array => [
                    'id' => (int) $location->id,
                    'name' => $location->name,
                    'building' => $location->building,
                ]
            )->values()->all(),
            'teaching_modes' => ['online', 'in_person', 'both'],
        ];
    }

    private function eligibleMentorQuery(): Builder
    {
        $query = MentorProfile::query();

        $this->applyEligibleMentorScope($query);

        return $query;
    }

    private function eligiblePublishedPostsQuery(CarbonImmutable $now): Builder
    {
        $query = MentorPost::query();

        $this->applyEligiblePostScope($query, $now);

        return $query;
    }

    private function applyEligibleMentorScope(Builder $query): void
    {
        MentorPostQuery::eligibleMentor($query);
    }

    private function applyEligiblePostScope(Builder $query, CarbonImmutable $now): void
    {
        MentorPostQuery::eligiblePost($query, $now);
    }

    private function applyPublishedPostScope(Builder $query, CarbonImmutable $now): void
    {
        MentorPostQuery::publishedPost($query, $now);
    }

    private function applyPostFilters(
        Builder $query,
        array $filters,
        CarbonImmutable $now
    ): void {
        $query
            ->when(
                $filters['subject_offering_id'] ?? null,
                fn(Builder $postQuery, int|string $subjectOfferingId) => $postQuery
                    ->where('subject_offering_id', (int) $subjectOfferingId)
            )
            ->when(
                $filters['custom_topic_id'] ?? null,
                function (Builder $postQuery, int|string $customTopicId): void {
                    $topicId = (int) $customTopicId;

                    $postQuery->where(function (Builder $topicQuery) use ($topicId): void {
                        $topicQuery
                            ->where('custom_topic_id', $topicId)
                            ->orWhereHas(
                                'customTopics',
                                fn(Builder $relationQuery) => $relationQuery->whereKey($topicId)
                            );
                    });
                }
            )
            ->when(
                $filters['topic_type'] ?? null,
                function (Builder $postQuery, string $topicType): void {
                    $topicType === 'official'
                        ? $postQuery->whereNotNull('subject_offering_id')
                        : $postQuery->whereNull('subject_offering_id');
                }
            )
            ->when(
                $filters['academic_year_id'] ?? null,
                fn(Builder $postQuery, int|string $academicYearId) => $postQuery
                    ->whereHas(
                        'subjectOffering',
                        fn(Builder $offeringQuery) => $offeringQuery
                            ->where('academic_year_id', (int) $academicYearId)
                    )
            )
            ->when(
                $filters['year_level_id'] ?? null,
                fn(Builder $postQuery, int|string $yearLevelId) => $postQuery
                    ->whereHas(
                        'subjectOffering',
                        fn(Builder $offeringQuery) => $offeringQuery
                            ->where('year_level_id', (int) $yearLevelId)
                    )
            )
            ->when(
                $filters['teaching_mode'] ?? null,
                fn(Builder $postQuery, string $teachingMode) => $postQuery
                    ->where('teaching_mode', $teachingMode)
            )
            ->when(
                $filters['campus_location_id'] ?? null,
                fn(Builder $postQuery, int|string $campusLocationId) => $postQuery
                    ->where('campus_location_id', (int) $campusLocationId)
            )
            ->when(
                $filters['availability_date'] ?? null,
                function (Builder $postQuery, string $availabilityDate) use ($now): void {
                    $postQuery->whereHas(
                        'availabilities',
                        function (Builder $slotQuery) use ($availabilityDate, $now): void {
                            AvailabilityWindow::constrainUsable($slotQuery, $now);
                            $slotQuery
                                ->where('start_date', '<=', $availabilityDate)
                                ->where('end_date', '>=', $availabilityDate);
                        }
                    );
                }
            );
    }

    private function applyPostSearch(Builder $query, string $search): void
    {
        $query->where(function (Builder $searchQuery) use ($search): void {
            $searchQuery
                ->where('title', 'like', "%{$search}%")
                ->orWhereHas(
                    'customTopics',
                    fn(Builder $topicQuery) => $topicQuery->where('title', 'like', "%{$search}%")
                )
                ->orWhereHas(
                    'customTopic',
                    fn(Builder $topicQuery) => $topicQuery->where('title', 'like', "%{$search}%")
                )
                ->orWhereHas(
                    'subjectOffering.subject',
                    fn(Builder $subjectQuery) => $subjectQuery
                        ->where('subject_name', 'like', "%{$search}%")
                        ->orWhere('subject_code', 'like', "%{$search}%")
                );
        });
    }

    private function mentorRelations(CarbonImmutable $now): array
    {
        return [
            'user:id,name',
            'user.studentProfile',
            'user.academicEnrollments' => fn($query) => $query
                ->with([
                    'academicYear:id,name',
                    'yearLevel:id,name',
                    'major:id,name',
                    'semester:id,name',
                ])
                ->orderByDesc('id'),
            'mentorPosts' => function (HasMany $query) use ($now): void {
                $this->applyPublishedPostScope($query->getQuery(), $now);
                $query
                    ->with($this->postRelations())
                    ->orderBy('id');
            },
        ];
    }

    private function postRelations(): array
    {
        return [
            'subjectOffering.subject',
            'customTopic',
            'customTopics',
            'campusLocation',
            'availabilities' => fn($query) => $query
                ->orderBy('start_date')
                ->orderBy('start_time')
                ->orderBy('id'),
        ];
    }
}
