<?php

namespace App\Services\Mentor;

use App\Models\Availability;
use App\Exceptions\ApiException;
use App\Models\MentorPost;
use App\Models\PeerLearningMatch;
use App\Notifications\PeerLearning\MentorArrangementChanged;
use App\Notifications\PeerLearning\MentorPostStatusChanged;
use App\Notifications\PeerLearning\MentorPostUpdated;
use App\Repositories\Contracts\Mentor\MentorPostRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use App\Services\PeerLearning\MentorMatchRules;
use App\Services\PeerLearning\MentorPostMatchNotifier;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class MentorPostService
{
    private const ONLINE_PLATFORMS = [
        'Google Meet',
        'Zoom',
        'Microsoft Teams',
        'Jitsi Meet',
        'Other',
    ];

    /**
     * Capacity changes must not strand accepted participants, so the post row
     * is locked and the occupied count read from current committed state before
     * any max_participants update is applied.
     */
    public function __construct(
        protected MentorPostRepositoryInterface $repository,
        protected PeerLearningMatchRepositoryInterface $matches,
        protected MentorMatchRules $rules,
        protected MentorPostMatchNotifier $matchNotifier,
        private readonly MentorPostExpirationService $expiration,
    ) {}

    public function listForUser(int $userId, array $filters = []): Collection
    {
        $profile = $this->repository->findProfileForUser($userId);

        return $this->repository->listForProfile($profile->id, $filters);
    }

    public function createForUser(int $userId, array $data): MentorPost
    {
        return DB::transaction(function () use ($userId, $data): MentorPost {
            $profile = $this->repository->findProfileForUser($userId, true);
            $slots = $data['availability_slots'] ?? [];
            unset($data['availability_slots']);
            $topicIds = $this->extractCustomTopicIds($data);
            unset($data['custom_topic_ids']);

            if ($slots === []) {
                throw ValidationException::withMessages([
                    'availability_slots' => 'At least one availability slot is required.',
                ]);
            }

            $this->ensureNoSiblingPostAvailabilityOverlap($profile->id, $slots);

            $data['custom_topic_id'] = ($data['subject_offering_id'] ?? null) !== null
                ? null
                : ($topicIds[0] ?? null);

            $post = $this->repository->createForProfile($profile->id, $data);
            $this->repository->syncCustomTopics($post, $topicIds);
            $this->repository->syncAvailabilitySlots($post, $profile->id, $slots);

            return $this->repository->reload($post);
        });
    }

    public function findForUser(int $userId, int $postId): MentorPost
    {
        $profile = $this->repository->findProfileForUser($userId);
        $post = $this->repository->findOwnedPost($profile->id, $postId);

        return $this->repository->reload($post);
    }

    public function deleteForUser(int $userId, int $postId): void
    {
        DB::transaction(function () use ($userId, $postId): void {
            $post = $this->repository->findOwnedPostForUpdate($userId, $postId);

            if ($post->status !== 'archived') {
                throw new ApiException('Only archived mentor posts can be deleted.', 'mentor_post_not_archived', 409);
            }

            // Match rows contain request and booking history and use a
            // restrict-on-delete FK. Never remove a post that has learner history.
            if ($post->peerLearningMatches()->exists()
                || $post->availabilities()->whereHas('learningRequests')->exists()) {
                throw new ApiException(
                    'This archived mentor post has learner history and cannot be deleted.',
                    'mentor_post_has_history',
                    409
                );
            }

            $post->availabilities()->delete();
            $post->delete();
        }, 3);
    }

    public function updateForUser(int $userId, int $postId, array $data): MentorPost
    {
        $updated = DB::transaction(function () use ($userId, $postId, $data): ?MentorPost {
            $post = $this->repository->findOwnedPostForUpdate($userId, $postId);
            $this->ensureEditable($post);
            $slotsWereProvided = array_key_exists('availability_slots', $data);
            $now = AvailabilityWindow::now();

            // Expiration is terminal: persist the archive/rejection transition,
            // then refuse the attempted edit without rolling that transition back.
            if ($slotsWereProvided) {
                $this->expiration->processLockedPost($post, $now);
                if ($post->status === 'archived') {
                    return null;
                }
            }

            $this->ensureNoActiveBookings($post);

            $profile = $this->repository->findProfileForUser($userId, true);
            $beforePostDetails = $post->only([
                'title',
                'description',
                'max_participants',
            ]);

            // Capture the arrangement the learners currently rely on BEFORE any
            // mutation. `load()` will NOT refresh an already-loaded relation, so
            // the availabilities are read fresh from the database here; without
            // that, both snapshots would compare stale data and a real change
            // could be mistaken for a cosmetic one.
            $before = MentorPostArrangement::snapshot(
                $post->setRelation('availabilities', $post->availabilities()->get())
            );

            // findOwnedPostForUpdate() already holds the post row lock, so the
            // occupied count read here is current committed state.
            $this->ensureCapacityNotBelowOccupied(
                $post,
                array_key_exists('max_participants', $data)
                    ? (int) $data['max_participants']
                    : null
            );
            $slots = $data['availability_slots'] ?? [];
            unset($data['availability_slots']);

            // Topic fields are optional on update. The edit form re-sends the
            // current selection, so the presence of these keys must not itself
            // count as a change: compare normalised topic signatures instead.
            $topicsWereProvided = array_key_exists('custom_topic_ids', $data);
            $providedTopicIds = $topicsWereProvided
                ? $this->normalizeTopicIds($data['custom_topic_ids'])
                : [];
            unset($data['custom_topic_ids']);
            $legacyWasProvided = array_key_exists('custom_topic_id', $data);

            $effectiveSubjectId = array_key_exists('subject_offering_id', $data)
                ? $this->normalizeNullableId($data['subject_offering_id'])
                : $this->normalizeNullableId($post->subject_offering_id);
            $currentCustomTopicIds = $this->persistedCustomTopicIds($post);

            if ($topicsWereProvided) {
                $effectiveCustomTopicIds = $providedTopicIds;
            } elseif ($legacyWasProvided) {
                $effectiveCustomTopicIds = $data['custom_topic_id'] === null
                    ? []
                    : [(int) $data['custom_topic_id']];
            } else {
                $effectiveCustomTopicIds = $currentCustomTopicIds;
            }

            $topicFieldsProvided = $topicsWereProvided || $legacyWasProvided;
            $customTopicIdsToSync = $effectiveSubjectId !== null
                ? []
                : $effectiveCustomTopicIds;

            $topicChanged = $this->topicSignature(
                $effectiveSubjectId,
                $customTopicIdsToSync
            ) !== $this->topicSignature(
                $this->normalizeNullableId($post->subject_offering_id),
                $currentCustomTopicIds
            );

            // A topic change invalidates every existing match: the learners asked
            // for a different subject. Block it while commitments are live rather
            // than silently re-pointing them at new material.
            if ($topicChanged && $this->hasActiveCommitments($post)) {
                throw ValidationException::withMessages([
                    'subject_offering_id' => 'The topic cannot be changed while this post has pending or accepted learners. '
                        .'Create a new mentor post instead.',
                ]);
            }

            if ($topicFieldsProvided) {
                $data['custom_topic_id'] = $this->primaryCustomTopicId(
                    $post,
                    $customTopicIdsToSync
                );
            }

            $this->repository->update($post, $data);

            if ($topicFieldsProvided) {
                $this->repository->syncCustomTopics($post, $customTopicIdsToSync);
            }

            if ($slotsWereProvided) {
                if ($slots === []) {
                    throw ValidationException::withMessages([
                        'availability_slots' => 'At least one availability slot is required.',
                    ]);
                }

                $this->ensureNoSiblingPostAvailabilityOverlap(
                    $profile->id,
                    $slots,
                    (int) $post->id
                );

                $this->repository->syncAvailabilitySlots($post, $profile->id, $slots);
            }

            $post = $this->repository->reload($post);

            if (
                $slotsWereProvided
                && $post->availability_expired_at !== null
                && AvailabilityWindow::hasUsableSlot($post->availabilities, $now)
            ) {
                $post->availability_expired_at = null;
                $post->save();
            }

            if ($post->status === 'published') {
                $this->ensurePublishable($post, $profile->is_active);
            }

            // Compare the normalised arrangements. A cosmetic save (title,
            // description, capacity) or a reordered-but-equivalent slot set
            // produces no changed fields and must not bump the version.
            $after = MentorPostArrangement::snapshot($post);
            $changed = MentorPostArrangement::changedFields($before, $after);
            $detailsChanged = $beforePostDetails !== $post->only([
                'title',
                'description',
                'max_participants',
            ]);
            $capacityChanged = $beforePostDetails['max_participants'] !== $post->max_participants;

            if ($topicChanged) {
                $changedDetails = ['topics'];
            } else {
                $changedDetails = [];
            }

            foreach (['title', 'description', 'max_participants'] as $field) {
                if ($beforePostDetails[$field] !== $post->{$field}) {
                    $changedDetails[] = $field;
                }
            }

            if ($changed !== []) {
                $post->arrangement_version = (int) $post->arrangement_version + 1;
                $post->save();
                $post->refresh();

                $this->notifyLearnersOfArrangementChange($post, $changed);
            } elseif ($detailsChanged || $topicChanged) {
                $this->notifyAcceptedLearnersOfPostUpdate($post, $changedDetails);
            }

            $matchingEligibilityChanged = $topicChanged
                || $capacityChanged
                || in_array('availability', $changed, true)
                || in_array('teaching_mode', $changed, true);

            if ($post->status === 'published' && $matchingEligibilityChanged) {
                $this->notifyForNewPostMatchesAfterCommit((int) $post->id);
            }

            return $post;
        }, 3);

        if ($updated === null) {
            throw new ConflictHttpException('The mentor post has expired and is now archived.');
        }

        return $updated;
    }

    /**
     * Notify pending and accepted learners whose acknowledged version is now
     * behind the updated post arrangement.
     *
     * @param  array<int, string>  $changedFields
     */
    private function notifyLearnersOfArrangementChange(MentorPost $post, array $changedFields): void
    {
        $matches = PeerLearningMatch::query()
            ->where('mentor_post_id', $post->id)
            ->whereIn('status', PeerLearningMatch::CONFIRMABLE_STATUSES)
            ->where('confirmed_arrangement_version', '<', (int) $post->arrangement_version)
            ->with([
                'peerLearningRequest.learner',
                'mentorProfile.user',
                'mentorPost',
            ])
            ->get();

        foreach ($matches as $match) {
            $learner = $match->peerLearningRequest?->learner;

            if ($learner !== null) {
                $learner->notify(new MentorArrangementChanged($match, $changedFields));
            }
        }
    }

    /**
     * How many live learners would have to reconfirm after a proposed change.
     * Used to warn the mentor before saving.
     */
    public function reconfirmationImpact(int $userId, int $postId): int
    {
        $profile = $this->repository->findProfileForUser($userId);
        $post = $this->repository->findOwnedPost($profile->id, $postId);

        return PeerLearningMatch::query()
            ->where('mentor_post_id', $post->id)
            ->whereIn('status', PeerLearningMatch::CONFIRMABLE_STATUSES)
            ->count();
    }

    /**
     * Reject availability that conflicts with any other post owned by this
     * profile. Callers hold the profile row lock inside their transaction, so
     * concurrent create/update operations for one mentor serialize this check.
     *
     * @param  array<int, array<string, mixed>>  $slots
     */
    private function ensureNoSiblingPostAvailabilityOverlap(
        int $profileId,
        array $slots,
        ?int $excludedPostId = null
    ): void {
        // This is a locking/current read on MySQL. An update may have executed
        // earlier consistent reads before waiting for the profile lock; a
        // regular SELECT could then use a repeatable-read snapshot predating a
        // sibling post committed by the previous lock holder.
        $existingSlots = Availability::query()
            ->whereHas('mentorPost', function ($query) use ($profileId, $excludedPostId): void {
                $query->where('mentor_profile_id', $profileId)
                    ->when($excludedPostId !== null, fn ($posts) => $posts->whereKeyNot($excludedPostId));
            })
            ->lockForUpdate()
            ->get();

        foreach ($slots as $index => $attributes) {
            $candidate = new Availability($attributes);

            foreach ($existingSlots as $existing) {
                if (AvailabilityWindow::slotsOverlap($candidate, $existing)) {
                    throw ValidationException::withMessages([
                        "availability_slots.{$index}.start_time" => 'This availability overlaps with a slot in another one of your mentor posts.',
                    ]);
                }
            }
        }
    }

    public function transition(int $userId, int $postId, string $action): MentorPost
    {
        return DB::transaction(function () use ($userId, $postId, $action): MentorPost {
            $post = $this->repository->findOwnedPostForUpdate($userId, $postId);
            $profile = $this->repository->findProfileForUser($userId, true);

            $targetStatus = match ($action) {
                'publish' => $this->transitionFrom($post, 'draft', 'published', $action),
                'pause' => $this->transitionFrom($post, 'published', 'paused', $action),
                'resume' => $this->transitionFrom($post, 'paused', 'published', $action),
                'archive' => $this->archiveTransition($post),
                default => throw new \LogicException('Unsupported mentor post transition.'),
            };

            if (in_array($action, ['publish', 'resume'], true)) {
                $this->ensurePublishable($post, $profile->is_active);
            }

            $post->status = $targetStatus;
            $post->save();

            if (in_array($action, ['pause', 'resume'], true)) {
                $this->notifyAcceptedLearnersOfStatusChange($post, $targetStatus);
            }

            if (in_array($action, ['publish', 'resume'], true)) {
                $this->notifyForNewPostMatchesAfterCommit((int) $post->id);
            }

            return $this->repository->reload($post);
        });
    }

    private function notifyForNewPostMatchesAfterCommit(int $postId): void
    {
        DB::afterCommit(fn () => $this->matchNotifier->notifyForPublishedPost($postId));
    }

    /**
     * Notify accepted learners when non-arrangement post details are edited.
     * Meaningful arrangement changes use the reconfirmation notification above.
     *
     * @param  array<int, string>  $changedFields
     */
    private function notifyAcceptedLearnersOfPostUpdate(MentorPost $post, array $changedFields): void
    {
        $matches = PeerLearningMatch::query()
            ->where('mentor_post_id', $post->id)
            ->where('status', 'accepted')
            ->with(['peerLearningRequest.learner', 'mentorPost'])
            ->get();

        foreach ($matches as $match) {
            $learner = $match->peerLearningRequest?->learner;

            if ($learner !== null) {
                $learner->notify(new MentorPostUpdated($match, $changedFields));
            }
        }
    }

    /**
     * Pause and resume only affect existing accepted learners; pending learners
     * are not yet approved and don't receive these status updates.
     */
    private function notifyAcceptedLearnersOfStatusChange(MentorPost $post, string $status): void
    {
        $matches = PeerLearningMatch::query()
            ->where('mentor_post_id', $post->id)
            ->where('status', 'accepted')
            ->with(['peerLearningRequest.learner', 'mentorPost'])
            ->get();

        foreach ($matches as $match) {
            $learner = $match->peerLearningRequest?->learner;

            if ($learner !== null) {
                $learner->notify(new MentorPostStatusChanged($match, $status));
            }
        }
    }

    private function transitionFrom(
        MentorPost $post,
        string $expected,
        string $target,
        string $action
    ): string {
        if ($post->status === 'archived') {
            throw new ConflictHttpException('Archived mentor posts cannot be changed.');
        }

        if ($post->status !== $expected) {
            $verb = match ($action) {
                'publish' => 'published',
                'pause' => 'paused',
                'resume' => 'resumed',
                default => $action,
            };

            throw new ConflictHttpException(
                "A mentor post cannot be {$verb} from the {$post->status} state."
            );
        }

        return $target;
    }

    private function archiveTransition(MentorPost $post): string
    {
        if (! in_array($post->status, ['draft', 'published', 'paused'], true)) {
            throw new ApiException(
                'Archived mentor posts cannot be changed.',
                'mentor_post_archived',
                409
            );
        }

        // Archive is permanent retirement, so it must never strand a live
        // learner commitment. The caller already holds the post row lock, which
        // is the same lock every request-creation, acceptance and cancellation
        // path takes first: any commitment committed before this point is
        // therefore visible here, and any commitment attempted after it must
        // wait until this transaction ends.
        $counts = $this->repository->unresolvedCommitments((int) $post->id);
        $blockers = array_filter(
            $counts,
            fn (int $count): bool => $count > 0
        );

        if ($blockers !== []) {
            throw new ApiException(
                'This post still has active learner requests or bookings. '
                    .'Resolve them before archiving, or pause the post to stop receiving new requests.',
                'mentor_post_has_active_commitments',
                409,
                ['commitments' => $counts]
            );
        }

        return 'archived';
    }

    private function extractCustomTopicIds(array $data): array
    {
        if (array_key_exists('custom_topic_ids', $data)) {
            return $this->normalizeTopicIds($data['custom_topic_ids']);
        }

        $legacyId = $data['custom_topic_id'] ?? null;

        return $legacyId === null ? [] : [(int) $legacyId];
    }

    private function normalizeTopicIds(mixed $topicIds): array
    {
        if (! is_array($topicIds)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', $topicIds)));
    }

    private function normalizeNullableId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    /**
     * The custom topic set currently stored for the post. The pivot is the
     * source of truth; the legacy single-column value is only a fallback for
     * rows created before the pivot was backfilled.
     *
     * @return array<int, int>
     */
    private function persistedCustomTopicIds(MentorPost $post): array
    {
        $ids = $post->customTopics()
            ->pluck('custom_topics.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($ids !== []) {
            return $this->normalizeTopicIds($ids);
        }

        $legacyId = $this->normalizeNullableId($post->custom_topic_id);

        return $legacyId === null ? [] : [$legacyId];
    }

    /**
     * A comparable representation of the post's topic selection. IDs are
     * normalised to integers, de-duplicated and sorted, so string/integer
     * representations and ordering differences are equivalent.
     *
     * @param  array<int, mixed>  $customTopicIds
     * @return array{0: string, 1: int|array<int, int>}
     */
    private function topicSignature(?int $subjectOfferingId, array $customTopicIds): array
    {
        if ($subjectOfferingId !== null) {
            return ['subject_offering', $subjectOfferingId];
        }

        $ids = $this->normalizeTopicIds($customTopicIds);
        sort($ids);

        return ['custom_topics', $ids];
    }

    /**
     * Keep the existing primary custom topic when it is still part of the
     * selection, so reordering an equivalent set does not rewrite the legacy
     * single-topic column.
     *
     * @param  array<int, int>  $topicIds
     */
    private function primaryCustomTopicId(MentorPost $post, array $topicIds): ?int
    {
        if ($topicIds === []) {
            return null;
        }

        $currentPrimary = $this->normalizeNullableId($post->custom_topic_id);

        if ($currentPrimary !== null && in_array($currentPrimary, $topicIds, true)) {
            return $currentPrimary;
        }

        return (int) $topicIds[0];
    }

    private function ensureEditable(MentorPost $post): void
    {
        if ($post->status === 'archived') {
            throw new ConflictHttpException('Archived mentor posts cannot be edited.');
        }
    }

    /**
     * A post with a proposed or confirmed booking is locked for editing. Any
     * other state — including completed, rejected or cancelled history — does
     * not block editing on its own.
     */
    private function ensureNoActiveBookings(MentorPost $post): void
    {
        if (! $post->hasActiveBookings()) {
            return;
        }

        throw new ApiException(
            'This post has an active booking.',
            'mentor_post_has_active_booking',
            409
        );
    }

    /**
     * A live learner commitment that a topic change would silently invalidate.
     * Uses the match repository so the definition matches the rest of the domain.
     */
    private function hasActiveCommitments(MentorPost $post): bool
    {
        return $this->matches->occupiedParticipantCount((int) $post->id) > 0
            || PeerLearningMatch::query()
                ->where('mentor_post_id', $post->id)
                ->whereIn('status', PeerLearningMatch::CONFIRMABLE_STATUSES)
                ->exists();
    }

    private function ensurePublishable(MentorPost $post, bool $profileIsActive): void
    {
        if (! $profileIsActive) {
            throw new ConflictHttpException(
                'An active mentor profile is required to publish or resume a post.'
            );
        }

        $topicIsValid = ($post->subject_offering_id !== null)
            !== $post->customTopics->isNotEmpty();
        if (! $topicIsValid) {
            throw ValidationException::withMessages([
                'subject_offering_id' => 'Exactly one subject offering or a set of custom topics must be selected.',
            ]);
        }

        $usesOnline = in_array($post->teaching_mode, ['online', 'both'], true);
        $usesCampus = in_array($post->teaching_mode, ['in_person', 'both'], true);

        if (
            ! in_array($post->teaching_mode, ['online', 'in_person', 'both'], true)
            || ($usesOnline && (
                ! in_array($post->meeting_platform, self::ONLINE_PLATFORMS, true)
                || ! is_string($post->meeting_url)
                || ! filter_var($post->meeting_url, FILTER_VALIDATE_URL)
                || ! str_starts_with(strtolower($post->meeting_url), 'https://')
            ))
            || (! $usesOnline && (
                $post->meeting_platform !== null || $post->meeting_url !== null
            ))
        ) {
            throw ValidationException::withMessages([
                'teaching_mode' => 'The post has an invalid online meeting configuration.',
            ]);
        }

        if ($usesCampus) {
            if (
                $post->campusLocation === null
                || ! $post->campusLocation->is_active
            ) {
                throw ValidationException::withMessages([
                    'campus_location_id' => 'An active campus location is required for in-person teaching.',
                ]);
            }
        } elseif ($post->campus_location_id !== null) {
            throw ValidationException::withMessages([
                'campus_location_id' => 'A campus location is only allowed for in-person teaching.',
            ]);
        }

        if (! AvailabilityWindow::hasUsableSlot($post->availabilities)) {
            throw ValidationException::withMessages([
                'availability_slots' => 'This mentor post needs at least one availability slot that ends in the future. '
                    .'Add or update a slot with a future end date and time, then save again.',
            ]);
        }
    }

    private function ensureCapacityNotBelowOccupied(
        MentorPost $post,
        ?int $requestedCapacity
    ): void {
        if ($requestedCapacity === null) {
            return;
        }

        $occupied = $this->matches->occupiedParticipantCount((int) $post->id, true);

        if ($requestedCapacity < $occupied) {
            throw ValidationException::withMessages([
                'max_participants' => 'Capacity cannot be reduced below the number of accepted participants ('.$occupied.').',
            ]);
        }
    }
}
